<?php

declare(strict_types=1);

function db(array $config): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (!extension_loaded('pdo_mysql')) {
        throw new RuntimeException('На хостинге не включён модуль pdo_mysql');
    }

    $db = $config['db'] ?? null;
    if (!is_array($db)) {
        throw new RuntimeException('В config.php нет блока db');
    }

    $host = trim((string) ($db['host'] ?? 'localhost'));
    $port = (int) ($db['port'] ?? 3306);
    $name = trim((string) ($db['name'] ?? ''));
    $user = trim((string) ($db['user'] ?? ''));
    $pass = (string) ($db['pass'] ?? '');
    $charset = (string) ($db['charset'] ?? 'utf8mb4');

    if ($name === '' || $user === '') {
        throw new RuntimeException('Заполните db.name и db.user в config.php');
    }

    $hostsToTry = [$host];
    if ($host === 'localhost') {
        $hostsToTry[] = '127.0.0.1';
    } elseif ($host === '127.0.0.1') {
        $hostsToTry[] = 'localhost';
    }

    $lastError = null;
    foreach ($hostsToTry as $tryHost) {
        try {
            // На shared-хостинге localhost лучше без port — иначе ломается сокет
            if ($tryHost === 'localhost') {
                $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', $tryHost, $name, $charset);
            } else {
                $dsn = sprintf(
                    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                    $tryHost,
                    $port,
                    $name,
                    $charset
                );
            }

            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);

            ensure_leads_schema($pdo);
            return $pdo;
        } catch (Throwable $e) {
            $lastError = $e;
            $pdo = null;
        }
    }

    $message = $lastError ? $lastError->getMessage() : 'Неизвестная ошибка MySQL';
    throw new RuntimeException('MySQL: ' . $message, 0, $lastError ?: null);
}

function ensure_leads_schema(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS leads (
            id CHAR(16) NOT NULL,
            name VARCHAR(150) NOT NULL,
            phone VARCHAR(11) NOT NULL,
            created_at INT UNSIGNED NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT \'new\',
            paid_at INT UNSIGNED NULL,
            conversion_sent TINYINT(1) NOT NULL DEFAULT 0,
            conversion_error TEXT NULL,
            conversion_via VARCHAR(32) NULL,
            ym_client_id VARCHAR(64) NULL,
            yclid VARCHAR(64) NULL,
            utm_source VARCHAR(255) NULL,
            utm_medium VARCHAR(255) NULL,
            utm_campaign VARCHAR(255) NULL,
            utm_content VARCHAR(255) NULL,
            utm_term VARCHAR(255) NULL,
            ip VARCHAR(45) NULL,
            user_agent VARCHAR(255) NULL,
            consent_pd TINYINT(1) NOT NULL DEFAULT 0,
            consent_pd_at VARCHAR(40) NULL,
            consent_version VARCHAR(32) NULL,
            analytics_consent TINYINT(1) NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY idx_leads_created_at (created_at),
            KEY idx_leads_ip_created (ip, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    // Миграция для уже существующей таблицы
    $columns = [
        'consent_pd' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'consent_pd_at' => 'VARCHAR(40) NULL',
        'consent_version' => 'VARCHAR(32) NULL',
        'analytics_consent' => 'TINYINT(1) NOT NULL DEFAULT 0',
    ];
    foreach ($columns as $name => $definition) {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'leads\' AND COLUMN_NAME = ?'
        );
        $stmt->execute([$name]);
        if ((int) $stmt->fetchColumn() === 0) {
            $pdo->exec('ALTER TABLE leads ADD COLUMN `' . $name . '` ' . $definition);
        }
    }

    // ФИО может быть длиннее 80 символов
    $stmt = $pdo->query(
        'SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'leads\' AND COLUMN_NAME = \'name\''
    );
    $nameLen = (int) $stmt->fetchColumn();
    if ($nameLen > 0 && $nameLen < 150) {
        $pdo->exec('ALTER TABLE leads MODIFY COLUMN `name` VARCHAR(150) NOT NULL');
    }
}

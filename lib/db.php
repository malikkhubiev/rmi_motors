<?php

declare(strict_types=1);

function db(array $config): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $db = $config['db'] ?? null;
    if (!is_array($db)) {
        throw new RuntimeException('В config.php нет блока db');
    }

    $host = (string) ($db['host'] ?? 'localhost');
    $port = (int) ($db['port'] ?? 3306);
    $name = (string) ($db['name'] ?? '');
    $user = (string) ($db['user'] ?? '');
    $pass = (string) ($db['pass'] ?? '');
    $charset = (string) ($db['charset'] ?? 'utf8mb4');

    if ($name === '' || $user === '') {
        throw new RuntimeException('Заполните db.name и db.user в config.php');
    }

    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset);
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    ensure_leads_schema($pdo);
    return $pdo;
}

function ensure_leads_schema(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS leads (
            id CHAR(16) NOT NULL,
            name VARCHAR(80) NOT NULL,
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
            PRIMARY KEY (id),
            KEY idx_leads_created_at (created_at),
            KEY idx_leads_ip_created (ip, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

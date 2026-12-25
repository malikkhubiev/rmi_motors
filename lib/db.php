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
            ensure_visitors_table($pdo);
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
            visitor_key VARCHAR(64) NULL DEFAULT \'\',
            device_type VARCHAR(16) NULL DEFAULT \'\',
            os_name VARCHAR(32) NULL DEFAULT \'\',
            browser_name VARCHAR(48) NULL DEFAULT \'\',
            timezone VARCHAR(64) NULL DEFAULT \'\',
            country VARCHAR(8) NULL DEFAULT \'\',
            consent_pd TINYINT(1) NOT NULL DEFAULT 0,
            consent_pd_at VARCHAR(40) NULL,
            consent_version VARCHAR(32) NULL,
            analytics_consent TINYINT(1) NOT NULL DEFAULT 0,
            consent_marketing TINYINT(1) NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY idx_leads_created_at (created_at),
            KEY idx_leads_ip_created (ip, created_at),
            KEY idx_leads_visitor (visitor_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    // Миграция для уже существующей таблицы
    $columns = [
        'consent_pd' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'consent_pd_at' => 'VARCHAR(40) NULL',
        'consent_version' => 'VARCHAR(32) NULL',
        'analytics_consent' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'consent_marketing' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'visitor_key' => "VARCHAR(64) NOT NULL DEFAULT ''",
        'device_type' => "VARCHAR(16) NOT NULL DEFAULT ''",
        'os_name' => "VARCHAR(32) NOT NULL DEFAULT ''",
        'browser_name' => "VARCHAR(48) NOT NULL DEFAULT ''",
        'timezone' => "VARCHAR(64) NOT NULL DEFAULT ''",
        'country' => "VARCHAR(8) NOT NULL DEFAULT ''",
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

function db_has_column(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'
    );
    $stmt->execute([':t' => $table, ':c' => $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function visitor_scroll_columns(): array
{
    return [
        'scroll_uslugi_at',
        'scroll_preimushestva_at',
        'scroll_zapisatsya_at',
    ];
}

/** key PAGE_SECTIONS → колонка visitors */
function visitor_scroll_key_map(): array
{
    return [
        'uslugi' => 'scroll_uslugi_at',
        'preimushestva' => 'scroll_preimushestva_at',
        'zapisatsya' => 'scroll_zapisatsya_at',
    ];
}

/** PAGE_LANDING → колонка hit_* */
function visitor_page_hit_map(): array
{
    return [
        'offer' => 'hit_offer',
        'privacy' => 'hit_privacy',
        'consent' => 'hit_consent',
    ];
}

/** form event → колонка visitors */
function visitor_form_event_map(): array
{
    return [
        'form_view' => 'form_view_at',
        'form_focus' => 'form_focus_at',
        'form_start' => 'form_start_at',
        'form_validation_error' => 'form_validation_error_at',
        'form_submit_click' => 'form_submit_click_at',
        'form_submit_success' => 'form_submit_success_at',
        'form_submit_error' => 'form_submit_error_at',
    ];
}

function visitor_form_event_columns(): array
{
    return array_values(visitor_form_event_map());
}

function ensure_visitors_table(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS visitors (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            visitor_key VARCHAR(64) NOT NULL,
            first_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            last_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            max_dwell_sec INT UNSIGNED NOT NULL DEFAULT 0,
            hit_offer TINYINT(1) NOT NULL DEFAULT 0,
            hit_privacy TINYINT(1) NOT NULL DEFAULT 0,
            hit_consent TINYINT(1) NOT NULL DEFAULT 0,
            touched_form TINYINT(1) NOT NULL DEFAULT 0,
            clicked_phone TINYINT(1) NOT NULL DEFAULT 0,
            left_lead TINYINT(1) NOT NULL DEFAULT 0,
            device_type VARCHAR(16) NOT NULL DEFAULT '',
            country VARCHAR(8) NOT NULL DEFAULT '',
            first_landing VARCHAR(64) NOT NULL DEFAULT '',
            last_landing VARCHAR(64) NOT NULL DEFAULT '',
            utm_source VARCHAR(255) NOT NULL DEFAULT '',
            utm_medium VARCHAR(255) NOT NULL DEFAULT '',
            utm_campaign VARCHAR(255) NOT NULL DEFAULT '',
            utm_content VARCHAR(255) NOT NULL DEFAULT '',
            utm_term VARCHAR(255) NOT NULL DEFAULT '',
            referrer VARCHAR(255) NOT NULL DEFAULT '',
            from_ozon TINYINT(1) NOT NULL DEFAULT 0,
            scroll_uslugi_at DATETIME NULL DEFAULT NULL,
            scroll_preimushestva_at DATETIME NULL DEFAULT NULL,
            scroll_zapisatsya_at DATETIME NULL DEFAULT NULL,
            form_view_at DATETIME NULL DEFAULT NULL,
            form_focus_at DATETIME NULL DEFAULT NULL,
            form_start_at DATETIME NULL DEFAULT NULL,
            form_validation_error_at DATETIME NULL DEFAULT NULL,
            form_submit_click_at DATETIME NULL DEFAULT NULL,
            form_submit_success_at DATETIME NULL DEFAULT NULL,
            form_submit_error_at DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_visitor_key (visitor_key),
            KEY idx_dwell (max_dwell_sec),
            KEY idx_form (touched_form),
            KEY idx_phone (clicked_phone),
            KEY idx_lead (left_lead),
            KEY idx_device (device_type),
            KEY idx_first_seen (first_seen),
            KEY idx_from_ozon (from_ozon)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    foreach (visitor_page_hit_map() as $page => $col) {
        if (!db_has_column($pdo, 'visitors', $col)) {
            $pdo->exec(
                "ALTER TABLE visitors ADD COLUMN {$col} TINYINT(1) NOT NULL DEFAULT 0"
            );
        }
    }

    foreach (visitor_scroll_columns() as $col) {
        if (!db_has_column($pdo, 'visitors', $col)) {
            $pdo->exec("ALTER TABLE visitors ADD COLUMN {$col} DATETIME NULL DEFAULT NULL");
        }
    }

    foreach (visitor_form_event_columns() as $col) {
        if (!db_has_column($pdo, 'visitors', $col)) {
            $pdo->exec("ALTER TABLE visitors ADD COLUMN {$col} DATETIME NULL DEFAULT NULL");
        }
    }

    $visitorExtra = [
        'clicked_phone' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'left_lead' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'device_type' => "VARCHAR(16) NOT NULL DEFAULT ''",
        'country' => "VARCHAR(8) NOT NULL DEFAULT ''",
        'utm_source' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'utm_medium' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'utm_campaign' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'utm_content' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'utm_term' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'referrer' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'from_ozon' => 'TINYINT(1) NOT NULL DEFAULT 0',
    ];
    foreach ($visitorExtra as $col => $definition) {
        if (!db_has_column($pdo, 'visitors', $col)) {
            $pdo->exec("ALTER TABLE visitors ADD COLUMN {$col} {$definition}");
        }
    }

    try {
        $pdo->exec('ALTER TABLE visitors ADD KEY idx_first_seen (first_seen)');
    } catch (Throwable $e) {
        // индекс уже есть
    }
    try {
        $pdo->exec('ALTER TABLE visitors ADD KEY idx_from_ozon (from_ozon)');
    } catch (Throwable $e) {
        // индекс уже есть
    }
}

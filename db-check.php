<?php
/**
 * Временная проверка MySQL. После успеха — удалите этот файл с хостинга.
 */
declare(strict_types=1);

header('Content-Type: text/plain; charset=utf-8');

$config = require __DIR__ . '/config.php';
$db = $config['db'] ?? [];

echo "host={$db['host']}\n";
echo "name={$db['name']}\n";
echo "user={$db['user']}\n";
echo 'pass_len=' . strlen((string) ($db['pass'] ?? '')) . "\n";
echo 'pass_first=' . substr((string) ($db['pass'] ?? ''), 0, 1) . "\n\n";

try {
    require_once __DIR__ . '/lib/db.php';
    $pdo = db($config);
    $pdo->query('SELECT 1');
    echo "OK: подключение и таблица leads в порядке\n";
} catch (Throwable $e) {
    echo "FAIL: " . $e->getMessage() . "\n";
}

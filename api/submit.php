<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Метод не поддерживается'], 405);
}

$body = read_json_body();
if ($body === []) {
    $body = $_POST;
}

// Honeypot против ботов
if (trim((string) ($body['company'] ?? '')) !== '') {
    json_response(['ok' => true]);
}

$name = trim((string) ($body['name'] ?? ''));
$phoneRaw = trim((string) ($body['phone'] ?? ''));
$phone = normalize_phone($phoneRaw);

if ($name === '' || mb_strlen($name) < 2) {
    json_response(['ok' => false, 'error' => 'Укажите имя'], 422);
}
if (mb_strlen($name) > 80) {
    json_response(['ok' => false, 'error' => 'Слишком длинное имя'], 422);
}
if (strlen($phone) !== 11 || $phone[0] !== '7') {
    json_response(['ok' => false, 'error' => 'Укажите номер в формате +7XXXXXXXXXX'], 422);
}

$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$utm = $body['utm'] ?? [];
if (!is_array($utm)) {
    $utm = [];
}

try {
    $pdo = app_db();

    if (has_recent_lead_from_ip($pdo, $ip, 60)) {
        json_response(['ok' => false, 'error' => 'Подождите минуту и попробуйте снова'], 429);
    }

    create_lead($pdo, [
        'id' => bin2hex(random_bytes(8)),
        'name' => $name,
        'phone' => $phone,
        'created_at' => time(),
        'status' => 'new',
        'paid_at' => null,
        'conversion_sent' => false,
        'conversion_error' => null,
        'ym_client_id' => trim((string) ($body['ym_client_id'] ?? '')),
        'yclid' => trim((string) ($body['yclid'] ?? '')),
        'utm' => [
            'utm_source' => (string) ($utm['utm_source'] ?? ''),
            'utm_medium' => (string) ($utm['utm_medium'] ?? ''),
            'utm_campaign' => (string) ($utm['utm_campaign'] ?? ''),
            'utm_content' => (string) ($utm['utm_content'] ?? ''),
            'utm_term' => (string) ($utm['utm_term'] ?? ''),
        ],
        'ip' => $ip,
        'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250),
    ]);
} catch (Throwable $e) {
    json_response(['ok' => false, 'error' => 'Не удалось сохранить заявку'], 500);
}

json_response(['ok' => true]);

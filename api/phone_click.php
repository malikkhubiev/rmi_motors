<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';
require_once dirname(__DIR__) . '/lib/rate_limit.php';
require_once dirname(__DIR__) . '/lib/notify.php';
require_once dirname(__DIR__) . '/lib/client_context.php';
require_once dirname(__DIR__) . '/lib/visitors.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Метод не поддерживается'], 405);
}

$limit = rate_limit_hit('api_phone_click', 20, 60);
if (!$limit['ok']) {
    rate_limit_reject_json($limit, 'Too many phone click signals');
}

$body = read_json_body();
if ($body === []) {
    $body = $_POST;
}

$place = trim((string) ($body['place'] ?? ''));
$clientPayload = $body['client'] ?? null;
if (!is_array($clientPayload)) {
    $clientPayload = [];
}
$ctx = client_context_collect($clientPayload);

$visitorKey = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($body['visitor_key'] ?? '')) ?: '';
if ($visitorKey !== '') {
    try {
        visitors_track([
            'visitor_key' => $visitorKey,
            'clicked_phone' => true,
            'device_type' => $ctx['device_type'],
            'country' => $ctx['country'],
        ]);
    } catch (Throwable $e) {
        // уведомление важнее трекинга
    }
}

$ok = notify_phone_click($place, $ctx);

json_response(['ok' => true, 'notified' => $ok]);

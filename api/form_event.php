<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';
require_once dirname(__DIR__) . '/lib/rate_limit.php';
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

json_response(['ok' => false, 'error' => 'Форма больше не используется'], 410);

$limit = rate_limit_hit('api_form_event', 40, 60);
if (!$limit['ok']) {
    rate_limit_reject_json($limit, 'Too many form events');
}

$body = read_json_body();
if ($body === []) {
    $body = $_POST;
}

$event = preg_replace('/[^a-z_]/', '', strtolower((string) ($body['event'] ?? ''))) ?: '';
$map = visitor_form_event_map();
if ($event === '' || !isset($map[$event])) {
    json_response(['ok' => false, 'error' => 'unknown event'], 422);
}

$visitorKey = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($body['visitor_key'] ?? '')) ?: '';
if (strlen($visitorKey) > 64) {
    $visitorKey = substr($visitorKey, 0, 64);
}

$result = visitors_record_form_event($visitorKey, $event);

json_response([
    'ok' => true,
    'event' => $event,
    'saved' => !empty($result['saved']),
    'first' => !empty($result['first']),
]);

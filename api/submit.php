<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Метод не поддерживается'], 405);
}

json_response(['ok' => false, 'error' => 'Заявки с сайта больше не принимаются'], 410);

$body = read_json_body();
if ($body === []) {
    $body = $_POST;
}

// Honeypot против ботов (имя не из autofill-словаря: company/website ломают живые заявки)
if (trim((string) ($body['rmi_hp_token'] ?? '')) !== '') {
    json_response(['ok' => true]);
}

$name = trim((string) ($body['name'] ?? ''));
$phoneRaw = trim((string) ($body['phone'] ?? ''));
$phone = normalize_phone($phoneRaw);

if ($name === '' || mb_strlen($name) < 2) {
    json_response(['ok' => false, 'error' => 'Укажите имя'], 422);
}
if (mb_strlen($name) > 150) {
    json_response(['ok' => false, 'error' => 'Слишком длинное имя'], 422);
}
if (strlen($phone) !== 11 || $phone[0] !== '7') {
    json_response(['ok' => false, 'error' => 'Укажите номер в формате +7XXXXXXXXXX'], 422);
}

$consentRaw = $body['consent_pd'] ?? false;
$consentPd = $consentRaw === true
    || $consentRaw === 1
    || $consentRaw === '1'
    || $consentRaw === 'true'
    || $consentRaw === 'on'
    || $consentRaw === 'yes';
if (!$consentPd) {
    json_response(['ok' => false, 'error' => 'Нужно согласие на обработку персональных данных'], 422);
}

$consentAt = trim((string) ($body['consent_pd_at'] ?? ''));
if ($consentAt === '' || strtotime($consentAt) === false) {
    $consentAt = gmdate('c');
}
$consentVersion = mb_substr(trim((string) ($body['consent_version'] ?? '2026-12-07')), 0, 32);

$analyticsConsentRaw = $body['analytics_consent'] ?? false;
$analyticsConsent = $analyticsConsentRaw === true
    || $analyticsConsentRaw === 1
    || $analyticsConsentRaw === '1'
    || $analyticsConsentRaw === 'true'
    || $analyticsConsentRaw === 'on'
    || $analyticsConsentRaw === 'yes';

// Звонок по заявке — в рамках согласия на ПДн, не рекламная рассылка.
$consentMarketing = false;

require_once dirname(__DIR__) . '/lib/client_context.php';
require_once dirname(__DIR__) . '/lib/visitors.php';

$clientPayload = $body['client'] ?? null;
if (!is_array($clientPayload)) {
    $clientPayload = [];
}
$ctx = client_context_collect($clientPayload);
$ip = (string) ($ctx['ip'] !== '' ? $ctx['ip'] : ($_SERVER['REMOTE_ADDR'] ?? ''));
$utm = $body['utm'] ?? [];
if (!is_array($utm)) {
    $utm = [];
}

// Без согласия на аналитику не сохраняем метрические идентификаторы
$ymClientId = $analyticsConsent ? trim((string) ($body['ym_client_id'] ?? '')) : '';
$yclid = $analyticsConsent ? trim((string) ($body['yclid'] ?? '')) : '';
if (!$analyticsConsent) {
    $utm = [];
}

$visitorKey = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($body['visitor_key'] ?? '')) ?: '';
if (strlen($visitorKey) > 64) {
    $visitorKey = substr($visitorKey, 0, 64);
}

$lead = null;
try {
    $pdo = app_db();

    if (has_recent_lead_from_ip($pdo, $ip, 60)) {
        json_response(['ok' => false, 'error' => 'Подождите минуту и попробуйте снова'], 429);
    }

    $lead = [
        'id' => bin2hex(random_bytes(8)),
        'name' => $name,
        'phone' => $phone,
        'created_at' => time(),
        'status' => 'new',
        'paid_at' => null,
        'conversion_sent' => false,
        'conversion_error' => null,
        'ym_client_id' => $ymClientId,
        'yclid' => $yclid,
        'utm' => [
            'utm_source' => (string) ($utm['utm_source'] ?? ''),
            'utm_medium' => (string) ($utm['utm_medium'] ?? ''),
            'utm_campaign' => (string) ($utm['utm_campaign'] ?? ''),
            'utm_content' => (string) ($utm['utm_content'] ?? ''),
            'utm_term' => (string) ($utm['utm_term'] ?? ''),
        ],
        'ip' => $ip,
        'user_agent' => $ctx['user_agent'],
        'visitor_key' => $visitorKey,
        'device_type' => $ctx['device_type'],
        'os_name' => $ctx['os_name'],
        'browser_name' => $ctx['browser_name'],
        'timezone' => $ctx['timezone'],
        'country' => $ctx['country'],
        'consent_pd' => true,
        'consent_pd_at' => $consentAt,
        'consent_version' => $consentVersion,
        'analytics_consent' => $analyticsConsent,
        'consent_marketing' => $consentMarketing,
    ];
    create_lead($pdo, $lead);

    if ($visitorKey !== '') {
        visitors_track([
            'visitor_key' => $visitorKey,
            'left_lead' => true,
            'touched_form' => true,
            'device_type' => $ctx['device_type'],
            'country' => $ctx['country'],
        ]);
        visitors_record_form_event($visitorKey, 'form_submit_success');
    }
} catch (Throwable $e) {
    if ($visitorKey !== '') {
        try {
            visitors_record_form_event($visitorKey, 'form_submit_error');
        } catch (Throwable $ignored) {
        }
    }
    json_response(['ok' => false, 'error' => 'Не удалось сохранить заявку'], 500);
}

if (is_array($lead)) {
    try {
        notify_new_lead($lead);
    } catch (Throwable $e) {
        // заявка уже сохранена — пуш не должен ломать ответ
    }
}

json_response(['ok' => true]);

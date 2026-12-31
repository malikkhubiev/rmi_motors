<?php

declare(strict_types=1);

/**
 * Пуш оператору в MAX о новой заявке.
 */
function notify_new_lead(array $lead): bool
{
    $cfg = app_config();
    $product = (string) (($cfg['product']['title'] ?? '') ?: 'Хубиев Мусса Магометович');
    $siteUrl = rtrim((string) ($cfg['site_url'] ?? 'https://rmi.malik-khubiev.ru'), '/');
    $adminUrl = $siteUrl . '/traffic.php';

    $name = trim((string) ($lead['name'] ?? ''));
    $phone = trim((string) ($lead['phone'] ?? ''));
    if ($phone !== '' && function_exists('format_phone_display') && strlen($phone) === 11) {
        $phone = format_phone_display($phone);
    }

    $ctxLine = '';
    if (function_exists('client_context_label')) {
        $ctxLine = client_context_label($lead);
    } else {
        require_once __DIR__ . '/client_context.php';
        $ctxLine = client_context_label($lead);
    }

    [$dateStr, $timeStr] = notify_now_parts();
    $text = "Новая заявка — {$product}\n"
        . ($name !== '' ? "Имя: {$name}\n" : '')
        . ($phone !== '' ? "Тел: {$phone}\n" : '')
        . ($ctxLine !== '' ? "Устройство: {$ctxLine}\n" : '')
        . "Дата: {$dateStr}\n"
        . "Время: {$timeStr}";

    return notify_max_push($text, $adminUrl, 'Открыть трафик');
}

/**
 * Пуш в MAX по поведенческим метрикам (один раз на визитора на событие).
 * kind: dwell_60 | form_view | form_focus | form_start | form_validation_error
 *     | form_submit_click | form_submit_success | form_submit_error
 */
function notify_traffic_signal(string $kind): bool
{
    $labels = [
        'dwell_60' => 'На сайте больше 60 секунд',
        'form' => 'Кликнул по форме',
        'form_view' => 'Увидел форму',
        'form_focus' => 'Поставил курсор в форму',
        'form_start' => 'Начал заполнять форму',
        'form_validation_error' => 'Ошибка проверки формы',
        'form_submit_click' => 'Нажал «Оставить заявку»',
        'form_submit_success' => 'Форма отправилась успешно',
        'form_submit_error' => 'Форма не отправилась',
    ];
    if (!isset($labels[$kind])) {
        return false;
    }

    $cfg = app_config();
    $siteUrl = rtrim((string) ($cfg['site_url'] ?? 'https://rmi.malik-khubiev.ru'), '/');
    $adminUrl = $siteUrl . '/traffic.php';

    [$dateStr, $timeStr] = notify_now_parts();
    $text = "Тип: {$kind}\n"
        . $labels[$kind] . "\n"
        . "Дата: {$dateStr}\n"
        . "Время: {$timeStr}";

    return notify_max_push($text, $adminUrl, 'Открыть трафик');
}

/**
 * Пуш в MAX: клик по телефону на сайте (звонок).
 *
 * @param array<string,mixed> $ctx
 */
function notify_phone_click(string $place = '', array $ctx = []): bool
{
    $cfg = app_config();
    $product = (string) (($cfg['product']['title'] ?? '') ?: 'Хубиев Мусса Магометович');
    $siteUrl = rtrim((string) ($cfg['site_url'] ?? 'https://rmi.malik-khubiev.ru'), '/');

    $placeLabels = [
        'top' => 'шапка',
        'hero' => 'первый экран',
        'bottom' => 'блок записи',
        'alert' => 'модалка',
        'whatsapp' => 'WhatsApp',
        'telegram' => 'Telegram',
    ];
    $placeKey = preg_replace('/[^a-z_]/', '', strtolower($place)) ?: '';
    $placeText = $placeLabels[$placeKey] ?? ($placeKey !== '' ? $placeKey : '');

    require_once __DIR__ . '/client_context.php';
    $ctxLine = client_context_label($ctx);

    [$dateStr, $timeStr] = notify_now_parts();
    $isMessenger = $placeKey === 'whatsapp' || $placeKey === 'telegram';
    $text = ($isMessenger ? "Написал в {$placeText}" : 'Кликнул по телефону') . " — {$product}\n"
        . (!$isMessenger && $placeText !== '' ? "Где: {$placeText}\n" : '')
        . ($ctxLine !== '' ? "Устройство: {$ctxLine}\n" : '')
        . "Дата: {$dateStr}\n"
        . "Время: {$timeStr}";

    return notify_max_push($text, $siteUrl . '/', 'Открыть сайт');
}

/**
 * @return array{0:string,1:string} [дата, время]
 */
function notify_now_parts(): array
{
    $cfg = app_config();
    $notify = $cfg['notify'] ?? [];
    $tzName = (string) ($notify['timezone'] ?? 'Europe/Moscow');
    try {
        $tz = new DateTimeZone($tzName);
    } catch (Throwable $e) {
        $tz = new DateTimeZone('Europe/Moscow');
    }
    $when = new DateTimeImmutable('now', $tz);
    return [$when->format('d.m.Y'), $when->format('H:i')];
}

/**
 * Общая отправка в MAX. Без токена / при ошибке — false.
 */
function notify_max_push(string $text, string $adminUrl = '', string $buttonText = 'Открыть'): bool
{
    $cfg = app_config();
    $notify = $cfg['notify'] ?? [];
    if (empty($notify['enabled'])) {
        return false;
    }

    $token = trim((string) ($notify['max']['token'] ?? ''));
    $userId = (int) ($notify['max']['user_id'] ?? 0);
    if ($token === '' || $userId <= 0) {
        return false;
    }

    try {
        return max_send_message($token, $userId, $text, $adminUrl, $buttonText);
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * POST /messages в MAX Bot API.
 * @see https://dev.max.ru/docs-api/methods/POST/messages/
 */
function max_send_message(
    string $token,
    int $userId,
    string $text,
    string $adminUrl = '',
    string $buttonText = 'Открыть'
): bool {
    $payload = [
        'text' => $text,
        'notify' => true,
    ];

    if ($adminUrl !== '') {
        $payload['attachments'] = [[
            'type' => 'inline_keyboard',
            'payload' => [
                'buttons' => [[
                    [
                        'type' => 'link',
                        'text' => $buttonText !== '' ? $buttonText : 'Открыть',
                        'url' => $adminUrl,
                    ],
                ]],
            ],
        ]];
    }

    $url = 'https://platform-api2.max.ru/messages?user_id=' . $userId;
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return false;
    }

    $ch = curl_init($url);
    if ($ch === false) {
        return false;
    }

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: ' . $token,
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => $json,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);

    $raw = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false || $http < 200 || $http >= 300) {
        return false;
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return false;
    }
    if (array_key_exists('success', $data) && $data['success'] === false) {
        return false;
    }

    return true;
}

<?php

declare(strict_types=1);

/**
 * Офлайн-конверсия в Яндекс.Метрику.
 * Предпочитаем yclid (клик Директа), иначе ClientID из cookie _ym_uid.
 *
 * @return array{ok:bool,message:string,via?:string}
 */
function metrika_send_offline_conversion(array $config, array $lead): array
{
    $token = trim((string) ($config['metrika_oauth_token'] ?? ''));
    $counterId = (int) ($config['metrika_counter_id'] ?? 0);
    $goal = trim((string) ($config['metrika_goal'] ?? 'payment'));

    if ($token === '') {
        return [
            'ok' => false,
            'message' => 'В config.php не указан metrika_oauth_token. Конверсия не отправлена.',
        ];
    }
    if ($counterId <= 0 || $goal === '') {
        return [
            'ok' => false,
            'message' => 'Некорректные настройки Метрики в config.php',
        ];
    }
    if (!function_exists('curl_init')) {
        return [
            'ok' => false,
            'message' => 'На хостинге нет cURL. Включите расширение php-curl на reg.ru.',
        ];
    }

    $yclid = trim((string) ($lead['yclid'] ?? ''));
    $clientId = trim((string) ($lead['ym_client_id'] ?? ''));
    $datetime = (int) ($lead['paid_at'] ?? time());

    if ($yclid !== '') {
        $clientIdType = 'YCLID';
        $idValue = $yclid;
        $via = 'yclid';
    } elseif ($clientId !== '') {
        $clientIdType = 'CLIENT_ID';
        $idValue = $clientId;
        $via = 'client_id';
    } else {
        return [
            'ok' => false,
            'message' => 'У заявки нет yclid и ClientID — привязать конверсию к клику нельзя.',
        ];
    }

    $csv = "ClientId,Target,DateTime\n" . $idValue . ',' . $goal . ',' . $datetime . "\n";
    $tmp = tempnam(sys_get_temp_dir(), 'rmi_metrika_');
    if ($tmp === false) {
        return ['ok' => false, 'message' => 'Не удалось создать временный файл для Метрики'];
    }

    $csvPath = $tmp . '.csv';
    rename($tmp, $csvPath);
    if (file_put_contents($csvPath, $csv) === false) {
        @unlink($csvPath);
        return ['ok' => false, 'message' => 'Не удалось записать CSV для Метрики'];
    }

    $url = sprintf(
        'https://api-metrika.yandex.net/management/v1/counter/%d/offline_conversions/upload?client_id_type=%s',
        $counterId,
        rawurlencode($clientIdType)
    );

    $ch = curl_init($url);
    if ($ch === false) {
        @unlink($csvPath);
        return ['ok' => false, 'message' => 'Не удалось инициализировать cURL'];
    }

    $cfile = new CURLFile($csvPath, 'text/csv', 'conversion.csv');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => ['file' => $cfile],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: OAuth ' . $token,
        ],
        CURLOPT_TIMEOUT => 20,
    ]);

    $response = curl_exec($ch);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    @unlink($csvPath);

    if ($errno !== 0) {
        return ['ok' => false, 'message' => 'Ошибка сети при отправке в Метрику: ' . $error];
    }

    $decoded = is_string($response) ? json_decode($response, true) : null;
    if ($status >= 200 && $status < 300) {
        return [
            'ok' => true,
            'message' => 'Конверсия отправлена в Метрику',
            'via' => $via,
        ];
    }

    $apiMessage = '';
    if (is_array($decoded)) {
        $apiMessage = (string) ($decoded['message'] ?? '');
        if ($apiMessage === '' && isset($decoded['errors'][0]['message'])) {
            $apiMessage = (string) $decoded['errors'][0]['message'];
        }
    }
    if ($apiMessage === '' && is_string($response)) {
        $apiMessage = mb_substr($response, 0, 300);
    }

    return [
        'ok' => false,
        'message' => 'Метрика ответила HTTP ' . $status . ($apiMessage !== '' ? ': ' . $apiMessage : ''),
    ];
}

<?php

declare(strict_types=1);

function lead_from_row(array $row): array
{
    return [
        'id' => (string) ($row['id'] ?? ''),
        'name' => (string) ($row['name'] ?? ''),
        'phone' => (string) ($row['phone'] ?? ''),
        'created_at' => (int) ($row['created_at'] ?? 0),
        'status' => (string) ($row['status'] ?? 'new'),
        'paid_at' => isset($row['paid_at']) && $row['paid_at'] !== null ? (int) $row['paid_at'] : null,
        'conversion_sent' => !empty($row['conversion_sent']),
        'conversion_error' => $row['conversion_error'] !== null ? (string) $row['conversion_error'] : null,
        'conversion_via' => $row['conversion_via'] !== null ? (string) $row['conversion_via'] : null,
        'ym_client_id' => (string) ($row['ym_client_id'] ?? ''),
        'yclid' => (string) ($row['yclid'] ?? ''),
        'utm' => [
            'utm_source' => (string) ($row['utm_source'] ?? ''),
            'utm_medium' => (string) ($row['utm_medium'] ?? ''),
            'utm_campaign' => (string) ($row['utm_campaign'] ?? ''),
            'utm_content' => (string) ($row['utm_content'] ?? ''),
            'utm_term' => (string) ($row['utm_term'] ?? ''),
        ],
        'ip' => (string) ($row['ip'] ?? ''),
        'user_agent' => (string) ($row['user_agent'] ?? ''),
        'consent_pd' => !empty($row['consent_pd']),
        'consent_pd_at' => (string) ($row['consent_pd_at'] ?? ''),
        'consent_version' => (string) ($row['consent_version'] ?? ''),
        'analytics_consent' => !empty($row['analytics_consent']),
        'consent_marketing' => !empty($row['consent_marketing']),
    ];
}

function list_leads(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT * FROM leads ORDER BY created_at DESC, id DESC');
    $rows = $stmt->fetchAll();
    return array_map('lead_from_row', $rows);
}

function get_lead(PDO $pdo, string $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM leads WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ? lead_from_row($row) : null;
}

function create_lead(PDO $pdo, array $lead): void
{
    $utm = is_array($lead['utm'] ?? null) ? $lead['utm'] : [];
    $stmt = $pdo->prepare(
        'INSERT INTO leads (
            id, name, phone, created_at, status, paid_at,
            conversion_sent, conversion_error, conversion_via,
            ym_client_id, yclid,
            utm_source, utm_medium, utm_campaign, utm_content, utm_term,
            ip, user_agent, visitor_key,
            device_type, os_name, browser_name, timezone, country,
            consent_pd, consent_pd_at, consent_version, analytics_consent, consent_marketing
        ) VALUES (
            :id, :name, :phone, :created_at, :status, :paid_at,
            :conversion_sent, :conversion_error, :conversion_via,
            :ym_client_id, :yclid,
            :utm_source, :utm_medium, :utm_campaign, :utm_content, :utm_term,
            :ip, :user_agent, :visitor_key,
            :device_type, :os_name, :browser_name, :timezone, :country,
            :consent_pd, :consent_pd_at, :consent_version, :analytics_consent, :consent_marketing
        )'
    );
    $visitorKey = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($lead['visitor_key'] ?? '')) ?: '';
    if (strlen($visitorKey) > 64) {
        $visitorKey = substr($visitorKey, 0, 64);
    }
    $stmt->execute([
        ':id' => $lead['id'],
        ':name' => $lead['name'],
        ':phone' => $lead['phone'],
        ':created_at' => (int) $lead['created_at'],
        ':status' => $lead['status'] ?? 'new',
        ':paid_at' => $lead['paid_at'] ?? null,
        ':conversion_sent' => !empty($lead['conversion_sent']) ? 1 : 0,
        ':conversion_error' => $lead['conversion_error'] ?? null,
        ':conversion_via' => $lead['conversion_via'] ?? null,
        ':ym_client_id' => $lead['ym_client_id'] ?? '',
        ':yclid' => $lead['yclid'] ?? '',
        ':utm_source' => (string) ($utm['utm_source'] ?? ''),
        ':utm_medium' => (string) ($utm['utm_medium'] ?? ''),
        ':utm_campaign' => (string) ($utm['utm_campaign'] ?? ''),
        ':utm_content' => (string) ($utm['utm_content'] ?? ''),
        ':utm_term' => (string) ($utm['utm_term'] ?? ''),
        ':ip' => $lead['ip'] ?? '',
        ':user_agent' => $lead['user_agent'] ?? '',
        ':visitor_key' => $visitorKey,
        ':device_type' => (string) ($lead['device_type'] ?? ''),
        ':os_name' => (string) ($lead['os_name'] ?? ''),
        ':browser_name' => (string) ($lead['browser_name'] ?? ''),
        ':timezone' => (string) ($lead['timezone'] ?? ''),
        ':country' => (string) ($lead['country'] ?? ''),
        ':consent_pd' => !empty($lead['consent_pd']) ? 1 : 0,
        ':consent_pd_at' => $lead['consent_pd_at'] ?? null,
        ':consent_version' => $lead['consent_version'] ?? null,
        ':analytics_consent' => !empty($lead['analytics_consent']) ? 1 : 0,
        ':consent_marketing' => !empty($lead['consent_marketing']) ? 1 : 0,
    ]);
}

function update_lead(PDO $pdo, string $id, array $fields): void
{
    $map = [
        'status' => 'status',
        'paid_at' => 'paid_at',
        'conversion_sent' => 'conversion_sent',
        'conversion_error' => 'conversion_error',
        'conversion_via' => 'conversion_via',
    ];

    $sets = [];
    $params = [':id' => $id];
    foreach ($map as $key => $column) {
        if (!array_key_exists($key, $fields)) {
            continue;
        }
        $sets[] = $column . ' = :' . $key;
        $value = $fields[$key];
        if ($key === 'conversion_sent') {
            $value = $value ? 1 : 0;
        }
        $params[':' . $key] = $value;
    }

    if ($sets === []) {
        return;
    }

    $sql = 'UPDATE leads SET ' . implode(', ', $sets) . ' WHERE id = :id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
}

function delete_lead(PDO $pdo, string $id): void
{
    $stmt = $pdo->prepare('DELETE FROM leads WHERE id = ?');
    $stmt->execute([$id]);
}

function has_recent_lead_from_ip(PDO $pdo, string $ip, int $withinSeconds): bool
{
    if ($ip === '') {
        return false;
    }
    $stmt = $pdo->prepare(
        'SELECT 1 FROM leads WHERE ip = ? AND created_at >= ? LIMIT 1'
    );
    $stmt->execute([$ip, time() - $withinSeconds]);
    return (bool) $stmt->fetchColumn();
}

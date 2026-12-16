<?php

declare(strict_types=1);

/**
 * Upsert визитора и флаги поведения.
 *
 * @param array{
 *   visitor_key:string,
 *   dwell_sec?:int,
 *   touched_form?:bool,
 *   landing?:string,
 *   sections?:string|string[]
 * } $data
 * @return array{id:int,dwell:int}|null
 */
function visitors_track(array $data): ?array
{
    $key = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($data['visitor_key'] ?? '')) ?: '';
    if ($key === '' || strlen($key) > 64) {
        return null;
    }

    $dwell = max(0, (int) ($data['dwell_sec'] ?? 0));
    $touchedForm = !empty($data['touched_form']) ? 1 : 0;
    $landing = mb_substr(trim((string) ($data['landing'] ?? '')), 0, 64);

    $pageHits = visitor_page_hit_map();
    $hits = [];
    foreach ($pageHits as $page => $col) {
        $hits[$col] = !empty($data[$col]) && $data[$col] !== '0' ? 1 : 0;
    }
    if ($landing !== '' && isset($pageHits[$landing])) {
        $hits[$pageHits[$landing]] = 1;
    }

    $scrollMap = visitor_scroll_key_map();
    $reached = [];
    $rawSections = $data['sections'] ?? [];
    if (is_string($rawSections)) {
        $rawSections = preg_split('/[\s,]+/', $rawSections) ?: [];
    }
    if (is_array($rawSections)) {
        foreach ($rawSections as $sec) {
            $sec = preg_replace('/[^a-z_]/', '', strtolower((string) $sec)) ?: '';
            if ($sec !== '' && isset($scrollMap[$sec])) {
                $reached[$scrollMap[$sec]] = true;
            }
        }
    }

    $hitCols = array_values($pageHits);
    $selectCols = array_merge(
        ['id', 'max_dwell_sec', 'touched_form', 'first_landing', 'last_landing'],
        $hitCols,
        visitor_scroll_columns()
    );

    $pdo = app_db();
    $sel = $pdo->prepare(
        'SELECT ' . implode(', ', $selectCols) . ' FROM visitors WHERE visitor_key = :k LIMIT 1'
    );
    $sel->execute([':k' => $key]);
    $row = $sel->fetch();

    if (!$row) {
        $cols = [
            'visitor_key', 'first_seen', 'last_seen', 'max_dwell_sec',
            'touched_form', 'first_landing', 'last_landing',
        ];
        $vals = [
            ':k', 'NOW()', 'NOW()', ':dwell',
            ':form', ':first_landing', ':last_landing',
        ];
        $params = [
            ':k' => $key,
            ':dwell' => $dwell,
            ':form' => $touchedForm,
            ':first_landing' => $landing,
            ':last_landing' => $landing,
        ];
        foreach ($hitCols as $col) {
            $cols[] = $col;
            $param = ':' . $col;
            $vals[] = $param;
            $params[$param] = (int) ($hits[$col] ?? 0);
        }
        foreach (array_keys($reached) as $col) {
            $cols[] = $col;
            $vals[] = 'NOW()';
        }
        $sql = 'INSERT INTO visitors (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ')';
        $ins = $pdo->prepare($sql);
        $ins->execute($params);
        $id = (int) $pdo->lastInsertId();
        visitors_notify_first_signals([
            'prev_dwell' => 0,
            'new_dwell' => $dwell,
            'prev_form' => 0,
            'new_form' => $touchedForm,
        ]);
        return ['id' => $id, 'dwell' => $dwell];
    }

    $prevDwell = (int) $row['max_dwell_sec'];
    $prevForm = (int) $row['touched_form'];
    $newDwell = max($prevDwell, $dwell);
    $newForm = max($prevForm, $touchedForm);

    $set = [
        'last_seen = NOW()',
        'max_dwell_sec = :dwell',
        'touched_form = :form',
        'last_landing = :last_landing',
        'first_landing = :first_landing',
    ];
    $params = [
        ':dwell' => $newDwell,
        ':form' => $newForm,
        ':last_landing' => $landing !== '' ? $landing : (string) $row['last_landing'],
        ':first_landing' => ((string) $row['first_landing'] === '' && $landing !== '')
            ? $landing
            : (string) $row['first_landing'],
        ':id' => (int) $row['id'],
    ];
    foreach ($hitCols as $col) {
        $param = ':' . $col;
        $set[] = "{$col} = {$param}";
        $params[$param] = max((int) ($row[$col] ?? 0), (int) ($hits[$col] ?? 0));
    }
    foreach (array_keys($reached) as $col) {
        if (empty($row[$col])) {
            $set[] = "{$col} = COALESCE({$col}, NOW())";
        }
    }
    $upd = $pdo->prepare(
        'UPDATE visitors SET ' . implode(",\n            ", $set) . ' WHERE id = :id'
    );
    $upd->execute($params);

    visitors_notify_first_signals([
        'prev_dwell' => $prevDwell,
        'new_dwell' => $newDwell,
        'prev_form' => $prevForm,
        'new_form' => $newForm,
    ]);

    return ['id' => (int) $row['id'], 'dwell' => $newDwell];
}

/**
 * Один раз на визитора: пуш в MAX при первом пересечении метрики.
 *
 * @param array{prev_dwell:int,new_dwell:int,prev_form:int,new_form:int} $s
 */
function visitors_notify_first_signals(array $s): void
{
    try {
        require_once __DIR__ . '/notify.php';
        if ((int) $s['prev_dwell'] < 60 && (int) $s['new_dwell'] >= 60) {
            notify_traffic_signal('dwell_60');
        }
        if ((int) $s['prev_form'] < 1 && (int) $s['new_form'] >= 1) {
            notify_traffic_signal('form');
        }
    } catch (Throwable $e) {
        // трекинг не должен падать из‑за пуша
    }
}

function traffic_stats(): array
{
    $pdo = app_db();
    $unique = (int) $pdo->query('SELECT COUNT(*) FROM visitors')->fetchColumn();
    $d10 = (int) $pdo->query('SELECT COUNT(*) FROM visitors WHERE max_dwell_sec >= 10')->fetchColumn();
    $d60 = (int) $pdo->query('SELECT COUNT(*) FROM visitors WHERE max_dwell_sec >= 60')->fetchColumn();
    $form = (int) $pdo->query('SELECT COUNT(*) FROM visitors WHERE touched_form = 1')->fetchColumn();
    $leads = 0;
    try {
        $leads = (int) $pdo->query('SELECT COUNT(*) FROM leads')->fetchColumn();
    } catch (Throwable $e) {
        $leads = 0;
    }

    $pct = static function (int $part, int $whole): float {
        if ($whole <= 0) {
            return 0.0;
        }
        return round($part * 1000 / $whole) / 10;
    };

    $out = [
        'unique' => $unique,
        'dwell_10' => $d10,
        'dwell_60' => $d60,
        'form' => $form,
        'form_pct' => $pct($form, $unique),
        'leads' => $leads,
        'leads_pct' => $pct($leads, $unique),
        'dwell_10_pct' => $pct($d10, $unique),
        'dwell_60_pct' => $pct($d60, $unique),
    ];

    foreach (visitor_page_hit_map() as $page => $col) {
        try {
            $n = (int) $pdo->query("SELECT COUNT(*) FROM visitors WHERE {$col} = 1")->fetchColumn();
        } catch (Throwable $e) {
            $n = 0;
        }
        $out[$page] = $n;
        $out[$page . '_pct'] = $pct($n, $unique);
    }

    foreach (visitor_scroll_columns() as $col) {
        $short = preg_replace('/^scroll_/', '', preg_replace('/_at$/', '', $col)) ?: $col;
        try {
            $n = (int) $pdo->query("SELECT COUNT(*) FROM visitors WHERE {$col} IS NOT NULL")->fetchColumn();
        } catch (Throwable $e) {
            $n = 0;
        }
        $out['scroll_' . $short] = $n;
        $out['scroll_' . $short . '_pct'] = $pct($n, $unique);
    }

    return $out;
}

<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/bootstrap.php';
require_once __DIR__ . '/lib/admin.php';

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'use_strict_mode' => true,
]);

function admin_logged_in(): bool
{
    return !empty($_SESSION['rmi_admin']);
}

function days_word(int $n): string
{
    $n = abs($n) % 100;
    $n1 = $n % 10;
    if ($n > 10 && $n < 20) {
        return 'дней';
    }
    if ($n1 > 1 && $n1 < 5) {
        return 'дня';
    }
    if ($n1 === 1) {
        return 'день';
    }
    return 'дней';
}

function require_csrf(): void
{
    $token = (string) ($_POST['csrf'] ?? '');
    if ($token === '' || empty($_SESSION['csrf']) || !hash_equals((string) $_SESSION['csrf'], $token)) {
        http_response_code(403);
        echo 'Неверный CSRF-токен';
        exit;
    }
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
$csrf = (string) $_SESSION['csrf'];

$flash = '';
$flashError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'login') {
        $password = (string) ($_POST['password'] ?? '');
        if (hash_equals((string) $config['admin_password'], $password)) {
            $_SESSION['rmi_admin'] = true;
            session_regenerate_id(true);
            header('Location: leads.php');
            exit;
        }
        $flashError = 'Неверный пароль';
    } elseif ($action === 'logout') {
        require_csrf();
        $_SESSION = [];
        session_destroy();
        header('Location: leads.php');
        exit;
    } elseif (admin_logged_in()) {
        if ($action === 'wipe_db') {
            $wipeErr = admin_handle_wipe('leads.php');
            if ($wipeErr !== null) {
                $flashError = $wipeErr;
            }
        } else {
            require_csrf();
            $id = (string) ($_POST['id'] ?? '');

            try {
                $pdo = app_db();

                if ($action === 'paid') {
                    $lead = get_lead($pdo, $id);
                    if ($lead === null) {
                        $flashError = 'Заявка не найдена';
                    } elseif (($lead['status'] ?? '') === 'paid' && !empty($lead['conversion_sent'])) {
                        $flash = 'Уже отмечено как оплачено';
                    } else {
                        $lead['status'] = 'paid';
                        $lead['paid_at'] = time();
                        $send = metrika_send_offline_conversion($config, $lead);
                        update_lead($pdo, $id, [
                            'status' => 'paid',
                            'paid_at' => $lead['paid_at'],
                            'conversion_sent' => $send['ok'],
                            'conversion_error' => $send['ok'] ? null : $send['message'],
                            'conversion_via' => $send['via'] ?? null,
                        ]);
                        if ($send['ok']) {
                            $flash = 'Оплачено. Цель отправлена в Метрику.';
                        } else {
                            $flashError = 'Оплачено, но Метрика: ' . $send['message'];
                        }
                    }
                } elseif ($action === 'delete') {
                    delete_lead($pdo, $id);
                    $flash = 'Заявка удалена';
                } elseif ($action === 'retry_conversion') {
                    $lead = get_lead($pdo, $id);
                    if ($lead === null) {
                        $flashError = 'Заявка не найдена';
                    } elseif (($lead['status'] ?? '') !== 'paid') {
                        $flashError = 'Сначала отметьте оплату';
                    } else {
                        if (empty($lead['paid_at'])) {
                            $lead['paid_at'] = time();
                        }
                        $send = metrika_send_offline_conversion($config, $lead);
                        update_lead($pdo, $id, [
                            'paid_at' => $lead['paid_at'],
                            'conversion_sent' => $send['ok'],
                            'conversion_error' => $send['ok'] ? null : $send['message'],
                            'conversion_via' => $send['via'] ?? null,
                        ]);
                        if ($send['ok']) {
                            $flash = 'Конверсия повторно отправлена';
                        } else {
                            $flashError = $send['message'];
                        }
                    }
                }
            } catch (Throwable $e) {
                $flashError = 'Ошибка сохранения';
            }
        }
    }
}

$flashFromSession = admin_take_flash();
if ($flashFromSession !== '') {
    $flash = $flashFromSession;
}

$leads = [];
if (admin_logged_in()) {
    try {
        $leads = list_leads(app_db());
    } catch (Throwable $e) {
        $flashError = 'Не удалось подключиться к MySQL: ' . $e->getMessage();
    }
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

?><!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>Заявки — RMI Motors</title>
    <style>
        :root {
            --bg: #f3f1ec;
            --ink: #111;
            --muted: #666;
            --line: #d9d4cb;
            --ok: #1f6b3a;
            --bad: #8b1e1e;
            --card: #fff;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: "Segoe UI", Tahoma, sans-serif;
            background:
                radial-gradient(ellipse at top, #fff 0%, var(--bg) 55%),
                var(--bg);
            color: var(--ink);
            min-height: 100vh;
            padding: 16px;
        }
        .wrap { width: 100%; max-width: 640px; margin: 0 auto; }
        header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 18px;
        }
        h1 {
            font-size: 1.35rem;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }
        .meta { color: var(--muted); font-size: 0.9rem; margin-bottom: 14px; }
        .flash {
            padding: 12px 14px;
            margin-bottom: 14px;
            border: 1px solid var(--line);
            background: #fff;
            font-size: 0.95rem;
        }
        .flash.error { border-color: #e2b4b4; background: #fff5f5; color: var(--bad); }
        .flash.ok { border-color: #b9d8c3; background: #f3faf5; color: var(--ok); }
        .login {
            background: var(--card);
            border: 1px solid var(--line);
            padding: 28px 20px;
            margin-top: 40px;
        }
        .login h1 { margin-bottom: 8px; }
        .login p { color: var(--muted); margin-bottom: 18px; }
        label { display: block; font-size: 0.85rem; margin-bottom: 6px; }
        input[type="password"], input[type="text"] {
            width: 100%;
            padding: 14px 12px;
            border: 1px solid #111;
            background: #fff;
            font-size: 1.05rem;
            margin-bottom: 14px;
        }
        .btn {
            appearance: none;
            border: 1px solid #111;
            background: #111;
            color: #fff;
            padding: 12px 16px;
            font-size: 1rem;
            cursor: pointer;
        }
        .btn.ghost {
            background: transparent;
            color: #111;
        }
        .list { display: flex; flex-direction: column; gap: 12px; }
        .card {
            background: var(--card);
            border: 1px solid var(--line);
            padding: 0;
            overflow: hidden;
        }
        .card.paid { opacity: 0.72; }
        .card-main {
            display: block;
            padding: 16px 16px 12px;
            text-decoration: none;
            color: inherit;
        }
        .card-name {
            font-size: 1.2rem;
            font-weight: 700;
            margin-bottom: 4px;
        }
        .card-phone {
            font-size: 1.35rem;
            letter-spacing: 0.02em;
            font-weight: 600;
        }
        .card-date {
            margin-top: 8px;
            color: var(--muted);
            font-size: 0.85rem;
        }
        .card-deadline {
            margin-top: 6px;
            font-size: 0.85rem;
            font-weight: 600;
        }
        .card-deadline.ok { color: var(--ok); }
        .card-deadline.warn { color: #a35b00; }
        .card-deadline.bad { color: var(--bad); }
        .card-deadline.muted { color: var(--muted); font-weight: 500; }
        .card-status {
            display: inline-block;
            margin-top: 8px;
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            border: 1px solid currentColor;
            padding: 3px 8px;
        }
        .card-status.new { color: #111; }
        .card-status.paid { color: var(--ok); }
        .card-actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            border-top: 1px solid var(--line);
        }
        .card-actions form { display: contents; }
        .action {
            appearance: none;
            border: 0;
            background: #fff;
            min-height: 64px;
            font-size: 1.6rem;
            cursor: pointer;
            border-right: 1px solid var(--line);
        }
        .action:last-child { border-right: 0; }
        .action.ok { color: var(--ok); }
        .action.bad { color: var(--bad); }
        .action:active { background: #f0eee8; }
        .hint {
            margin-top: 10px;
            padding: 0 16px 14px;
            color: var(--muted);
            font-size: 0.82rem;
            line-height: 1.4;
        }
        .empty {
            padding: 40px 16px;
            text-align: center;
            color: var(--muted);
            border: 1px dashed var(--line);
            background: #fff;
        }
        .retry {
            margin: 0 16px 14px;
        }
        .retry button {
            width: 100%;
            appearance: none;
            border: 1px solid var(--bad);
            background: #fff;
            color: var(--bad);
            padding: 10px;
            font-size: 0.9rem;
            cursor: pointer;
        }
        .header-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
        }
        .nav {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin: 8px 0 0;
        }
        .nav a {
            display: inline-block;
            padding: 8px 12px;
            border: 1px solid var(--line);
            background: #fff;
            color: var(--ink);
            text-decoration: none;
            font-size: 0.9rem;
        }
        .nav a.is-active {
            background: #111;
            color: #fff;
            border-color: #111;
        }
        .btn.wipe {
            background: transparent;
            color: var(--bad);
            border-color: #e0b4ae;
        }
        .modal-backdrop {
            position: fixed; inset: 0; background: rgba(17,17,17,.45);
            display: none; align-items: center; justify-content: center; padding: 20px; z-index: 50;
        }
        .modal-backdrop.is-open { display: flex; }
        .modal {
            width: 100%; max-width: 420px; background: #fff; border: 1px solid var(--line); padding: 22px;
        }
        .modal h3 { margin: 0 0 10px; font-size: 1.25rem; }
        .modal p { color: var(--muted); font-size: 14px; line-height: 1.55; margin: 0 0 14px; }
        .modal-actions { display: flex; gap: 10px; justify-content: flex-end; flex-wrap: wrap; }
        .modal-actions .cancel { background: #efe9e0; color: #111; border: 0; padding: 10px 16px; font: inherit; cursor: pointer; }
        .modal-actions .danger { background: #8a2f2f; color: #fff; border: 0; padding: 10px 16px; font: inherit; cursor: pointer; }
        .modal-actions .danger:disabled { opacity: .4; cursor: default; }
    </style>
</head>
<body>
<div class="wrap">
<?php if (!admin_logged_in()): ?>
    <div class="login">
        <h1>RMI · Заявки</h1>
        <p>Вход по паролю</p>
        <?php if ($flashError !== ''): ?>
            <div class="flash error"><?= h($flashError) ?></div>
        <?php endif; ?>
        <form method="post">
            <input type="hidden" name="action" value="login">
            <label for="password">Пароль</label>
            <input id="password" type="password" name="password" autocomplete="current-password" required autofocus>
            <button class="btn" type="submit">Войти</button>
        </form>
    </div>
<?php else: ?>
    <header>
        <div>
            <h1>Заявки</h1>
            <nav class="nav" aria-label="Разделы">
                <?php foreach (admin_nav_items() as $href => $label): ?>
                    <a href="<?= h($href) ?>" class="<?= $href === 'leads.php' ? 'is-active' : '' ?>"><?= h($label) ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
        <div class="header-actions">
            <button type="button" class="btn wipe" id="wipe-open">Очистить БД</button>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="logout">
                <button class="btn ghost" type="submit">Выйти</button>
            </form>
        </div>
    </header>
    <div class="meta"><?= count($leads) ?> шт. · новые сверху · нажмите карточку, чтобы позвонить</div>

    <?php if ($flash !== ''): ?>
        <div class="flash ok"><?= h($flash) ?></div>
    <?php endif; ?>
    <?php if ($flashError !== ''): ?>
        <div class="flash error"><?= h($flashError) ?></div>
    <?php endif; ?>

    <?php if ($leads === []): ?>
        <div class="empty">Заявок пока нет</div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($leads as $lead): ?>
                <?php
                    $status = (string) ($lead['status'] ?? 'new');
                    $phone = (string) ($lead['phone'] ?? '');
                    $name = (string) ($lead['name'] ?? '');
                    $created = (int) ($lead['created_at'] ?? 0);
                    $paidAt = (int) ($lead['paid_at'] ?? 0);
                    $sent = !empty($lead['conversion_sent']);
                    $convError = (string) ($lead['conversion_error'] ?? '');
                    $hasTrackId = trim((string) ($lead['yclid'] ?? '')) !== ''
                        || trim((string) ($lead['ym_client_id'] ?? '')) !== '';
                    $windowDays = 21;
                    $elapsedDays = $created > 0 ? (int) floor((time() - $created) / 86400) : $windowDays;
                    $daysLeft = $windowDays - $elapsedDays;
                    if ($sent) {
                        $deadlineClass = 'muted';
                        $deadlineText = 'конверсия отправлена';
                    } elseif (!$hasTrackId) {
                        $deadlineClass = 'muted';
                        $deadlineText = 'нет yclid / ClientID — в Директ не привяжется';
                    } elseif ($daysLeft > 3) {
                        $deadlineClass = 'ok';
                        $deadlineText = 'на конверсию осталось ' . $daysLeft . ' ' . days_word($daysLeft);
                    } elseif ($daysLeft > 0) {
                        $deadlineClass = 'warn';
                        $deadlineText = 'на конверсию осталось ' . $daysLeft . ' ' . days_word($daysLeft);
                    } elseif ($daysLeft === 0) {
                        $deadlineClass = 'warn';
                        $deadlineText = 'последний день на конверсию';
                    } else {
                        $deadlineClass = 'bad';
                        $deadlineText = 'срок конверсии истёк (' . $windowDays . ' дн.)';
                    }
                ?>
                <article class="card <?= $status === 'paid' ? 'paid' : '' ?>">
                    <a class="card-main" href="<?= h(tel_href($phone)) ?>">
                        <div class="card-name"><?= h($name) ?></div>
                        <div class="card-phone"><?= h(format_phone_display($phone)) ?></div>
                        <div class="card-date">
                            заявка <?= h(date('d.m.Y H:i', $created)) ?>
                            <?php if ($paidAt): ?>
                                · оплата <?= h(date('d.m.Y H:i', $paidAt)) ?>
                            <?php endif; ?>
                        </div>
                        <div class="card-deadline <?= h($deadlineClass) ?>"><?= h($deadlineText) ?></div>
                        <span class="card-status <?= h($status) ?>">
                            <?= $status === 'paid' ? ($sent ? 'оплачено · цель ушла' : 'оплачено · цель не ушла') : 'новая' ?>
                        </span>
                    </a>

                    <?php if ($status === 'paid' && !$sent): ?>
                        <div class="hint"><?= h($convError !== '' ? $convError : 'Конверсия не отправлена') ?></div>
                        <form class="retry" method="post">
                            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="retry_conversion">
                            <input type="hidden" name="id" value="<?= h((string) $lead['id']) ?>">
                            <button type="submit">Повторить отправку в Метрику</button>
                        </form>
                    <?php endif; ?>

                    <div class="card-actions">
                        <form method="post" onsubmit="return confirm('Отметить оплату и отправить цель в Метрику?');">
                            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="paid">
                            <input type="hidden" name="id" value="<?= h((string) $lead['id']) ?>">
                            <button class="action ok" type="submit" title="Оплачено" <?= $status === 'paid' && $sent ? 'disabled' : '' ?>>✓</button>
                        </form>
                        <form method="post" onsubmit="return confirm('Удалить заявку из базы?');">
                            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= h((string) $lead['id']) ?>">
                            <button class="action bad" type="submit" title="Удалить">✗</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php admin_render_wipe_modal($csrf); ?>
    <?php admin_render_wipe_script(); ?>
<?php endif; ?>
</div>
</body>
</html>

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

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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
            header('Location: traffic.php');
            exit;
        }
        $flashError = 'Неверный пароль';
    } elseif ($action === 'logout') {
        $token = (string) ($_POST['csrf'] ?? '');
        if ($token !== '' && !empty($_SESSION['csrf']) && hash_equals((string) $_SESSION['csrf'], $token)) {
            $_SESSION = [];
            session_destroy();
            header('Location: traffic.php');
            exit;
        }
        $flashError = 'Сессия устарела';
    } elseif (admin_logged_in()) {
        $wipeErr = admin_handle_wipe('traffic.php');
        if ($wipeErr !== null) {
            $flashError = $wipeErr;
        }
    }
}

$flashFromSession = admin_take_flash();
if ($flashFromSession !== '') {
    $flash = $flashFromSession;
}

$traffic = [
    'unique' => 0,
    'dwell_10' => 0,
    'dwell_60' => 0,
    'form' => 0,
    'form_pct' => 0,
    'leads' => 0,
    'leads_pct' => 0,
    'dwell_10_pct' => 0,
    'dwell_60_pct' => 0,
    'scroll_uslugi' => 0,
    'scroll_uslugi_pct' => 0,
    'scroll_preimushestva' => 0,
    'scroll_preimushestva_pct' => 0,
    'scroll_zapisatsya' => 0,
    'scroll_zapisatsya_pct' => 0,
    'offer' => 0,
    'offer_pct' => 0,
    'privacy' => 0,
    'privacy_pct' => 0,
    'consent' => 0,
    'consent_pct' => 0,
];

if (admin_logged_in()) {
    try {
        $traffic = array_merge($traffic, traffic_stats());
    } catch (Throwable $e) {
        $flashError = trim($flashError . ' Ошибка статистики трафика.');
    }
}

?><!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>Трафик — RMI Motors</title>
    <style>
        :root {
            --bg: #f3f1ec;
            --ink: #111;
            --muted: #666;
            --line: #d9d4cb;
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
        .wrap { width: 100%; max-width: 960px; margin: 0 auto; }
        header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 18px;
            flex-wrap: wrap;
        }
        h1 {
            font-size: 1.35rem;
            letter-spacing: 0.04em;
            text-transform: uppercase;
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
        .header-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
        }
        .meta { color: var(--muted); font-size: 0.9rem; margin-bottom: 14px; }
        .flash {
            padding: 12px 14px;
            margin-bottom: 14px;
            border: 1px solid var(--line);
            background: #fff;
            font-size: 0.95rem;
        }
        .flash.error { border-color: #e2b4b4; background: #fff5f5; color: #8b1e1e; }
        .flash.ok { border-color: #b9d8c3; background: #f3faf5; color: #1f6b3a; }
        .login {
            background: var(--card);
            border: 1px solid var(--line);
            padding: 28px 20px;
            margin-top: 40px;
            max-width: 400px;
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
            text-decoration: none;
            display: inline-block;
        }
        .btn.ghost {
            background: transparent;
            color: #111;
        }
        .btn.wipe {
            background: transparent;
            color: #8b1e1e;
            border-color: #e0b4ae;
        }
        .funnel-row-title {
            font-size: 12px;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: .06em;
            margin: 0 0 8px;
        }
        .funnel {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
            gap: 10px;
            margin-bottom: 18px;
        }
        .funnel .card {
            background: var(--card);
            border: 1px solid var(--line);
            padding: 14px 16px;
        }
        .funnel .n { font-size: 28px; font-weight: 600; line-height: 1.1; }
        .funnel .l {
            font-size: 12px;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: .06em;
            margin-top: 6px;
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
        <h1>RMI · Трафик</h1>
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
            <h1>Трафик</h1>
            <nav class="nav" aria-label="Разделы">
                <?php foreach (admin_nav_items() as $href => $label): ?>
                    <a href="<?= h($href) ?>" class="<?= $href === 'traffic.php' ? 'is-active' : '' ?>"><?= h($label) ?></a>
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

    <div class="meta">Уникальные визиты и воронка · после согласия на аналитику</div>

    <?php if ($flash !== ''): ?>
        <div class="flash ok"><?= h($flash) ?></div>
    <?php endif; ?>
    <?php if ($flashError !== ''): ?>
        <div class="flash error"><?= h($flashError) ?></div>
    <?php endif; ?>

    <p class="funnel-row-title">Внимание</p>
    <div class="funnel">
        <div class="card"><div class="n"><?= (int) $traffic['unique'] ?></div><div class="l">Зашли на сайт</div></div>
        <div class="card">
            <div class="n"><?= (int) $traffic['dwell_10'] ?></div>
            <div class="l">&gt; 10 сек · <?= h((string) $traffic['dwell_10_pct']) ?>%</div>
        </div>
        <div class="card">
            <div class="n"><?= (int) $traffic['dwell_60'] ?></div>
            <div class="l">&gt; 60 сек · <?= h((string) $traffic['dwell_60_pct']) ?>%</div>
        </div>
    </div>

    <p class="funnel-row-title">Скроллы и воронка</p>
    <div class="funnel">
        <div class="card">
            <div class="n"><?= (int) $traffic['scroll_uslugi'] ?></div>
            <div class="l">Услуги · <?= h((string) $traffic['scroll_uslugi_pct']) ?>%</div>
        </div>
        <div class="card">
            <div class="n"><?= (int) $traffic['scroll_preimushestva'] ?></div>
            <div class="l">Преимущества · <?= h((string) $traffic['scroll_preimushestva_pct']) ?>%</div>
        </div>
        <div class="card">
            <div class="n"><?= (int) $traffic['scroll_zapisatsya'] ?></div>
            <div class="l">Записаться · <?= h((string) $traffic['scroll_zapisatsya_pct']) ?>%</div>
        </div>
        <div class="card">
            <div class="n"><?= (int) $traffic['form'] ?></div>
            <div class="l">Кликнули форму · <?= h((string) $traffic['form_pct']) ?>%</div>
        </div>
        <div class="card">
            <div class="n"><?= (int) $traffic['leads'] ?></div>
            <div class="l">Заявки · <?= h((string) $traffic['leads_pct']) ?>%</div>
        </div>
    </div>

    <p class="funnel-row-title">Доп. страницы</p>
    <div class="funnel">
        <div class="card">
            <div class="n"><?= (int) $traffic['offer'] ?></div>
            <div class="l">Оферта · <?= h((string) $traffic['offer_pct']) ?>%</div>
        </div>
        <div class="card">
            <div class="n"><?= (int) $traffic['privacy'] ?></div>
            <div class="l">Политика · <?= h((string) $traffic['privacy_pct']) ?>%</div>
        </div>
        <div class="card">
            <div class="n"><?= (int) $traffic['consent'] ?></div>
            <div class="l">Согласие · <?= h((string) $traffic['consent_pct']) ?>%</div>
        </div>
    </div>

    <?php admin_render_wipe_modal($csrf); ?>
    <?php admin_render_wipe_script(); ?>
<?php endif; ?>
</div>
</body>
</html>

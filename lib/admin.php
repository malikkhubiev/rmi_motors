<?php

declare(strict_types=1);

require_once __DIR__ . '/visitors.php';

function admin_nav_items(): array
{
    return [
        'leads.php' => 'Заявки',
        'traffic.php' => 'Трафик',
    ];
}

/** Общие стили шапки админки (как у Верни: бренд | меню | действия). */
function admin_shell_styles(): string
{
    return <<<'CSS'
.top {
  display: grid;
  grid-template-columns: 1fr auto 1fr;
  align-items: center;
  gap: 16px;
  margin-bottom: 20px;
}
.top-brand { justify-self: start; min-width: 0; }
.top-brand h1 {
  font-size: 1.5rem;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  margin: 0 0 4px;
}
.top-brand .muted { color: #666; font-size: 0.9rem; margin: 0; }
.top-actions {
  justify-self: end;
  display: flex;
  gap: 10px;
  align-items: center;
  flex-wrap: wrap;
}
.nav {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
  justify-content: center;
}
.nav a {
  text-decoration: none;
  color: #111;
  padding: 10px 16px;
  border: 1px solid #d9d4cb;
  background: #fff;
  font-size: 0.95rem;
}
.nav a.is-active {
  background: #111;
  color: #fff;
  border-color: #111;
}
.btn-shell {
  appearance: none;
  border: 1px solid #111;
  background: transparent;
  color: #111;
  padding: 10px 14px;
  font-size: 0.95rem;
  cursor: pointer;
  text-decoration: none;
  display: inline-block;
  line-height: 1.2;
}
.btn-shell.wipe {
  color: #8b1e1e;
  border-color: #e0b4ae;
}
.btn-shell form { display: inline; margin: 0; }
.modal-backdrop {
  position: fixed; inset: 0; background: rgba(17,17,17,.45);
  display: none; align-items: center; justify-content: center; padding: 20px; z-index: 50;
}
.modal-backdrop.is-open { display: flex; }
.modal {
  width: 100%; max-width: 420px; background: #fff; border: 1px solid #d9d4cb; padding: 22px;
}
.modal h3 { margin: 0 0 10px; font-size: 1.25rem; }
.modal p { color: #666; font-size: 14px; line-height: 1.55; margin: 0 0 14px; }
.modal input[type="text"] {
  width: 100%; padding: 12px 14px; border: 1px solid #111; font: inherit; margin-bottom: 14px;
}
.modal-actions { display: flex; gap: 10px; justify-content: flex-end; flex-wrap: wrap; }
.modal-actions .cancel { background: #efe9e0; color: #111; border: 0; padding: 10px 16px; font: inherit; cursor: pointer; }
.modal-actions .act { background: #111; color: #fff; border: 0; padding: 10px 16px; font: inherit; cursor: pointer; }
.modal-actions .danger { background: #8a2f2f; color: #fff; border: 0; padding: 10px 16px; font: inherit; cursor: pointer; }
.modal-actions .danger:disabled { opacity: .4; cursor: default; }
.export-fields { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 14px; }
.export-fields label {
  display: flex; flex-direction: column; gap: 6px; flex: 1; min-width: 140px;
  font-size: 13px; color: #666;
}
.export-fields input[type=date] {
  padding: 10px 12px; border: 1px solid #111; font: inherit; color: #111;
}
@media (max-width: 900px) {
  .top { grid-template-columns: 1fr; }
  .top-brand, .top-actions, .nav { justify-self: stretch; }
  .top-actions { justify-content: flex-start; }
  .nav { justify-content: flex-start; }
}
CSS;
}

function admin_export_bounds(): array
{
    try {
        return visitors_export_date_bounds();
    } catch (Throwable $e) {
        $today = date('Y-m-d');
        return ['min' => $today, 'max' => $today];
    }
}

/** Если в query export=csv — отдаёт файл и завершает запрос. */
function admin_maybe_export(): void
{
    if (!isset($_GET['export']) || (string) $_GET['export'] !== 'csv') {
        return;
    }
    admin_export_csv();
}

function admin_export_csv(): void
{
    $bounds = admin_export_bounds();
    $from = (string) ($_GET['from'] ?? $bounds['min']);
    $to = (string) ($_GET['to'] ?? $bounds['max']);
    if ($from < $bounds['min']) {
        $from = $bounds['min'];
    }
    if ($to > $bounds['max']) {
        $to = $bounds['max'];
    }
    if ($from > $to) {
        $tmp = $from;
        $from = $to;
        $to = $tmp;
    }

    $rows = visitors_export_rows($from, $to);
    $filename = 'rmi_funnel_' . $from . '_' . $to . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [
        'visitor_key',
        'first_seen',
        'last_seen',
        'dwell_sec',
        'first_landing',
        'last_landing',
        'hit_offer',
        'hit_privacy',
        'hit_consent',
        'scroll_uslugi_at',
        'scroll_preimushestva_at',
        'scroll_zapisatsya_at',
        'touched_form',
        'form_view_at',
        'form_focus_at',
        'form_start_at',
        'form_validation_error_at',
        'form_submit_click_at',
        'form_submit_success_at',
        'form_submit_error_at',
        'clicked_phone',
        'left_lead',
        'device_type',
        'country',
        'lead_id',
        'lead_at',
        'name',
        'phone',
        'status',
        'paid',
        'paid_at',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_content',
        'utm_term',
        'ym_client_id',
        'yclid',
    ], ';');
    foreach ($rows as $r) {
        $paid = (($r['lead_status'] ?? '') === 'paid') ? 1 : 0;
        $paidAt = (int) ($r['paid_at'] ?? 0);
        fputcsv($out, [
            $r['visitor_key'] ?? '',
            $r['first_seen'] ?? '',
            $r['last_seen'] ?? '',
            (int) ($r['max_dwell_sec'] ?? 0),
            $r['first_landing'] ?? '',
            $r['last_landing'] ?? '',
            (int) ($r['hit_offer'] ?? 0),
            (int) ($r['hit_privacy'] ?? 0),
            (int) ($r['hit_consent'] ?? 0),
            $r['scroll_uslugi_at'] ?? '',
            $r['scroll_preimushestva_at'] ?? '',
            $r['scroll_zapisatsya_at'] ?? '',
            (int) ($r['touched_form'] ?? 0),
            $r['form_view_at'] ?? '',
            $r['form_focus_at'] ?? '',
            $r['form_start_at'] ?? '',
            $r['form_validation_error_at'] ?? '',
            $r['form_submit_click_at'] ?? '',
            $r['form_submit_success_at'] ?? '',
            $r['form_submit_error_at'] ?? '',
            (int) ($r['clicked_phone'] ?? 0),
            (int) ($r['left_lead'] ?? 0),
            $r['device_type'] ?? '',
            $r['country'] ?? '',
            $r['lead_id'] ?? '',
            $r['lead_at'] ?? '',
            $r['lead_name'] ?? '',
            $r['lead_phone'] ?? '',
            $r['lead_status'] ?? '',
            $paid,
            $paidAt > 0 ? date('Y-m-d H:i:s', $paidAt) : '',
            $r['utm_source'] ?? '',
            $r['utm_medium'] ?? '',
            $r['utm_campaign'] ?? '',
            $r['utm_content'] ?? '',
            $r['utm_term'] ?? '',
            $r['ym_client_id'] ?? '',
            $r['yclid'] ?? '',
        ], ';');
    }
    fclose($out);
    exit;
}

/**
 * Верхняя панель: RMI | Заявки / Трафик | CSV + Очистить БД + Выйти
 */
function admin_render_shell_start(string $activePage, string $subtitle, string $csrf): void
{
    $h = static function (string $v): string {
        return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    };
    $exportBounds = admin_export_bounds();
    ?>
  <div class="top">
    <div class="top-brand">
      <h1>RMI</h1>
      <?php if ($subtitle !== ''): ?><p class="muted"><?= $h($subtitle) ?></p><?php endif; ?>
    </div>
    <nav class="nav" aria-label="Разделы админки">
      <?php foreach (admin_nav_items() as $href => $label): ?>
        <a href="<?= $h($href) ?>" class="<?= $href === $activePage ? 'is-active' : '' ?>"><?= $h($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="top-actions">
      <button type="button" class="btn-shell" id="export-open">Скачать CSV</button>
      <button type="button" class="btn-shell wipe" id="wipe-open">Очистить БД</button>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
        <input type="hidden" name="action" value="logout">
        <button class="btn-shell" type="submit">Выйти</button>
      </form>
    </div>
  </div>
    <?php
    admin_render_export_modal($activePage, $exportBounds);
    admin_render_wipe_modal($csrf);
}

function admin_render_export_modal(string $activePage, array $exportBounds): void
{
    $h = static function (string $v): string {
        return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    };
    ?>
  <div class="modal-backdrop" id="export-modal" role="dialog" aria-modal="true" aria-labelledby="export-title">
    <div class="modal">
      <h3 id="export-title">Скачать CSV</h3>
      <p>Одна строка на человека: скроллы, страницы, заявка, оплата, UTM. Диапазон — по дате первого визита.</p>
      <form method="get" action="<?= $h($activePage) ?>" id="export-form">
        <input type="hidden" name="export" value="csv">
        <div class="export-fields">
          <label>С
            <input type="date" name="from" required
              min="<?= $h($exportBounds['min']) ?>"
              max="<?= $h($exportBounds['max']) ?>"
              value="<?= $h($exportBounds['min']) ?>">
          </label>
          <label>По
            <input type="date" name="to" required
              min="<?= $h($exportBounds['min']) ?>"
              max="<?= $h($exportBounds['max']) ?>"
              value="<?= $h($exportBounds['max']) ?>">
          </label>
        </div>
        <div class="modal-actions">
          <button type="button" class="cancel" id="export-cancel">Отмена</button>
          <button type="submit" class="act">Скачать</button>
        </div>
      </form>
    </div>
  </div>
    <?php
}

function admin_handle_wipe(string $selfPage): ?string
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return null;
    }
    $action = (string) ($_POST['action'] ?? '');
    if ($action !== 'wipe_db') {
        return null;
    }

    $token = (string) ($_POST['csrf'] ?? '');
    if ($token === '' || empty($_SESSION['csrf']) || !hash_equals((string) $_SESSION['csrf'], $token)) {
        return 'Сессия устарела. Обновите страницу и повторите.';
    }

    $confirm = trim((string) ($_POST['confirm_text'] ?? ''));
    if ($confirm !== 'ОЧИСТИТЬ') {
        return 'Для очистки введите ОЧИСТИТЬ в модалке';
    }

    try {
        db_wipe_all(app_db());
        $_SESSION['rmi_flash'] = 'База очищена: leads, visitors';
        header('Location: ' . $selfPage);
        exit;
    } catch (Throwable $e) {
        return 'Не удалось очистить БД';
    }
}

function admin_take_flash(): string
{
    $flash = '';
    if (!empty($_SESSION['rmi_flash'])) {
        $flash = (string) $_SESSION['rmi_flash'];
        unset($_SESSION['rmi_flash']);
    }
    return $flash;
}

function db_wipe_all(PDO $pdo): void
{
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        $pdo->exec('TRUNCATE TABLE leads');
    } catch (Throwable $e) {
    }
    try {
        $pdo->exec('TRUNCATE TABLE visitors');
    } catch (Throwable $e) {
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

function admin_render_wipe_modal(string $csrf): void
{
    ?>
  <div class="modal-backdrop" id="wipe-modal" role="dialog" aria-modal="true" aria-labelledby="wipe-title">
    <div class="modal">
      <h3 id="wipe-title">Очистить базу?</h3>
      <p>Будут удалены <strong>все</strong> заявки и визиты (<code>leads</code>, <code>visitors</code>). Это необратимо.</p>
      <p>Для подтверждения введите <strong>ОЧИСТИТЬ</strong>:</p>
      <form method="post" id="wipe-form">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <input type="hidden" name="action" value="wipe_db">
        <input type="text" name="confirm_text" id="wipe-confirm" autocomplete="off" placeholder="ОЧИСТИТЬ">
        <div class="modal-actions">
          <button type="button" class="cancel" id="wipe-cancel">Отмена</button>
          <button type="submit" class="danger" id="wipe-submit" disabled>Очистить всё</button>
        </div>
      </form>
    </div>
  </div>
    <?php
}

function admin_render_wipe_script(): void
{
    ?>
<script>
(function exportModal(){
  const openBtn = document.getElementById("export-open");
  const modal = document.getElementById("export-modal");
  const cancel = document.getElementById("export-cancel");
  if (!openBtn || !modal) return;
  function open(){ modal.classList.add("is-open"); }
  function close(){ modal.classList.remove("is-open"); }
  openBtn.addEventListener("click", open);
  if (cancel) cancel.addEventListener("click", close);
  modal.addEventListener("click", e => { if (e.target === modal) close(); });
  document.addEventListener("keydown", e => {
    if (e.key === "Escape" && modal.classList.contains("is-open")) close();
  });
})();
(function wipeModal(){
  const openBtn = document.getElementById("wipe-open");
  const modal = document.getElementById("wipe-modal");
  const cancel = document.getElementById("wipe-cancel");
  const input = document.getElementById("wipe-confirm");
  const submit = document.getElementById("wipe-submit");
  if (!openBtn || !modal || !input || !submit) return;

  function open(){
    modal.classList.add("is-open");
    input.value = "";
    submit.disabled = true;
    setTimeout(() => input.focus(), 50);
  }
  function close(){
    modal.classList.remove("is-open");
    input.value = "";
    submit.disabled = true;
  }
  openBtn.addEventListener("click", open);
  if (cancel) cancel.addEventListener("click", close);
  modal.addEventListener("click", e => { if (e.target === modal) close(); });
  document.addEventListener("keydown", e => {
    if (e.key === "Escape" && modal.classList.contains("is-open")) close();
  });
  input.addEventListener("input", () => {
    submit.disabled = input.value.trim() !== "ОЧИСТИТЬ";
  });
})();
</script>
    <?php
}

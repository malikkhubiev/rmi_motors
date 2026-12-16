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

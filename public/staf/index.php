<?php
require __DIR__ . '/../../app/bootstrap.php';

if (staf_semasa()) redirect('staf/tiket.php');
$ralat = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $s = log_masuk_staf(post('emel'), (string)($_POST['kata_laluan'] ?? ''));
        redirect($s['perlu_tukar'] ? 'staf/kata-laluan.php' : 'staf/tiket.php');
    } catch (RuntimeException $e) {
        $ralat = $e->getMessage();
    }
}
atas('Log Masuk Staf', 'staf');
?>
<div class="card narrow">
  <h1>Panel Staf</h1>
  <?php if ($ralat): ?><div class="alert err"><?= e($ralat) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <label class="req" for="emel">Emel</label>
    <input id="emel" name="emel" type="email" value="<?= e(post('emel')) ?>" required autofocus autocomplete="username">
    <label class="req" for="kata_laluan">Kata Laluan</label>
    <input id="kata_laluan" name="kata_laluan" type="password" required autocomplete="current-password">
    <button class="btn block">Log Masuk</button>
  </form>
  <div class="hint mt">Lupa kata laluan? Minta Admin menjana kata laluan sementara.</div>
</div>
<?php bawah();

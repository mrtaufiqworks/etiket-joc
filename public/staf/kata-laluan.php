<?php
require __DIR__ . '/../../app/bootstrap.php';
$s = perlu_staf();

$ralat = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $lama = (string)($_POST['lama'] ?? '');
    $baru = (string)($_POST['baru'] ?? '');
    try {
        if (!password_verify($lama, (string)$s['kata_laluan'])) throw new RuntimeException('Kata laluan semasa tidak tepat.');
        if (mb_strlen($baru) < 8) throw new RuntimeException('Kata laluan baharu mesti sekurang-kurangnya 8 aksara.');
        if ($baru === $lama) throw new RuntimeException('Kata laluan baharu mesti berbeza daripada yang lama.');
        if ($baru !== (string)($_POST['sah'] ?? '')) throw new RuntimeException('Pengesahan kata laluan tidak sepadan.');
        q('UPDATE staf SET kata_laluan = ?, perlu_tukar = 0 WHERE id = ?', [password_hash($baru, PASSWORD_DEFAULT), $s['id']]);
        session_regenerate_id(true);
        flash('ok', 'Kata laluan berjaya ditukar.');
        redirect('staf/tiket.php');
    } catch (RuntimeException $e) {
        $ralat = $e->getMessage();
    }
}
atas('Tukar Kata Laluan', 'staf');
?>
<div class="card narrow">
  <h1>Tukar Kata Laluan</h1>
  <?php if ($s['perlu_tukar']): ?><div class="alert info">Anda sedang menggunakan kata laluan sementara. Sila tetapkan kata laluan baharu.</div><?php endif; ?>
  <?php if ($ralat): ?><div class="alert err"><?= e($ralat) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <label class="req" for="lama">Kata laluan semasa</label><input id="lama" name="lama" type="password" required autocomplete="current-password">
    <label class="req" for="baru">Kata laluan baharu (min. 8 aksara)</label><input id="baru" name="baru" type="password" minlength="8" required autocomplete="new-password">
    <label class="req" for="sah">Sahkan kata laluan baharu</label><input id="sah" name="sah" type="password" minlength="8" required autocomplete="new-password">
    <button class="btn block">Simpan</button>
  </form>
</div>
<?php bawah();

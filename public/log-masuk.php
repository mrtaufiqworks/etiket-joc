<?php
require __DIR__ . '/../app/bootstrap.php';

if (pelajar_semasa()) redirect('tiket-saya.php');

$langkah = 'telefon';
$perluEmel = false;
$ralat = '';
$emelSorok = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        if (isset($_POST['kod'])) {
            $tel = (string)($_SESSION['otp_tel'] ?? '');
            if ($tel === '') throw new RuntimeException('Sila mulakan semula.');
            $id = sah_otp($tel, post('kod'));
            unset($_SESSION['otp_tel'], $_SESSION['otp_emel']);
            log_masuk_pelajar($id);
            $ke = (string)($_SESSION['lepas_log_masuk'] ?? '');
            unset($_SESSION['lepas_log_masuk']);
            $p = row('SELECT profil_lengkap FROM pelajar WHERE id = ?', [$id]);
            if (!$p['profil_lengkap']) redirect('profil.php');
            redirect($ke !== '' && str_starts_with($ke, '/') ? $ke : 'tiket-saya.php');
        } elseif (isset($_POST['semula'])) {
            unset($_SESSION['otp_tel'], $_SESSION['otp_emel']);
        } else {
            $r = minta_otp(post('telefon'), post('emel'));
            if (!empty($r['perlu_emel'])) {
                $perluEmel = true;
            } else {
                $_SESSION['otp_tel'] = $r['telefon'];
                $_SESSION['otp_emel'] = $r['emel'];
                flash('ok', 'Kod 6 digit telah dihantar ke ' . $r['emel'] . '.');
                redirect('log-masuk.php');
            }
        }
    } catch (RuntimeException $e) {
        $ralat = $e->getMessage();
        if (post('emel') !== '') $perluEmel = true;
    }
}
if (!empty($_SESSION['otp_tel'])) { $langkah = 'kod'; $emelSorok = (string)$_SESSION['otp_emel']; }

atas('Log Masuk');
?>
<div class="card narrow">
  <h1>Log Masuk</h1>
  <?php if ($ralat): ?><div class="alert err"><?= e($ralat) ?></div><?php endif; ?>

  <?php if ($langkah === 'kod'): ?>
    <p>Masukkan kod 6 digit yang dihantar ke <b><?= e($emelSorok) ?></b>. Kod sah selama 10 minit.</p>
    <form method="post">
      <?= csrf_field() ?>
      <label class="req" for="kod">Kod</label>
      <input id="kod" name="kod" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="one-time-code" required autofocus>
      <button class="btn block" type="submit">Sahkan</button>
    </form>
    <form method="post" class="mt"><?= csrf_field() ?><button class="btn sec block" name="semula" value="1">Guna no. telefon lain / minta kod semula</button></form>

  <?php else: ?>
    <p>Log masuk menggunakan no. telefon anda. Kod pengesahan akan dihantar ke emel anda.</p>
    <form method="post">
      <?= csrf_field() ?>
      <label class="req" for="telefon">No. Telefon</label>
      <input id="telefon" name="telefon" type="tel" placeholder="cth: 0123456789" value="<?= e(post('telefon')) ?>" required <?= $perluEmel ? 'readonly' : 'autofocus' ?>>
      <?php if ($perluEmel): ?>
        <div class="alert info">No. telefon ini belum berdaftar. Masukkan emel anda untuk mendaftar. Kod pengesahan akan dihantar ke emel ini, dan emel ini akan digunakan untuk semua log masuk akan datang.</div>
        <label class="req" for="emel">Emel</label>
        <input id="emel" name="emel" type="email" value="<?= e(post('emel')) ?>" required autofocus>
      <?php endif; ?>
      <button class="btn block" type="submit">Hantar Kod</button>
    </form>
  <?php endif; ?>
</div>
<?php bawah();

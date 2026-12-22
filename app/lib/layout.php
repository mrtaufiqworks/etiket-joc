<?php
declare(strict_types=1);

function atas(string $tajuk, string $mod = 'awam'): void {
    $nama = tetapan('NAMA_SISTEM', 'MySiswa@JoC');
    $aktif = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $pautan = [];
    if ($mod === 'staf') {
        $s = staf_semasa();
        if ($s && !$s['perlu_tukar']) {
            $pautan = ['staf/tiket.php' => 'Tiket'];
            if (adalah_admin($s)) $pautan += [
                'staf/dashboard.php' => 'Dashboard', 'staf/faq.php' => 'FAQ', 'staf/soalan.php' => 'Soalan Tak Terjawab',
                'staf/kategori.php' => 'Kategori', 'staf/pengguna.php' => 'Staf', 'staf/emel.php' => 'Log Emel', 'staf/tetapan.php' => 'Tetapan',
            ];
        }
        if ($s) $pautan['staf/log-keluar.php'] = 'Log Keluar';
    } else {
        $pautan = ['index.php' => 'Tanya', 'tiket-baru.php' => 'Buka Tiket', 'tiket-saya.php' => 'Tiket Saya'];
        $pautan += pelajar_semasa() ? ['profil.php' => 'Profil', 'log-keluar.php' => 'Log Keluar'] : ['log-masuk.php' => 'Log Masuk'];
    }
    ?><!DOCTYPE html>
<html lang="ms">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($tajuk) ?> · e-Tiket <?= e($nama) ?></title>
<link rel="stylesheet" href="<?= e(url('assets/app.css')) ?>?v=3">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
</head>
<body class="<?= $mod === 'staf' ? 'staf' : 'awam' ?>">
<header class="top">
  <div class="wrap top-in">
    <a class="brand" href="<?= e(url($mod === 'staf' ? 'staf/tiket.php' : 'index.php')) ?>">e-Tiket <b><?= e($nama) ?></b><?= $mod === 'staf' ? ' <span class="tag-staf">Staf</span>' : '' ?></a>
    <button class="menu-btn" type="button" aria-label="Menu" data-menu-toggle>☰</button>
    <nav>
      <?php foreach ($pautan as $h => $l): ?>
        <a href="<?= e(url($h)) ?>" class="<?= basename($h) === $aktif ? 'on' : '' ?>"><?= e($l) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>
</header>
<main class="wrap">
<?php foreach (ambil_flash() as [$j, $t]): ?>
  <div class="alert <?= e($j) ?>"><?= e($t) ?></div>
<?php endforeach;
}

function bawah(): void {
    ?></main>
<footer class="wrap foot">© <?= date('Y') ?> <?= e(tetapan('NAMA_SISTEM', 'MySiswa@JoC')) ?> · Sistem e-Tiket Aduan</footer>
<script src="<?= e(url('assets/app.js')) ?>?v=3"></script>
</body>
</html>
<?php
}

function lencana(string $status): string { return '<span class="badge ' . e(kelas_status($status)) . '">' . e($status) . '</span>'; }

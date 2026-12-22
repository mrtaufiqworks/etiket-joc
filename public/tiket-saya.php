<?php
require __DIR__ . '/../app/bootstrap.php';
$p = perlu_pelajar();
$senarai = rows('SELECT kod, kategori_nama, status, tarikh_hantar, tarikh_kemaskini FROM tiket WHERE pelajar_id = ? ORDER BY tarikh_hantar DESC', [$p['id']]);

atas('Tiket Saya');
?>
<div class="row-between">
  <h1>Tiket Saya</h1>
  <a class="btn" href="<?= e(url('tiket-baru.php')) ?>">+ Buka Tiket</a>
</div>
<?php if (!$senarai): ?>
  <div class="card kosong">Tiada tiket lagi. Cuba <a href="<?= e(url('index.php')) ?>">tanya pembantu maya</a> dahulu, atau <a href="<?= e(url('tiket-baru.php')) ?>">buka tiket baharu</a>.</div>
<?php else: ?>
  <div class="senarai">
  <?php foreach ($senarai as $t):
      $perlu = in_array($t['status'], [S_PERLU, S_SELESAI], true); ?>
    <a class="card tiket-item<?= $perlu ? ' perlu' : '' ?>" href="<?= e(url('tiket.php?kod=' . urlencode($t['kod']))) ?>">
      <div class="row-between"><b><?= e($t['kod']) ?></b><?= lencana($t['status']) ?></div>
      <div><?= e($t['kategori_nama']) ?></div>
      <div class="hint">Dihantar <?= e(fmt_tarikh($t['tarikh_hantar'])) ?> · Kemas kini <?= e(fmt_tarikh($t['tarikh_kemaskini'])) ?></div>
      <?php if ($t['status'] === S_PERLU): ?><div class="tindakan">Perlu tindakan anda: hantar maklumat tambahan</div><?php endif; ?>
      <?php if ($t['status'] === S_SELESAI): ?><div class="tindakan">Sila beri maklum balas</div><?php endif; ?>
    </a>
  <?php endforeach; ?>
  </div>
<?php endif;
bawah();

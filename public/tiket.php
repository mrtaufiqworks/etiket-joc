<?php
require __DIR__ . '/../app/bootstrap.php';
$p = perlu_pelajar();
$kod = get('kod');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        switch (post('aksi')) {
            case 'tambah':
                pelajar_tambah_maklumat($p, $kod, post('maklumat'), baca_fail_muatnaik('fail'));
                flash('ok', 'Maklumat tambahan anda telah dihantar kepada pegawai.');
                break;
            case 'maklum_balas':
                $puas = post('puas') === '1';
                pelajar_maklum_balas($p, $kod, $puas, (int)post('rating'), post('ulasan'));
                flash('ok', $puas ? 'Terima kasih. Tiket ini telah ditutup.' : 'Tiket anda telah dibuka semula dan pegawai akan mengambil tindakan.');
                break;
            case 'batal':
                pelajar_batal($p, $kod, post('sebab'));
                flash('ok', 'Tiket telah dibatalkan.');
                break;
        }
    } catch (RuntimeException $e) {
        flash('err', $e->getMessage());
    }
    redirect('tiket.php?kod=' . urlencode($kod));
}

try { $t = tiket_milik_pelajar($p, $kod); }
catch (RuntimeException $e) { flash('err', $e->getMessage()); redirect('tiket-saya.php'); }

$medan = medan_tiket((int)$t['id']);
$lampiran = lampiran_tiket((int)$t['id']);
$timeline = timeline_awam((int)$t['id']);

atas($t['kod']);
?>
<p><a href="<?= e(url('tiket-saya.php')) ?>">← Tiket Saya</a></p>
<div class="card">
  <div class="row-between"><h1><?= e($t['kod']) ?></h1><?= lencana($t['status']) ?></div>
  <div class="kv">
    <div>Kategori</div><div><?= e($t['kategori_nama']) ?></div>
    <div>Tarikh hantar</div><div><?= e(fmt_tarikh($t['tarikh_hantar'])) ?></div>
    <div>Kemas kini</div><div><?= e(fmt_tarikh($t['tarikh_kemaskini'])) ?></div>
    <?php foreach ($medan as $k => $v): ?><div><?= e(MEDAN[$k]['label'] ?? $k) ?></div><div><?= e($v) ?></div><?php endforeach; ?>
  </div>
  <h3>Keterangan</h3>
  <div class="box"><?= e($t['keterangan']) ?></div>
  <?php if ($lampiran): ?><div class="hint mt"><?= count($lampiran) ?> lampiran dihantar.</div><?php endif; ?>
  <?php if ($t['catatan_pelajar']): ?>
    <h3>Catatan daripada pegawai</h3>
    <div class="box note"><?= e($t['catatan_pelajar']) ?></div>
  <?php endif; ?>
  <h3>Sejarah tindakan</h3>
  <ul class="tl">
    <?php foreach ($timeline as $l): ?>
      <li><div><b><?= e($l['tindakan']) ?></b><?= $l['status_baru'] ? ' — ' . e($l['status_baru']) : '' ?></div>
        <div class="m"><?= e(fmt_tarikh($l['masa'])) ?></div>
        <?php if ($l['catatan']): ?><div class="c"><?= e($l['catatan']) ?></div><?php endif; ?></li>
    <?php endforeach; ?>
  </ul>
</div>

<?php if ($t['status'] === S_PERLU): ?>
<div class="card">
  <h2>Hantar Maklumat Tambahan</h2>
  <form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?><input type="hidden" name="aksi" value="tambah">
    <label for="maklumat">Maklumat</label><textarea id="maklumat" name="maklumat" maxlength="3000"></textarea>
    <label for="fail">Lampiran</label><input id="fail" name="fail[]" type="file" accept=".jpg,.jpeg,.png,.pdf" multiple>
    <div class="hint">Maksimum 3 fail, 5MB setiap satu.</div>
    <button class="btn block" data-loading="Menghantar…">Hantar Maklumat</button>
  </form>
</div>
<?php endif; ?>

<?php if ($t['status'] === S_SELESAI): ?>
<div class="card">
  <h2>Maklum Balas</h2>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="aksi" value="maklum_balas">
    <div class="hint">Adakah anda berpuas hati dengan penyelesaian aduan ini?</div>
    <div class="choice mt">
      <label><input type="radio" name="puas" value="1" checked> Ya, berpuas hati</label>
      <label><input type="radio" name="puas" value="0"> Tidak (buka semula)</label>
    </div>
    <label class="req">Rating</label>
    <div class="stars">
      <?php for ($i = 5; $i >= 1; $i--): ?><input type="radio" id="r<?= $i ?>" name="rating" value="<?= $i ?>" required><label for="r<?= $i ?>" title="<?= $i ?> bintang">★</label><?php endfor; ?>
    </div>
    <label for="ulasan">Ulasan</label>
    <textarea id="ulasan" name="ulasan" maxlength="1000" placeholder="Wajib jika tidak berpuas hati"></textarea>
    <button class="btn block">Hantar Maklum Balas</button>
  </form>
</div>
<?php endif; ?>

<?php if (in_array($t['status'], STATUS_BUKA, true)): ?>
<div class="card">
  <h2>Batalkan Tiket</h2>
  <div class="hint">Batalkan tiket ini jika isu telah selesai atau dihantar secara tidak sengaja.</div>
  <form method="post" data-confirm="Tiket ini akan dibatalkan dan tidak boleh diaktifkan semula. Teruskan?">
    <?= csrf_field() ?><input type="hidden" name="aksi" value="batal">
    <input name="sebab" maxlength="500" placeholder="Sebab (pilihan)">
    <button class="btn red block">Batalkan Tiket</button>
  </form>
</div>
<?php endif;
bawah();

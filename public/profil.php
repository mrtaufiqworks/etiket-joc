<?php
require __DIR__ . '/../app/bootstrap.php';
$p = perlu_pelajar(false);

$ralat = '';
$pr = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $pr = [
        'Nama' => mb_substr(post('nama'), 0, 150),
        'Jenis' => post('jenis') === 'Staf' ? 'Staf' : 'Pelajar',
        'NoMatrik' => strtoupper(mb_substr(post('no_matrik'), 0, 30)),
        'NoStaf' => strtoupper(mb_substr(post('no_staf'), 0, 30)),
        'NoIC' => preg_replace('/[-\s]/', '', post('no_ic')),
    ];
    try {
        if ($pr['Nama'] === '') throw new RuntimeException('Nama wajib diisi.');
        if ($pr['Jenis'] === 'Pelajar' && $pr['NoMatrik'] === '') throw new RuntimeException('No. Matrik wajib diisi.');
        if ($pr['Jenis'] === 'Staf' && $pr['NoStaf'] === '') throw new RuntimeException('No. Staf wajib diisi.');
        if ($pr['NoIC'] !== '' && !preg_match('/^\d{12}$/', $pr['NoIC'])) throw new RuntimeException('No. Kad Pengenalan mesti 12 digit.');
        if ($pr['Jenis'] === 'Pelajar') $pr['NoStaf'] = ''; else $pr['NoMatrik'] = '';
        $simpan = $pr;
        if ($simpan['NoIC'] === '') unset($simpan['NoIC']);     // kosong = kekalkan IC sedia ada
        vault('simpan', ['ref' => $p['ref'], 'data' => $simpan]);
        q('UPDATE pelajar SET profil_lengkap = 1 WHERE id = ?', [$p['id']]);
        flash('ok', 'Profil disimpan.');
        $ke = (string)($_SESSION['lepas_log_masuk'] ?? '');
        unset($_SESSION['lepas_log_masuk']);
        redirect($ke !== '' && str_starts_with($ke, '/') ? $ke : ($p['profil_lengkap'] ? 'profil.php' : 'tiket-saya.php'));
    } catch (RuntimeException $e) {
        $ralat = $e->getMessage();
    }
} elseif ($p['profil_lengkap']) {
    try { $pr = vault('dapat', ['refs' => [$p['ref']]])[$p['ref']] ?? []; }
    catch (Throwable $e) { $ralat = 'Profil tidak dapat dimuatkan sekarang. Sila cuba sebentar lagi.'; }
}
$jenis = $pr['Jenis'] ?? 'Pelajar';
$adaIc = !empty($pr['NoIC']);

atas('Profil');
?>
<div class="card narrow">
  <h1><?= $p['profil_lengkap'] ? 'Profil Saya' : 'Lengkapkan Profil' ?></h1>
  <?php if (!$p['profil_lengkap']): ?><p>Maklumat ini diperlukan sekali sahaja dan akan digunakan untuk semua tiket anda.</p><?php endif; ?>
  <?php if ($ralat): ?><div class="alert err"><?= e($ralat) ?></div><?php endif; ?>
  <div class="kv">
    <div>No. Telefon</div><div><?= e(papar_telefon($p['no_telefon'])) ?></div>
    <div>Emel</div><div><?= e($p['emel']) ?></div>
  </div>
  <div class="hint">Untuk menukar no. telefon atau emel, sila hubungi pihak <?= e(tetapan('NAMA_SISTEM')) ?>.</div>
  <form method="post">
    <?= csrf_field() ?>
    <label class="req" for="nama">Nama Penuh</label>
    <input id="nama" name="nama" maxlength="150" value="<?= e($pr['Nama'] ?? '') ?>" required>
    <label class="req">Saya ialah</label>
    <div class="choice">
      <label><input type="radio" name="jenis" value="Pelajar" <?= $jenis !== 'Staf' ? 'checked' : '' ?> data-toggle-jenis> Pelajar</label>
      <label><input type="radio" name="jenis" value="Staf" <?= $jenis === 'Staf' ? 'checked' : '' ?> data-toggle-jenis> Staf</label>
    </div>
    <div id="wMatrik"><label class="req" for="no_matrik">No. Matrik</label><input id="no_matrik" name="no_matrik" maxlength="30" value="<?= e($pr['NoMatrik'] ?? '') ?>"></div>
    <div id="wStaf"><label class="req" for="no_staf">No. Staf</label><input id="no_staf" name="no_staf" maxlength="30" value="<?= e($pr['NoStaf'] ?? '') ?>"></div>
    <!--<label for="no_ic">No. Kad Pengenalan <span class="hint">(pilihan; diperlukan untuk sesetengah kategori)</span></label>-->
    <!--<input id="no_ic" name="no_ic" inputmode="numeric" maxlength="14" placeholder="<?= $adaIc ? 'Sudah disimpan — kosongkan untuk kekal' : 'cth: 990101145678' ?>">-->
    <button class="btn block" type="submit">Simpan Profil</button>
  </form>
</div>
<?php bawah();

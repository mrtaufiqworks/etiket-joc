<?php
require __DIR__ . '/../app/bootstrap.php';
$p = perlu_pelajar();

$kategori = kategori_aktif();
$perluSemakIc = (bool)array_filter($kategori, fn($k) => in_array('NoIC', medan_kategori($k), true));
$adaIc = false;
if ($perluSemakIc) {
    try { $adaIc = !empty(peribadi($p['ref'])['NoIC']); } catch (Throwable $e) { $adaIc = false; }
}

// Prefill daripada chatbot
$chat = null;
$keterangan = post('keterangan');
$katPilih = (int)($_POST['kategori_id'] ?? get('kat'));
if (!empty($_SESSION['chat_token'])) {
    $chat = row('SELECT * FROM chat_sesi WHERE token = ? AND tiket_id IS NULL', [$_SESSION['chat_token']]);
    if ($chat && get('dari') === 'chat' && $keterangan === '') {
        $soalan = array_reverse(rows("SELECT teks FROM chat_mesej WHERE chat_id = ? AND peranan = 'user' ORDER BY id DESC LIMIT 5", [$chat['id']]));
        if ($soalan) $keterangan = "Soalan saya kepada pembantu maya:\n- " . implode("\n- ", array_column($soalan, 'teks')) . "\n\nButiran tambahan:\n";
    }
}

$ralat = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $files = baca_fail_muatnaik('fail');
        $r = cipta_tiket($p, [
            'kategori_id' => $katPilih,
            'keterangan' => $keterangan,
            'medan' => (array)($_POST['medan'] ?? []),
            'ada_ic' => $adaIc,
        ], $files, $chat && post('dari_chat') === '1' ? (int)$chat['id'] : null);
        unset($_SESSION['chat_token']);
        $m = 'Tiket ' . $r['kod'] . ' berjaya dihantar.';
        $m .= $r['emel'] ? ' Emel pengesahan telah dihantar.' : ' (Emel pengesahan gagal dihantar, tetapi tiket anda telah direkodkan.)';
        if ($r['lampiranGagal']) $m .= ' Nota: lampiran gagal disimpan; pegawai akan menghubungi anda jika perlu.';
        flash('ok', $m);
        redirect('tiket.php?kod=' . urlencode($r['kod']));
    } catch (RuntimeException $e) {
        $ralat = $e->getMessage();
    }
}

$katJson = [];
foreach ($kategori as $k) {
    $katJson[$k['id']] = [
        'lampiranWajib' => (bool)$k['lampiran_wajib'],
        'medan' => array_values(array_filter(array_map(fn($m) => ['key' => $m] + MEDAN[$m], medan_kategori($k)),
            fn($m) => !($m['key'] === 'NoIC' && $adaIc))),
    ];
}

atas('Buka Tiket');
?>
<div class="card">
  <h1>Borang Aduan</h1>
  <div class="hint">Medan bertanda <span class="wajib">*</span> wajib diisi. Tempoh jangkaan penyelesaian: 3–7 hari bekerja.</div>
  <?php if ($ralat): ?><div class="alert err"><?= e($ralat) ?></div><?php endif; ?>
  <form method="post" enctype="multipart/form-data" id="fTiket" data-kategori='<?= e(json_encode($katJson, JSON_UNESCAPED_UNICODE)) ?>'>
    <?= csrf_field() ?>
    <input type="hidden" name="dari_chat" value="<?= ($chat && (get('dari') === 'chat' || post('dari_chat') === '1')) ? '1' : '0' ?>">
    <label class="req" for="kategori_id">Kategori</label>
    <select id="kategori_id" name="kategori_id" required>
      <option value="">-- Pilih kategori --</option>
      <?php foreach ($kategori as $k): ?>
        <option value="<?= (int)$k['id'] ?>" <?= $katPilih === (int)$k['id'] ? 'selected' : '' ?>><?= e($k['nama']) ?></option>
      <?php endforeach; ?>
    </select>

    <div id="medanTambahan" data-nilai='<?= e(json_encode((array)($_POST['medan'] ?? []), JSON_UNESCAPED_UNICODE)) ?>'></div>

    <label class="req" for="keterangan">Keterangan</label>
    <textarea id="keterangan" name="keterangan" maxlength="3000" required placeholder="Terangkan aduan atau permohonan anda dengan jelas."><?= e($keterangan) ?></textarea>

    <label id="lblFail" for="fail">Lampiran</label>
    <input id="fail" name="fail[]" type="file" accept=".jpg,.jpeg,.png,.pdf" multiple>
    <div class="hint" id="hintFail">Pilihan. Maksimum 3 fail, 5MB setiap satu (JPG, PNG atau PDF).</div>

    <button class="btn block" type="submit" data-loading="Menghantar aduan…">Hantar Aduan</button>
  </form>
</div>
<?php bawah();

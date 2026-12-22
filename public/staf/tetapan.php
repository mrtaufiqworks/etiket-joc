<?php
require __DIR__ . '/../../app/bootstrap.php';
$s = perlu_staf(true);

const KUNCI_TETAPAN = [
    'NAMA_SISTEM' => ['Nama sistem (nama pengirim emel)', 'text'],
    'EMEL_ADMIN' => ['Emel admin (reply-to & peringatan SLA)', 'email'],
    'MESEJ_ALUAN' => ['Mesej aluan chatbot', 'textarea'],
    'CHAT_AKTIF' => ['Guna AI untuk chatbot (1 = ya, 0 = mod kata kunci sahaja)', 'text'],
    'AI_PENYEDIA' => ['Penyedia AI', 'pilih'],
    'GEMINI_MODEL' => ['Model Gemini utama', 'text'],
    'GEMINI_MODEL_SANDARAN' => ['Model Gemini sandaran', 'text'],
    'GROQ_MODEL' => ['Model Groq utama', 'text'],
    'GROQ_MODEL_SANDARAN' => ['Model Groq sandaran', 'text'],
];

$ujian = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    switch (post('aksi')) {
        case 'tetapan':
            foreach (KUNCI_TETAPAN as $k => $_) simpan_tetapan($k, trim((string)($_POST[$k] ?? '')));
            q('DELETE FROM cache_jawapan');
            flash('ok', 'Tetapan disimpan.');
            redirect('staf/tetapan.php');
        case 'templat':
            q('UPDATE templat_emel SET subjek = ?, badan = ? WHERE kod = ?', [post('subjek'), (string)($_POST['badan'] ?? ''), post('kod')]);
            flash('ok', 'Templat ' . post('kod') . ' disimpan.');
            redirect('staf/tetapan.php?templat=' . urlencode(post('kod')) . '#templat');
        case 'uji_vault':
            try { vault('dapat', ['refs' => ['ujian']]); $ujian = ['ok', 'Vault berjaya dihubungi.']; }
            catch (Throwable $e) { $ujian = ['err', $e->getMessage()]; }
            break;
        case 'uji_ai':
            $nama = ucfirst(ai_penyedia()['nama']);
            $t = ai_chat([['role' => 'user', 'content' => 'Balas dalam format JSON sahaja: {"ok": true}']], true, 60);
            if ($t) { $ujian = ['ok', "$nama berjaya: " . $t]; break; }
            $ujian = ['err', "$nama gagal:\n" . implode("\n", $GLOBALS['ai_ralat'] ?? [])];
            try { $ujian[1] .= "\n\nModel yang boleh digunakan oleh kunci ini:\n" . implode(', ', ai_senarai_model()); }
            catch (Throwable $e) { $ujian[1] .= "\n\nSemakan senarai model juga gagal: " . $e->getMessage(); }
            break;
        case 'uji_emel':
            $ujian = hantar_emel($s['emel'], 'Ujian emel e-Tiket', 'Jika anda menerima emel ini, tetapan SMTP berfungsi.')
                ? ['ok', 'Emel ujian dihantar ke ' . $s['emel'] . '.'] : ['err', 'Emel gagal dihantar. Semak tetapan SMTP dalam config.php.'];
            break;
    }
}

$templat = rows('SELECT * FROM templat_emel ORDER BY kod');
$tpPilih = get('templat') ?: ($templat[0]['kod'] ?? '');
$tp = null; foreach ($templat as $x) if ($x['kod'] === $tpPilih) $tp = $x;

atas('Tetapan', 'staf');
?>
<div class="row-between"><h1>Tetapan</h1><a class="btn sec" href="<?= e(url('staf/migrasi.php')) ?>">Migrasi data lama →</a></div>
<?php if ($ujian): ?><div class="alert pre <?= e($ujian[0]) ?>"><?= e($ujian[1]) ?></div><?php endif; ?>

<div class="card">
  <h2>Ujian Sambungan</h2>
  <div class="acts">
    <?php foreach (['uji_vault' => 'Uji Vault (Google Sheets)', 'uji_ai' => 'Uji AI (' . ucfirst(ai_penyedia()['nama']) . ')', 'uji_emel' => 'Uji Emel (SMTP)'] as $k => $l): ?>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="aksi" value="<?= $k ?>"><button class="btn sec"><?= e($l) ?></button></form>
    <?php endforeach; ?>
  </div>
</div>

<div class="card">
  <h2>Umum & Chatbot</h2>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="aksi" value="tetapan">
    <?php foreach (KUNCI_TETAPAN as $k => [$label, $jenis]): ?>
      <label for="<?= $k ?>"><?= e($label) ?></label>
      <?php if ($jenis === 'textarea'): ?><textarea id="<?= $k ?>" name="<?= $k ?>"><?= e(tetapan($k)) ?></textarea>
      <?php elseif ($jenis === 'pilih'): ?><select id="<?= $k ?>" name="<?= $k ?>"><?php foreach (['gemini' => 'Google Gemini', 'groq' => 'Groq'] as $v => $l): ?><option value="<?= $v ?>" <?= tetapan_ai($k) === $v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
      <?php else: ?><input id="<?= $k ?>" name="<?= $k ?>" type="<?= $jenis ?>" value="<?= e(isset(AI_LALAI[$k]) ? tetapan_ai($k) : tetapan($k)) ?>"><?php endif; ?>
    <?php endforeach; ?>
    <div class="hint">Butang Uji AI memaparkan model yang dibenarkan untuk kunci anda. Jika model utama gagal atau kena had, sistem cuba model sandaran, kemudian mod kata kunci FAQ.</div>
    <button class="btn mt">Simpan Tetapan</button>
  </form>
</div>

<div class="card" id="templat">
  <h2>Templat Emel</h2>
  <form method="get" class="inline"><select name="templat" data-auto-submit>
    <?php foreach ($templat as $x): ?><option <?= $x['kod'] === $tpPilih ? 'selected' : '' ?>><?= e($x['kod']) ?></option><?php endforeach; ?>
  </select></form>
  <?php if ($tp): ?>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="aksi" value="templat"><input type="hidden" name="kod" value="<?= e($tp['kod']) ?>">
    <label>Subjek</label><input name="subjek" value="<?= e($tp['subjek']) ?>">
    <label>Isi</label><textarea name="badan" class="tinggi"><?= e($tp['badan']) ?></textarea>
    <div class="hint">Pemboleh ubah: {{Nama}} {{IDTiket}} {{Kategori}} {{Status}} {{Catatan}} {{Keterangan}} {{Link}} {{LinkStaf}} {{NamaSistem}} {{Kod}} {{Minit}} {{Maklumat}} {{Ulasan}} {{Bilangan}} {{Senarai}}</div>
    <button class="btn mt">Simpan Templat</button>
  </form>
  <?php endif; ?>
</div>
<?php bawah();

<?php
require __DIR__ . '/../../app/bootstrap.php';
perlu_staf(true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)post('id');
    try {
        if (post('aksi') === 'padam') {
            q('DELETE FROM faq WHERE id = ?', [$id]);
            faq_berubah();
            flash('ok', 'FAQ dipadam.');
            redirect('staf/faq.php');
        }
        $soalan = mb_substr(post('soalan'), 0, 500);
        $jawapan = trim((string)($_POST['jawapan'] ?? ''));
        $kunci = mb_substr(post('kata_kunci'), 0, 500);
        $kat = (int)post('kategori_id') ?: null;
        $aktif = post('aktif') === '1' ? 1 : 0;
        if ($soalan === '' || $jawapan === '') throw new RuntimeException('Soalan dan jawapan wajib diisi.');
        if (mb_strlen($jawapan) > 5000) throw new RuntimeException('Jawapan terlalu panjang (maksimum 5000 aksara).');
        if ($id) {
            q('UPDATE faq SET soalan = ?, jawapan = ?, kata_kunci = ?, kategori_id = ?, aktif = ? WHERE id = ?', [$soalan, $jawapan, $kunci, $kat, $aktif, $id]);
        } else {
            q('INSERT INTO faq (soalan, jawapan, kata_kunci, kategori_id, aktif) VALUES (?,?,?,?,?)', [$soalan, $jawapan, $kunci, $kat, $aktif]);
        }
        if ((int)post('dari_soalan')) q("UPDATE soalan_tak_terjawab SET status = 'dijadikan_faq' WHERE id = ?", [(int)post('dari_soalan')]);
        faq_berubah();
        flash('ok', $id ? 'FAQ dikemas kini.' : 'FAQ ditambah.');
        redirect(post('dari_soalan') ? 'staf/soalan.php' : 'staf/faq.php');
    } catch (RuntimeException $e) {
        flash('err', $e->getMessage());
        redirect('staf/faq.php?' . ($id ? 'edit=' . $id : 'baru=1'));
    }
}

$kategori = rows('SELECT id, nama FROM kategori ORDER BY susunan, nama');
$edit = null;
$dariSoalan = (int)get('dari_soalan');
if (get('edit')) $edit = row('SELECT * FROM faq WHERE id = ?', [(int)get('edit')]);
elseif (get('baru') || $dariSoalan) {
    $edit = ['id' => 0, 'soalan' => '', 'jawapan' => '', 'kata_kunci' => '', 'kategori_id' => null, 'aktif' => 1];
    if ($dariSoalan) $edit['soalan'] = (string)val('SELECT soalan FROM soalan_tak_terjawab WHERE id = ?', [$dariSoalan]);
}

$cari = get('cari');
$senarai = $cari !== ''
    ? rows('SELECT f.*, k.nama AS kat FROM faq f LEFT JOIN kategori k ON k.id = f.kategori_id WHERE f.soalan LIKE ? OR f.jawapan LIKE ? OR f.kata_kunci LIKE ? ORDER BY f.id DESC', ["%$cari%", "%$cari%", "%$cari%"])
    : rows('SELECT f.*, k.nama AS kat FROM faq f LEFT JOIN kategori k ON k.id = f.kategori_id ORDER BY f.id DESC');

atas('FAQ', 'staf');
?>
<div class="row-between">
  <h1>FAQ Pembantu Maya</h1>
  <div><a class="btn sec" href="<?= e(url('index.php')) ?>" target="_blank">Uji chatbot ↗</a> <a class="btn" href="<?= e(url('staf/faq.php?baru=1')) ?>">+ Tambah FAQ</a></div>
</div>
<p class="hint">Chatbot menjawab <b>hanya</b> berdasarkan FAQ yang aktif. Tulis jawapan selengkap mungkin: syarat, langkah, tempoh dan pautan. Kata kunci membantu carian apabila FAQ banyak (cth: elaun, tuntutan, bayaran).</p>

<?php if ($edit !== null): ?>
<div class="card">
  <h2><?= $edit['id'] ? 'Sunting FAQ' : 'FAQ Baharu' ?></h2>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
    <input type="hidden" name="dari_soalan" value="<?= $dariSoalan ?>">
    <label class="req" for="soalan">Soalan</label>
    <input id="soalan" name="soalan" maxlength="500" value="<?= e($edit['soalan']) ?>" required>
    <label class="req" for="jawapan">Jawapan</label>
    <textarea id="jawapan" name="jawapan" maxlength="5000" class="tinggi" required><?= e($edit['jawapan']) ?></textarea>
    <div class="grid2">
      <div><label for="kata_kunci">Kata kunci (pilihan)</label><input id="kata_kunci" name="kata_kunci" maxlength="500" value="<?= e($edit['kata_kunci']) ?>" placeholder="dipisah koma"></div>
      <div><label for="kategori_id">Kategori berkaitan (pilihan)</label>
        <select id="kategori_id" name="kategori_id"><option value="">—</option>
          <?php foreach ($kategori as $k): ?><option value="<?= (int)$k['id'] ?>" <?= (int)$edit['kategori_id'] === (int)$k['id'] ? 'selected' : '' ?>><?= e($k['nama']) ?></option><?php endforeach; ?>
        </select></div>
    </div>
    <label class="chk"><input type="checkbox" name="aktif" value="1" <?= $edit['aktif'] ? 'checked' : '' ?>> Aktif (digunakan oleh chatbot)</label>
    <div class="acts mt"><button class="btn">Simpan</button><a class="btn sec" href="<?= e(url('staf/faq.php')) ?>">Batal</a></div>
  </form>
</div>
<?php endif; ?>

<form class="card filters" method="get">
  <div><label for="cari">Carian</label><input id="cari" name="cari" value="<?= e($cari) ?>"></div>
  <div><label>&nbsp;</label><button class="btn">Cari</button></div>
</form>

<div class="card p0"><div class="tbl"><table>
  <thead><tr><th>Soalan</th><th>Kategori</th><th>Guna</th><th>Status</th><th></th></tr></thead>
  <tbody>
    <?php if (!$senarai): ?><tr><td colspan="5" class="kosong">Belum ada FAQ. Tambah FAQ pertama supaya chatbot boleh menjawab.</td></tr><?php endif; ?>
    <?php foreach ($senarai as $f): ?>
      <tr>
        <td><b><?= e($f['soalan']) ?></b><div class="hint clamp"><?= e($f['jawapan']) ?></div></td>
        <td><?= e($f['kat'] ?? '—') ?></td>
        <td><?= (int)$f['bil_guna'] ?></td>
        <td><?= $f['aktif'] ? '<span class="badge b-Selesai">Aktif</span>' : '<span class="badge b-Dibatalkan">Tidak aktif</span>' ?></td>
        <td class="nowrap">
          <a class="btn sm sec" href="<?= e(url('staf/faq.php?edit=' . $f['id'])) ?>">Sunting</a>
          <form method="post" class="inline" data-confirm="Padam FAQ ini?"><?= csrf_field() ?><input type="hidden" name="aksi" value="padam"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="btn sm red">Padam</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table></div></div>
<?php bawah();

<?php
require __DIR__ . '/../../app/bootstrap.php';
perlu_staf(true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)post('id');
    try {
        if (post('aksi') === 'padam') {
            if ((int)val('SELECT COUNT(*) FROM tiket WHERE kategori_id = ?', [$id])) throw new RuntimeException('Kategori ini sudah mempunyai tiket. Nyahaktifkan sahaja.');
            q('DELETE FROM kategori WHERE id = ?', [$id]);
            flash('ok', 'Kategori dipadam.');
        } else {
            $nama = mb_substr(post('nama'), 0, 150);
            if ($nama === '') throw new RuntimeException('Nama kategori wajib diisi.');
            $medan = implode(',', array_intersect(array_keys(MEDAN), (array)($_POST['medan'] ?? [])));
            $v = [$nama, $medan, post('lampiran_wajib') === '1' ? 1 : 0, (int)post('pic_id') ?: null,
                  max(1, (int)post('sla_sasaran')), max(1, (int)post('sla_maks')), post('aktif') === '1' ? 1 : 0, (int)post('susunan')];
            if ($id) q('UPDATE kategori SET nama=?, medan_tambahan=?, lampiran_wajib=?, pic_id=?, sla_sasaran=?, sla_maks=?, aktif=?, susunan=? WHERE id=?', [...$v, $id]);
            else q('INSERT INTO kategori (nama, medan_tambahan, lampiran_wajib, pic_id, sla_sasaran, sla_maks, aktif, susunan) VALUES (?,?,?,?,?,?,?,?)', $v);
            flash('ok', 'Kategori disimpan.');
        }
    } catch (PDOException $e) {
        flash('err', 'Nama kategori sudah wujud.');
    } catch (RuntimeException $e) {
        flash('err', $e->getMessage());
    }
    redirect('staf/kategori.php');
}

$senarai = rows('SELECT k.*, s.nama AS pic_nama, (SELECT COUNT(*) FROM tiket t WHERE t.kategori_id = k.id) AS bil FROM kategori k LEFT JOIN staf s ON s.id = k.pic_id ORDER BY k.susunan, k.nama');
$staf = rows('SELECT id, nama FROM staf WHERE aktif = 1 ORDER BY nama');
$edit = get('edit') !== '' ? (row('SELECT * FROM kategori WHERE id = ?', [(int)get('edit')]) ?? null) : null;
if (get('baru')) $edit = ['id' => 0, 'nama' => '', 'medan_tambahan' => '', 'lampiran_wajib' => 0, 'pic_id' => null, 'sla_sasaran' => 5, 'sla_maks' => 7, 'aktif' => 1, 'susunan' => 50];

atas('Kategori', 'staf');
?>
<div class="row-between"><h1>Kategori Aduan</h1><a class="btn" href="<?= e(url('staf/kategori.php?baru=1')) ?>">+ Tambah Kategori</a></div>

<?php if ($edit): $m = medan_kategori($edit); ?>
<div class="card">
  <h2><?= $edit['id'] ? 'Sunting Kategori' : 'Kategori Baharu' ?></h2>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
    <label class="req" for="nama">Nama</label><input id="nama" name="nama" value="<?= e($edit['nama']) ?>" required>
    <label>Medan tambahan</label>
    <div class="choice">
      <?php foreach (MEDAN as $k => $d): ?><label><input type="checkbox" name="medan[]" value="<?= e($k) ?>" <?= in_array($k, $m, true) ? 'checked' : '' ?>> <?= e($d['label']) ?><?= !empty($d['peribadi']) ? ' <span class="tag">Sheets</span>' : '' ?></label><?php endforeach; ?>
    </div>
    <div class="grid2">
      <div><label for="pic_id">PIC lalai (agih automatik)</label>
        <select id="pic_id" name="pic_id"><option value="">— Tiada (status Baru) —</option>
          <?php foreach ($staf as $x): ?><option value="<?= (int)$x['id'] ?>" <?= (int)$edit['pic_id'] === (int)$x['id'] ? 'selected' : '' ?>><?= e($x['nama']) ?></option><?php endforeach; ?>
        </select></div>
      <div><label for="susunan">Susunan</label><input id="susunan" name="susunan" type="number" value="<?= (int)$edit['susunan'] ?>"></div>
      <div><label for="sla_sasaran">SLA sasaran (hari bekerja)</label><input id="sla_sasaran" name="sla_sasaran" type="number" min="1" value="<?= (int)$edit['sla_sasaran'] ?>"></div>
      <div><label for="sla_maks">SLA maksimum (hari bekerja)</label><input id="sla_maks" name="sla_maks" type="number" min="1" value="<?= (int)$edit['sla_maks'] ?>"></div>
    </div>
    <label class="chk"><input type="checkbox" name="lampiran_wajib" value="1" <?= $edit['lampiran_wajib'] ? 'checked' : '' ?>> Lampiran wajib</label>
    <label class="chk"><input type="checkbox" name="aktif" value="1" <?= $edit['aktif'] ? 'checked' : '' ?>> Aktif</label>
    <div class="acts mt"><button class="btn">Simpan</button><a class="btn sec" href="<?= e(url('staf/kategori.php')) ?>">Batal</a></div>
  </form>
</div>
<?php endif; ?>

<div class="card p0"><div class="tbl"><table>
  <thead><tr><th>Kategori</th><th>Medan tambahan</th><th>PIC lalai</th><th>SLA</th><th>Tiket</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($senarai as $k): ?>
    <tr>
      <td><b><?= e($k['nama']) ?></b><?= $k['lampiran_wajib'] ? '<div class="hint">Lampiran wajib</div>' : '' ?></td>
      <td><?= e(implode(', ', array_map(fn($x) => MEDAN[$x]['label'], medan_kategori($k))) ?: '—') ?></td>
      <td><?= e($k['pic_nama'] ?? '—') ?></td>
      <td><?= (int)$k['sla_sasaran'] ?>/<?= (int)$k['sla_maks'] ?></td>
      <td><?= (int)$k['bil'] ?></td>
      <td><?= $k['aktif'] ? 'Aktif' : 'Tidak aktif' ?></td>
      <td class="nowrap"><a class="btn sm sec" href="<?= e(url('staf/kategori.php?edit=' . $k['id'])) ?>">Sunting</a>
        <?php if (!(int)$k['bil']): ?><form method="post" class="inline" data-confirm="Padam kategori ini?"><?= csrf_field() ?><input type="hidden" name="aksi" value="padam"><input type="hidden" name="id" value="<?= (int)$k['id'] ?>"><button class="btn sm red">Padam</button></form><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div></div>
<?php bawah();

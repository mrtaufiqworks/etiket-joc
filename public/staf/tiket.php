<?php
require __DIR__ . '/../../app/bootstrap.php';
$s = perlu_staf();
$admin = adalah_admin($s);

$f = [
    'status' => isset($_GET['status']) ? get('status') : 'BUKA',
    'kategori' => (int)get('kategori'),
    'cari' => get('cari'),
    'semua' => $admin ? (get('semua') !== '0') : false,
];

$w = []; $p = [];
if (!$f['semua']) { $w[] = 't.pic_id = ?'; $p[] = $s['id']; }
if ($f['status'] === 'BUKA') { $w[] = 't.status IN (' . implode(',', array_fill(0, count(STATUS_BUKA), '?')) . ')'; array_push($p, ...STATUS_BUKA); }
elseif ($f['status'] !== '' && in_array($f['status'], STATUS_SEMUA, true)) { $w[] = 't.status = ?'; $p[] = $f['status']; }
if ($f['kategori']) { $w[] = 't.kategori_id = ?'; $p[] = $f['kategori']; }
$ralatCari = '';
if ($f['cari'] !== '') {
    $like = '%' . $f['cari'] . '%';
    $syarat = ['t.kod LIKE ?', 'p.emel LIKE ?', 'p.no_telefon LIKE ?', 't.keterangan LIKE ?'];
    array_push($p, $like, $like, '%' . normalize_telefon($f['cari']) . '%', $like);
    if (mb_strlen($f['cari']) >= 3) {
        try {
            $refs = (array)vault('cari', ['teks' => $f['cari']]);
            if ($refs) { $syarat[] = 'p.ref IN (' . implode(',', array_fill(0, count($refs), '?')) . ')'; array_push($p, ...$refs); }
        } catch (Throwable $e) { $ralatCari = 'Carian nama/no. matrik tidak tersedia sekarang (Vault).'; }
    }
    $w[] = '(' . implode(' OR ', $syarat) . ')';
}
$sql = 'SELECT t.*, p.ref, k.sla_sasaran, k.sla_maks, st.nama AS pic_nama
        FROM tiket t JOIN pelajar p ON p.id = t.pelajar_id
        LEFT JOIN kategori k ON k.id = t.kategori_id LEFT JOIN staf st ON st.id = t.pic_id'
     . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY t.tarikh_hantar DESC LIMIT 300';
$senarai = rows($sql, $p);
$pr = peribadi_banyak(array_column($senarai, 'ref'));
$kategori = rows('SELECT id, nama FROM kategori ORDER BY susunan, nama');

$ringkas = ringkasan_tiket_staf($s);
atas('Tiket', 'staf');
?>
<div id="semakAuto" hidden data-url="<?= e(url('staf/semak.php')) ?>" data-id="<?= $ringkas['id_akhir'] ?>" data-kemaskini="<?= e($ringkas['kemaskini']) ?>"></div>
<div class="alert info sticky" id="bannerBaru" hidden><span id="bannerTeks"></span> <a class="btn sm" href="">Muat semula</a></div>
<h1>Tiket</h1>
<form class="card filters" method="get">
  <div><label for="status">Status</label>
    <select id="status" name="status" data-auto-submit>
      <option value="BUKA" <?= $f['status'] === 'BUKA' ? 'selected' : '' ?>>Belum selesai</option>
      <option value="" <?= $f['status'] === '' ? 'selected' : '' ?>>Semua status</option>
      <?php foreach (STATUS_SEMUA as $st): ?><option <?= $f['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option><?php endforeach; ?>
    </select></div>
  <div><label for="kategori">Kategori</label>
    <select id="kategori" name="kategori" data-auto-submit><option value="">Semua kategori</option>
      <?php foreach ($kategori as $k): ?><option value="<?= (int)$k['id'] ?>" <?= $f['kategori'] === (int)$k['id'] ? 'selected' : '' ?>><?= e($k['nama']) ?></option><?php endforeach; ?>
    </select></div>
  <div><label for="cari">Carian</label><input id="cari" name="cari" value="<?= e($f['cari']) ?>" placeholder="ID tiket, nama, no. matrik, emel, telefon"></div>
  <?php if ($admin): ?>
  <div><label for="semua">Paparan</label><select id="semua" name="semua" data-auto-submit>
    <option value="1" <?= $f['semua'] ? 'selected' : '' ?>>Semua tiket</option><option value="0" <?= !$f['semua'] ? 'selected' : '' ?>>Tiket saya sahaja</option></select></div>
  <?php endif; ?>
  <div><label>&nbsp;</label><button class="btn">Tapis</button></div>
</form>
<?php if ($ralatCari): ?><div class="alert warn"><?= e($ralatCari) ?></div><?php endif; ?>

<div class="card p0"><div class="tbl"><table>
  <thead><tr><th>ID Tiket</th><th>Tarikh</th><th>Kategori</th><th>Nama / No.</th><th>Status</th><th>SLA</th><th>PIC</th></tr></thead>
  <tbody>
  <?php if (!$senarai): ?><tr><td colspan="7" class="kosong">Tiada tiket untuk tapisan ini.</td></tr><?php endif; ?>
  <?php foreach ($senarai as $t):
      $o = $pr[$t['ref']] ?? []; $sla = sla_status($t); $h = hari_bekerja($t['tarikh_hantar']); ?>
    <tr data-href="<?= e(url('staf/lihat.php?kod=' . urlencode($t['kod']))) ?>">
      <td><a href="<?= e(url('staf/lihat.php?kod=' . urlencode($t['kod']))) ?>"><b><?= e($t['kod']) ?></b></a></td>
      <td><?= e(fmt_tarikh($t['tarikh_hantar'])) ?></td>
      <td><?= e($t['kategori_nama']) ?></td>
      <td><?= e($o['Nama'] ?? '—') ?><div class="hint"><?= e(no_pengenalan($o)) ?></div></td>
      <td><?= lencana($t['status']) ?></td>
      <td><?php if ($sla): ?><span class="sla <?= e($sla) ?>"><?= ['ok' => 'Dalam SLA', 'amaran' => 'Hampiri SLA', 'lewat' => 'Lewat'][$sla] ?></span><div class="hint">hari ke-<?= $h ?></div><?php else: ?><span class="hint">-</span><?php endif; ?></td>
      <td><?= e($t['pic_nama'] ?? '-') ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div></div>
<div class="hint"><?= count($senarai) ?> tiket dipaparkan<?= count($senarai) >= 300 ? ' (had 300 — gunakan tapisan)' : '' ?>.</div>
<?php bawah();

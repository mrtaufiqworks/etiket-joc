<?php
require __DIR__ . '/../../app/bootstrap.php';
perlu_staf(true);
try { db()->exec(SQL_LOG_EMEL); } catch (Throwable $e) {}

// Hantar semula emel yang gagal
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $l = row('SELECT * FROM log_emel WHERE id = ?', [(int)post('id')]);
    if ($l && $l['boleh_ulang']) {
        $ok = hantar_emel($l['kepada'], $l['subjek'], $l['badan'], '', ['templat' => $l['templat'], 'kod_tiket' => $l['kod_tiket']]);
        flash($ok ? 'ok' : 'err', $ok ? 'Emel dihantar semula ke ' . $l['kepada'] . '.' : 'Emel masih gagal dihantar. Lihat rekod terbaharu untuk sebabnya.');
    }
    redirect('staf/emel.php');
}

$lihat = get('id') !== '' ? row('SELECT * FROM log_emel WHERE id = ?', [(int)get('id')]) : null;

$f = ['status' => get('status'), 'cari' => get('cari'), 'dari' => get('dari'), 'hingga' => get('hingga')];
$w = []; $p = [];
if (in_array($f['status'], ['dihantar', 'gagal'], true)) { $w[] = 'status = ?'; $p[] = $f['status']; }
if ($f['cari'] !== '') { $w[] = '(kepada LIKE ? OR subjek LIKE ? OR kod_tiket = ?)'; array_push($p, '%' . $f['cari'] . '%', '%' . $f['cari'] . '%', strtoupper($f['cari'])); }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['dari'])) { $w[] = 'masa >= ?'; $p[] = $f['dari'] . ' 00:00:00'; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['hingga'])) { $w[] = 'masa <= ?'; $p[] = $f['hingga'] . ' 23:59:59'; }
$senarai = rows('SELECT id, masa, kepada, subjek, templat, kod_tiket, oleh, status, ralat FROM log_emel'
    . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY id DESC LIMIT 300', $p);
$statistik = row("SELECT SUM(status = 'dihantar') AS ok, SUM(status = 'gagal') AS gagal FROM log_emel WHERE masa > NOW() - INTERVAL 1 DAY");

const LABEL_TEMPLAT = [
    'KOD_LOG_MASUK' => 'Kod log masuk', 'TIKET_DITERIMA' => 'Tiket diterima', 'TIKET_DIAGIHKAN' => 'Agihan kepada PIC',
    'KEMASKINI' => 'Kemas kini', 'PERLU_MAKLUMAT' => 'Perlu maklumat', 'SELESAI' => 'Selesai', 'PELAJAR_TAMBAH' => 'Pelajar tambah maklumat',
    'DIBUKA_SEMULA' => 'Dibuka semula', 'PERINGATAN_PIC' => 'Peringatan SLA (PIC)', 'PERINGATAN_ADMIN' => 'Amaran SLA (Admin)',
    'MANUAL' => 'Emel manual staf', 'MIGRASI_ID_BARU' => 'ID tiket baharu (migrasi)',
];
$label = fn(string $k) => LABEL_TEMPLAT[$k] ?? ($k ?: 'Lain-lain');

atas('Log Emel', 'staf');
?>
<h1>Log Emel</h1>
<p class="hint">Semua emel yang dihantar oleh sistem. Emel dihantar melalui SMTP, jadi ia tidak muncul dalam folder Sent peti mel.
"Dihantar" bermaksud pelayan emel telah menerimanya untuk penghantaran. Jika penerima melaporkan tidak menerima emel, minta mereka semak folder Spam.</p>

<div class="stats">
  <div class="stat"><div class="n"><?= (int)($statistik['ok'] ?? 0) ?></div><div class="l">Dihantar (24 jam)</div></div>
  <a class="stat red" href="<?= e(url('staf/emel.php?status=gagal')) ?>"><div class="n"><?= (int)($statistik['gagal'] ?? 0) ?></div><div class="l">Gagal (24 jam) →</div></a>
</div>

<?php if ($lihat): ?>
<div class="card">
  <div class="row-between"><h2><?= e($lihat['subjek']) ?></h2><a class="btn sm sec" href="<?= e(url('staf/emel.php')) ?>">Tutup</a></div>
  <div class="kv">
    <div>Masa</div><div><?= e(fmt_tarikh($lihat['masa'])) ?></div>
    <div>Kepada</div><div><?= e($lihat['kepada']) ?></div>
    <div>Jenis</div><div><?= e($label($lihat['templat'])) ?></div>
    <?php if ($lihat['kod_tiket']): ?><div>Tiket</div><div><a href="<?= e(url('staf/lihat.php?kod=' . urlencode($lihat['kod_tiket']))) ?>"><?= e($lihat['kod_tiket']) ?></a></div><?php endif; ?>
    <div>Oleh</div><div><?= e($lihat['oleh']) ?></div>
    <div>Status</div><div><?= $lihat['status'] === 'dihantar' ? '<span class="badge b-Selesai">Dihantar</span>' : '<span class="badge b-Perlu">Gagal</span>' ?></div>
    <?php if ($lihat['ralat']): ?><div>Sebab gagal</div><div class="pre"><?= e($lihat['ralat']) ?></div><?php endif; ?>
  </div>
  <div class="box"><?= e($lihat['badan']) ?></div>
  <?php if ($lihat['status'] === 'gagal' && $lihat['boleh_ulang']): ?>
    <form method="post" class="mt"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$lihat['id'] ?>"><button class="btn">Hantar Semula</button></form>
  <?php endif; ?>
</div>
<?php endif; ?>

<form class="card filters" method="get">
  <div><label for="status">Status</label><select id="status" name="status" data-auto-submit>
    <option value="">Semua</option><option value="dihantar" <?= $f['status'] === 'dihantar' ? 'selected' : '' ?>>Dihantar</option><option value="gagal" <?= $f['status'] === 'gagal' ? 'selected' : '' ?>>Gagal</option></select></div>
  <div><label for="cari">Carian</label><input id="cari" name="cari" value="<?= e($f['cari']) ?>" placeholder="Emel penerima, subjek atau ID tiket"></div>
  <div><label for="dari">Dari</label><input id="dari" name="dari" type="date" value="<?= e($f['dari']) ?>"></div>
  <div><label for="hingga">Hingga</label><input id="hingga" name="hingga" type="date" value="<?= e($f['hingga']) ?>"></div>
  <div><label>&nbsp;</label><button class="btn">Tapis</button></div>
</form>

<div class="card p0"><div class="tbl"><table>
  <thead><tr><th>Masa</th><th>Kepada</th><th>Subjek</th><th>Jenis</th><th>Tiket</th><th>Oleh</th><th>Status</th></tr></thead>
  <tbody>
  <?php if (!$senarai): ?><tr><td colspan="7" class="kosong">Tiada rekod emel.</td></tr><?php endif; ?>
  <?php foreach ($senarai as $l): ?>
    <tr data-href="<?= e(url('staf/emel.php?id=' . $l['id'] . ($f['status'] ? '&status=' . $f['status'] : ''))) ?>">
      <td class="nowrap"><?= e(fmt_tarikh($l['masa'])) ?></td>
      <td><?= e($l['kepada']) ?></td>
      <td><?= e($l['subjek']) ?><?php if ($l['ralat']): ?><div class="hint clamp"><?= e($l['ralat']) ?></div><?php endif; ?></td>
      <td><?= e($label($l['templat'])) ?></td>
      <td class="nowrap"><?= $l['kod_tiket'] ? '<a href="' . e(url('staf/lihat.php?kod=' . urlencode($l['kod_tiket']))) . '">' . e($l['kod_tiket']) . '</a>' : '—' ?></td>
      <td><?= e($l['oleh']) ?></td>
      <td><?= $l['status'] === 'dihantar' ? '<span class="badge b-Selesai">Dihantar</span>' : '<span class="badge b-Perlu">Gagal</span>' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div></div>
<div class="hint"><?= count($senarai) ?> rekod dipaparkan<?= count($senarai) >= 300 ? ' (had 300, gunakan tapisan)' : '' ?>. Rekod lebih setahun dipadam secara automatik.</div>
<?php bawah();

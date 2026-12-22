<?php
require __DIR__ . '/../../app/bootstrap.php';
perlu_staf(true);

$tiket = rows('SELECT t.status, t.kategori_nama, t.tarikh_hantar, t.tarikh_selesai, t.rating, k.sla_sasaran, k.sla_maks
               FROM tiket t LEFT JOIN kategori k ON k.id = t.kategori_id');
$ikutStatus = array_fill_keys(STATUS_SEMUA, 0);
$ikutKat = [];
$lewat = $amaran = $bilSelesai = $bilRating = 0; $jumHari = $jumRating = 0;
foreach ($tiket as $t) {
    $ikutStatus[$t['status']] = ($ikutStatus[$t['status']] ?? 0) + 1;
    $k = $t['kategori_nama'];
    $ikutKat[$k] ??= ['jumlah' => 0, 'buka' => 0];
    $ikutKat[$k]['jumlah']++;
    if (in_array($t['status'], STATUS_BUKA, true)) {
        $ikutKat[$k]['buka']++;
        $sla = sla_status($t);
        if ($sla === 'lewat') $lewat++; elseif ($sla === 'amaran') $amaran++;
    }
    if ($t['tarikh_selesai']) { $jumHari += hari_bekerja($t['tarikh_hantar'], $t['tarikh_selesai']); $bilSelesai++; }
    if ((int)$t['rating'] > 0) { $jumRating += (int)$t['rating']; $bilRating++; }
}
$buka = array_sum(array_intersect_key($ikutStatus, array_flip(STATUS_BUKA)));

// Chatbot (30 hari)
$chat = row("SELECT COUNT(DISTINCT c.id) AS sesi,
                    SUM(m.peranan = 'user') AS soalan,
                    SUM(m.peranan = 'bot' AND m.ada_jawapan = 1) AS dijawab,
                    SUM(m.peranan = 'bot' AND m.ada_jawapan = 0) AS tak_dijawab
             FROM chat_sesi c JOIN chat_mesej m ON m.chat_id = c.id
             WHERE c.dicipta > NOW() - INTERVAL 30 DAY");
$chatKeTiket = (int)val('SELECT COUNT(*) FROM chat_sesi WHERE tiket_id IS NOT NULL AND dicipta > NOW() - INTERVAL 30 DAY');
$soalanBaru = (int)val("SELECT COUNT(*) FROM soalan_tak_terjawab WHERE status = 'baru'");
$faqPopular = rows('SELECT soalan, bil_guna FROM faq WHERE aktif = 1 AND bil_guna > 0 ORDER BY bil_guna DESC LIMIT 5');

$ringkas = ringkasan_tiket_staf(perlu_staf(true));
atas('Dashboard', 'staf');
?>
<div id="semakAuto" hidden data-url="<?= e(url('staf/semak.php')) ?>" data-id="<?= $ringkas['id_akhir'] ?>" data-kemaskini="<?= e($ringkas['kemaskini']) ?>"></div>
<div class="alert info sticky" id="bannerBaru" hidden><span id="bannerTeks"></span> <a class="btn sm" href="">Muat semula</a></div>
<h1>Dashboard</h1>
<div class="stats">
  <div class="stat"><div class="n"><?= count($tiket) ?></div><div class="l">Jumlah tiket</div></div>
  <div class="stat"><div class="n"><?= $buka ?></div><div class="l">Belum selesai</div></div>
  <div class="stat amb"><div class="n"><?= $amaran ?></div><div class="l">Hampiri SLA</div></div>
  <div class="stat red"><div class="n"><?= $lewat ?></div><div class="l">Melebihi SLA</div></div>
  <div class="stat"><div class="n"><?= $bilSelesai ? round($jumHari / $bilSelesai, 1) : '-' ?></div><div class="l">Purata hari bekerja untuk selesai</div></div>
  <div class="stat"><div class="n"><?= $bilRating ? round($jumRating / $bilRating, 1) . ' ★' : '-' ?></div><div class="l">Purata rating</div></div>
</div>

<h2>Pembantu maya (30 hari)</h2>
<div class="stats">
  <div class="stat"><div class="n"><?= (int)($chat['sesi'] ?? 0) ?></div><div class="l">Sesi chat</div></div>
  <div class="stat"><div class="n"><?= (int)($chat['soalan'] ?? 0) ?></div><div class="l">Soalan ditanya</div></div>
  <div class="stat"><div class="n"><?= (int)($chat['dijawab'] ?? 0) ?></div><div class="l">Dijawab dari FAQ</div></div>
  <div class="stat amb"><div class="n"><?= (int)($chat['tak_dijawab'] ?? 0) ?></div><div class="l">Tidak dapat dijawab</div></div>
  <div class="stat"><div class="n"><?= $chatKeTiket ?></div><div class="l">Chat yang jadi tiket</div></div>
  <a class="stat red" href="<?= e(url('staf/soalan.php')) ?>"><div class="n"><?= $soalanBaru ?></div><div class="l">Soalan baharu untuk disemak →</div></a>
</div>

<div class="grid2">
  <div class="card p0"><table><thead><tr><th>Status</th><th>Bilangan</th></tr></thead><tbody>
    <?php foreach ($ikutStatus as $st => $n): ?><tr><td><?= lencana($st) ?></td><td><?= $n ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <div class="card p0"><table><thead><tr><th>Kategori</th><th>Jumlah</th><th>Belum selesai</th></tr></thead><tbody>
    <?php foreach ($ikutKat as $k => $v): ?><tr><td><?= e($k) ?></td><td><?= $v['jumlah'] ?></td><td><?= $v['buka'] ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</div>
<?php if ($faqPopular): ?>
<div class="card p0 mt"><table><thead><tr><th>FAQ paling kerap digunakan</th><th>Kali</th></tr></thead><tbody>
  <?php foreach ($faqPopular as $f): ?><tr><td><?= e($f['soalan']) ?></td><td><?= (int)$f['bil_guna'] ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif;
bawah();

<?php
/**
 * Pindah data dari sistem lama (Google Sheets: Aduan, Log, Pengguna, Kategori) ke sistem baharu.
 * Selamat dijalankan semula: tiket yang ID-nya sudah wujud akan dilangkau.
 * Data peribadi (Nama, No. Matrik/Staf, No. IC) ditulis ke Sheets "Pelajar" melalui Vault.
 */
require __DIR__ . '/../../app/bootstrap.php';
perlu_staf(true);
set_time_limit(300);

function tarikh_iso($v): ?string {
    if ($v === null || $v === '') return null;
    try { return (new DateTime((string)$v))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s'); }
    catch (Throwable $e) { return null; }
}
function drive_id(string $url): string { return preg_match('~/d/([\w-]+)|[?&]id=([\w-]+)~', $url, $m) ? ($m[1] ?: $m[2]) : ''; }

$hasil = null; $ralat = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $d = (array)vault('eksportLama', [], 120);
        $aduan = (array)($d['aduan'] ?? []);
        // Tiket sedia ada: kod => masa hantar. Tiket lama yang pernah dipindahkan dengan ID baharu: "IDLama|masa".
        $sedia = [];
        foreach (rows('SELECT kod, tarikh_hantar FROM tiket') as $t) $sedia[$t['kod']] = strtotime((string)$t['tarikh_hantar']);
        $sudahLama = [];
        foreach (rows("SELECT nilai FROM tiket_medan WHERE kunci = 'IDLama'") as $m) $sudahLama[$m['nilai']] = true;

        // Kelaskan setiap tiket lama: 'langkau' (sudah ada), 'baru' (ID bebas) atau 'konflik' (ID sudah dipakai tiket lain)
        $baru = []; $konflik = [];
        foreach ($aduan as $r) {
            $kod = strtoupper(str($r['IDTiket'] ?? ''));
            if ($kod === '') continue;
            $masa = strtotime((string)tarikh_iso($r['TarikhHantar'] ?? null));
            if (!isset($sedia[$kod])) { $baru[] = $r; continue; }
            if (abs($sedia[$kod] - $masa) <= 120) continue;                       // tiket yang sama
            if (isset($sudahLama[$kod . '|' . date('Y-m-d H:i', $masa)])) continue; // pernah dipindahkan dengan ID baharu
            $r['_konflik'] = true; $konflik[] = $r; $baru[] = $r;
        }

        if (post('aksi') === 'pratonton') {
            $hasil = ['pratonton' => true, 'aduan' => count($aduan), 'baru' => count($baru), 'log' => count((array)($d['log'] ?? [])),
                      'pengguna' => count((array)($d['pengguna'] ?? [])), 'kategori' => count((array)($d['kategori'] ?? [])),
                      'konflik' => array_map(fn($r) => strtoupper(str($r['IDTiket'])), $konflik)];
        } else {
            db()->beginTransaction();
            // Staf (tanpa kata laluan — Admin jana kata laluan sementara kemudian)
            foreach ((array)($d['pengguna'] ?? []) as $u) {
                $emel = strtolower(str($u['Emel'] ?? ''));
                if (!emel_sah($emel)) continue;
                $aktif = in_array(strtolower(str($u['Aktif'] ?? '')), ['', 'ya', 'true', '1'], true) ? 1 : 0;
                q('INSERT IGNORE INTO staf (emel, nama, peranan, aktif, perlu_tukar) VALUES (?,?,?,?,1)',
                    [$emel, str($u['Nama'] ?? '') ?: $emel, stripos(str($u['Peranan'] ?? ''), 'admin') !== false ? 'admin' : 'pic', $aktif]);
            }
            $stafId = [];
            foreach (rows('SELECT id, emel FROM staf') as $s) $stafId[$s['emel']] = (int)$s['id'];

            // Kategori
            foreach ((array)($d['kategori'] ?? []) as $i => $k) {
                $nama = str($k['Kategori'] ?? '');
                if ($nama === '') continue;
                q('INSERT IGNORE INTO kategori (nama, medan_tambahan, lampiran_wajib, pic_id, sla_sasaran, sla_maks, aktif, susunan) VALUES (?,?,?,?,?,?,?,?)', [
                    $nama, str($k['MedanTambahan'] ?? ''), strtolower(str($k['LampiranWajib'] ?? '')) === 'ya' ? 1 : 0,
                    $stafId[strtolower(str($k['PICLalai'] ?? ''))] ?? null, (int)($k['SLA_Sasaran'] ?? 5) ?: 5, (int)($k['SLA_Maks'] ?? 7) ?: 7,
                    in_array(strtolower(str($k['Aktif'] ?? '')), ['', 'ya', 'true'], true) ? 1 : 0, $i + 1]);
            }
            $katId = [];
            foreach (rows('SELECT id, nama FROM kategori') as $k) $katId[$k['nama']] = (int)$k['id'];

            // Tiket (paling lama dahulu supaya data peribadi terkini menang)
            usort($baru, fn($a, $b) => strcmp((string)($a['TarikhHantar'] ?? ''), (string)($b['TarikhHantar'] ?? '')));
            $peribadiRef = []; $tiketId = []; $bilPelajarBaru = 0; $tukarId = [];
            $nomborMaks = [];   // tahun => nombor tertinggi (termasuk yang dimasukkan dalam larian ini)
            foreach (array_keys($sedia) as $k) if (preg_match('/^JOC-(\d{4})-(\d+)$/', $k, $m)) $nomborMaks[$m[1]] = max($nomborMaks[$m[1]] ?? 0, (int)$m[2]);
            foreach ($baru as $r) {
                $kodLama = strtoupper(str($r['IDTiket']));
                $kod = $kodLama;
                if (!empty($r['_konflik'])) {   // ID sudah dipakai — beri ID baharu
                    $thn = preg_match('/^JOC-(\d{4})-/', $kodLama, $m) ? $m[1] : date('Y');
                    $nomborMaks[$thn] = ($nomborMaks[$thn] ?? 0) + 1;
                    $kod = sprintf('JOC-%s-%04d', $thn, $nomborMaks[$thn]);
                } elseif (preg_match('/^JOC-(\d{4})-(\d+)$/', $kod, $m)) {
                    $nomborMaks[$m[1]] = max($nomborMaks[$m[1]] ?? 0, (int)$m[2]);
                }
                $tel = normalize_telefon($r['NoTelefon'] ?? '');
                if (!telefon_sah($tel)) $tel = 'X' . preg_replace('/\D/', '', $kod);
                $p = row('SELECT id, ref FROM pelajar WHERE no_telefon = ?', [$tel]);
                if (!$p) {
                    q('INSERT INTO pelajar (ref, no_telefon, emel, emel_sah, profil_lengkap) VALUES (?,?,?,0,1)', [rawak(10), $tel, strtolower(str($r['Emel'] ?? ''))]);
                    $p = row('SELECT id, ref FROM pelajar WHERE id = ?', [insert_id()]);
                    $bilPelajarBaru++;
                } elseif (str($r['Emel'] ?? '') !== '') {
                    q('UPDATE pelajar SET emel = ? WHERE id = ? AND emel_sah = 0', [strtolower(str($r['Emel'])), $p['id']]);
                }
                $pr = ['Nama' => str($r['Nama'] ?? ''), 'Jenis' => 'Pelajar', 'NoMatrik' => strtoupper(str($r['NoMatrik'] ?? ''))];
                if (str($r['NoIC'] ?? '') !== '') $pr['NoIC'] = str_pad(preg_replace('/\D/', '', (string)$r['NoIC']), 12, '0', STR_PAD_LEFT);
                $peribadiRef[$p['ref']] = array_merge($peribadiRef[$p['ref']] ?? [], array_filter($pr, fn($v) => $v !== ''));

                $status = in_array(str($r['Status'] ?? ''), STATUS_SEMUA, true) ? str($r['Status']) : S_BARU;
                $katNama = str($r['Kategori'] ?? '') ?: 'Lain-lain Aduan';
                q('INSERT INTO tiket (kod, pelajar_id, kategori_id, kategori_nama, keterangan, status, pic_id, catatan_pelajar, rating, maklum_balas, tarikh_hantar, tarikh_kemaskini, tarikh_selesai)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', [
                    $kod, $p['id'], $katId[$katNama] ?? null, $katNama, str($r['Keterangan'] ?? '') ?: '-', $status,
                    $stafId[strtolower(str($r['PIC'] ?? ''))] ?? null, str($r['CatatanPelajar'] ?? '') ?: null,
                    (int)($r['Rating'] ?? 0) ?: null, str($r['MaklumBalas'] ?? '') ?: null,
                    tarikh_iso($r['TarikhHantar'] ?? null) ?? date('Y-m-d H:i:s'),
                    tarikh_iso($r['TarikhKemaskini'] ?? null) ?? tarikh_iso($r['TarikhHantar'] ?? null) ?? date('Y-m-d H:i:s'),
                    tarikh_iso($r['TarikhSelesai'] ?? null)]);
                $id = insert_id();
                $tiketId[$kodLama] = $id;
                if ($kod !== $kodLama) {
                    $masaLama = date('Y-m-d H:i', strtotime((string)tarikh_iso($r['TarikhHantar'] ?? null)));
                    q('INSERT INTO tiket_medan (tiket_id, kunci, nilai) VALUES (?,?,?)', [$id, 'IDLama', $kodLama . '|' . $masaLama]);
                    log_tiket($id, 'Dipindahkan dari sistem lama dengan ID baharu (ID asal ' . $kodLama . ')', '', '', 'Sistem');
                    $tukarId[] = ['lama' => $kodLama, 'baru' => $kod, 'emel' => strtolower(str($r['Emel'] ?? '')), 'nama' => str($r['Nama'] ?? '')];
                }
                foreach (['EmelAlFateh', 'TarikhMohonIklan', 'NamaMajikan'] as $k) {
                    $v = str($r[$k] ?? '');
                    if ($k === 'TarikhMohonIklan' && $v !== '') $v = substr((string)tarikh_iso($v), 0, 10) ?: $v;
                    if ($v !== '') q('INSERT INTO tiket_medan (tiket_id, kunci, nilai) VALUES (?,?,?)', [$id, $k, mb_substr($v, 0, 255)]);
                }
                foreach (array_filter(array_map('trim', explode("\n", (string)($r['Lampiran'] ?? '')))) as $i => $u) {
                    q('INSERT INTO lampiran (tiket_id, drive_id, url, nama, oleh) VALUES (?,?,?,?,?)', [$id, drive_id($u), $u, 'Lampiran ' . ($i + 1), 'pelajar']);
                }
            }

            // Log
            $bilLog = 0;
            foreach ((array)($d['log'] ?? []) as $l) {
                $kod = strtoupper(str($l['IDTiket'] ?? ''));
                if (!isset($tiketId[$kod])) continue;
                q('INSERT INTO log_tiket (tiket_id, masa, tindakan, status_lama, status_baru, oleh, catatan, paparan, emel_dihantar) VALUES (?,?,?,?,?,?,?,?,?)', [
                    $tiketId[$kod], tarikh_iso($l['Masa'] ?? null) ?? date('Y-m-d H:i:s'), mb_substr(str($l['Tindakan'] ?? ''), 0, 255) ?: '-',
                    str($l['StatusLama'] ?? ''), str($l['StatusBaru'] ?? ''), mb_substr(str($l['Oleh'] ?? ''), 0, 190), str($l['Catatan'] ?? ''),
                    str($l['Paparan'] ?? '') === 'Dalaman' ? 'Dalaman' : 'Awam', strtolower(str($l['EmelDihantar'] ?? '')) === 'ya' ? 1 : 0]);
                $bilLog++;
            }

            // Data peribadi ke Sheets (jika gagal, semua perubahan MySQL dibatalkan)
            $rekod = [];
            foreach ($peribadiRef as $ref => $data) $rekod[] = ['ref' => $ref, 'data' => $data];
            foreach (array_chunk($rekod, 200) as $c) vault('simpanBanyak', ['rekod' => $c], 120);

            q('DELETE FROM kiraan_tiket');   // dikira semula dari ID tiket tertinggi
            db()->commit();

            // Maklumkan pengadu yang ID tiketnya bertukar
            foreach ($tukarId as $x) {
                if (!emel_sah($x['emel'])) continue;
                hantar_emel($x['emel'], '[' . $x['baru'] . '] ID tiket anda telah dikemas kini',
                    "Assalamualaikum dan salam sejahtera {$x['nama']},\n\nSistem e-Tiket telah berpindah ke " . url('') . ".\n"
                    . "Aduan anda dengan ID {$x['lama']} kini menggunakan ID baharu: {$x['baru']}.\n\n"
                    . "Log masuk dengan no. telefon anda untuk menyemak status:\n" . url('tiket.php?kod=' . urlencode($x['baru']))
                    . "\n\nTerima kasih.\n" . tetapan('NAMA_SISTEM', 'MySiswa@JoC'), '', ['templat' => 'MIGRASI_ID_BARU', 'kod_tiket' => $x['baru']]);
            }
            $hasil = ['tiket' => count($tiketId), 'pelajar' => $bilPelajarBaru, 'log' => $bilLog, 'peribadi' => count($rekod), 'tukar' => $tukarId];
        }
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        $ralat = $e->getMessage();
    }
}

atas('Migrasi Data Lama', 'staf');
?>
<h1>Migrasi Data Lama</h1>
<div class="card">
  <p>Pindahkan tiket, log, staf dan kategori daripada Google Sheets sistem lama ke sistem baharu. Tiket yang sudah wujud akan dilangkau, jadi migrasi selamat dijalankan semula.</p>
  <ul class="hint">
    <li>Staf lama dicipta <b>tanpa kata laluan</b>. Jana kata laluan sementara untuk setiap staf di halaman Staf.</li>
    <li>Medan lama "No. Matrik/Staf" disimpan sebagai No. Matrik (sistem lama tidak membezakannya).</li>
    <li>Pengguna lama perlu log masuk sekali dengan no. telefon. Kod OTP dihantar ke emel dalam tiket terakhir mereka.</li>
    <li>Pautan lampiran Drive lama dikekalkan.</li>
    <li>Jika ID tiket lama sudah dipakai oleh tiket di sistem baharu, tiket lama diberi ID baharu dan pengadu dimaklumkan melalui emel.</li>
    <li><b>Tutup borang lama di Google Sites</b> supaya aduan baharu tidak lagi masuk ke Sheets lama.</li>
  </ul>
  <?php if ($ralat): ?><div class="alert err"><?= e($ralat) ?></div><?php endif; ?>
  <?php if ($hasil && !empty($hasil['pratonton'])): ?>
    <div class="alert info">Ditemui <?= $hasil['aduan'] ?> tiket (<?= $hasil['baru'] ?> belum dipindahkan), <?= $hasil['log'] ?> log, <?= $hasil['pengguna'] ?> staf, <?= $hasil['kategori'] ?> kategori.
      <?php if ($hasil['konflik']): ?><br><b><?= count($hasil['konflik']) ?> tiket lama</b> menggunakan ID yang sudah dipakai oleh tiket di sistem baharu (<?= e(implode(', ', $hasil['konflik'])) ?>). Tiket ini akan diberi ID baharu, dan pengadu akan dimaklumkan melalui emel.<?php endif; ?></div>
  <?php elseif ($hasil): ?>
    <div class="alert ok">Selesai: <?= $hasil['tiket'] ?> tiket, <?= $hasil['pelajar'] ?> pengguna baharu, <?= $hasil['log'] ?> log, <?= $hasil['peribadi'] ?> rekod peribadi ke Sheets.
      <?php foreach ($hasil['tukar'] as $x): ?><br><?= e($x['lama']) ?> (sistem lama) → <a href="<?= e(url('staf/lihat.php?kod=' . urlencode($x['baru']))) ?>"><?= e($x['baru']) ?></a><?php endforeach; ?></div>
  <?php endif; ?>
  <div class="acts">
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="aksi" value="pratonton"><button class="btn sec" data-loading="Membaca data lama…">1. Pratonton</button></form>
    <form method="post" class="inline" data-confirm="Mulakan migrasi sekarang?"><?= csrf_field() ?><input type="hidden" name="aksi" value="jalan"><button class="btn" data-loading="Memindahkan data… jangan tutup halaman">2. Jalankan Migrasi</button></form>
  </div>
</div>
<?php bawah();

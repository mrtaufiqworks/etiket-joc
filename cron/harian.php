<?php
/**
 * Cron harian. Tetapkan dalam cPanel > Cron Jobs (cth setiap hari 8:00 pagi):
 *   /usr/local/bin/php /home/USER/etiketjoc/cron/harian.php
 * Tugas:
 *   1. Tutup automatik tiket "Selesai" lebih 7 hari tanpa maklum balas
 *   2. Peringatan SLA kepada PIC dan Admin (hari bekerja sahaja)
 *   3. Bersihkan data sementara (OTP, had kadar, cache jawapan, chat lama)
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI sahaja.'); }
require __DIR__ . '/../app/bootstrap.php';

$log = fn(string $m) => print(date('Y-m-d H:i:s') . ' ' . $m . PHP_EOL);

// 1. Tutup automatik
$tutup = rows("SELECT id, kod FROM tiket WHERE status = ? AND tarikh_selesai IS NOT NULL AND tarikh_selesai <= NOW() - INTERVAL 7 DAY", [S_SELESAI]);
foreach ($tutup as $t) {
    q('UPDATE tiket SET status = ?, tarikh_kemaskini = NOW() WHERE id = ?', [S_TUTUP, $t['id']]);
    log_tiket((int)$t['id'], 'Ditutup automatik (7 hari tanpa maklum balas)', S_SELESAI, S_TUTUP, 'Sistem');
}
$log(count($tutup) . ' tiket ditutup automatik.');

// 2. Peringatan SLA (Isnin–Jumaat)
if ((int)date('N') <= 5) {
    $buka = rows('SELECT t.kod, t.kategori_nama, t.status, t.tarikh_hantar, s.emel AS pic_emel, s.nama AS pic_nama,
                         COALESCE(k.sla_sasaran, 5) AS sla_sasaran, COALESCE(k.sla_maks, 7) AS sla_maks
                  FROM tiket t LEFT JOIN staf s ON s.id = t.pic_id LEFT JOIN kategori k ON k.id = t.kategori_id
                  WHERE t.status IN (?, ?, ?)', [S_BARU, S_DIAGIH, S_TINDAKAN]);
    $perPic = []; $lewat = [];
    $admin = tetapan('EMEL_ADMIN');
    foreach ($buka as $t) {
        $h = hari_bekerja($t['tarikh_hantar']);
        $baris = $t['kod'] . ' | ' . $t['kategori_nama'] . ' | ' . $t['status'] . ' | hari bekerja ke-' . $h;
        if ($h >= (int)$t['sla_sasaran']) $perPic[$t['pic_emel'] ?: $admin][] = $baris;
        if ($h > (int)$t['sla_maks']) $lewat[] = $baris . ' | PIC: ' . ($t['pic_nama'] ?: '-');
    }
    foreach ($perPic as $emel => $senarai) {
        if ($emel) hantar_templat('PERINGATAN_PIC', $emel, ['Bilangan' => count($senarai), 'Senarai' => implode("\n", $senarai)]);
    }
    if ($lewat && $admin) hantar_templat('PERINGATAN_ADMIN', $admin, ['Bilangan' => count($lewat), 'Senarai' => implode("\n", $lewat)]);
    $log(count($perPic) . ' emel peringatan PIC, ' . count($lewat) . ' tiket melebihi SLA.');
}

// 3. Pembersihan
q('DELETE FROM otp WHERE dicipta < NOW() - INTERVAL 1 DAY');
q('DELETE FROM had_kadar WHERE masa < NOW() - INTERVAL 1 DAY');
q('DELETE FROM cache_jawapan WHERE masa < NOW() - INTERVAL 30 DAY');
q('DELETE FROM chat_sesi WHERE dicipta < NOW() - INTERVAL 180 DAY AND tiket_id IS NULL');
try { q('DELETE FROM log_emel WHERE masa < NOW() - INTERVAL 365 DAY'); } catch (Throwable $e) {}
$log('Pembersihan selesai.');

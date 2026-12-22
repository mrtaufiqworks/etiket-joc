<?php
/**
 * ZZ: Isi pangkalan data zz_etiketjoc dengan DATA DUMMY untuk demo localhost.
 * Dijalankan oleh zz_setup.bat (selepas sql/schema.sql diimport). Semua nama/no. telefon/emel adalah rekaan.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/app/bootstrap.php';

$KL = 'Demo-eTiket-2027';
db()->exec(SQL_LOG_EMEL);

// ---- Staf
$staf = [
    ['admin@demo.local', 'ADMIN DEMO', 'admin'],
    ['pic.hep@demo.local', 'PN. SITI AMINAH (PIC DEMO)', 'pic'],
    ['pic.akademik@demo.local', 'EN. FARID HAKIMI (PIC DEMO)', 'pic'],
];
$idStaf = [];
foreach ($staf as [$e, $n, $p]) {
    q('INSERT INTO staf (emel, nama, peranan, kata_laluan, perlu_tukar, aktif) VALUES (?,?,?,?,0,1)', [$e, $n, $p, password_hash($KL, PASSWORD_DEFAULT)]);
    $idStaf[$e] = insert_id();
}
q('UPDATE kategori SET pic_id = ? WHERE nama IN (?, ?)', [$idStaf['pic.akademik@demo.local'], 'Tiada Enrolmen di MyMoHES', 'Tuntutan Elaun']);
q('UPDATE kategori SET pic_id = ? WHERE nama IN (?, ?)', [$idStaf['pic.hep@demo.local'], 'Mohon Kelulusan Iklan', 'Tolak Tawaran Latihan']);
simpan_tetapan('EMEL_ADMIN', 'admin@demo.local');

// ---- Templat emel
$templat = [
    'KOD_LOG_MASUK'   => ['Kod log masuk {{NamaSistem}}: {{Kod}}', "Kod log masuk anda ialah {{Kod}}.\nKod sah selama {{Minit}} minit.\n\n(Emel DEMO localhost)"],
    'TIKET_DITERIMA'  => ['Tiket {{IDTiket}} diterima', "Salam {{Nama}},\n\nTiket {{IDTiket}} ({{Kategori}}) telah diterima.\nSemak status: {{Link}}"],
    'TIKET_DIAGIHKAN' => ['Tiket baharu diagihkan: {{IDTiket}}', "Tiket {{IDTiket}} ({{Kategori}}) diagihkan kepada anda.\n{{LinkStaf}}"],
    'PELAJAR_TAMBAH'  => ['Maklumat tambahan untuk {{IDTiket}}', "Pelajar telah menambah maklumat bagi tiket {{IDTiket}}.\n{{LinkStaf}}"],
    'DIBUKA_SEMULA'   => ['Tiket {{IDTiket}} dibuka semula', "Tiket {{IDTiket}} telah dibuka semula oleh pelajar.\n{{LinkStaf}}"],
];
foreach ($templat as $k => [$s, $b]) q('INSERT INTO templat_emel (kod, subjek, badan) VALUES (?,?,?) ON DUPLICATE KEY UPDATE subjek=VALUES(subjek), badan=VALUES(badan)', [$k, $s, $b]);

// ---- Pelajar dummy (data peribadi ke vault tempatan JSON)
$nama = ['AHMAD DANIAL BIN DEMO', 'NUR AISYAH BINTI CONTOH', 'MUHAMMAD HAZIQ BIN UJIAN', 'SITI NURHALIZA BINTI SAMPEL', 'LEE WEI MING', 'KAVITHA A/P RAJAN'];
$vaultFail = (string)config('vault.local');
$vault = [];
$idPelajar = [];
foreach ($nama as $i => $n) {
    $ref = rawak(10);
    $tel = '6011' . str_pad((string)(1000000 + $i * 1111), 7, '0', STR_PAD_LEFT);
    q('INSERT INTO pelajar (ref, no_telefon, emel, emel_sah, profil_lengkap) VALUES (?,?,?,1,1)', [$ref, $tel, 'pelajar' . ($i + 1) . '@demo.local']);
    $idPelajar[] = [insert_id(), $tel];
    $vault[$ref] = ['Nama' => $n, 'Jenis' => 'Pelajar', 'NoMatrik' => 'DEMO' . (24000 + $i), 'NoStaf' => '', 'NoIC' => '', 'Dikemaskini' => date('c')];
}
file_put_contents($vaultFail, json_encode($vault, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

// ---- Tiket dummy
$kat = [];
foreach (rows('SELECT id, nama, pic_id FROM kategori') as $k) $kat[$k['nama']] = $k;
$contoh = [
    ['Tiada Enrolmen di MyMoHES', 'Nama saya tiada dalam senarai enrolmen MyMoHES semester ini.', S_TINDAKAN, 0],
    ['Mohon Kelulusan Iklan', 'Mohon kelulusan untuk iklan program kelab di papan kenyataan.', S_DIAGIH, 1],
    ['Tuntutan Elaun', 'Elaun latihan industri bulan lepas belum diterima.', S_SELESAI, 2],
    ['Lain-lain Aduan', 'Lampu koridor blok asrama tidak berfungsi.', S_BARU, 3],
    ['Tolak Tawaran Latihan', 'Saya ingin menolak tawaran latihan kerana sudah mendapat tempat lain.', S_PERLU, 4],
    ['Lain-lain Aduan', 'Wi-Fi di perpustakaan sering terputus.', S_TUTUP, 5],
    ['Tuntutan Elaun', 'Tuntutan elaun perjalanan pertandingan inter-varsiti.', S_TINDAKAN, 0],
];
$tahun = (int)date('Y');
foreach ($contoh as $i => [$kn, $ket, $status, $pi]) {
    $k = $kat[$kn];
    $kod = sprintf('JOC-%d-%04d', $tahun, $i + 1);
    $hari = 14 - $i * 2;
    q("INSERT INTO tiket (kod, pelajar_id, kategori_id, kategori_nama, keterangan, status, pic_id, tarikh_hantar, tarikh_kemaskini, tarikh_selesai, rating)
       VALUES (?,?,?,?,?,?,?, NOW() - INTERVAL ? DAY, NOW() - INTERVAL ? DAY, ?, ?)",
        [$kod, $idPelajar[$pi][0], $k['id'], $kn, $ket, $status, $k['pic_id'], $hari, max(0, $hari - 1),
         in_array($status, [S_SELESAI, S_TUTUP], true) ? date('Y-m-d H:i:s', strtotime('-' . max(0, $hari - 2) . ' days')) : null,
         $status === S_SELESAI ? 5 : null]);
    $tid = insert_id();
    if ($kn === 'Mohon Kelulusan Iklan') q('INSERT INTO tiket_medan (tiket_id, kunci, nilai) VALUES (?,?,?)', [$tid, 'TarikhMohonIklan', date('Y-m-d', strtotime("-$hari days"))]);
    if ($kn === 'Tolak Tawaran Latihan') q('INSERT INTO tiket_medan (tiket_id, kunci, nilai) VALUES (?,?,?)', [$tid, 'NamaMajikan', 'SYARIKAT CONTOH SDN BHD']);
    log_tiket($tid, 'Tiket dihantar', '', S_BARU, 'pelajar');
    if ($status !== S_BARU) log_tiket($tid, 'Status dikemaskini', S_BARU, $status, 'pic.hep@demo.local', 'Catatan demo.');
}
q('INSERT INTO kiraan_tiket (tahun, nombor) VALUES (?, ?) ON DUPLICATE KEY UPDATE nombor = VALUES(nombor)', [$tahun, count($contoh)]);

// ---- FAQ dummy
$faq = [
    ['Bagaimana menyemak status tiket saya?', 'Log masuk dan buka menu "Tiket Saya". Status dikemaskini setiap kali staf mengambil tindakan.', 'status tiket semak'],
    ['Berapa lama tiket diselesaikan?', 'Sasaran penyelesaian ialah 5 hari bekerja, maksimum 7 hari bekerja.', 'tempoh lama sla'],
    ['Bila elaun latihan industri dibayar?', 'Elaun dibayar sebelum 15 haribulan bulan berikutnya selepas borang lengkap diterima.', 'elaun bayaran latihan'],
    ['Bagaimana memohon kelulusan iklan?', 'Pilih kategori "Mohon Kelulusan Iklan" dan nyatakan tarikh iklan dipasang.', 'iklan poster kelulusan'],
];
foreach ($faq as [$s, $j, $kk]) q('INSERT INTO faq (soalan, jawapan, kata_kunci) VALUES (?,?,?)', [$s, $j, $kk]);

echo "Data dummy eTiketJoC siap.\n";
echo "  Staf admin : admin@demo.local / $KL\n";
echo "  Staf PIC   : pic.hep@demo.local / $KL\n";
echo "  Pelajar    : no. telefon {$idPelajar[0][1]} (kod OTP ditulis dalam app\\zz-emel-demo.log)\n";

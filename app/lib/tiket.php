<?php
declare(strict_types=1);

const S_BARU = 'Baru', S_DIAGIH = 'Diagihkan', S_TINDAKAN = 'Dalam Tindakan', S_PERLU = 'Perlu Maklumat Tambahan',
      S_SELESAI = 'Selesai', S_TUTUP = 'Ditutup', S_BATAL = 'Dibatalkan';
const STATUS_SEMUA = [S_BARU, S_DIAGIH, S_TINDAKAN, S_PERLU, S_SELESAI, S_TUTUP, S_BATAL];
const STATUS_BUKA  = [S_BARU, S_DIAGIH, S_TINDAKAN, S_PERLU];
const STATUS_STAF  = [S_DIAGIH, S_TINDAKAN, S_PERLU, S_SELESAI, S_TUTUP, S_BATAL];

/** Medan tambahan yang boleh dipilih untuk kategori. 'peribadi' => disimpan dalam Sheets. */
const MEDAN = [
    'NoIC'             => ['label' => 'No. Kad Pengenalan', 'type' => 'text', 'placeholder' => 'cth: 990101145678', 'hint' => '12 digit, tanpa sengkang', 'peribadi' => true],
    'EmelAlFateh'      => ['label' => 'Emel Al Fateh', 'type' => 'email', 'placeholder' => 'nama@contoh.com', 'hint' => ''],
    'TarikhMohonIklan' => ['label' => 'Tarikh Mohon Iklan', 'type' => 'date', 'placeholder' => '', 'hint' => ''],
    'NamaMajikan'      => ['label' => 'Nama Majikan Sebelum Ini', 'type' => 'text', 'placeholder' => 'Syarikat yang menawarkan kerja', 'hint' => ''],
];

function kategori_aktif(): array { return rows('SELECT * FROM kategori WHERE aktif = 1 ORDER BY susunan, nama'); }
function medan_kategori(array $k): array {
    return array_values(array_filter(array_map('trim', explode(',', (string)$k['medan_tambahan'])), fn($x) => isset(MEDAN[$x])));
}
function kelas_status(string $s): string { return 'b-' . strtok($s, ' '); }

// ---------------------------------------------------------------- ID tiket
function jana_kod_tiket(): string {
    $tahun = (int)date('Y');
    db()->beginTransaction();
    try {
        $n = val('SELECT nombor FROM kiraan_tiket WHERE tahun = ? FOR UPDATE', [$tahun]);
        if ($n === null) {
            $maks = val("SELECT MAX(CAST(SUBSTRING_INDEX(kod, '-', -1) AS UNSIGNED)) FROM tiket WHERE kod LIKE ?", ['JOC-' . $tahun . '-%']);
            $n = (int)$maks;
            q('INSERT INTO kiraan_tiket (tahun, nombor) VALUES (?, ?)', [$tahun, $n]);
        }
        $n = (int)$n + 1;
        q('UPDATE kiraan_tiket SET nombor = ? WHERE tahun = ?', [$n, $tahun]);
        db()->commit();
    } catch (Throwable $e) { db()->rollBack(); throw $e; }
    return sprintf('JOC-%d-%04d', $tahun, $n);
}

// ---------------------------------------------------------------- Log
function log_tiket(int $tiketId, string $tindakan, string $lama = '', string $baru = '', string $oleh = '', string $catatan = '', string $paparan = 'Awam', bool $emel = false): void {
    q('INSERT INTO log_tiket (tiket_id, tindakan, status_lama, status_baru, oleh, catatan, paparan, emel_dihantar) VALUES (?,?,?,?,?,?,?,?)',
        [$tiketId, $tindakan, $lama, $baru, $oleh, $catatan, $paparan, $emel ? 1 : 0]);
}
function timeline_awam(int $tiketId): array {
    return rows("SELECT * FROM log_tiket WHERE tiket_id = ? AND paparan = 'Awam' ORDER BY masa DESC, id DESC", [$tiketId]);
}

// ---------------------------------------------------------------- Bacaan
function tiket_ikut_kod(string $kod): ?array {
    return row('SELECT t.*, p.ref, p.emel, p.no_telefon, s.nama AS pic_nama, s.emel AS pic_emel
                FROM tiket t JOIN pelajar p ON p.id = t.pelajar_id LEFT JOIN staf s ON s.id = t.pic_id
                WHERE t.kod = ?', [strtoupper(str($kod))]);
}
function tiket_milik_pelajar(array $p, string $kod): array {
    $t = tiket_ikut_kod($kod);
    if (!$t || (int)$t['pelajar_id'] !== (int)$p['id']) throw new RuntimeException('Tiket tidak dijumpai.');
    return $t;
}
function lampiran_tiket(int $tiketId): array { return rows('SELECT * FROM lampiran WHERE tiket_id = ? ORDER BY id', [$tiketId]); }
function medan_tiket(int $tiketId): array {
    $o = [];
    foreach (rows('SELECT kunci, nilai FROM tiket_medan WHERE tiket_id = ?', [$tiketId]) as $r) $o[$r['kunci']] = $r['nilai'];
    return $o;
}

/** Data untuk templat emel. $pr = data peribadi (jika sudah ada) supaya tidak panggil Vault dua kali. */
function data_emel(array $t, ?array $pr = null): array {
    $pr ??= peribadi($t['ref']);
    return [
        'IDTiket' => $t['kod'], 'Nama' => $pr['Nama'] ?? '', 'Kategori' => $t['kategori_nama'], 'Status' => $t['status'],
        'Catatan' => (string)$t['catatan_pelajar'], 'Keterangan' => $t['keterangan'],
        'Link' => url('tiket.php?kod=' . urlencode($t['kod'])),
        'LinkStaf' => url('staf/lihat.php?kod=' . urlencode($t['kod'])),
    ];
}

// ---------------------------------------------------------------- Lampiran (Drive melalui Vault)
function simpan_lampiran(array $t, array $files, string $oleh): int {
    if (!$files) return 0;
    $hasil = vault('muatNaik', ['kod' => $t['kod'], 'files' => $files], 90);
    foreach ((array)$hasil as $f) {
        q('INSERT INTO lampiran (tiket_id, drive_id, url, nama, oleh) VALUES (?,?,?,?,?)',
            [$t['id'], $f['id'] ?? '', $f['url'] ?? '', $f['nama'] ?? 'lampiran', $oleh]);
    }
    return count((array)$hasil);
}

// ---------------------------------------------------------------- Cipta tiket
function cipta_tiket(array $p, array $d, array $files, ?int $chatId = null): array {
    $kat = row('SELECT * FROM kategori WHERE id = ? AND aktif = 1', [(int)($d['kategori_id'] ?? 0)]);
    if (!$kat) throw new RuntimeException('Sila pilih kategori yang sah.');
    $ket = str($d['keterangan'] ?? '');
    if ($ket === '') throw new RuntimeException('Keterangan wajib diisi.');
    if (mb_strlen($ket) > 3000) throw new RuntimeException('Keterangan terlalu panjang (maksimum 3000 aksara).');

    $medan = [];
    $peribadiBaru = [];
    foreach (medan_kategori($kat) as $k) {
        $v = str($d['medan'][$k] ?? '');
        if ($k === 'NoIC') {
            $v = preg_replace('/[-\s]/', '', $v);
            if ($v === '' && !empty($d['ada_ic'])) continue;   // IC sudah ada dalam profil
            if (!preg_match('/^\d{12}$/', $v)) throw new RuntimeException('No. Kad Pengenalan mesti 12 digit.');
            $peribadiBaru['NoIC'] = $v;
            continue;
        }
        if ($v === '') throw new RuntimeException(MEDAN[$k]['label'] . ' wajib diisi.');
        if ($k === 'EmelAlFateh' && !emel_sah($v)) throw new RuntimeException('Format Emel Al Fateh tidak sah.');
        if ($k === 'TarikhMohonIklan' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) throw new RuntimeException('Tarikh mohon iklan tidak sah.');
        $medan[$k] = mb_substr($v, 0, 255);
    }
    if ($kat['lampiran_wajib'] && !$files) throw new RuntimeException('Lampiran (screenshot) wajib bagi kategori ini.');
    if (!had_kadar('tiket:' . $p['id'], 3, 3600)) throw new RuntimeException('Anda telah menghantar 3 tiket dalam masa sejam. Sila cuba lagi kemudian.');

    if ($peribadiBaru) vault('simpan', ['ref' => $p['ref'], 'data' => $peribadiBaru]);

    $kod = jana_kod_tiket();
    $status = $kat['pic_id'] ? S_DIAGIH : S_BARU;
    q('INSERT INTO tiket (kod, pelajar_id, kategori_id, kategori_nama, keterangan, status, pic_id, dari_chat_id) VALUES (?,?,?,?,?,?,?,?)',
        [$kod, $p['id'], $kat['id'], $kat['nama'], $ket, $status, $kat['pic_id'], $chatId]);
    $id = insert_id();
    foreach ($medan as $k => $v) q('INSERT INTO tiket_medan (tiket_id, kunci, nilai) VALUES (?,?,?)', [$id, $k, $v]);
    if ($chatId) q('UPDATE chat_sesi SET tiket_id = ? WHERE id = ?', [$id, $chatId]);

    log_tiket($id, 'Tiket dihantar', '', S_BARU, $p['emel']);
    if ($status === S_DIAGIH) log_tiket($id, 'Diagihkan kepada PIC (auto)', S_BARU, S_DIAGIH, 'Sistem', '', 'Dalaman');

    $lampiranGagal = false;
    $t = tiket_ikut_kod($kod);
    try { simpan_lampiran($t, $files, 'pelajar'); }
    catch (Throwable $e) { $lampiranGagal = true; log_tiket($id, 'Lampiran gagal disimpan', '', '', 'Sistem', $e->getMessage(), 'Dalaman'); }

    $de = data_emel($t);
    $emelOk = hantar_templat('TIKET_DITERIMA', $p['emel'], $de);
    if ($t['pic_emel']) hantar_templat('TIKET_DIAGIHKAN', $t['pic_emel'], $de);
    return ['kod' => $kod, 'emel' => $emelOk, 'lampiranGagal' => $lampiranGagal];
}

// ---------------------------------------------------------------- Tindakan pelajar
function pelajar_tambah_maklumat(array $p, string $kod, string $maklumat, array $files): void {
    $t = tiket_milik_pelajar($p, $kod);
    if ($t['status'] !== S_PERLU) throw new RuntimeException('Tiket ini tidak memerlukan maklumat tambahan sekarang.');
    $maklumat = str($maklumat);
    if ($maklumat === '' && !$files) throw new RuntimeException('Sila isi maklumat atau lampirkan fail.');
    if (mb_strlen($maklumat) > 3000) throw new RuntimeException('Maklumat terlalu panjang (maksimum 3000 aksara).');
    if ($files) simpan_lampiran($t, $files, 'pelajar');
    q('UPDATE tiket SET status = ?, tarikh_kemaskini = NOW() WHERE id = ?', [S_TINDAKAN, $t['id']]);
    log_tiket((int)$t['id'], 'Pelajar menghantar maklumat tambahan', S_PERLU, S_TINDAKAN, $p['emel'],
        $maklumat . ($files ? ' [' . count($files) . ' lampiran]' : ''));
    if ($t['pic_emel']) hantar_templat('PELAJAR_TAMBAH', $t['pic_emel'], data_emel($t) + ['Maklumat' => $maklumat ?: '(lampiran sahaja)']);
}

function pelajar_batal(array $p, string $kod, string $sebab): void {
    $t = tiket_milik_pelajar($p, $kod);
    if (!in_array($t['status'], STATUS_BUKA, true)) throw new RuntimeException('Tiket ini tidak boleh dibatalkan lagi.');
    q('UPDATE tiket SET status = ?, tarikh_kemaskini = NOW() WHERE id = ?', [S_BATAL, $t['id']]);
    log_tiket((int)$t['id'], 'Tiket dibatalkan oleh pelajar', $t['status'], S_BATAL, $p['emel'], str($sebab));
}

function pelajar_maklum_balas(array $p, string $kod, bool $puas, int $rating, string $ulasan): void {
    $t = tiket_milik_pelajar($p, $kod);
    if ($t['status'] !== S_SELESAI) throw new RuntimeException('Maklum balas hanya boleh diberi selepas tiket diselesaikan.');
    if ($rating < 1 || $rating > 5) throw new RuntimeException('Sila pilih rating 1 hingga 5.');
    $ulasan = mb_substr(str($ulasan), 0, 1000);
    if (!$puas && $ulasan === '') throw new RuntimeException('Sila nyatakan sebab anda tidak berpuas hati.');
    if ($puas) {
        q('UPDATE tiket SET rating = ?, maklum_balas = ?, status = ?, tarikh_kemaskini = NOW() WHERE id = ?', [$rating, $ulasan, S_TUTUP, $t['id']]);
        log_tiket((int)$t['id'], 'Ditutup (pelajar berpuas hati)', S_SELESAI, S_TUTUP, $p['emel'], 'Rating ' . $rating . ($ulasan ? ': ' . $ulasan : ''));
    } else {
        q('UPDATE tiket SET rating = ?, maklum_balas = ?, status = ?, tarikh_selesai = NULL, tarikh_kemaskini = NOW() WHERE id = ?', [$rating, $ulasan, S_TINDAKAN, $t['id']]);
        log_tiket((int)$t['id'], 'Dibuka Semula (pelajar tidak berpuas hati)', S_SELESAI, S_TINDAKAN, $p['emel'], $ulasan);
        if ($t['pic_emel']) hantar_templat('DIBUKA_SEMULA', $t['pic_emel'], data_emel($t) + ['Ulasan' => $ulasan]);
    }
}

// ---------------------------------------------------------------- Staf
function staf_boleh_akses(array $s, array $t): bool { return adalah_admin($s) || (int)$t['pic_id'] === (int)$s['id']; }
function tiket_untuk_staf(array $s, string $kod): array {
    $t = tiket_ikut_kod($kod);
    if (!$t) throw new RuntimeException('Tiket tidak dijumpai.');
    if (!staf_boleh_akses($s, $t)) throw new RuntimeException('Anda tiada akses kepada tiket ini.');
    return $t;
}
function sla_status(array $t): string {
    if (!in_array($t['status'], STATUS_BUKA, true)) return '';
    $h = hari_bekerja($t['tarikh_hantar']);
    $sasaran = (int)($t['sla_sasaran'] ?? 5); $maks = (int)($t['sla_maks'] ?? 7);
    return $h > $maks ? 'lewat' : ($h >= $sasaran ? 'amaran' : 'ok');
}

function staf_kemaskini_status(array $s, string $kod, string $baru, string $catatan, bool $papar): array {
    $t = tiket_untuk_staf($s, $kod);
    $catatan = str($catatan);
    if (!in_array($baru, STATUS_STAF, true)) throw new RuntimeException('Status tidak sah.');
    if (in_array($baru, [S_PERLU, S_SELESAI], true)) {
        if ($catatan === '') throw new RuntimeException('Catatan untuk pelajar wajib diisi bagi status "' . $baru . '".');
        $papar = true;
    }
    if ($baru === $t['status'] && $catatan === '') throw new RuntimeException('Tiada perubahan untuk disimpan.');
    if (mb_strlen($catatan) > 3000) throw new RuntimeException('Catatan terlalu panjang (maksimum 3000 aksara).');

    $set = ['status = ?', 'tarikh_kemaskini = NOW()'];
    $p = [$baru];
    if ($papar && $catatan !== '') { $set[] = 'catatan_pelajar = ?'; $p[] = $catatan; }
    if ($baru === S_SELESAI && $t['status'] !== S_SELESAI) $set[] = 'tarikh_selesai = NOW()';
    if ($baru !== S_SELESAI && $baru !== S_TUTUP) $set[] = 'tarikh_selesai = NULL';
    $p[] = $t['id'];
    q('UPDATE tiket SET ' . implode(', ', $set) . ' WHERE id = ?', $p);
    log_tiket((int)$t['id'], $baru === $t['status'] ? 'Catatan ditambah' : 'Status dikemas kini', $t['status'], $baru, $s['emel'], $catatan, $papar ? 'Awam' : 'Dalaman');
    return ['cadangan' => $baru === S_PERLU ? 'PERLU_MAKLUMAT' : ($baru === S_SELESAI ? 'SELESAI' : 'KEMASKINI')];
}

function staf_agih(array $s, string $kod, int $picId): bool {
    if (!adalah_admin($s)) throw new RuntimeException('Hanya Admin boleh mengagihkan tiket.');
    $t = tiket_untuk_staf($s, $kod);
    $pic = row('SELECT * FROM staf WHERE id = ? AND aktif = 1', [$picId]);
    if (!$pic) throw new RuntimeException('PIC tidak sah atau tidak aktif.');
    if ((int)$t['pic_id'] === $picId) throw new RuntimeException('Tiket ini sudah diagihkan kepada PIC tersebut.');
    $baru = $t['status'] === S_BARU ? S_DIAGIH : $t['status'];
    q('UPDATE tiket SET pic_id = ?, status = ?, tarikh_kemaskini = NOW() WHERE id = ?', [$picId, $baru, $t['id']]);
    $ok = hantar_templat('TIKET_DIAGIHKAN', $pic['emel'], data_emel(tiket_ikut_kod($kod)));
    log_tiket((int)$t['id'], 'Diagihkan kepada PIC', $t['status'], $baru, $s['emel'], $pic['nama'] . ' (' . $pic['emel'] . ')', 'Dalaman', $ok);
    return $ok;
}

function staf_hantar_emel(array $s, string $kod, string $subjek, string $badan): void {
    $t = tiket_untuk_staf($s, $kod);
    $subjek = str($subjek); $badan = trim($badan);
    if ($subjek === '' || $badan === '') throw new RuntimeException('Subjek dan isi emel wajib diisi.');
    if (!hantar_emel($t['emel'], $subjek, $badan, '', ['templat' => 'MANUAL', 'kod_tiket' => $t['kod']])) throw new RuntimeException('Emel gagal dihantar. Lihat sebabnya di Staf > Log Emel.');
    log_tiket((int)$t['id'], 'Emel dihantar kepada pelajar', '', '', $s['emel'], 'Subjek: ' . $subjek, 'Dalaman', true);
}

/** Cap masa perubahan tiket yang boleh dilihat oleh staf ini (untuk semakan automatik). */
function ringkasan_tiket_staf(array $s): array {
    $w = adalah_admin($s) ? '' : ' WHERE pic_id = ' . (int)$s['id'];
    $r = row('SELECT COUNT(*) AS jumlah, COALESCE(MAX(id), 0) AS id_akhir, COALESCE(MAX(tarikh_kemaskini), \'\') AS kemaskini FROM tiket' . $w);
    return ['jumlah' => (int)$r['jumlah'], 'id_akhir' => (int)$r['id_akhir'], 'kemaskini' => (string)$r['kemaskini']];
}

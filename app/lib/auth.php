<?php
declare(strict_types=1);

// =================== Pelajar (no. telefon + OTP emel) ===================
function pelajar_semasa(): ?array {
    static $p = false;
    if ($p !== false) return $p;
    $id = (int)($_SESSION['pelajar_id'] ?? 0);
    $p = $id ? row('SELECT * FROM pelajar WHERE id = ?', [$id]) : null;
    return $p;
}
function perlu_pelajar(bool $perluProfil = true): array {
    $p = pelajar_semasa();
    if (!$p) {
        $_SESSION['lepas_log_masuk'] = $_SERVER['REQUEST_URI'] ?? '';
        redirect('log-masuk.php');
    }
    if ($perluProfil && !$p['profil_lengkap']) redirect('profil.php');
    return $p;
}
function log_masuk_pelajar(int $id): void {
    session_regenerate_id(true);
    $_SESSION['pelajar_id'] = $id;
    q('UPDATE pelajar SET log_masuk_akhir = NOW() WHERE id = ?', [$id]);
}

/** Hantar kod OTP. Pengguna baharu mesti beri emel; pengguna sedia ada guna emel berdaftar. */
function minta_otp(string $telefon, string $emelBaru = ''): array {
    $tel = normalize_telefon($telefon);
    if (!telefon_sah($tel)) throw new RuntimeException('Format no. telefon tidak sah.');

    $p = row('SELECT * FROM pelajar WHERE no_telefon = ?', [$tel]);
    if ($p) {
        $emel = $p['emel'];
    } else {
        $emel = strtolower($emelBaru);
        if ($emel === '') return ['perlu_emel' => true];
        if (!emel_sah($emel)) throw new RuntimeException('Format emel tidak sah.');
    }

    if (!had_kadar('otp1m:' . $tel, 1, 60)) throw new RuntimeException('Sila tunggu 1 minit sebelum meminta kod baharu.');
    if (!had_kadar('otp1j:' . $tel, 5, 3600)) throw new RuntimeException('Terlalu banyak permintaan kod. Cuba lagi dalam masa sejam.');
    if (!had_kadar('otpip:' . ip_hash(), 15, 3600)) throw new RuntimeException('Terlalu banyak permintaan dari rangkaian ini. Cuba lagi kemudian.');

    $kod = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    q('UPDATE otp SET digunakan = 1 WHERE no_telefon = ? AND digunakan = 0', [$tel]);
    q('INSERT INTO otp (no_telefon, emel, kod_hash, tamat) VALUES (?, ?, ?, NOW() + INTERVAL 10 MINUTE)',
        [$tel, $emel, hash('sha256', $tel . ':' . $kod)]);

    $ok = hantar_templat('KOD_LOG_MASUK', $emel, ['Kod' => $kod, 'Minit' => 10]);
    if (!$ok) throw new RuntimeException('Kod gagal dihantar ke emel. Sila cuba sebentar lagi.');
    return ['dihantar' => true, 'emel' => sorok_emel($emel), 'telefon' => $tel];
}

/** Sahkan kod. Pulangkan id pelajar (dicipta jika baharu). */
function sah_otp(string $telefon, string $kod): int {
    $tel = normalize_telefon($telefon);
    $o = row('SELECT * FROM otp WHERE no_telefon = ? AND digunakan = 0 AND tamat > NOW() ORDER BY id DESC LIMIT 1', [$tel]);
    if (!$o) throw new RuntimeException('Kod telah tamat tempoh. Sila minta kod baharu.');
    if (!hash_equals($o['kod_hash'], hash('sha256', $tel . ':' . preg_replace('/\D/', '', $kod)))) {
        $cubaan = (int)$o['cubaan'] + 1;
        q('UPDATE otp SET cubaan = ?, digunakan = IF(? >= 5, 1, 0) WHERE id = ?', [$cubaan, $cubaan, $o['id']]);
        if ($cubaan >= 5) throw new RuntimeException('Terlalu banyak cubaan salah. Sila minta kod baharu.');
        throw new RuntimeException('Kod tidak tepat. Baki cubaan: ' . (5 - $cubaan) . '.');
    }
    q('UPDATE otp SET digunakan = 1 WHERE id = ?', [$o['id']]);

    $p = row('SELECT id FROM pelajar WHERE no_telefon = ?', [$tel]);
    if ($p) {
        q('UPDATE pelajar SET emel_sah = 1 WHERE id = ?', [$p['id']]);
        return (int)$p['id'];
    }
    q('INSERT INTO pelajar (ref, no_telefon, emel, emel_sah) VALUES (?, ?, ?, 1)', [rawak(10), $tel, $o['emel']]);
    return insert_id();
}

// =================== Staf (emel + kata laluan, MySQL) ===================
function staf_semasa(): ?array {
    static $s = false;
    if ($s !== false) return $s;
    $id = (int)($_SESSION['staf_id'] ?? 0);
    $s = $id ? row('SELECT * FROM staf WHERE id = ? AND aktif = 1', [$id]) : null;
    return $s;
}
function perlu_staf(bool $admin = false): array {
    $s = staf_semasa();
    if (!$s) redirect('staf/index.php');
    if ($s['perlu_tukar'] && basename($_SERVER['SCRIPT_NAME']) !== 'kata-laluan.php') redirect('staf/kata-laluan.php');
    if ($admin && $s['peranan'] !== 'admin') {
        http_response_code(403);
        exit('Hanya Admin boleh mengakses halaman ini.');
    }
    return $s;
}
function log_masuk_staf(string $emel, string $kataLaluan): array {
    $emel = strtolower(str($emel));
    $kunci = 'stafgagal:' . hash('sha256', $emel);
    $gagal = (int)val('SELECT COUNT(*) FROM had_kadar WHERE kunci = ? AND masa > NOW() - INTERVAL 15 MINUTE', [$kunci]);
    if ($gagal >= 5) throw new RuntimeException('Terlalu banyak cubaan gagal. Cuba lagi selepas 15 minit.');
    $s = row('SELECT * FROM staf WHERE emel = ? AND aktif = 1', [$emel]);
    if (!$s || !$s['kata_laluan'] || !password_verify($kataLaluan, $s['kata_laluan'])) {
        q('INSERT INTO had_kadar (kunci) VALUES (?)', [$kunci]);
        throw new RuntimeException('Emel atau kata laluan tidak tepat.');
    }
    q('DELETE FROM had_kadar WHERE kunci = ?', [$kunci]);
    session_regenerate_id(true);
    $_SESSION['staf_id'] = (int)$s['id'];
    q('UPDATE staf SET log_masuk_akhir = NOW() WHERE id = ?', [$s['id']]);
    return $s;
}
function kata_laluan_sementara(): string {
    $abjad = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    $s = '';
    for ($i = 0; $i < 10; $i++) $s .= $abjad[random_int(0, strlen($abjad) - 1)];
    return $s;
}
function adalah_admin(?array $s): bool { return $s && $s['peranan'] === 'admin'; }

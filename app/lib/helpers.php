<?php
declare(strict_types=1);

function e($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }
function url(string $path = ''): string { return rtrim((string)config('url', ''), '/') . '/' . ltrim($path, '/'); }
function redirect(string $path): never { header('Location: ' . (preg_match('~^https?://~', $path) ? $path : url($path))); exit; }
function rawak(int $bytes = 16): string { return bin2hex(random_bytes($bytes)); }
function str($v): string { return trim((string)($v ?? '')); }
function post(string $k): string { return str($_POST[$k] ?? ''); }
function get(string $k): string { return str($_GET[$k] ?? ''); }

// ---------- CSRF ----------
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = rawak(16);
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void {
    $t = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(419);
        exit('Sesi borang telah tamat. Sila muat semula halaman dan cuba lagi.');
    }
}

// ---------- Mesej flash ----------
function flash(string $jenis, string $teks): void { $_SESSION['flash'][] = [$jenis, $teks]; }
function ambil_flash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

// ---------- No. telefon (format seragam 60123456789) ----------
function normalize_telefon($v): string {
    $d = preg_replace('/\D/', '', (string)$v);
    if (str_starts_with($d, '00')) $d = substr($d, 2);
    if (str_starts_with($d, '0')) $d = '6' . $d;
    elseif (preg_match('/^1\d{8,9}$/', $d)) $d = '60' . $d;
    return $d;
}
function telefon_sah(string $d): bool { return (bool)preg_match('/^\d{10,15}$/', $d); }
function papar_telefon(string $d): string { return str_starts_with($d, '60') ? '0' . substr($d, 2) : '+' . $d; }
function emel_sah(string $e): bool { return (bool)filter_var($e, FILTER_VALIDATE_EMAIL); }
function sorok_emel(string $e): string {
    [$u, $d] = array_pad(explode('@', $e, 2), 2, '');
    if ($d === '') return $e;
    return mb_substr($u, 0, 2) . str_repeat('*', max(1, mb_strlen($u) - 2)) . '@' . $d;
}

// ---------- Tarikh ----------
function fmt_tarikh($d, string $f = 'd/m/Y H:i'): string {
    if (!$d) return '';
    $t = $d instanceof DateTimeInterface ? $d : new DateTimeImmutable((string)$d);
    return $t->format($f);
}
/** Bilangan hari bekerja (Isnin–Jumaat) selepas $mula sehingga $akhir. */
function hari_bekerja($mula, $akhir = 'now'): int {
    if (!$mula) return 0;
    $d = (new DateTime((string)$mula))->setTime(0, 0);
    $e = (new DateTime(is_string($akhir) ? $akhir : $akhir->format('Y-m-d H:i:s')))->setTime(0, 0);
    $n = 0;
    while ($d < $e) { $d->modify('+1 day'); if ((int)$d->format('N') <= 5) $n++; }
    return $n;
}

// ---------- Rangkaian & had kadar ----------
function ip_klien(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'); }
function ip_hash(): string { return hash('sha256', ip_klien() . '|' . config('vault.secret', 'x')); }

/** true jika masih dalam had; merekod percubaan ini. */
function had_kadar(string $kunci, int $maks, int $saat): bool {
    $bil = (int)val('SELECT COUNT(*) FROM had_kadar WHERE kunci = ? AND masa > (NOW() - INTERVAL ? SECOND)', [$kunci, $saat]);
    if ($bil >= $maks) return false;
    q('INSERT INTO had_kadar (kunci) VALUES (?)', [$kunci]);
    return true;
}

function json_out($data, int $kod = 200): never {
    http_response_code($kod);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Baca fail muat naik (input name="x[]") kepada [ ['name','type','data'(base64)] ]. */
function baca_fail_muatnaik(string $medan, int $maksFail = 3, int $maksSaiz = 5242880): array {
    if (empty($_FILES[$medan]) || !is_array($_FILES[$medan]['name'])) return [];
    $f = $_FILES[$medan];
    $out = [];
    $jenisOk = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
    foreach ($f['name'] as $i => $nama) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE || $nama === '') continue;
        if ($f['error'][$i] !== UPLOAD_ERR_OK) throw new RuntimeException('Fail "' . $nama . '" gagal dimuat naik.');
        if (count($out) >= $maksFail) throw new RuntimeException('Maksimum ' . $maksFail . ' fail sahaja.');
        if ($f['size'][$i] > $maksSaiz) throw new RuntimeException('Fail "' . $nama . '" melebihi 5MB.');
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name'][$i]) ?: '';
        if (!isset($jenisOk[$mime])) throw new RuntimeException('Jenis fail "' . $nama . '" tidak dibenarkan. Hanya JPG, PNG atau PDF.');
        $out[] = [
            'name' => preg_replace('/[\\\\\/:*?"<>|]/', '_', (string)$nama),
            'type' => $mime,
            'data' => base64_encode((string)file_get_contents($f['tmp_name'][$i])),
        ];
    }
    return $out;
}

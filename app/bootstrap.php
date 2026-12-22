<?php
declare(strict_types=1);

define('APP_DIR', __DIR__);

if (!is_file(APP_DIR . '/config.php')) {
    http_response_code(500);
    exit('config.php belum disediakan. Salin app/config.sample.php kepada app/config.php.');
}
$GLOBALS['CONFIG'] = require APP_DIR . '/config.php';

function config(string $path, $lalai = null) {
    $v = $GLOBALS['CONFIG'];
    foreach (explode('.', $path) as $k) {
        if (!is_array($v) || !array_key_exists($k, $v)) return $lalai;
        $v = $v[$k];
    }
    return $v;
}

date_default_timezone_set(config('timezone', 'Asia/Kuala_Lumpur'));
ini_set('display_errors', config('debug') ? '1' : '0');
error_reporting(E_ALL);

foreach (['helpers', 'db', 'auth', 'vault', 'mailer', 'ai', 'tiket', 'chatbot', 'layout'] as $f) {
    require APP_DIR . '/lib/' . $f . '.php';
}

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_name('etiketjoc');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    hantar_pengepala_keselamatan();
}

/** Pengepala keselamatan (sasaran gred A+ di securityheaders.com). */
function hantar_pengepala_keselamatan(): void {
    header_remove('X-Powered-By');
    $csp = [
        "default-src 'self'",
        "script-src 'self'",
        "style-src 'self'",
        "img-src 'self' data:",
        "font-src 'self'",
        "connect-src 'self'",
        "form-action 'self'",
        "frame-ancestors 'self'",
        "base-uri 'self'",
        "object-src 'none'",
    ];
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    if ($https) $csp[] = 'upgrade-insecure-requests'; // ZZ: tidak dipaksa di http://localhost
    header('Content-Security-Policy: ' . implode('; ', $csp));
    if ($https) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: accelerometer=(), autoplay=(), camera=(), display-capture=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=(), fullscreen=(self)');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
}

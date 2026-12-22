<?php
declare(strict_types=1);

/**
 * Hantar emel teks biasa melalui SMTP (SSL/STARTTLS + AUTH LOGIN). Jatuh balik ke mail() jika SMTP tidak dikonfigurasi.
 * Setiap percubaan direkodkan dalam jadual log_emel (menu Staf > Log Emel).
 * $meta: ['templat' => kod, 'kod_tiket' => JOC-..., 'sorok' => true untuk kandungan sensitif seperti kod OTP]
 */
function hantar_emel(string $kepada, string $subjek, string $badan, string $balasKe = '', array $meta = []): bool {
    $ralat = '';
    $ok = hantar_emel_mentah($kepada, $subjek, $badan, $balasKe, $ralat);
    log_emel($kepada, $subjek, $badan, $meta, $ok, $ralat);
    return $ok;
}

function hantar_emel_mentah(string $kepada, string $subjek, string $badan, string $balasKe, string &$ralat): bool {
    $c = config('smtp', []);
    $dari = $c['from'] ?? ('noreply@' . parse_url((string)config('url'), PHP_URL_HOST));
    $namaDari = tetapan('NAMA_SISTEM', $c['from_name'] ?? 'MySiswa@JoC');
    if ($balasKe === '') $balasKe = tetapan('EMEL_ADMIN');

    $kepala = [
        'Date: ' . date('r'),
        'From: ' . encode_kepala($namaDari) . ' <' . $dari . '>',
        'To: <' . $kepada . '>',
        'Subject: ' . encode_kepala($subjek),
        'Message-ID: <' . rawak(12) . '@' . (explode('@', $dari)[1] ?? 'localhost') . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];
    if ($balasKe !== '') $kepala[] = 'Reply-To: <' . $balasKe . '>';
    $isi = chunk_split(base64_encode(str_replace(["\r\n", "\n"], "\r\n", $badan)));

    // Mod pembangunan: tulis emel ke fail log dan bukannya menghantar
    if ($f = config('mail_log')) {
        file_put_contents($f, "=== " . date('c') . " KEPADA: $kepada\nSUBJEK: $subjek\n$badan\n\n", FILE_APPEND);
        return true;
    }
    try {
        if (empty($c['host']) || empty($c['pass'])) {
            $h = array_filter($kepala, fn($l) => !preg_match('/^(To|Subject|Date):/', $l));
            $ok = mail($kepada, encode_kepala($subjek), $isi, implode("\r\n", $h), '-f' . $dari);
            if (!$ok) $ralat = 'Fungsi mail() PHP gagal (SMTP tidak dikonfigurasi dalam config.php).';
            return $ok;
        }
        smtp_hantar($c, $dari, $kepada, implode("\r\n", $kepala) . "\r\n\r\n" . $isi);
        return true;
    } catch (Throwable $e) {
        $ralat = $e->getMessage();
        error_log('Emel gagal ke ' . $kepada . ': ' . $ralat);
        return false;
    }
}

const SQL_LOG_EMEL = "CREATE TABLE IF NOT EXISTS log_emel (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  masa DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  kepada VARCHAR(190) NOT NULL,
  subjek VARCHAR(255) NOT NULL,
  badan MEDIUMTEXT NOT NULL,
  templat VARCHAR(40) NOT NULL DEFAULT '',
  kod_tiket VARCHAR(20) NOT NULL DEFAULT '',
  oleh VARCHAR(190) NOT NULL DEFAULT '',
  status ENUM('dihantar','gagal') NOT NULL,
  ralat VARCHAR(500) NOT NULL DEFAULT '',
  boleh_ulang TINYINT(1) NOT NULL DEFAULT 1,
  KEY (masa), KEY (kod_tiket), KEY (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

/** Rekod emel. Kandungan sensitif (kod OTP) tidak disimpan. Tidak sekali-kali menggagalkan penghantaran. */
function log_emel(string $kepada, string $subjek, string $badan, array $meta, bool $ok, string $ralat): void {
    $sorok = !empty($meta['sorok']);
    $oleh = PHP_SAPI === 'cli' ? 'Sistem (cron)' : ((staf_semasa()['emel'] ?? '') ?: 'Sistem');
    $nilai = [
        mb_substr($kepada, 0, 190),
        mb_substr($sorok ? preg_replace('/\d{6}/', '******', $subjek) : $subjek, 0, 255),
        $sorok ? '(Kandungan disembunyikan: emel ini mengandungi kod log masuk.)' : $badan,
        mb_substr((string)($meta['templat'] ?? ''), 0, 40), mb_substr((string)($meta['kod_tiket'] ?? ''), 0, 20),
        mb_substr($oleh, 0, 190), $ok ? 'dihantar' : 'gagal', mb_substr($ralat, 0, 500), $sorok ? 0 : 1,
    ];
    $sql = 'INSERT INTO log_emel (kepada, subjek, badan, templat, kod_tiket, oleh, status, ralat, boleh_ulang) VALUES (?,?,?,?,?,?,?,?,?)';
    try { q($sql, $nilai); }
    catch (PDOException $e) {
        if ($e->getCode() !== '42S02') { error_log('log_emel: ' . $e->getMessage()); return; }
        try { db()->exec(SQL_LOG_EMEL); q($sql, $nilai); } catch (Throwable $e2) { error_log('log_emel: ' . $e2->getMessage()); }
    }
}

function encode_kepala(string $s): string {
    return preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
}

function smtp_hantar(array $c, string $dari, string $kepada, string $data): void {
    $port = (int)($c['port'] ?? 465);
    $ssl = ($c['secure'] ?? 'ssl') === 'ssl';
    $fp = stream_socket_client(($ssl ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $port, $en, $es, 20);
    if (!$fp) throw new RuntimeException("Sambungan SMTP gagal: $es");
    stream_set_timeout($fp, 20);
    $baca = function (int $jangka) use ($fp): string {
        $r = '';
        while (($l = fgets($fp, 515)) !== false) { $r .= $l; if (isset($l[3]) && $l[3] === ' ') break; }
        if ((int)substr($r, 0, 3) !== $jangka) throw new RuntimeException('SMTP: ' . trim($r));
        return $r;
    };
    $tulis = function (string $cmd, int $jangka) use ($fp, $baca): string { fwrite($fp, $cmd . "\r\n"); return $baca($jangka); };

    $hos = gethostname() ?: 'localhost';
    $baca(220);
    $tulis('EHLO ' . $hos, 250);
    if (!$ssl) {
        $tulis('STARTTLS', 220);
        if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('STARTTLS gagal.');
        $tulis('EHLO ' . $hos, 250);
    }
    $tulis('AUTH LOGIN', 334);
    $tulis(base64_encode((string)$c['user']), 334);
    $tulis(base64_encode((string)$c['pass']), 235);
    $tulis('MAIL FROM:<' . $dari . '>', 250);
    $tulis('RCPT TO:<' . $kepada . '>', 250);
    $tulis('DATA', 354);
    $data = preg_replace('/^\./m', '..', $data);
    $tulis($data . "\r\n.", 250);
    $tulis('QUIT', 221);
    fclose($fp);
}

/** Isi {{Kunci}} dalam templat dan hantar. */
function hantar_templat(string $kod, string $kepada, array $data): bool {
    if ($kepada === '') return false;
    $t = row('SELECT * FROM templat_emel WHERE kod = ?', [$kod]);
    if (!$t) { error_log('Templat emel tiada: ' . $kod); return false; }
    $data += ['NamaSistem' => tetapan('NAMA_SISTEM', 'MySiswa@JoC'), 'Link' => url(''), 'LinkStaf' => url('staf/')];
    return hantar_emel($kepada, isi_templat($t['subjek'], $data), isi_templat($t['badan'], $data), '',
        ['templat' => $kod, 'kod_tiket' => (string)($data['IDTiket'] ?? ''), 'sorok' => $kod === 'KOD_LOG_MASUK']);
}
function isi_templat(string $teks, array $data): string {
    return preg_replace_callback('/\{\{(\w+)\}\}/', fn($m) => isset($data[$m[1]]) ? (string)$data[$m[1]] : '', $teks);
}

<?php
declare(strict_types=1);

/**
 * Panggil Vault (Apps Script) yang menyimpan data peribadi dalam Google Sheets
 * dan lampiran dalam Google Drive. Setiap permintaan ditandatangani HMAC-SHA256.
 *
 * Tindakan: simpan, dapat, cari, muatNaik, eksportLama
 */
function vault(string $tindakan, array $data = [], int $timeout = 30) {
    $url = (string)config('vault.url');
    $secret = (string)config('vault.secret');
    if (($url === '' || $secret === '') && config('vault.local')) return vault_tempatan($tindakan, $data); // ZZ: mod localhost
    if ($url === '' || $secret === '') throw new RuntimeException('Vault belum dikonfigurasi.');

    $p = json_encode(['action' => $tindakan, 'data' => $data, 'nonce' => rawak(8)], JSON_UNESCAPED_UNICODE);
    $ts = (string)time();
    $sig = hash_hmac('sha256', $ts . '.' . $p, $secret);
    $body = json_encode(['p' => $p, 'ts' => $ts, 'sig' => $sig]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,   // Apps Script balas 302; curl tukar kepada GET secara automatik
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    $res = curl_exec($ch);
    $err = curl_error($ch);
    $kod = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    if ($res === false) throw new RuntimeException('Vault tidak dapat dihubungi: ' . $err);
    $j = json_decode((string)$res, true);
    if (!is_array($j)) throw new RuntimeException('Jawapan Vault tidak sah (HTTP ' . $kod . ').');
    if (empty($j['ok'])) throw new RuntimeException('Vault: ' . ($j['ralat'] ?? 'ralat tidak diketahui'));
    return $j['data'] ?? null;
}

/** Data peribadi beberapa pelajar sekali gus: [ref => ['Nama','Jenis','NoMatrik','NoStaf','NoIC']] */
function peribadi_banyak(array $refs): array {
    $refs = array_values(array_unique(array_filter($refs)));
    if (!$refs) return [];
    try { return (array)vault('dapat', ['refs' => $refs]); }
    catch (Throwable $e) { error_log('Vault dapat: ' . $e->getMessage()); return []; }
}
function peribadi(string $ref): array { return peribadi_banyak([$ref])[$ref] ?? []; }
function no_pengenalan(array $pr): string {
    return ($pr['Jenis'] ?? '') === 'Staf' ? (string)($pr['NoStaf'] ?? '') : (string)($pr['NoMatrik'] ?? '');
}

/**
 * ZZ (localhost/demo sahaja): Vault tiruan menggunakan fail JSON tempatan, supaya sistem boleh
 * didemo tanpa Google Apps Script. Hanya untuk DATA DUMMY. Tidak digunakan jika vault.url diisi.
 */
function vault_tempatan(string $tindakan, array $data) {
    $fail = (string)config('vault.local');
    $db = is_file($fail) ? (json_decode((string)file_get_contents($fail), true) ?: []) : [];
    switch ($tindakan) {
        case 'simpan':
            $ref = (string)($data['ref'] ?? '');
            if ($ref === '') throw new RuntimeException('Vault tempatan: ref tiada.');
            $db[$ref] = array_merge($db[$ref] ?? [], (array)($data['data'] ?? []), ['Dikemaskini' => date('c')]);
            file_put_contents($fail, json_encode($db, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
            return true;
        case 'dapat':
            $o = [];
            foreach ((array)($data['refs'] ?? []) as $r) if (isset($db[$r])) $o[$r] = $db[$r];
            return $o;
        case 'muatNaik':
            $dir = (string)config('vault.local_lampiran');
            if (!is_dir($dir)) @mkdir($dir, 0775, true);
            $o = [];
            foreach ((array)($data['files'] ?? []) as $i => $f) {
                $nama = (string)($f['nama'] ?? $f['name'] ?? ('lampiran-' . ($i + 1)));
                $isi = $f['data'] ?? $f['base64'] ?? $f['kandungan'] ?? null;
                $id = 'local-' . rawak(6);
                if (is_string($isi)) @file_put_contents($dir . '/' . $id . '-' . preg_replace('/[^A-Za-z0-9._-]/', '_', $nama), base64_decode($isi) ?: $isi);
                $o[] = ['id' => $id, 'url' => '#lampiran-demo-' . $id, 'nama' => $nama];
            }
            return $o;
        default:
            return [];
    }
}

<?php
/**
 * eTiketJoC — tetapan LOCALHOST (XAMPP) untuk demo. DATA DUMMY SAHAJA.
 * Tiada kata laluan / kunci sebenar dalam fail ini.
 * Laman: http://localhost/zz_etiketjoc/public/
 */
return [
    'url'      => 'http://localhost/zz_etiketjoc/public',     // tanpa / di hujung
    'debug'    => true,
    'timezone' => 'Asia/Kuala_Lumpur',

    'db' => [
        'host' => '127.0.0.1',
        'name' => 'zz_etiketjoc',
        'user' => 'root',
        'pass' => '',
    ],

    // Vault Apps Script: DIMATIKAN untuk localhost. Data peribadi dummy disimpan dalam fail JSON tempatan.
    'vault' => [
        'url'    => '',
        'secret' => '',
        'local'  => __DIR__ . '/zz-vault-demo.json',
        'local_lampiran' => __DIR__ . '/zz-lampiran-demo',
    ],

    // Chatbot AI: kosong = AI dimatikan (FAQ masih berfungsi). Isi kunci BAHARU anda sendiri jika mahu cuba.
    'gemini' => ['api_key' => ''],
    'groq'   => ['api_key' => ''],

    // Emel TIDAK dihantar di localhost — ditulis ke fail ini (termasuk kod OTP log masuk pelajar).
    'smtp' => [
        'host' => '', 'port' => 465, 'secure' => 'ssl', 'user' => '', 'pass' => '',
        'from' => 'noreply@etiketjoc.local', 'from_name' => 'eTiket - DEMO',
    ],
    'mail_log' => __DIR__ . '/zz-emel-demo.log',

    'cron_key' => '',
];

<?php
/** Ringkasan untuk semakan automatik panel staf (JSON). Ringan: tiga nilai agregat sahaja. */
require __DIR__ . '/../../app/bootstrap.php';
header('Cache-Control: no-store');
$s = staf_semasa();
if (!$s || $s['perlu_tukar']) json_out(['ok' => false], 401);
json_out(['ok' => true] + ringkasan_tiket_staf($s));

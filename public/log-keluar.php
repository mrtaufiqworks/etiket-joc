<?php
require __DIR__ . '/../app/bootstrap.php';
unset($_SESSION['pelajar_id']);
session_regenerate_id(true);
flash('ok', 'Anda telah log keluar.');
redirect('index.php');

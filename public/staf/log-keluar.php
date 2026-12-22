<?php
require __DIR__ . '/../../app/bootstrap.php';
unset($_SESSION['staf_id']);
session_regenerate_id(true);
redirect('staf/index.php');

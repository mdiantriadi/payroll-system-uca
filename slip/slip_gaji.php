<?php
require_once '../functions.php';

if (!isset($_SESSION['login'])) {
    header('Location: ../login/login.html');
    exit;
}

header('Location: slip_gaji.html');
exit;
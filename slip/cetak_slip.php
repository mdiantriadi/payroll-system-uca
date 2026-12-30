<?php
require_once '../functions.php';

if (!isset($_SESSION['login'])) {
    header('Location: ../login/login.html');
    exit;
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header('Location: slip_gaji.html');
    exit;
}

$parameter = ['id' => $id];

if (isset($_GET['bulan'])) {
    $parameter['bulan'] = $_GET['bulan'];
}

if (isset($_GET['tahun'])) {
    $parameter['tahun'] = $_GET['tahun'];
}

header('Location: cetak_slip.html?' . http_build_query($parameter));
exit;
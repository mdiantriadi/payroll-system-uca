<?php
require_once '../functions.php';

if (!isset($_SESSION['login'])) {
    header('Location: ../login/login.html');
    exit;
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header('Location: karyawan.html');
    exit;
}

header('Location: editkaryawan.html?id=' . $id);
exit;
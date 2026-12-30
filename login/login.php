<?php
require_once '../functions.php';

if (isset($_SESSION['login'])) {
    header('Location: ../index.php');
    exit;
}

header('Location: login.html');
exit;
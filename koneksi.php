<?php
$configFile = __DIR__ . '/config.local.php';
$config = require (is_file($configFile) ? $configFile : __DIR__ . '/config.example.php');

try {
    $conn = mysqli_connect($config['host'], $config['user'], $config['password'], $config['database']);
    mysqli_set_charset($conn, 'utf8mb4');
} catch (mysqli_sql_exception $error) {
    error_log('Koneksi database gagal.');
    http_response_code(500);
    exit('Koneksi database gagal.');
}

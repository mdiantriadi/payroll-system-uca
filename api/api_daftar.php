<?php
require_once '../functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function kirimJsonDaftar($data, $kodeStatus = 200)
{
    http_response_code($kodeStatus);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Hanya Manager Operasional yang dapat membuat akun.
if (empty($_SESSION['login'])) {
    kirimJsonDaftar([
        'error' => 'Silakan login terlebih dahulu.'
    ], 401);
}

if (($_SESSION['role'] ?? '') !== 'Manager Operasional') {
    kirimJsonDaftar([
        'error' => 'Hanya Manager Operasional yang dapat membuat akun.'
    ], 403);
}

if (empty($_SESSION['csrf_daftar'])) {
    $_SESSION['csrf_daftar'] = bin2hex(random_bytes(32));
}

$metode = $_SERVER['REQUEST_METHOD'];

// Buat pertanyaan verifikasi dan token formulir.
if ($metode === 'GET') {
    $angkaPertama = random_int(2, 9);
    $angkaKedua = random_int(1, 9);

    $_SESSION['jawaban_captcha_daftar'] =
        $angkaPertama + $angkaKedua;

    kirimJsonDaftar([
        'pertanyaan' => "Berapa hasil {$angkaPertama} + {$angkaKedua}?",
        'csrf_token' => $_SESSION['csrf_daftar']
    ]);
}

if ($metode !== 'POST') {
    kirimJsonDaftar([
        'error' => 'Metode permintaan tidak didukung.'
    ], 405);
}

// Periksa token keamanan formulir.
$token = $_POST['csrf_token'] ?? '';

if (
    !is_string($token) ||
    !hash_equals($_SESSION['csrf_daftar'], $token)
) {
    kirimJsonDaftar([
        'error' => 'Sesi formulir tidak valid. Muat ulang halaman.'
    ], 403);
}

$jawabanPengguna = $_POST['jawaban_captcha'] ?? '';
$jawabanBenar = $_SESSION['jawaban_captcha_daftar'] ?? null;

unset($_SESSION['jawaban_captcha_daftar']);

if (
    !is_string($jawabanPengguna) ||
    $jawabanBenar === null ||
    !hash_equals((string) $jawabanBenar, trim($jawabanPengguna))
) {
    kirimJsonDaftar([
        'error' => 'Jawaban verifikasi salah. Coba pertanyaan yang baru.'
    ], 400);
}

$namaLengkap = $_POST['nama_lengkap'] ?? '';
$username = $_POST['username'] ?? '';
$password = $_POST['password'] ?? '';
$konfirmasiPassword = $_POST['konfirmasi_password'] ?? '';

if (
    !is_string($namaLengkap) ||
    !is_string($username) ||
    !is_string($password) ||
    !is_string($konfirmasiPassword)
) {
    kirimJsonDaftar([
        'error' => 'Data formulir tidak valid.'
    ], 400);
}

$namaLengkap = trim($namaLengkap);
$username = trim($username);

if ($namaLengkap === '' || strlen($namaLengkap) > 100) {
    kirimJsonDaftar([
        'error' => 'Nama lengkap wajib diisi, maksimal 100 karakter.'
    ], 400);
}

if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
    kirimJsonDaftar([
        'error' => 'Username harus 3–50 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.'
    ], 400);
}

if (strlen($password) < 8 || strlen($password) > 72) {
    kirimJsonDaftar([
        'error' => 'Password harus 8–72 byte.'
    ], 400);
}

if ($password !== $konfirmasiPassword) {
    kirimJsonDaftar([
        'error' => 'Konfirmasi password tidak cocok.'
    ], 400);
}

try {
    $stmtCek = mysqli_prepare(
        $conn,
        'SELECT id_admin FROM admin
         WHERE username = ? LIMIT 1'
    );

    if (!$stmtCek) {
        throw new RuntimeException('Pemeriksaan username gagal.');
    }

    mysqli_stmt_bind_param($stmtCek, 's', $username);
    mysqli_stmt_execute($stmtCek);

    $hasilCek = mysqli_stmt_get_result($stmtCek);
    $sudahAda = mysqli_fetch_assoc($hasilCek);

    mysqli_stmt_close($stmtCek);

    if ($sudahAda) {
        kirimJsonDaftar([
            'error' => 'Username sudah digunakan.'
        ], 409);
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    // Role ditentukan oleh server.
    $role = 'Penguji';

    $stmt = mysqli_prepare(
        $conn,
        'INSERT INTO admin
         (username, password, nama_lengkap, role)
         VALUES (?, ?, ?, ?)'
    );

    if (!$stmt) {
        throw new RuntimeException('Pendaftaran gagal disiapkan.');
    }

    mysqli_stmt_bind_param(
        $stmt,
        'ssss',
        $username,
        $passwordHash,
        $namaLengkap,
        $role
    );

    if (!mysqli_stmt_execute($stmt)) {
        throw new RuntimeException('Akun gagal disimpan.');
    }

    mysqli_stmt_close($stmt);

    unset($_SESSION['csrf_daftar']);

    kirimJsonDaftar([
        'message' => 'Akun Penguji berhasil dibuat.'
    ], 201);

} catch (Throwable $error) {
    error_log($error->getMessage());

    if (
        $error instanceof mysqli_sql_exception &&
        $error->getCode() === 1062
    ) {
        kirimJsonDaftar([
            'error' => 'Username sudah digunakan.'
        ], 409);
    }

    kirimJsonDaftar([
        'error' => 'Akun gagal didaftarkan.'
    ], 500);
}
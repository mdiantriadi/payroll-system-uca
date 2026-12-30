<?php
require_once '../functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function kirimJsonAkun($data, $kodeStatus = 200)
{
    http_response_code($kodeStatus);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function cocokkanPasswordAkun($input, $tersimpan)
{
    if (password_verify($input, $tersimpan)) {
        return true;
    }

    // Dukungan akun lama yang masih memakai MD5.
    if (preg_match('/^[a-f0-9]{32}$/i', $tersimpan)) {
        return hash_equals(strtolower($tersimpan), md5($input));
    }

    // Dukungan password lama yang belum di-hash.
    if (password_get_info($tersimpan)['algo'] === null) {
        return hash_equals($tersimpan, $input);
    }

    return false;
}

wajibLoginApi();

$metode = $_SERVER['REQUEST_METHOD'];
$idAdmin = (int) $_SESSION['id_admin'];

if (!in_array($metode, ['GET', 'POST'], true)) {
    kirimJsonAkun([
        'error' => 'Metode permintaan tidak didukung.'
    ], 405);
}

if (empty($_SESSION['csrf_akun'])) {
    $_SESSION['csrf_akun'] = bin2hex(random_bytes(32));
}

if ($metode === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_akun'], $token)
    ) {
        kirimJsonAkun([
            'error' => 'Sesi formulir tidak valid. Muat ulang halaman.'
        ], 403);
    }
}

try {
    if ($metode === 'GET') {
        $stmt = mysqli_prepare(
            $conn,
            'SELECT username, nama_lengkap, role
             FROM admin
             WHERE id_admin = ?
             LIMIT 1'
        );

        mysqli_stmt_bind_param($stmt, 'i', $idAdmin);
        mysqli_stmt_execute($stmt);

        $akun = mysqli_fetch_assoc(
            mysqli_stmt_get_result($stmt)
        );

        mysqli_stmt_close($stmt);

        if (!$akun) {
            kirimJsonAkun([
                'error' => 'Data akun tidak ditemukan.'
            ], 404);
        }

        kirimJsonAkun([
            'akun' => $akun,
            'csrf_token' => $_SESSION['csrf_akun']
        ]);
    }

    $username = $_POST['username'] ?? '';
    $passwordSekarang = $_POST['password_sekarang'] ?? '';
    $passwordBaru = $_POST['password_baru'] ?? '';
    $konfirmasiPassword = $_POST['konfirmasi_password'] ?? '';

    foreach ([
        $username,
        $passwordSekarang,
        $passwordBaru,
        $konfirmasiPassword
    ] as $nilai) {
        if (!is_string($nilai)) {
            kirimJsonAkun([
                'error' => 'Format formulir tidak valid.'
            ], 400);
        }
    }

    $username = trim($username);

    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        kirimJsonAkun([
            'error' => 'Username harus 3–50 karakter berupa huruf, angka, titik, garis bawah, atau tanda hubung.'
        ], 400);
    }

    if ($passwordSekarang === '') {
        kirimJsonAkun([
            'error' => 'Masukkan password saat ini.'
        ], 400);
    }

    if ($passwordBaru !== '') {
        if (strlen($passwordBaru) < 8) {
            kirimJsonAkun([
                'error' => 'Password baru minimal 8 karakter.'
            ], 400);
        }

        if ($passwordBaru !== $konfirmasiPassword) {
            kirimJsonAkun([
                'error' => 'Konfirmasi password tidak cocok.'
            ], 400);
        }
    }

    $stmt = mysqli_prepare(
        $conn,
        'SELECT password FROM admin
         WHERE id_admin = ?
         LIMIT 1'
    );

    mysqli_stmt_bind_param($stmt, 'i', $idAdmin);
    mysqli_stmt_execute($stmt);

    $akun = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmt)
    );

    mysqli_stmt_close($stmt);

    if (
        !$akun ||
        !cocokkanPasswordAkun(
            $passwordSekarang,
            $akun['password']
        )
    ) {
        kirimJsonAkun([
            'error' => 'Password saat ini salah.'
        ], 401);
    }

    $stmtCek = mysqli_prepare(
        $conn,
        'SELECT id_admin FROM admin
         WHERE username = ? AND id_admin <> ?
         LIMIT 1'
    );

    mysqli_stmt_bind_param(
        $stmtCek,
        'si',
        $username,
        $idAdmin
    );

    mysqli_stmt_execute($stmtCek);
    mysqli_stmt_store_result($stmtCek);

    $usernameDipakai = mysqli_stmt_num_rows($stmtCek) > 0;

    mysqli_stmt_close($stmtCek);

    if ($usernameDipakai) {
        kirimJsonAkun([
            'error' => 'Username sudah digunakan.'
        ], 409);
    }

    // Sekaligus migrasikan password lama jika diperlukan.
    if (
        $passwordBaru !== '' ||
        password_get_info($akun['password'])['algo'] === null
    ) {
        $passwordHash = password_hash(
            $passwordBaru !== ''
                ? $passwordBaru
                : $passwordSekarang,
            PASSWORD_DEFAULT
        );

        $stmtUpdate = mysqli_prepare(
            $conn,
            'UPDATE admin
             SET username = ?, password = ?
             WHERE id_admin = ?'
        );

        mysqli_stmt_bind_param(
            $stmtUpdate,
            'ssi',
            $username,
            $passwordHash,
            $idAdmin
        );
    } else {
        $stmtUpdate = mysqli_prepare(
            $conn,
            'UPDATE admin SET username = ?
             WHERE id_admin = ?'
        );

        mysqli_stmt_bind_param(
            $stmtUpdate,
            'si',
            $username,
            $idAdmin
        );
    }

    if (!mysqli_stmt_execute($stmtUpdate)) {
        throw new RuntimeException('Perubahan akun gagal.');
    }

    mysqli_stmt_close($stmtUpdate);

    $_SESSION['username'] = $username;

    session_regenerate_id(true);

    kirimJsonAkun([
        'message' => 'Perubahan akun berhasil disimpan.',
        'username' => $username
    ]);

} catch (Throwable $error) {
    error_log($error->getMessage());

    if ((int) $error->getCode() === 1062) {
        kirimJsonAkun([
            'error' => 'Username sudah digunakan.'
        ], 409);
    }

    kirimJsonAkun([
        'error' => 'Terjadi kesalahan saat memproses akun.'
    ], 500);
}
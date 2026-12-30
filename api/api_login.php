<?php
require_once '../functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function kirimJsonLogin($data, $kodeStatus = 200)
{
    http_response_code($kodeStatus);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function periksaPasswordLogin($input, $tersimpan)
{
    $info = password_get_info($tersimpan);

    // Password yang sudah menggunakan password_hash().
    if ($info['algo'] !== null) {
        if (password_verify($input, $tersimpan)) {
            return [
                'valid' => true,
                'perlu_update' => password_needs_rehash(
                    $tersimpan,
                    PASSWORD_DEFAULT
                )
            ];
        }

        // Kompatibilitas dengan hash lama dari MD5.
        if (password_verify(md5($input), $tersimpan)) {
            return [
                'valid' => true,
                'perlu_update' => true
            ];
        }

        return [
            'valid' => false,
            'perlu_update' => false
        ];
    }

    // Password lama yang disimpan sebagai MD5.
    if (preg_match('/^[a-f0-9]{32}$/i', $tersimpan)) {
        return [
            'valid' => hash_equals(
                strtolower($tersimpan),
                md5($input)
            ),
            'perlu_update' => true
        ];
    }

    // Password teks biasa dari sistem lama.
    // Format hash yang tidak dikenal ditolak.
    if (str_starts_with($tersimpan, '$')) {
        return [
            'valid' => false,
            'perlu_update' => false
        ];
    }

    return [
        'valid' => hash_equals($tersimpan, $input),
        'perlu_update' => true
    ];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    kirimJsonLogin([
        'error' => 'Metode permintaan tidak didukung.'
    ], 405);
}

$username = $_POST['username'] ?? '';
$password = $_POST['password'] ?? '';

if (!is_string($username) || !is_string($password)) {
    kirimJsonLogin([
        'error' => 'Data login tidak valid.'
    ], 400);
}

$username = trim($username);

if (
    $username === '' ||
    $password === '' ||
    strlen($username) > 50 ||
    strlen($password) > 4096
) {
    kirimJsonLogin([
        'error' => 'Username atau password tidak valid.'
    ], 400);
}

try {
    $stmt = mysqli_prepare(
        $conn,
        'SELECT id_admin, username, password, nama_lengkap, role
         FROM admin
         WHERE username = ?
         LIMIT 1'
    );

    if (!$stmt) {
        throw new RuntimeException('Query login gagal.');
    }

    mysqli_stmt_bind_param($stmt, 's', $username);
    mysqli_stmt_execute($stmt);

    $admin = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmt)
    );

    mysqli_stmt_close($stmt);

    if (!$admin) {
        kirimJsonLogin([
            'error' => 'Username atau password salah.'
        ], 401);
    }

    $hasil = periksaPasswordLogin(
        $password,
        $admin['password']
    );

    if (!$hasil['valid']) {
        kirimJsonLogin([
            'error' => 'Username atau password salah.'
        ], 401);
    }

    if (!in_array(
        $admin['role'],
        ['Manager Operasional', 'Penguji'],
        true
    )) {
        kirimJsonLogin([
            'error' => 'Role akun belum valid. Hubungi pengelola.'
        ], 403);
    }

    if ($hasil['perlu_update']) {
        $passwordBaru = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        $stmtHash = mysqli_prepare(
            $conn,
            'UPDATE admin
             SET password = ?
             WHERE id_admin = ? AND BINARY password = BINARY ?'
        );

        if (!$stmtHash) {
            throw new RuntimeException('Pembaruan password gagal.');
        }

        $idAdmin = (int) $admin['id_admin'];
        $passwordLama = $admin['password'];

        mysqli_stmt_bind_param(
            $stmtHash,
            'sis',
            $passwordBaru,
            $idAdmin,
            $passwordLama
        );

        mysqli_stmt_execute($stmtHash);

        if (mysqli_stmt_affected_rows($stmtHash) !== 1) {
            mysqli_stmt_close($stmtHash);

            kirimJsonLogin([
                'error' => 'Data akun berubah. Silakan login kembali.'
            ], 409);
        }

        mysqli_stmt_close($stmtHash);
    }

    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Sesi login gagal diperbarui.');
    }

    $_SESSION = [];

    $_SESSION['login'] = true;
    $_SESSION['id_admin'] = (int) $admin['id_admin'];
    $_SESSION['username'] = $admin['username'];
    $_SESSION['nama_lengkap'] = $admin['nama_lengkap'];
    $_SESSION['role'] = $admin['role'];

    kirimJsonLogin([
        'message' => 'Login berhasil.',
        'redirect' => '../index.php'
    ]);

} catch (Throwable $error) {
    error_log($error->getMessage());

    kirimJsonLogin([
        'error' => 'Login gagal diproses. Silakan coba kembali.'
    ], 500);
}
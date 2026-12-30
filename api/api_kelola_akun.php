<?php
require_once '../functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function kirimJsonKelolaAkun($data, $kode = 200)
{
    http_response_code($kode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (
    empty($_SESSION['login']) ||
    empty($_SESSION['id_admin'])
) {
    kirimJsonKelolaAkun([
        'error' => 'Silakan login terlebih dahulu.'
    ], 401);
}

$idSaatIni = (int) $_SESSION['id_admin'];
$metode = $_SERVER['REQUEST_METHOD'];
$transaksiMulai = false;

try {
    // Periksa role akun dari database.
    $stmt = mysqli_prepare(
        $conn,
        'SELECT role FROM admin WHERE id_admin = ?'
    );

    if (!$stmt) {
        throw new RuntimeException('Pemeriksaan akun gagal.');
    }

    mysqli_stmt_bind_param($stmt, 'i', $idSaatIni);
    mysqli_stmt_execute($stmt);

    $akunSaatIni = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmt)
    );

    mysqli_stmt_close($stmt);

    if (!$akunSaatIni || $akunSaatIni['role'] !== 'Manager Operasional') {
        kirimJsonKelolaAkun([
            'error' => 'Kelola Akun hanya dapat diakses Manager Operasional.'
        ], 403);
    }

    // Ambil daftar akun dan token formulir.
    if ($metode === 'GET') {
        if (empty($_SESSION['csrf_kelola_akun'])) {
            $_SESSION['csrf_kelola_akun'] = bin2hex(
                random_bytes(32)
            );
        }

        $hasil = mysqli_query(
            $conn,
            'SELECT id_admin, username, nama_lengkap, role
             FROM admin
             ORDER BY nama_lengkap'
        );

        if (!$hasil) {
            throw new RuntimeException('Daftar akun gagal dimuat.');
        }

        $daftarAkun = [];

        while ($baris = mysqli_fetch_assoc($hasil)) {
            $daftarAkun[] = $baris;
        }

        kirimJsonKelolaAkun([
            'akun' => $daftarAkun,
            'id_admin_saat_ini' => $idSaatIni,
            'csrf_token' => $_SESSION['csrf_kelola_akun']
        ]);
    }

    if ($metode !== 'POST') {
        kirimJsonKelolaAkun([
            'error' => 'Metode permintaan tidak didukung.'
        ], 405);
    }

    // Periksa token keamanan.
    $token = $_POST['csrf_token'] ?? '';
    $tokenSesi = $_SESSION['csrf_kelola_akun'] ?? '';

    if (
        !is_string($token) ||
        $tokenSesi === '' ||
        !hash_equals($tokenSesi, $token)
    ) {
        kirimJsonKelolaAkun([
            'error' => 'Token keamanan tidak valid. Muat ulang halaman.'
        ], 403);
    }

    $idAdmin = filter_var(
        $_POST['id_admin'] ?? null,
        FILTER_VALIDATE_INT
    );

    $roleBaru = $_POST['role'] ?? '';

    if (!$idAdmin || $idAdmin < 1) {
        kirimJsonKelolaAkun([
            'error' => 'ID akun tidak valid.'
        ], 400);
    }

    if (!in_array(
        $roleBaru,
        ['Penguji', 'Manager Operasional'],
        true
    )) {
        kirimJsonKelolaAkun([
            'error' => 'Role akun tidak valid.'
        ], 400);
    }

    if ($idAdmin === $idSaatIni) {
        kirimJsonKelolaAkun([
            'error' => 'Role akun yang sedang digunakan tidak dapat diubah.'
        ], 403);
    }

    mysqli_begin_transaction($conn);
    $transaksiMulai = true;

    // Kunci data akun selama perubahan role.
    $hasilAkun = mysqli_query(
        $conn,
        'SELECT id_admin, role
         FROM admin
         ORDER BY id_admin
         FOR UPDATE'
    );

    if (!$hasilAkun) {
        throw new RuntimeException('Pemeriksaan role gagal.');
    }

    $akunTerdaftar = [];
    $jumlahManager = 0;

    while ($baris = mysqli_fetch_assoc($hasilAkun)) {
        $id = (int) $baris['id_admin'];
        $akunTerdaftar[$id] = $baris['role'];

        if ($baris['role'] === 'Manager Operasional') {
            $jumlahManager++;
        }
    }

    // Periksa kembali hak akses sebelum menyimpan.
    if (
        ($akunTerdaftar[$idSaatIni] ?? '') !== 'Manager Operasional'
    ) {
        mysqli_rollback($conn);
        $transaksiMulai = false;

        kirimJsonKelolaAkun([
            'error' => 'Hak akses kamu sudah berubah. Silakan login kembali.'
        ], 403);
    }

    if (!isset($akunTerdaftar[$idAdmin])) {
        mysqli_rollback($conn);
        $transaksiMulai = false;

        kirimJsonKelolaAkun([
            'error' => 'Akun tidak ditemukan.'
        ], 404);
    }

    if (
        $akunTerdaftar[$idAdmin] === 'Manager Operasional' &&
        $roleBaru === 'Penguji' &&
        $jumlahManager <= 1
    ) {
        mysqli_rollback($conn);
        $transaksiMulai = false;

        kirimJsonKelolaAkun([
            'error' => 'Manager Operasional terakhir tidak dapat diubah menjadi Penguji.'
        ], 409);
    }

    $stmtUpdate = mysqli_prepare(
        $conn,
        'UPDATE admin SET role = ? WHERE id_admin = ?'
    );

    if (!$stmtUpdate) {
        throw new RuntimeException('Pembaruan role gagal.');
    }

    mysqli_stmt_bind_param(
        $stmtUpdate,
        'si',
        $roleBaru,
        $idAdmin
    );

    if (!mysqli_stmt_execute($stmtUpdate)) {
        throw new RuntimeException('Role gagal disimpan.');
    }

    mysqli_stmt_close($stmtUpdate);

    mysqli_commit($conn);
    $transaksiMulai = false;

    kirimJsonKelolaAkun([
        'message' => 'Role akun berhasil diperbarui.'
    ]);

} catch (Throwable $error) {
    if ($transaksiMulai) {
        mysqli_rollback($conn);
    }

    error_log($error->getMessage());

    kirimJsonKelolaAkun([
        'error' => 'Kelola Akun gagal diproses.'
    ], 500);
}
<?php
require_once '../functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function kirimJson($data, $kodeStatus = 200)
{
    http_response_code($kodeStatus);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Periksa akun dan role terbaru.
wajibLoginApi();

$metode = $_SERVER['REQUEST_METHOD'];

if (!in_array($metode, ['GET', 'POST'], true)) {
    kirimJson([
        'error' => 'Metode permintaan tidak didukung.'
    ], 405);
}

if (empty($_SESSION['csrf_jabatan'])) {
    $_SESSION['csrf_jabatan'] = bin2hex(random_bytes(32));
}

if ($metode === 'POST') {
    wajibManagerApi();

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_jabatan'], $token)
    ) {
        kirimJson([
            'error' => 'Sesi formulir tidak valid. Muat ulang halaman.'
        ], 403);
    }
}

try {

    if ($metode === 'POST') {
        $aksi = $_POST['aksi'] ?? 'tambah';

        if (!in_array($aksi, ['tambah', 'hapus'], true)) {
            kirimJson([
                'error' => 'Aksi tidak dikenal.'
            ], 400);
        }

        // HAPUS JABATAN
        if ($aksi === 'hapus') {
            $idJabatan = filter_var(
                $_POST['id_jabatan'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$idJabatan || $idJabatan < 1) {
                kirimJson([
                    'error' => 'ID jabatan tidak valid.'
                ], 400);
            }

            $stmt = mysqli_prepare(
                $conn,
                'DELETE FROM jabatan WHERE id_jabatan = ?'
            );

            mysqli_stmt_bind_param(
                $stmt,
                'i',
                $idJabatan
            );

            if (!mysqli_stmt_execute($stmt)) {
                kirimJson([
                    'error' => 'Jabatan gagal dihapus.'
                ], 409);
            }

            if (mysqli_stmt_affected_rows($stmt) === 0) {
                kirimJson([
                    'error' => 'Jabatan tidak ditemukan.'
                ], 404);
            }

            kirimJson([
                'message' => 'Jabatan berhasil dihapus.'
            ]);
        }

        // TAMBAH JABATAN
        $namaJabatan = trim($_POST['nama_jabatan'] ?? '');

        $gajiPokok = filter_var(
            $_POST['gaji_pokok'] ?? null,
            FILTER_VALIDATE_INT
        );

        $tunjanganJabatan = filter_var(
            $_POST['tunjangan_jabatan'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (
            $namaJabatan === '' ||
            $gajiPokok === false ||
            $gajiPokok === null ||
            $tunjanganJabatan === false ||
            $tunjanganJabatan === null ||
            $gajiPokok < 0 ||
            $tunjanganJabatan < 0
        ) {
            kirimJson([
                'error' => 'Isi semua data jabatan dengan benar.'
            ], 400);
        }

        $stmt = mysqli_prepare(
            $conn,
            'INSERT INTO jabatan
                (nama_jabatan, gaji_pokok, tunjangan_jabatan)
             VALUES (?, ?, ?)'
        );

        mysqli_stmt_bind_param(
            $stmt,
            'sii',
            $namaJabatan,
            $gajiPokok,
            $tunjanganJabatan
        );

        if (!mysqli_stmt_execute($stmt)) {
            kirimJson([
                'error' => 'Jabatan gagal disimpan.'
            ], 500);
        }

        kirimJson([
            'message' => 'Jabatan berhasil ditambahkan.'
        ], 201);
    }

    // TAMPILKAN DAFTAR JABATAN
    $query = mysqli_query(
        $conn,
        'SELECT
            id_jabatan,
            nama_jabatan,
            gaji_pokok,
            tunjangan_jabatan
         FROM jabatan
         ORDER BY nama_jabatan'
    );

    if (!$query) {
        throw new RuntimeException(
            'Data jabatan gagal diambil.'
        );
    }

    $daftarJabatan = [];

    while ($baris = mysqli_fetch_assoc($query)) {
        $daftarJabatan[] = $baris;
    }

    kirimJson([
    'jabatan' => $daftarJabatan,
    'csrf_token' => $_SESSION['csrf_jabatan']
]);
} catch (Throwable $error) {
    error_log($error->getMessage());

    if (
        $error instanceof mysqli_sql_exception &&
        (int) $error->getCode() === 1451
    ) {
        kirimJson([
            'error' => 'Jabatan masih digunakan oleh karyawan.'
        ], 409);
    }

    if (
        $error instanceof mysqli_sql_exception &&
        (int) $error->getCode() === 1062
    ) {
        kirimJson([
            'error' => 'Data jabatan sudah tersedia.'
        ], 409);
    }

    kirimJson([
        'error' => 'Terjadi kesalahan saat memproses jabatan.'
    ], 500);
}
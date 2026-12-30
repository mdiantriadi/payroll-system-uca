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

wajibLoginApi();

$metode = $_SERVER['REQUEST_METHOD'];

if (!in_array($metode, ['GET', 'POST'], true)) {
    kirimJson([
        'error' => 'Metode permintaan tidak didukung.'
    ], 405);
}

if (empty($_SESSION['csrf_karyawan'])) {
    $_SESSION['csrf_karyawan'] = bin2hex(random_bytes(32));
}

if ($metode === 'POST') {
    wajibManagerApi();

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_karyawan'], $token)
    ) {
        kirimJson([
            'error' => 'Sesi formulir tidak valid. Muat ulang halaman.'
        ], 403);
    }
}

try {
    if ($metode === 'POST') {
        $aksi = $_POST['aksi'] ?? '';

        if (!in_array($aksi, ['tambah', 'edit'], true)) {
            kirimJson([
                'error' => 'Aksi tidak dikenal.'
            ], 400);
        }

        $nik = $_POST['nik'] ?? '';
        $namaKaryawan = $_POST['nama_karyawan'] ?? '';
        $jenisKelamin = $_POST['jenis_kelamin'] ?? '';
        $tanggalMasuk = $_POST['tanggal_masuk'] ?? '';
        $noTelepon = $_POST['no_telepon'] ?? '';
        $alamat = $_POST['alamat'] ?? '';

        foreach ([
            $nik,
            $namaKaryawan,
            $jenisKelamin,
            $tanggalMasuk,
            $noTelepon,
            $alamat
        ] as $nilai) {
            if (!is_string($nilai)) {
                kirimJson([
                    'error' => 'Format data karyawan tidak valid.'
                ], 400);
            }
        }

        $nik = trim($nik);
        $namaKaryawan = trim($namaKaryawan);
        $noTelepon = trim($noTelepon);
        $alamat = trim($alamat);

        $idJabatan = filter_var(
            $_POST['id_jabatan'] ?? null,
            FILTER_VALIDATE_INT
        );

        $tanggalValid = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $tanggalMasuk
        );

        if (
            $nik === '' ||
            $namaKaryawan === '' ||
            !in_array($jenisKelamin, ['L', 'P'], true) ||
            !$idJabatan ||
            $idJabatan < 1 ||
            !$tanggalValid ||
            $tanggalValid->format('Y-m-d') !== $tanggalMasuk
        ) {
            kirimJson([
                'error' => 'Periksa kembali data karyawan.'
            ], 400);
        }

        // Pastikan jabatan tersedia.
        $cekJabatan = mysqli_prepare(
            $conn,
            'SELECT id_jabatan
             FROM jabatan
             WHERE id_jabatan = ?
             LIMIT 1'
        );

        mysqli_stmt_bind_param(
            $cekJabatan,
            'i',
            $idJabatan
        );

        mysqli_stmt_execute($cekJabatan);
        mysqli_stmt_store_result($cekJabatan);

        $jabatanAda = mysqli_stmt_num_rows($cekJabatan) > 0;

        mysqli_stmt_close($cekJabatan);

        if (!$jabatanAda) {
            kirimJson([
                'error' => 'Jabatan tidak ditemukan.'
            ], 404);
        }

        // TAMBAH KARYAWAN
        if ($aksi === 'tambah') {
            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO karyawan
                    (
                        nik,
                        nama_karyawan,
                        jenis_kelamin,
                        id_jabatan,
                        tanggal_masuk,
                        no_telepon,
                        alamat
                    )
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );

            mysqli_stmt_bind_param(
                $stmt,
                'sssisss',
                $nik,
                $namaKaryawan,
                $jenisKelamin,
                $idJabatan,
                $tanggalMasuk,
                $noTelepon,
                $alamat
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new RuntimeException(
                    'Data karyawan gagal disimpan.'
                );
            }

            mysqli_stmt_close($stmt);

            kirimJson([
                'message' => 'Karyawan berhasil ditambahkan.'
            ], 201);
        }

        // EDIT KARYAWAN
        $idKaryawan = filter_var(
            $_POST['id_karyawan'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$idKaryawan || $idKaryawan < 1) {
            kirimJson([
                'error' => 'ID karyawan tidak valid.'
            ], 400);
        }

        $cek = mysqli_prepare(
            $conn,
            'SELECT id_karyawan
             FROM karyawan
             WHERE id_karyawan = ?
             LIMIT 1'
        );

        mysqli_stmt_bind_param($cek, 'i', $idKaryawan);
        mysqli_stmt_execute($cek);
        mysqli_stmt_store_result($cek);

        $karyawanAda = mysqli_stmt_num_rows($cek) > 0;

        mysqli_stmt_close($cek);

        if (!$karyawanAda) {
            kirimJson([
                'error' => 'Karyawan tidak ditemukan.'
            ], 404);
        }

        $stmt = mysqli_prepare(
            $conn,
            'UPDATE karyawan
             SET nik = ?,
                 nama_karyawan = ?,
                 jenis_kelamin = ?,
                 id_jabatan = ?,
                 tanggal_masuk = ?,
                 no_telepon = ?,
                 alamat = ?
             WHERE id_karyawan = ?'
        );

        mysqli_stmt_bind_param(
            $stmt,
            'sssisssi',
            $nik,
            $namaKaryawan,
            $jenisKelamin,
            $idJabatan,
            $tanggalMasuk,
            $noTelepon,
            $alamat,
            $idKaryawan
        );

        if (!mysqli_stmt_execute($stmt)) {
            throw new RuntimeException(
                'Data karyawan gagal diperbarui.'
            );
        }

        mysqli_stmt_close($stmt);

        kirimJson([
            'message' => 'Data karyawan berhasil diperbarui.'
        ]);
    }

    // TAMPILKAN DAFTAR KARYAWAN
    $query = mysqli_query(
        $conn,
        'SELECT
            k.id_karyawan,
            k.nik,
            k.nama_karyawan,
            k.jenis_kelamin,
            k.tanggal_masuk,
            k.no_telepon,
            k.alamat,
            k.id_jabatan,
            j.nama_jabatan
         FROM karyawan k
         LEFT JOIN jabatan j
            ON k.id_jabatan = j.id_jabatan
         ORDER BY k.nama_karyawan'
    );

    if (!$query) {
        throw new RuntimeException(
            'Data karyawan gagal diambil.'
        );
    }

    $daftarKaryawan = [];

    while ($baris = mysqli_fetch_assoc($query)) {
        $daftarKaryawan[] = $baris;
    }

    kirimJson([
        'karyawan' => $daftarKaryawan,
        'csrf_token' => $_SESSION['csrf_karyawan']
    ]);

} catch (Throwable $error) {
    error_log($error->getMessage());

    if ((int) $error->getCode() === 1062) {
        kirimJson([
            'error' => 'NIK sudah digunakan oleh karyawan lain.'
        ], 409);
    }

    if ((int) $error->getCode() === 1452) {
        kirimJson([
            'error' => 'Jabatan yang dipilih tidak tersedia.'
        ], 409);
    }

    kirimJson([
        'error' => 'Terjadi kesalahan saat memproses data karyawan.'
    ], 500);
}
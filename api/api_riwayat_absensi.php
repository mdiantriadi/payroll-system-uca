<?php
require_once '../functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function kirimJsonRiwayat($data, $kodeStatus = 200)
{
    http_response_code($kodeStatus);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Manager dan Penguji dapat melihat riwayat.
wajibLoginApi();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    kirimJsonRiwayat([
        'error' => 'Metode permintaan tidak didukung.'
    ], 405);
}

$daftarBulan = [
    'Januari', 'Februari', 'Maret', 'April',
    'Mei', 'Juni', 'Juli', 'Agustus',
    'September', 'Oktober', 'November', 'Desember'
];

$bulan = $_GET['bulan'] ?? '';
$tahunInput = $_GET['tahun'] ?? '';
$search = $_GET['search'] ?? '';

if (
    !is_string($bulan) ||
    !is_string($tahunInput) ||
    !is_string($search)
) {
    kirimJsonRiwayat([
        'error' => 'Filter riwayat tidak valid.'
    ], 400);
}

$search = trim($search);

if ($bulan !== '' && !in_array($bulan, $daftarBulan, true)) {
    kirimJsonRiwayat([
        'error' => 'Bulan tidak valid.'
    ], 400);
}

$tahun = null;

if ($tahunInput !== '') {
    $tahun = filter_var($tahunInput, FILTER_VALIDATE_INT);

    if ($tahun === false || $tahun < 2000 || $tahun > 2100) {
        kirimJsonRiwayat([
            'error' => 'Tahun tidak valid.'
        ], 400);
    }
}

if (strlen($search) > 100) {
    kirimJsonRiwayat([
        'error' => 'Kata pencarian maksimal 100 karakter.'
    ], 400);
}

$batas = 500;

try {
    $kondisi = [];
    $tipe = '';
    $nilai = [];

    // Filter bulan.
    if ($bulan !== '') {
        $kondisi[] = 'bulan = ?';
        $tipe .= 's';
        $nilai[] = $bulan;
    }

    // Filter tahun.
    if ($tahun !== null) {
        $kondisi[] = 'tahun = ?';
        $tipe .= 'i';
        $nilai[] = $tahun;
    }

    // Pencarian nama karyawan atau admin.
    if ($search !== '') {
        $kondisi[] = '(
            nama_karyawan LIKE ?
            OR nama_admin LIKE ?
            OR aksi LIKE ?
        )';

        $polaCari = '%' . $search . '%';

        $tipe .= 'sss';
        $nilai[] = $polaCari;
        $nilai[] = $polaCari;
        $nilai[] = $polaCari;
    }

    $sql = '
        SELECT
            id_riwayat,
            id_admin,
            nama_admin,
            id_karyawan,
            nama_karyawan,
            bulan,
            tahun,
            aksi,
            data_sebelum,
            data_sesudah,
            waktu_perubahan
        FROM riwayat_absensi
    ';

    if (count($kondisi) > 0) {
        $sql .= ' WHERE ' . implode(' AND ', $kondisi);
    }

    $sql .= '
        ORDER BY waktu_perubahan DESC, id_riwayat DESC
        LIMIT 500
    ';

    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        throw new RuntimeException('Query riwayat gagal disiapkan.');
    }

    if ($tipe !== '') {
        mysqli_stmt_bind_param($stmt, $tipe, ...$nilai);
    }

    if (!mysqli_stmt_execute($stmt)) {
        throw new RuntimeException('Query riwayat gagal dijalankan.');
    }

    $hasil = mysqli_stmt_get_result($stmt);
    $daftarRiwayat = [];

    while ($baris = mysqli_fetch_assoc($hasil)) {
        // Ubah JSON database menjadi objek untuk JavaScript.
        foreach (['data_sebelum', 'data_sesudah'] as $kolom) {
            if ($baris[$kolom] === null || $baris[$kolom] === '') {
                $baris[$kolom] = null;
                continue;
            }

            $decoded = json_decode($baris[$kolom], true);

            $baris[$kolom] = is_array($decoded)
                ? $decoded
                : null;
        }

        $daftarRiwayat[] = $baris;
    }

    mysqli_stmt_close($stmt);

    kirimJsonRiwayat([
        'riwayat' => $daftarRiwayat,
        'jumlah' => count($daftarRiwayat),
        'batas' => $batas
    ]);

} catch (Throwable $error) {
    error_log($error->getMessage());

    kirimJsonRiwayat([
        'error' => 'Riwayat absensi gagal dimuat.'
    ], 500);
}
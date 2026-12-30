<?php
require_once '../functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function kirimJsonDashboard($data, $kodeStatus = 200)
{
    http_response_code($kodeStatus);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

wajibLoginApi();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    kirimJsonDashboard([
        'error' => 'Metode permintaan tidak didukung.'
    ], 405);
}

$daftarBulan = [
    'Januari', 'Februari', 'Maret', 'April',
    'Mei', 'Juni', 'Juli', 'Agustus',
    'September', 'Oktober', 'November', 'Desember'
];

$bulan = $_GET['bulan']
    ?? $daftarBulan[(int) date('n') - 1];

$tahun = isset($_GET['tahun'])
    ? filter_var($_GET['tahun'], FILTER_VALIDATE_INT)
    : (int) date('Y');

$kataCari = $_GET['search'] ?? '';

if (
    !in_array($bulan, $daftarBulan, true) ||
    $tahun === false ||
    $tahun < 2000 ||
    $tahun > 2100 ||
    !is_string($kataCari)
) {
    kirimJsonDashboard([
        'error' => 'Filter dashboard tidak valid.'
    ], 400);
}

$kataCari = trim($kataCari);

if (strlen($kataCari) > 100) {
    kirimJsonDashboard([
        'error' => 'Kata pencarian maksimal 100 karakter.'
    ], 400);
}

try {
    $summary = getSummaryGaji($conn, $bulan, $tahun);

    $statistik = getStatistikMetrik(
        $conn,
        $bulan,
        $tahun
    );

    $hasilGajiJabatan = getGajiPerjabatan(
        $conn,
        $bulan,
        $tahun
    );

    $hasilJadwalLibur = getJadwalLibur($conn);

    $hasilRincian = getRincianKaryawan(
        $conn,
        $kataCari,
        $bulan,
        $tahun
    );

    $rincianKaryawan = [];
    $gajiPerJabatan = [];
    $jadwalLibur = [];

    while ($baris = mysqli_fetch_assoc($hasilGajiJabatan)) {
        $gajiPerJabatan[] = $baris;
    }

    while ($baris = mysqli_fetch_assoc($hasilJadwalLibur)) {
        $jadwalLibur[] = $baris;
    }

    while ($baris = mysqli_fetch_assoc($hasilRincian)) {
        $rincianKaryawan[] = $baris;
    }

    kirimJsonDashboard([
        'bulan' => $bulan,
        'tahun' => $tahun,
        'summary' => $summary,
        'statistik' => $statistik,
        'gaji_per_jabatan' => $gajiPerJabatan,
        'jadwal_libur' => $jadwalLibur,
        'rincian_karyawan' => $rincianKaryawan
    ]);

} catch (Throwable $error) {
    error_log($error->getMessage());

    kirimJsonDashboard([
        'error' => 'Dashboard gagal dimuat.'
    ], 500);
}
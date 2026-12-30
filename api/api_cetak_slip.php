<?php
require_once '../functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function kirimJsonSlip($data, $kodeStatus = 200)
{
    http_response_code($kodeStatus);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

wajibLoginApi();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    kirimJsonSlip([
        'error' => 'Metode permintaan tidak didukung.'
    ], 405);
}

$idKaryawan = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT
);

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

if (!$idKaryawan || $idKaryawan < 1) {
    kirimJsonSlip([
        'error' => 'ID karyawan tidak valid.'
    ], 400);
}

if (
    !in_array($bulan, $daftarBulan, true) ||
    $tahun === false ||
    $tahun < 2000 ||
    $tahun > 2100
) {
    kirimJsonSlip([
        'error' => 'Bulan atau tahun tidak valid.'
    ], 400);
}

try {
    $sql = "
        SELECT
            k.id_karyawan,
            k.nik,
            k.nama_karyawan,
            k.tanggal_masuk,
            j.nama_jabatan,
            j.gaji_pokok,
            j.tunjangan_jabatan,
            a.hadir,
            a.sakit,
            a.izin,
            a.cuti,
            a.alpa,
            kg.bonus_lembur,
            kg.potongan_kasbon,
            g.total_gaji_bersih,
            g.status_pembayaran
        FROM karyawan k
        JOIN jabatan j
            ON k.id_jabatan = j.id_jabatan
        LEFT JOIN absensi a
            ON k.id_karyawan = a.id_karyawan
            AND a.bulan = ? AND a.tahun = ?
        LEFT JOIN komponen_gaji kg
            ON k.id_karyawan = kg.id_karyawan
            AND kg.bulan = ? AND kg.tahun = ?
        LEFT JOIN gaji g
            ON k.id_karyawan = g.id_karyawan
            AND g.bulan = ? AND g.tahun = ?
        WHERE k.id_karyawan = ?
        LIMIT 1
    ";

    $stmt = mysqli_prepare($conn, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        'sisisii',
        $bulan,
        $tahun,
        $bulan,
        $tahun,
        $bulan,
        $tahun,
        $idKaryawan
    );

    mysqli_stmt_execute($stmt);

    $data = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmt)
    );

    mysqli_stmt_close($stmt);

    if (!$data) {
        kirimJsonSlip([
            'error' => 'Data karyawan tidak ditemukan.'
        ], 404);
    }

    $nomorBulan = array_search(
        $bulan,
        $daftarBulan,
        true
    ) + 1;

    $akhirPeriode = new DateTimeImmutable(
        sprintf('%04d-%02d-01', $tahun, $nomorBulan)
    );

    $akhirPeriode = $akhirPeriode->modify(
        'last day of this month'
    );

    $tanggalMasuk = new DateTimeImmutable(
        $data['tanggal_masuk']
    );

    $ulangTahun = $tanggalMasuk->modify('+1 year');
    $ulangTahunTerakhir = null;
    $jumlahJatahTahunan = 0;

    while ($ulangTahun <= $akhirPeriode) {
        $jumlahJatahTahunan++;
        $ulangTahunTerakhir = $ulangTahun;
        $ulangTahun = $ulangTahun->modify('+1 year');
    }

    $jatahCutiTahunIni = $jumlahJatahTahunan > 0 ? 12 : 0;
    $sisaCutiSebelumnya = 0;
    $cutiTerpakaiSiklusIni = 0;

    if ($jumlahJatahTahunan > 0) {
        $kunciSiklusIni =
            ((int) $ulangTahunTerakhir->format('Y') * 12)
            + (int) $ulangTahunTerakhir->format('n');

        $kunciPeriode = ($tahun * 12) + $nomorBulan;

        $stmtCuti = mysqli_prepare(
            $conn,
            'SELECT bulan, tahun, cuti
             FROM absensi
             WHERE id_karyawan = ? AND cuti > 0'
        );

        mysqli_stmt_bind_param(
            $stmtCuti,
            'i',
            $idKaryawan
        );

        mysqli_stmt_execute($stmtCuti);

        $hasilCuti = mysqli_stmt_get_result($stmtCuti);

        $cutiSebelumnya = 0;

        while ($baris = mysqli_fetch_assoc($hasilCuti)) {
            $indeksBulan = array_search(
                $baris['bulan'],
                $daftarBulan,
                true
            );

            if ($indeksBulan === false) {
                continue;
            }

            $kunciCuti =
                ((int) $baris['tahun'] * 12)
                + $indeksBulan + 1;

            if ($kunciCuti < $kunciSiklusIni) {
                $cutiSebelumnya += (int) $baris['cuti'];

            } elseif ($kunciCuti <= $kunciPeriode) {
                $cutiTerpakaiSiklusIni +=
                    (int) $baris['cuti'];
            }
        }

        mysqli_stmt_close($stmtCuti);

        $jatahSebelumnya =
            max(0, $jumlahJatahTahunan - 1) * 12;

        $sisaCutiSebelumnya = max(
            0,
            $jatahSebelumnya - $cutiSebelumnya
        );
    }

    $sisaCutiTotal = max(
        0,
        $sisaCutiSebelumnya
        + $jatahCutiTahunIni
        - $cutiTerpakaiSiklusIni
    );

    $loyalitas = getStatusLoyalitas(
        $data['tanggal_masuk']
    );

    $gajiPokok = (float) $data['gaji_pokok'];
    $tunjangan = (float) $data['tunjangan_jabatan'];
    $bonusLembur = (float) ($data['bonus_lembur'] ?? 0);
    $bonusLoyalitas = (float) $loyalitas['bonus'];
    $kasbon = (float) ($data['potongan_kasbon'] ?? 0);

    // Gunakan nilai tersimpan jika penggajian sudah tersedia.
    $gajiBersih = $data['total_gaji_bersih'] !== null
        ? (float) $data['total_gaji_bersih']
        : $gajiPokok
            + $tunjangan
            + $bonusLembur
            + $bonusLoyalitas
            - $kasbon;

    kirimJsonSlip([
        'bulan' => $bulan,
        'tahun' => $tahun,

        'karyawan' => [
            'id_karyawan' => $data['id_karyawan'],
            'nik' => $data['nik'],
            'nama_karyawan' => $data['nama_karyawan'],
            'tanggal_masuk' => $data['tanggal_masuk'],
            'nama_jabatan' => $data['nama_jabatan']
        ],

        'loyalitas' => $loyalitas,

        'kehadiran' => [
            'hadir' => (int) ($data['hadir'] ?? 0),
            'sakit' => (int) ($data['sakit'] ?? 0),
            'izin' => (int) ($data['izin'] ?? 0),
            'cuti' => (int) ($data['cuti'] ?? 0),
            'alpa' => (int) ($data['alpa'] ?? 0)
        ],

        'cuti_tahunan' => [
            'memenuhi_syarat' => $jumlahJatahTahunan > 0,
            'jatah_tahun_ini' => $jatahCutiTahunIni,
            'sisa_dibawa_dari_sebelumnya' => $sisaCutiSebelumnya,
            'dipakai_siklus_ini' => $cutiTerpakaiSiklusIni,
            'sisa_total' => $sisaCutiTotal
        ],

        'gaji' => [
            'gaji_pokok' => $gajiPokok,
            'tunjangan_jabatan' => $tunjangan,
            'bonus_lembur' => $bonusLembur,
            'bonus_loyalitas' => $bonusLoyalitas,
            'potongan_kasbon' => $kasbon,
            'total_gaji_bersih' => $gajiBersih,
            'status_pembayaran' =>
                $data['status_pembayaran'] ?? 'Belum diproses'
        ]
    ]);

} catch (Throwable $error) {
    error_log($error->getMessage());

    kirimJsonSlip([
        'error' => 'Slip gaji gagal dimuat.'
    ], 500);
}
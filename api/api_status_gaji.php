<?php
require_once '../functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function kirimJsonStatusGaji($data, $kodeStatus = 200)
{
    http_response_code($kodeStatus);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

wajibManagerApi();

$metode = $_SERVER['REQUEST_METHOD'];

// Ambil token keamanan.
if ($metode === 'GET') {
    if (empty($_SESSION['csrf_status_gaji'])) {
        $_SESSION['csrf_status_gaji'] = bin2hex(random_bytes(32));
    }

    kirimJsonStatusGaji([
        'csrf_token' => $_SESSION['csrf_status_gaji']
    ]);
}

if ($metode !== 'POST') {
    kirimJsonStatusGaji([
        'error' => 'Metode permintaan tidak didukung.'
    ], 405);
}

// Periksa token CSRF.
$token = $_POST['csrf_token'] ?? '';
$tokenSesi = $_SESSION['csrf_status_gaji'] ?? '';

if (
    !is_string($token) ||
    !is_string($tokenSesi) ||
    $tokenSesi === '' ||
    !hash_equals($tokenSesi, $token)
) {
    kirimJsonStatusGaji([
        'error' => 'Sesi formulir tidak valid. Muat ulang halaman.'
    ], 403);
}

$idGaji = filter_var(
    $_POST['id_gaji'] ?? null,
    FILTER_VALIDATE_INT
);

$status = $_POST['status_pembayaran'] ?? '';

if (!$idGaji || $idGaji < 1) {
    kirimJsonStatusGaji([
        'error' => 'ID penggajian tidak valid.'
    ], 400);
}

if (!in_array($status, ['Proses', 'Sudah Dibayar', 'Tertunda'], true)) {
    kirimJsonStatusGaji([
        'error' => 'Status pembayaran tidak valid.'
    ], 400);
}

$daftarBulan = [
    'Januari', 'Februari', 'Maret', 'April',
    'Mei', 'Juni', 'Juli', 'Agustus',
    'September', 'Oktober', 'November', 'Desember'
];

$transaksiMulai = false;

try {
    if (!mysqli_begin_transaction($conn)) {
        throw new RuntimeException('Transaksi gagal dimulai.');
    }

    $transaksiMulai = true;

    $stmt = mysqli_prepare(
        $conn,
        'SELECT id_gaji, id_karyawan, bulan, tahun, status_pembayaran
         FROM gaji
         WHERE id_gaji = ?
         FOR UPDATE'
    );

    mysqli_stmt_bind_param($stmt, 'i', $idGaji);
    mysqli_stmt_execute($stmt);

    $gaji = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    mysqli_stmt_close($stmt);

    if (!$gaji) {
        mysqli_rollback($conn);
        $transaksiMulai = false;

        kirimJsonStatusGaji([
            'error' => 'Data penggajian tidak ditemukan.'
        ], 404);
    }

    $statusLama = $gaji['status_pembayaran'];

    if ($statusLama === 'Sudah Dibayar') {
        if ($status === 'Sudah Dibayar') {
            mysqli_commit($conn);
            $transaksiMulai = false;

            kirimJsonStatusGaji([
                'message' => 'Gaji sudah dibayar sebelumnya.'
            ]);
        }

        mysqli_rollback($conn);
        $transaksiMulai = false;

        kirimJsonStatusGaji([
            'error' => 'Gaji yang sudah dibayar perlu melalui proses pembatalan pembayaran.'
        ], 409);
    }

    $idKaryawan = (int) $gaji['id_karyawan'];
    $bulan = $gaji['bulan'];
    $tahun = (int) $gaji['tahun'];

    $nomorBulan = array_search($bulan, $daftarBulan, true);

    if ($nomorBulan === false || $tahun < 2000 || $tahun > 2100) {
        mysqli_rollback($conn);
        $transaksiMulai = false;

        kirimJsonStatusGaji([
            'error' => 'Periode penggajian tidak valid.'
        ], 400);
    }

    $periode = sprintf('%04d-%02d-01', $tahun, $nomorBulan + 1);

    if ($status === 'Sudah Dibayar') {
        $stmtCicilan = mysqli_prepare(
            $conn,
            'SELECT
                c.id_cicilan,
                c.nominal_cicilan,
                c.status
             FROM cicilan_kasbon c
             JOIN kasbon k ON k.id_kasbon = c.id_kasbon
             WHERE k.id_karyawan = ?
               AND c.periode = ?
             FOR UPDATE'
        );

        mysqli_stmt_bind_param(
            $stmtCicilan,
            'is',
            $idKaryawan,
            $periode
        );

        mysqli_stmt_execute($stmtCicilan);

        $hasilCicilan = mysqli_stmt_get_result($stmtCicilan);
        $daftarIdCicilan = [];
        $totalCicilan = 0;

        while ($cicilan = mysqli_fetch_assoc($hasilCicilan)) {
            if ($cicilan['status'] === 'Sudah Dibayar') {
                mysqli_rollback($conn);
                $transaksiMulai = false;

                kirimJsonStatusGaji([
                    'error' => 'Cicilan periode ini sudah tercatat dibayar. Periksa data pembayaran.'
                ], 409);
            }

            $daftarIdCicilan[] = (int) $cicilan['id_cicilan'];
            $totalCicilan += (float) $cicilan['nominal_cicilan'];
        }

        mysqli_stmt_close($stmtCicilan);

        if ($totalCicilan > 0) {
            $stmtPotongan = mysqli_prepare(
                $conn,
                'SELECT potongan_kasbon
                 FROM komponen_gaji
                 WHERE id_karyawan = ?
                   AND bulan = ?
                   AND tahun = ?
                 FOR UPDATE'
            );

            mysqli_stmt_bind_param(
                $stmtPotongan,
                'isi',
                $idKaryawan,
                $bulan,
                $tahun
            );

            mysqli_stmt_execute($stmtPotongan);

            $hasilPotongan = mysqli_stmt_get_result($stmtPotongan);

            if (mysqli_num_rows($hasilPotongan) !== 1) {
                mysqli_rollback($conn);
                $transaksiMulai = false;

                kirimJsonStatusGaji([
                    'error' => 'Komponen gaji belum tersedia atau tercatat lebih dari sekali.'
                ], 409);
            }

            $komponen = mysqli_fetch_assoc($hasilPotongan);
            $potonganTercatat = (float) $komponen['potongan_kasbon'];

            mysqli_stmt_close($stmtPotongan);

            if (abs($potonganTercatat - $totalCicilan) >= 0.005) {
                mysqli_rollback($conn);
                $transaksiMulai = false;

                kirimJsonStatusGaji([
                    'error' => 'Potongan kasbon pada komponen gaji belum sesuai dengan jadwal cicilan.'
                ], 409);
            }
        }

        $stmtUpdateGaji = mysqli_prepare(
            $conn,
            'UPDATE gaji
             SET status_pembayaran = ?,
                 tanggal_pembayaran = CURDATE()
             WHERE id_gaji = ?'
        );

        mysqli_stmt_bind_param(
            $stmtUpdateGaji,
            'si',
            $status,
            $idGaji
        );

        if (!mysqli_stmt_execute($stmtUpdateGaji)) {
            throw new RuntimeException('Gagal memperbarui gaji.');
        }

        mysqli_stmt_close($stmtUpdateGaji);

        if (count($daftarIdCicilan) > 0) {
            $stmtUpdateCicilan = mysqli_prepare(
                $conn,
                "UPDATE cicilan_kasbon
                 SET status = 'Sudah Dibayar',
                     tanggal_bayar = CURDATE()
                 WHERE id_cicilan = ?
                   AND status = 'Belum Dibayar'"
            );

            foreach ($daftarIdCicilan as $idCicilan) {
                mysqli_stmt_bind_param(
                    $stmtUpdateCicilan,
                    'i',
                    $idCicilan
                );

                if (
                    !mysqli_stmt_execute($stmtUpdateCicilan) ||
                    mysqli_stmt_affected_rows($stmtUpdateCicilan) !== 1
                ) {
                    throw new RuntimeException('Gagal memperbarui cicilan.');
                }
            }

            mysqli_stmt_close($stmtUpdateCicilan);
        }
    } else {
        $stmtUpdateGaji = mysqli_prepare(
            $conn,
            'UPDATE gaji
             SET status_pembayaran = ?,
                 tanggal_pembayaran = NULL
             WHERE id_gaji = ?'
        );

        mysqli_stmt_bind_param(
            $stmtUpdateGaji,
            'si',
            $status,
            $idGaji
        );

        if (!mysqli_stmt_execute($stmtUpdateGaji)) {
            throw new RuntimeException('Gagal memperbarui status gaji.');
        }

        mysqli_stmt_close($stmtUpdateGaji);
    }

    if (!mysqli_commit($conn)) {
        throw new RuntimeException('Transaksi gagal disimpan.');
    }

    $transaksiMulai = false;

    kirimJsonStatusGaji([
        'message' => 'Status pembayaran berhasil diperbarui.'
    ]);

} catch (Throwable $error) {
    if ($transaksiMulai) {
        mysqli_rollback($conn);
    }

    error_log($error->getMessage());

    kirimJsonStatusGaji([
        'error' => 'Status pembayaran gagal diperbarui.'
    ], 500);
}
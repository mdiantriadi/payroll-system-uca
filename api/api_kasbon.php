<?php
require_once '../functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function kirimJsonKasbon($data, $kodeStatus = 200)
{
    http_response_code($kodeStatus);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
wajibLoginApi();

$role = $_SESSION['role'] ?? '';

if (empty($_SESSION['csrf_kasbon'])) {
    $_SESSION['csrf_kasbon'] = bin2hex(random_bytes(32));
}

$metode = $_SERVER['REQUEST_METHOD'];

if ($metode === 'GET') {
    try {
        $idKasbon = filter_input(
            INPUT_GET,
            'id_kasbon',
            FILTER_VALIDATE_INT
        );

        if ($idKasbon !== null && ($idKasbon === false || $idKasbon < 1)) {
            kirimJsonKasbon(['error' => 'ID kasbon tidak valid.'], 400);
        }

        if ($idKasbon !== null) {
            $stmt = mysqli_prepare(
                $conn,
                'SELECT * FROM cicilan_kasbon
                 WHERE id_kasbon = ?
                 ORDER BY periode'
            );

            mysqli_stmt_bind_param($stmt, 'i', $idKasbon);
            mysqli_stmt_execute($stmt);

            $hasil = mysqli_stmt_get_result($stmt);
            $daftarCicilan = [];

            while ($baris = mysqli_fetch_assoc($hasil)) {
                $daftarCicilan[] = $baris;
            }

            kirimJsonKasbon(['cicilan' => $daftarCicilan]);
        }

        $query = mysqli_query(
            $conn,
            "SELECT
                b.id_kasbon,
                b.id_karyawan,
                k.nik,
                k.nama_karyawan,
                j.nama_jabatan,
                b.tanggal_kasbon,
                b.nominal_kasbon,
                b.cicilan_per_bulan,
                b.keterangan,
                COALESCE(c.total_terbayar, 0) AS total_terbayar,
                b.nominal_kasbon - COALESCE(c.total_terbayar, 0)
                    AS sisa_kasbon,
                CASE
                    WHEN COALESCE(c.total_terbayar, 0) >= b.nominal_kasbon
                    THEN 'Lunas'
                    ELSE 'Aktif'
                END AS status_kasbon
             FROM kasbon b
             JOIN karyawan k ON b.id_karyawan = k.id_karyawan
             LEFT JOIN jabatan j ON k.id_jabatan = j.id_jabatan
             LEFT JOIN (
                 SELECT id_kasbon, SUM(nominal_cicilan) AS total_terbayar
                 FROM cicilan_kasbon
                 WHERE status = 'Sudah Dibayar'
                 GROUP BY id_kasbon
             ) c ON b.id_kasbon = c.id_kasbon
             ORDER BY b.tanggal_kasbon DESC, b.id_kasbon DESC"
        );

        $daftarKasbon = [];

        while ($baris = mysqli_fetch_assoc($query)) {
            $daftarKasbon[] = $baris;
        }

        kirimJsonKasbon([
            'kasbon' => $daftarKasbon,
            'csrf_token' => $_SESSION['csrf_kasbon']
        ]);
    } catch (Throwable $error) {
        error_log($error->getMessage());
        kirimJsonKasbon(['error' => 'Data kasbon gagal dimuat.'], 500);
    }
}

if ($metode !== 'POST') {
    kirimJsonKasbon([
        'error' => 'Metode permintaan tidak didukung.'
    ], 405);
}

wajibManagerApi();

$token = $_POST['csrf_token'] ?? '';

if (!is_string($token) || !hash_equals($_SESSION['csrf_kasbon'], $token)) {
    kirimJsonKasbon([
        'error' => 'Sesi formulir tidak valid. Muat ulang halaman.'
    ], 403);
}

$idKaryawan = filter_input(
    INPUT_POST,
    'id_karyawan',
    FILTER_VALIDATE_INT
);

$nominalKasbon = filter_input(
    INPUT_POST,
    'nominal_kasbon',
    FILTER_VALIDATE_INT
);

$cicilanPerBulan = filter_input(
    INPUT_POST,
    'cicilan_per_bulan',
    FILTER_VALIDATE_INT
);

$tanggalKasbon = $_POST['tanggal_kasbon'] ?? '';
$keterangan = $_POST['keterangan'] ?? '';

if (
    !$idKaryawan || $idKaryawan < 1 ||
    !$nominalKasbon || $nominalKasbon < 1 ||
    $nominalKasbon > 9999999999 ||
    !$cicilanPerBulan || $cicilanPerBulan < 1 ||
    $cicilanPerBulan > $nominalKasbon
) {
    kirimJsonKasbon([
        'error' => 'Periksa karyawan, nominal kasbon, dan cicilan.'
    ], 400);
}

if (!is_string($tanggalKasbon) || !is_string($keterangan)) {
    kirimJsonKasbon(['error' => 'Data formulir tidak valid.'], 400);
}

$tanggal = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggalKasbon);

if (
    !$tanggal ||
    $tanggal->format('Y-m-d') !== $tanggalKasbon ||
    $tanggal > new DateTimeImmutable('today')
) {
    kirimJsonKasbon(['error' => 'Tanggal kasbon tidak valid.'], 400);
}

if (strlen($keterangan) > 255) {
    kirimJsonKasbon(['error' => 'Keterangan terlalu panjang.'], 400);
}

$jumlahCicilan = (int) ceil($nominalKasbon / $cicilanPerBulan);

if ($jumlahCicilan > 360) {
    kirimJsonKasbon([
        'error' => 'Jumlah cicilan maksimal 360 bulan.'
    ], 400);
}

$transaksiMulai = false;

try {
    mysqli_begin_transaction($conn);
    $transaksiMulai = true;

    $cek = mysqli_prepare(
        $conn,
        'SELECT tanggal_masuk FROM karyawan
         WHERE id_karyawan = ? FOR UPDATE'
    );

    mysqli_stmt_bind_param($cek, 'i', $idKaryawan);
    mysqli_stmt_execute($cek);

    $karyawan = mysqli_fetch_assoc(mysqli_stmt_get_result($cek));

    if (!$karyawan || empty($karyawan['tanggal_masuk'])) {
        mysqli_rollback($conn);
        kirimJsonKasbon(['error' => 'Data karyawan tidak ditemukan.'], 404);
    }

    $tanggalMasuk = new DateTimeImmutable($karyawan['tanggal_masuk']);
    $tanggalLayak = $tanggalMasuk->modify('+1 year');

    if ($tanggal < $tanggalLayak) {
        mysqli_rollback($conn);
        kirimJsonKasbon([
            'error' => 'Kasbon tersedia setelah masa kerja minimal satu tahun.'
        ], 400);
    }

    $stmt = mysqli_prepare(
        $conn,
        'INSERT INTO kasbon
         (id_karyawan, tanggal_kasbon, nominal_kasbon,
          cicilan_per_bulan, keterangan)
         VALUES (?, ?, ?, ?, ?)'
    );

    mysqli_stmt_bind_param(
        $stmt,
        'isiis',
        $idKaryawan,
        $tanggalKasbon,
        $nominalKasbon,
        $cicilanPerBulan,
        $keterangan
    );

    if (!mysqli_stmt_execute($stmt)) {
        throw new RuntimeException('Gagal menyimpan kasbon.');
    }

    $idKasbon = mysqli_insert_id($conn);

    $stmtCicilan = mysqli_prepare(
        $conn,
        'INSERT INTO cicilan_kasbon
         (id_kasbon, periode, nominal_cicilan)
         VALUES (?, ?, ?)'
    );

    $periode = $tanggal->modify('first day of this month');
    $sisa = $nominalKasbon;

    while ($sisa > 0) {
        $nominal = min($sisa, $cicilanPerBulan);
        $tanggalPeriode = $periode->format('Y-m-d');

        mysqli_stmt_bind_param(
            $stmtCicilan,
            'isi',
            $idKasbon,
            $tanggalPeriode,
            $nominal
        );

        if (!mysqli_stmt_execute($stmtCicilan)) {
            throw new RuntimeException('Gagal membuat jadwal cicilan.');
        }

        $sisa -= $nominal;
        $periode = $periode->modify('+1 month');
    }

    mysqli_commit($conn);
    $transaksiMulai = false;

    kirimJsonKasbon([
        'message' => 'Kasbon dan jadwal cicilan berhasil disimpan.',
        'id_kasbon' => $idKasbon,
        'jumlah_cicilan' => $jumlahCicilan
    ], 201);

} catch (Throwable $error) {
    if ($transaksiMulai) {
        mysqli_rollback($conn);
    }

    error_log($error->getMessage());

    kirimJsonKasbon([
        'error' => 'Kasbon gagal disimpan.'
    ], 500);
}
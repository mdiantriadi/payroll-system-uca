<?php
require_once '../functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function kirimJsonAbsensi($data, $kodeStatus = 200)
{
    http_response_code($kodeStatus);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function queryAbsensi($conn, $sql, $tipe = '', ...$nilai)
{
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        throw new RuntimeException('Query gagal disiapkan.');
    }

    if ($tipe !== '') {
        mysqli_stmt_bind_param($stmt, $tipe, ...$nilai);
    }

    if (!mysqli_stmt_execute($stmt)) {
        throw new RuntimeException('Query gagal dijalankan.');
    }

    return $stmt;
}

function satuBarisAbsensi($conn, $sql, $tipe = '', ...$nilai)
{
    $stmt = queryAbsensi($conn, $sql, $tipe, ...$nilai);

    $hasil = mysqli_stmt_get_result($stmt);
    $baris = mysqli_fetch_assoc($hasil);

    mysqli_stmt_close($stmt);

    return $baris;
}

function gagalAbsensi($pesan, $kode)
{
    throw new DomainException($pesan, $kode);
}

function ambilDataRiwayat($conn, $idKaryawan, $bulan, $tahun)
{
    $absensi = satuBarisAbsensi(
        $conn,
        'SELECT hadir, sakit, izin, cuti, alpa
         FROM absensi
         WHERE id_karyawan = ? AND bulan = ? AND tahun = ?',
        'isi',
        $idKaryawan,
        $bulan,
        $tahun
    );

    $komponen = satuBarisAbsensi(
        $conn,
        'SELECT bonus_lembur, potongan_kasbon
         FROM komponen_gaji
         WHERE id_karyawan = ? AND bulan = ? AND tahun = ?',
        'isi',
        $idKaryawan,
        $bulan,
        $tahun
    );

    $gaji = satuBarisAbsensi(
        $conn,
        'SELECT total_gaji_bersih, status_pembayaran
         FROM gaji
         WHERE id_karyawan = ? AND bulan = ? AND tahun = ?',
        'isi',
        $idKaryawan,
        $bulan,
        $tahun
    );

    return [
        'absensi' => $absensi ?: null,
        'komponen_gaji' => $komponen ?: null,
        'gaji' => $gaji ?: null
    ];
}

function simpanRiwayatAbsensi(
    $conn,
    $idKaryawan,
    $namaKaryawan,
    $bulan,
    $tahun,
    $aksi,
    $sebelum,
    $sesudah
) {
    $idAdmin = (int) ($_SESSION['id_admin'] ?? 0);

    $namaAdmin = $_SESSION['nama_lengkap']
        ?? $_SESSION['username']
        ?? 'Admin';

    if ($idAdmin < 1) {
        gagalAbsensi(
            'Sesi admin tidak valid. Silakan login kembali.',
            401
        );
    }

    $jsonSebelum = $sebelum === null
        ? null
        : json_encode(
            $sebelum,
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );

    $jsonSesudah = $sesudah === null
        ? null
        : json_encode(
            $sesudah,
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );

    $stmt = queryAbsensi(
        $conn,
        'INSERT INTO riwayat_absensi
         (
             id_admin,
             nama_admin,
             id_karyawan,
             nama_karyawan,
             bulan,
             tahun,
             aksi,
             data_sebelum,
             data_sesudah
         )
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        'isississs',
        $idAdmin,
        $namaAdmin,
        $idKaryawan,
        $namaKaryawan,
        $bulan,
        $tahun,
        $aksi,
        $jsonSebelum,
        $jsonSesudah
    );

    mysqli_stmt_close($stmt);
}

$metode = $_SERVER['REQUEST_METHOD'];

if (!in_array($metode, ['GET', 'POST'], true)) {
    kirimJsonAbsensi([
        'error' => 'Metode permintaan tidak didukung.'
    ], 405);
}

wajibLoginApi();

// Token keamanan CSRF.
if (empty($_SESSION['csrf_absensi'])) {
    $_SESSION['csrf_absensi'] = bin2hex(random_bytes(32));
}

// Hanya Manager Operasional yang boleh mengubah absensi.
if ($metode === 'POST') {
    wajibManagerApi();

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_absensi'], $token)
    ) {
        kirimJsonAbsensi([
            'error' => 'Sesi formulir tidak valid. Muat ulang halaman.'
        ], 403);
    }
}

$daftarBulan = [
    'Januari', 'Februari', 'Maret', 'April',
    'Mei', 'Juni', 'Juli', 'Agustus',
    'September', 'Oktober', 'November', 'Desember'
];

// PROSES SIMPAN ATAU HAPUS
if ($metode === 'POST') {
    $transaksiMulai = false;

    try {
        if (!mysqli_begin_transaction($conn)) {
            throw new RuntimeException(
                'Transaksi gagal dimulai.'
            );
        }

        $transaksiMulai = true;

        // HAPUS ABSENSI
        if (isset($_POST['id_absensi'])) {
            $idAbsensi = filter_var(
                $_POST['id_absensi'],
                FILTER_VALIDATE_INT
            );

            if (!$idAbsensi || $idAbsensi < 1) {
                gagalAbsensi(
                    'ID absensi tidak valid.',
                    400
                );
            }

            $absensi = satuBarisAbsensi(
                $conn,
                'SELECT id_karyawan, bulan, tahun
                 FROM absensi
                 WHERE id_absensi = ?',
                'i',
                $idAbsensi
            );

            if (!$absensi) {
                gagalAbsensi(
                    'Data absensi tidak ditemukan.',
                    404
                );
            }

            $idKaryawan = (int) $absensi['id_karyawan'];
            $bulan = $absensi['bulan'];
            $tahun = (int) $absensi['tahun'];

            $karyawan = satuBarisAbsensi(
                $conn,
                'SELECT nama_karyawan
                 FROM karyawan
                 WHERE id_karyawan = ?
                 FOR UPDATE',
                'i',
                $idKaryawan
            );

            if (!$karyawan) {
                gagalAbsensi(
                    'Karyawan tidak ditemukan.',
                    404
                );
            }

            $gaji = satuBarisAbsensi(
                $conn,
                'SELECT id_gaji
                 FROM gaji
                 WHERE id_karyawan = ?
                 AND bulan = ?
                 AND tahun = ?
                 FOR UPDATE',
                'isi',
                $idKaryawan,
                $bulan,
                $tahun
            );

            if ($gaji) {
                gagalAbsensi(
                    'Absensi sudah terhubung dengan gaji. Gunakan fitur edit.',
                    409
                );
            }

            $dataSebelum = ambilDataRiwayat(
                $conn,
                $idKaryawan,
                $bulan,
                $tahun
            );

            $stmtHapus = queryAbsensi(
                $conn,
                'DELETE FROM absensi
                 WHERE id_absensi = ?',
                'i',
                $idAbsensi
            );

            mysqli_stmt_close($stmtHapus);

            simpanRiwayatAbsensi(
                $conn,
                $idKaryawan,
                $karyawan['nama_karyawan'],
                $bulan,
                $tahun,
                'Hapus',
                $dataSebelum,
                null
            );

            mysqli_commit($conn);

            $transaksiMulai = false;

            kirimJsonAbsensi([
                'message' => 'Absensi berhasil dihapus dan riwayat tercatat.'
            ]);
        }

        // BACA DATA FORMULIR
        $idKaryawan = filter_var(
            $_POST['id_karyawan'] ?? null,
            FILTER_VALIDATE_INT
        );

        $bulan = $_POST['bulan'] ?? '';

        $tahun = filter_var(
            $_POST['tahun'] ?? null,
            FILTER_VALIDATE_INT
        );

        $hadir = filter_var(
            $_POST['hadir'] ?? null,
            FILTER_VALIDATE_INT
        );

        $sakit = filter_var(
            $_POST['sakit'] ?? null,
            FILTER_VALIDATE_INT
        );

        $izin = filter_var(
            $_POST['izin'] ?? null,
            FILTER_VALIDATE_INT
        );

        $cuti = filter_var(
            $_POST['cuti'] ?? null,
            FILTER_VALIDATE_INT
        );

        $alpa = filter_var(
            $_POST['alpa'] ?? null,
            FILTER_VALIDATE_INT
        );

        $jamLembur = isset($_POST['jam_lembur'])
            ? filter_var(
                $_POST['jam_lembur'],
                FILTER_VALIDATE_INT
            )
            : null;

        if (!$idKaryawan || $idKaryawan < 1) {
            gagalAbsensi(
                'ID karyawan tidak valid.',
                400
            );
        }

        if (
            !in_array($bulan, $daftarBulan, true) ||
            $tahun === false ||
            $tahun === null ||
            $tahun < 2000 ||
            $tahun > 2100
        ) {
            gagalAbsensi(
                'Bulan atau tahun tidak valid.',
                400
            );
        }

        foreach (
            [$hadir, $sakit, $izin, $cuti, $alpa] as $nilai
        ) {
            if (
                $nilai === false ||
                $nilai === null ||
                $nilai < 0
            ) {
                gagalAbsensi(
                    'Jumlah hari absensi tidak valid.',
                    400
                );
            }
        }

        if (
            $jamLembur === false ||
            ($jamLembur !== null && $jamLembur < 0)
        ) {
            gagalAbsensi(
                'Jam lembur tidak valid.',
                400
            );
        }

        // AMBIL DATA KARYAWAN
        $karyawan = satuBarisAbsensi(
            $conn,
            'SELECT
                k.nama_karyawan,
                k.tanggal_masuk,
                j.gaji_pokok,
                j.tunjangan_jabatan
             FROM karyawan k
             JOIN jabatan j
                ON k.id_jabatan = j.id_jabatan
             WHERE k.id_karyawan = ?
             FOR UPDATE',
            'i',
            $idKaryawan
        );

        if (!$karyawan || empty($karyawan['tanggal_masuk'])) {
            gagalAbsensi(
                'Data karyawan atau jabatan belum lengkap.',
                404
            );
        }

        $nomorBulan = array_search(
            $bulan,
            $daftarBulan,
            true
        ) + 1;

        $periode = sprintf(
            '%04d-%02d-01',
            $tahun,
            $nomorBulan
        );

        $akhirPeriode = (new DateTimeImmutable($periode))
            ->modify('last day of this month');

        $tanggalLayak = (new DateTimeImmutable(
            $karyawan['tanggal_masuk']
        ))->modify('+1 year');

        // CEK KELAYAKAN CUTI
        if ($cuti > 0 && $tanggalLayak > $akhirPeriode) {
            gagalAbsensi(
                'Cuti tersedia setelah masa kerja satu tahun.',
                400
            );
        }

        // CEK STATUS GAJI
        $gajiLama = satuBarisAbsensi(
            $conn,
            'SELECT id_gaji, status_pembayaran
             FROM gaji
             WHERE id_karyawan = ?
             AND bulan = ?
             AND tahun = ?
             FOR UPDATE',
            'isi',
            $idKaryawan,
            $bulan,
            $tahun
        );

        if (
            $gajiLama &&
            $gajiLama['status_pembayaran'] === 'Sudah Dibayar'
        ) {
            gagalAbsensi(
                'Gaji sudah dibayar. Absensi tidak dapat diubah.',
                409
            );
        }

        // CEK ABSENSI LAMA
        $absensiLama = satuBarisAbsensi(
            $conn,
            'SELECT id_absensi
             FROM absensi
             WHERE id_karyawan = ?
             AND bulan = ?
             AND tahun = ?
             FOR UPDATE',
            'isi',
            $idKaryawan,
            $bulan,
            $tahun
        );

        // CEK KOMPONEN GAJI LAMA
        $komponenLama = satuBarisAbsensi(
            $conn,
            'SELECT bonus_lembur, potongan_kasbon
             FROM komponen_gaji
             WHERE id_karyawan = ?
             AND bulan = ?
             AND tahun = ?
             FOR UPDATE',
            'isi',
            $idKaryawan,
            $bulan,
            $tahun
        );

        $dataSebelum = $absensiLama
            ? ambilDataRiwayat(
                $conn,
                $idKaryawan,
                $bulan,
                $tahun
            )
            : null;

        // HITUNG BONUS LEMBUR
        if ($jamLembur === null) {
            $bonusLembur = (float) (
                $komponenLama['bonus_lembur'] ?? 0
            );
        } else {
            $bonusLembur = $jamLembur * 15000;
        }

        // AMBIL CICILAN KASBON
        $stmtCicilan = queryAbsensi(
            $conn,
            'SELECT c.nominal_cicilan, c.status
             FROM cicilan_kasbon c
             JOIN kasbon k
                ON c.id_kasbon = k.id_kasbon
             WHERE k.id_karyawan = ?
             AND c.periode = ?
             FOR UPDATE',
            'is',
            $idKaryawan,
            $periode
        );

        $hasilCicilan = mysqli_stmt_get_result(
            $stmtCicilan
        );

        $potonganKasbon = 0;
        $adaJadwalKasbon = false;

        while ($cicilan = mysqli_fetch_assoc($hasilCicilan)) {
            $adaJadwalKasbon = true;

            if ($cicilan['status'] === 'Sudah Dibayar') {
                gagalAbsensi(
                    'Cicilan sudah dibayar. Periksa status gaji.',
                    409
                );
            }

            $potonganKasbon +=
                (float) $cicilan['nominal_cicilan'];
        }

        mysqli_stmt_close($stmtCicilan);

        if (!$adaJadwalKasbon && $komponenLama) {
            $potonganKasbon = (float)
                $komponenLama['potongan_kasbon'];
        }

        // SIMPAN ABSENSI
        if ($absensiLama) {
            $stmtAbsensi = queryAbsensi(
                $conn,
                'UPDATE absensi
                 SET hadir = ?,
                     sakit = ?,
                     izin = ?,
                     cuti = ?,
                     alpa = ?
                 WHERE id_absensi = ?',
                'iiiiii',
                $hadir,
                $sakit,
                $izin,
                $cuti,
                $alpa,
                $absensiLama['id_absensi']
            );
        } else {
            $stmtAbsensi = queryAbsensi(
                $conn,
                'INSERT INTO absensi
                 (
                     id_karyawan,
                     bulan,
                     tahun,
                     hadir,
                     sakit,
                     izin,
                     cuti,
                     alpa
                 )
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                'isiiiiii',
                $idKaryawan,
                $bulan,
                $tahun,
                $hadir,
                $sakit,
                $izin,
                $cuti,
                $alpa
            );
        }

        mysqli_stmt_close($stmtAbsensi);

        // SIMPAN KOMPONEN GAJI
        if ($komponenLama) {
            $stmtKomponen = queryAbsensi(
                $conn,
                'UPDATE komponen_gaji
                 SET bonus_lembur = ?,
                     potongan_kasbon = ?
                 WHERE id_karyawan = ?
                 AND bulan = ?
                 AND tahun = ?',
                'ddisi',
                $bonusLembur,
                $potonganKasbon,
                $idKaryawan,
                $bulan,
                $tahun
            );
        } else {
            $stmtKomponen = queryAbsensi(
                $conn,
                'INSERT INTO komponen_gaji
                 (
                     id_karyawan,
                     bulan,
                     tahun,
                     bonus_lembur,
                     potongan_kasbon
                 )
                 VALUES (?, ?, ?, ?, ?)',
                'isidd',
                $idKaryawan,
                $bulan,
                $tahun,
                $bonusLembur,
                $potonganKasbon
            );
        }

        mysqli_stmt_close($stmtKomponen);

        // HITUNG GAJI BERSIH
        $loyalitas = getStatusLoyalitas(
            $karyawan['tanggal_masuk']
        );

        $totalGajiBersih =
            (float) $karyawan['gaji_pokok']
            + (float) $karyawan['tunjangan_jabatan']
            + $bonusLembur
            + (float) $loyalitas['bonus']
            - $potonganKasbon;

        if ($totalGajiBersih < 0) {
            gagalAbsensi(
                'Potongan kasbon melebihi total pendapatan.',
                400
            );
        }

        // SIMPAN GAJI
        if ($gajiLama) {
            $stmtGaji = queryAbsensi(
                $conn,
                "UPDATE gaji
                 SET total_gaji_bersih = ?,
                     tanggal_pembayaran = NULL,
                     status_pembayaran = 'Proses'
                 WHERE id_gaji = ?",
                'di',
                $totalGajiBersih,
                $gajiLama['id_gaji']
            );
        } else {
            $stmtGaji = queryAbsensi(
                $conn,
                "INSERT INTO gaji
                 (
                     id_karyawan,
                     bulan,
                     tahun,
                     total_gaji_bersih,
                     tanggal_pembayaran,
                     status_pembayaran
                 )
                 VALUES (?, ?, ?, ?, NULL, 'Proses')",
                'isid',
                $idKaryawan,
                $bulan,
                $tahun,
                $totalGajiBersih
            );
        }

        mysqli_stmt_close($stmtGaji);

        // CATAT RIWAYAT
        $dataSesudah = ambilDataRiwayat(
            $conn,
            $idKaryawan,
            $bulan,
            $tahun
        );

        $aksi = $absensiLama ? 'Edit' : 'Tambah';

        if ($dataSebelum !== $dataSesudah) {
            simpanRiwayatAbsensi(
                $conn,
                $idKaryawan,
                $karyawan['nama_karyawan'],
                $bulan,
                $tahun,
                $aksi,
                $dataSebelum,
                $dataSesudah
            );
        }

        mysqli_commit($conn);

        $transaksiMulai = false;

        kirimJsonAbsensi([
            'message' => 'Absensi dan gaji berhasil disimpan.',
            'bonus_lembur' => $bonusLembur,
            'potongan_kasbon' => $potonganKasbon,
            'total_gaji_bersih' => $totalGajiBersih
        ]);

    } catch (Throwable $error) {
        if ($transaksiMulai) {
            mysqli_rollback($conn);
        }

        if ($error instanceof DomainException) {
            kirimJsonAbsensi([
                'error' => $error->getMessage()
            ], $error->getCode());
        }

        error_log($error->getMessage());

        kirimJsonAbsensi([
            'error' => 'Absensi atau riwayat gagal disimpan.'
        ], 500);
    }
}

// PROSES GET
$bulan = $_GET['bulan']
    ?? $daftarBulan[(int) date('n') - 1];

$tahun = isset($_GET['tahun'])
    ? filter_var(
        $_GET['tahun'],
        FILTER_VALIDATE_INT
    )
    : (int) date('Y');

if (
    !in_array($bulan, $daftarBulan, true) ||
    $tahun === false ||
    $tahun < 2000 ||
    $tahun > 2100
) {
    kirimJsonAbsensi([
        'error' => 'Bulan atau tahun tidak valid.'
    ], 400);
}

try {
    // DETAIL UNTUK FORMULIR INPUT DAN EDIT
    if (($_GET['detail'] ?? '') === '1') {
        $idKaryawan = filter_var(
            $_GET['id_karyawan'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$idKaryawan || $idKaryawan < 1) {
            kirimJsonAbsensi([
                'error' => 'ID karyawan tidak valid.'
            ], 400);
        }

        $absensi = satuBarisAbsensi(
            $conn,
            'SELECT
                id_absensi,
                hadir,
                sakit,
                izin,
                cuti,
                alpa
             FROM absensi
             WHERE id_karyawan = ?
             AND bulan = ?
             AND tahun = ?',
            'isi',
            $idKaryawan,
            $bulan,
            $tahun
        );

        $komponen = satuBarisAbsensi(
            $conn,
            'SELECT bonus_lembur, potongan_kasbon
             FROM komponen_gaji
             WHERE id_karyawan = ?
             AND bulan = ?
             AND tahun = ?',
            'isi',
            $idKaryawan,
            $bulan,
            $tahun
        );

        $gaji = satuBarisAbsensi(
            $conn,
            'SELECT
                id_gaji,
                status_pembayaran,
                total_gaji_bersih
             FROM gaji
             WHERE id_karyawan = ?
             AND bulan = ?
             AND tahun = ?',
            'isi',
            $idKaryawan,
            $bulan,
            $tahun
        );

        $bonusLembur = (float) (
            $komponen['bonus_lembur'] ?? 0
        );

        $jamLembur = fmod($bonusLembur, 15000) == 0
            ? (int) ($bonusLembur / 15000)
            : null;

        kirimJsonAbsensi([
            'csrf_token' => $_SESSION['csrf_absensi'],
            'bulan' => $bulan,
            'tahun' => $tahun,
            'absensi' => $absensi ?: null,
            'jam_lembur' => $jamLembur,
            'bonus_lembur' => $bonusLembur,
            'potongan_kasbon' => (float) (
                $komponen['potongan_kasbon'] ?? 0
            ),
            'gaji' => $gaji ?: null,
            'terkunci' => (
                ($gaji['status_pembayaran'] ?? '')
                === 'Sudah Dibayar'
            )
        ]);
    }

    // DAFTAR ABSENSI SELURUH KARYAWAN
    $stmt = queryAbsensi(
        $conn,
        "SELECT
            k.id_karyawan,
            k.nama_karyawan,
            j.nama_jabatan,
            a.id_absensi,
            a.hadir,
            a.sakit,
            a.izin,
            COALESCE(a.cuti, 0) AS cuti,
            a.alpa,
            COALESCE(kg.bonus_lembur, 0) AS bonus_lembur,
            COALESCE(kg.potongan_kasbon, 0) AS potongan_kasbon,
            g.status_pembayaran,
            CASE
                WHEN a.id_absensi IS NULL
                    THEN 'Belum diinput'
                WHEN g.id_gaji IS NOT NULL
                    THEN 'Sudah diinput'
                ELSE 'Gaji belum tersimpan'
            END AS status_input
         FROM karyawan k
         LEFT JOIN jabatan j
            ON k.id_jabatan = j.id_jabatan
         LEFT JOIN absensi a
            ON a.id_karyawan = k.id_karyawan
            AND a.bulan = ?
            AND a.tahun = ?
         LEFT JOIN komponen_gaji kg
            ON kg.id_karyawan = k.id_karyawan
            AND kg.bulan = ?
            AND kg.tahun = ?
         LEFT JOIN gaji g
            ON g.id_karyawan = k.id_karyawan
            AND g.bulan = ?
            AND g.tahun = ?
         ORDER BY k.nama_karyawan",
        'sisisi',
        $bulan,
        $tahun,
        $bulan,
        $tahun,
        $bulan,
        $tahun
    );

    $hasil = mysqli_stmt_get_result($stmt);

    $daftarAbsensi = [];

    while ($baris = mysqli_fetch_assoc($hasil)) {
        $baris['bulan'] = $bulan;
        $baris['tahun'] = $tahun;

        $daftarAbsensi[] = $baris;
    }

    mysqli_stmt_close($stmt);

    kirimJsonAbsensi([
        'csrf_token' => $_SESSION['csrf_absensi'],
        'bulan' => $bulan,
        'tahun' => $tahun,
        'absensi' => $daftarAbsensi
    ]);

} catch (Throwable $error) {
    error_log($error->getMessage());

    kirimJsonAbsensi([
        'error' => 'Data absensi gagal dimuat.'
    ], 500);
}
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require __DIR__ . '/koneksi.php';



function akunSesiAktif()
{
    global $conn;

    if (
        empty($_SESSION['login']) ||
        empty($_SESSION['id_admin'])
    ) {
        return false;
    }

    $idAdmin = (int) $_SESSION['id_admin'];

    $stmt = mysqli_prepare(
        $conn,
        'SELECT id_admin, nama_lengkap, username, role
         FROM admin
         WHERE id_admin = ?
         LIMIT 1'
    );

    if (!$stmt) {
        return false;
    }

    mysqli_stmt_bind_param($stmt, 'i', $idAdmin);
    mysqli_stmt_execute($stmt);

    $hasil = mysqli_stmt_get_result($stmt);
    $akun = mysqli_fetch_assoc($hasil);

    mysqli_stmt_close($stmt);

    if (
        !$akun ||
        !in_array(
            $akun['role'],
            ['Manager Operasional', 'Penguji'],
            true
        )
    ) {
        unset(
            $_SESSION['login'],
            $_SESSION['id_admin'],
            $_SESSION['username'],
            $_SESSION['nama_lengkap'],
            $_SESSION['role']
        );

        return false;
    }

    if (($_SESSION['role'] ?? '') !== $akun['role']) {
        unset(
            $_SESSION['login'],
            $_SESSION['id_admin'],
            $_SESSION['username'],
            $_SESSION['nama_lengkap'],
            $_SESSION['role']
        );

        return false;
    }

    $_SESSION['username'] = $akun['username'];
    $_SESSION['nama_lengkap'] = $akun['nama_lengkap'];
    $_SESSION['role'] = $akun['role'];

    return true;
}

function checkLogin()
{
    if (!akunSesiAktif()) {
        header("Location: /payroll/login/login.html");
        exit;
    }
}

function wajibLoginApi()
{
    if (!akunSesiAktif()) {
        http_response_code(401);

        echo json_encode([
            'error' => 'Sesi berakhir atau role berubah. Silakan login kembali.'
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }
}

function wajibManagerApi()
{
    wajibLoginApi();

    if (
        ($_SESSION['role'] ?? '') !== 'Manager Operasional'
    ) {
        http_response_code(403);

        echo json_encode([
            'error' => 'Akses ditolak. Hanya Manager Operasional yang boleh mengubah data.'
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }
}

function getSummaryGaji($conn, $bulan, $tahun)
{
    $sql = "
        SELECT
            COALESCE(SUM(total_gaji_bersih), 0) AS total_gaji,

            COALESCE(SUM(
                CASE
                    WHEN status_pembayaran = 'Sudah Dibayar'
                    THEN total_gaji_bersih
                    ELSE 0
                END
            ), 0) AS sudah_dibayar,

            COALESCE(SUM(
                CASE
                    WHEN status_pembayaran IN ('Proses', 'Tertunda')
                    THEN total_gaji_bersih
                    ELSE 0
                END
            ), 0) AS belum_dibayar

        FROM gaji
        WHERE bulan = ? AND tahun = ?
    ";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "si", $bulan, $tahun);
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmt)
    );
}

function getStatistikMetrik($conn, $bulan = null, $tahun = null)
{
    $daftarBulan = [
        'Januari', 'Februari', 'Maret', 'April',
        'Mei', 'Juni', 'Juli', 'Agustus',
        'September', 'Oktober', 'November', 'Desember'
    ];

    if ($bulan === null) {
        $bulan = $daftarBulan[(int) date('n') - 1];
    }

    if ($tahun === null) {
        $tahun = (int) date('Y');
    }

    $hasilKaryawan = mysqli_query(
        $conn,
        "SELECT COUNT(*) AS total FROM karyawan"
    );

    $barisKaryawan = mysqli_fetch_assoc($hasilKaryawan);
    $karyawan = (int) $barisKaryawan['total'];

    $sqlKomponen = "
        SELECT
            COALESCE(SUM(bonus_lembur), 0) AS total_bonus,
            COALESCE(SUM(potongan_kasbon), 0) AS total_kasbon
        FROM komponen_gaji
        WHERE bulan = ? AND tahun = ?
    ";

    $stmtKomponen = mysqli_prepare($conn, $sqlKomponen);

    mysqli_stmt_bind_param(
        $stmtKomponen,
        "si",
        $bulan,
        $tahun
    );

    mysqli_stmt_execute($stmtKomponen);

    $komponen = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmtKomponen)
    );

    $sqlAbsensi = "
        SELECT
            COALESCE(SUM(alpa), 0) AS total_alpa,
            COALESCE(SUM(sakit + izin), 0) AS total_izin_sakit
        FROM absensi
        WHERE bulan = ? AND tahun = ?
    ";

    $stmtAbsensi = mysqli_prepare($conn, $sqlAbsensi);

    mysqli_stmt_bind_param(
        $stmtAbsensi,
        "si",
        $bulan,
        $tahun
    );

    mysqli_stmt_execute($stmtAbsensi);

    $absensi = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmtAbsensi)
    );

    return [
        'karyawan' => $karyawan,
        'bonus' => (int) $komponen['total_bonus'],
        'kasbon' => (int) $komponen['total_kasbon'],
        'alpa' => (int) $absensi['total_alpa'],
        'izin_sakit' => (int) $absensi['total_izin_sakit']
    ];
}

function getStatusLoyalitas($tanggal_masuk)
{
    if (empty($tanggal_masuk)) {
        return [
            'tahun' => 0,
            'bpjs' => 'Non-BPJS',
            'bonus' => 0
        ];
    }

    $tglMasuk = new DateTime($tanggal_masuk);
    $sekarang = new DateTime();

    if ($tglMasuk > $sekarang) {
        return [
            'tahun' => 0,
            'bpjs' => 'Non-BPJS',
            'bonus' => 0
        ];
    }

    $selisih = $tglMasuk->diff($sekarang);
    $tahun = $selisih->y;

    if ($tahun >= 1) {
        return [
            'tahun' => $tahun,
            'bpjs' => 'Aktif (BPJS)',
            'bonus' => 100000
        ];
    }

    return [
        'tahun' => $tahun,
        'bpjs' => 'Non-BPJS',
        'bonus' => 0
    ];
}

function getRincianKaryawan(
    $conn,
    $keyword = '',
    $bulan = null,
    $tahun = null
) {
    $daftarBulan = [
        'Januari', 'Februari', 'Maret', 'April',
        'Mei', 'Juni', 'Juli', 'Agustus',
        'September', 'Oktober', 'November', 'Desember'
    ];

    if ($bulan === null) {
        $bulan = $daftarBulan[(int) date('n') - 1];
    }

    if ($tahun === null) {
        $tahun = (int) date('Y');
    }

    $keyword = trim($keyword);
    $polaCari = '%' . $keyword . '%';

    $sql = "
        SELECT
            g.id_gaji,
            k.nama_karyawan,
            k.tanggal_masuk,
            j.nama_jabatan,
            a.hadir,
            a.sakit,
            a.izin,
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
            AND a.bulan = ?
            AND a.tahun = ?

        LEFT JOIN komponen_gaji kg
            ON k.id_karyawan = kg.id_karyawan
            AND kg.bulan = ?
            AND kg.tahun = ?

        LEFT JOIN gaji g
            ON k.id_karyawan = g.id_karyawan
            AND g.bulan = ?
            AND g.tahun = ?

        WHERE (
            ? = ''
            OR k.nama_karyawan LIKE ?
            OR j.nama_jabatan LIKE ?
        )

        ORDER BY k.nama_karyawan
    ";

    $stmt = mysqli_prepare($conn, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        "sisisisss",
        $bulan,
        $tahun,
        $bulan,
        $tahun,
        $bulan,
        $tahun,
        $keyword,
        $polaCari,
        $polaCari
    );

    mysqli_stmt_execute($stmt);

    return mysqli_stmt_get_result($stmt);
}

function getGajiPerjabatan($conn, $bulan = null, $tahun = null)
{
    $daftarBulan = [
        'Januari', 'Februari', 'Maret', 'April',
        'Mei', 'Juni', 'Juli', 'Agustus',
        'September', 'Oktober', 'November', 'Desember'
    ];

    if ($bulan === null) {
        $bulan = $daftarBulan[(int) date('n') - 1];
    }

    if ($tahun === null) {
        $tahun = (int) date('Y');
    }

    $sql = "
        SELECT
            j.nama_jabatan,
            COALESCE(SUM(g.total_gaji_bersih), 0)
                AS total_per_jabatan

        FROM gaji g

        JOIN karyawan k
            ON g.id_karyawan = k.id_karyawan

        JOIN jabatan j
            ON k.id_jabatan = j.id_jabatan

        WHERE g.bulan = ? AND g.tahun = ?

        GROUP BY j.id_jabatan, j.nama_jabatan

        ORDER BY total_per_jabatan DESC
    ";

    $stmt = mysqli_prepare($conn, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        "si",
        $bulan,
        $tahun
    );

    mysqli_stmt_execute($stmt);

    return mysqli_stmt_get_result($stmt);
}

function getJadwalLibur($conn)
{
    $sql = "
        SELECT
            jl.hari_libur,
            jl.keterangan_shift,
            k.nama_karyawan

        FROM jadwal_libur jl

        JOIN karyawan k
            ON jl.id_karyawan = k.id_karyawan
    ";

    return mysqli_query($conn, $sql);
}
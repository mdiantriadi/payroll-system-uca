const filterForm = document.querySelector('#filter-riwayat');
const filterBulan = document.querySelector('#filter-bulan');
const filterTahun = document.querySelector('#filter-tahun');
const filterSearch = document.querySelector('#filter-search');

const tabelRiwayat = document.querySelector('#tabel-riwayat');
const statusHalaman = document.querySelector('#status');

const panelDetail = document.querySelector('#detail-riwayat');
const judulDetail = document.querySelector('#judul-detail');
const infoDetail = document.querySelector('#info-detail');
const tabelPerubahan = document.querySelector('#tabel-perubahan');
const tombolTutup = document.querySelector('#tutup-detail');

let nomorPermintaan = 0;

function formatRupiah(nilai) {
    return 'Rp ' + new Intl.NumberFormat('id-ID', {
        maximumFractionDigits: 0
    }).format(Number(nilai) || 0);
}

function formatWaktu(waktu) {
    if (!waktu) return '—';

    const tanggal = new Date(waktu.replace(' ', 'T'));

    if (Number.isNaN(tanggal.getTime())) {
        return waktu;
    }

    return tanggal.toLocaleString('id-ID', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    });
}

function buatKolom(nilai) {
    const kolom = document.createElement('td');
    kolom.textContent = nilai ?? '—';
    return kolom;
}

function buatBadge(aksi) {
    const badge = document.createElement('span');

    const kelas = {
        Tambah: 'badge-tambah',
        Edit: 'badge-edit',
        Hapus: 'badge-hapus'
    };

    badge.className = `badge ${kelas[aksi] || ''}`;
    badge.textContent = aksi;

    return badge;
}

const daftarBidang = [
    {
        bagian: 'absensi',
        kunci: 'hadir',
        nama: 'Hadir',
        jenis: 'hari'
    },
    {
        bagian: 'absensi',
        kunci: 'sakit',
        nama: 'Sakit',
        jenis: 'hari'
    },
    {
        bagian: 'absensi',
        kunci: 'izin',
        nama: 'Izin',
        jenis: 'hari'
    },
    {
        bagian: 'absensi',
        kunci: 'cuti',
        nama: 'Cuti',
        jenis: 'hari'
    },
    {
        bagian: 'absensi',
        kunci: 'alpa',
        nama: 'Alpa',
        jenis: 'hari'
    },
    {
        bagian: 'komponen_gaji',
        kunci: 'bonus_lembur',
        nama: 'Bonus Lembur',
        jenis: 'rupiah'
    },
    {
        bagian: 'komponen_gaji',
        kunci: 'potongan_kasbon',
        nama: 'Potongan Kasbon',
        jenis: 'rupiah'
    },
    {
        bagian: 'gaji',
        kunci: 'total_gaji_bersih',
        nama: 'Total Gaji Bersih',
        jenis: 'rupiah'
    },
    {
        bagian: 'gaji',
        kunci: 'status_pembayaran',
        nama: 'Status Pembayaran',
        jenis: 'teks'
    }
];

function ambilNilai(data, bidang) {
    return data?.[bidang.bagian]?.[bidang.kunci] ?? null;
}

function formatNilai(nilai, jenis) {
    if (nilai === null || nilai === undefined) {
        return '—';
    }

    if (jenis === 'rupiah') {
        return formatRupiah(nilai);
    }

    if (jenis === 'hari') {
        return `${Number(nilai)} Hari`;
    }

    return String(nilai);
}

function nilaiBerubah(sebelum, sesudah, jenis) {
    if (sebelum === null || sesudah === null) {
        return sebelum !== sesudah;
    }

    if (jenis === 'hari' || jenis === 'rupiah') {
        return Number(sebelum) !== Number(sesudah);
    }

    return String(sebelum) !== String(sesudah);
}

function tampilkanDetail(riwayat) {
    panelDetail.hidden = false;

    judulDetail.textContent =
        `Detail Perubahan - ${riwayat.nama_karyawan}`;

    infoDetail.textContent =
        `${riwayat.aksi} oleh ${riwayat.nama_admin} · ` +
        `${riwayat.bulan} ${riwayat.tahun} · ` +
        formatWaktu(riwayat.waktu_perubahan);

    tabelPerubahan.replaceChildren();

    const sebelum = riwayat.data_sebelum;
    const sesudah = riwayat.data_sesudah;

    daftarBidang.forEach(function (bidang) {
        const nilaiSebelum = ambilNilai(sebelum, bidang);
        const nilaiSesudah = ambilNilai(sesudah, bidang);

        if (nilaiSebelum === null && nilaiSesudah === null) {
            return;
        }

        const berubah = nilaiBerubah(
            nilaiSebelum,
            nilaiSesudah,
            bidang.jenis
        );

        const baris = document.createElement('tr');

        const kolomNama = buatKolom(bidang.nama);

        const kolomSebelum = buatKolom(
            formatNilai(nilaiSebelum, bidang.jenis)
        );

        const kolomSesudah = buatKolom(
            formatNilai(nilaiSesudah, bidang.jenis)
        );

        if (berubah) {
            kolomSesudah.classList.add('perubahan-baru');
        }

        baris.append(
            kolomNama,
            kolomSebelum,
            kolomSesudah
        );

        tabelPerubahan.append(baris);
    });

    panelDetail.scrollIntoView({
        behavior: 'smooth',
        block: 'start'
    });
}

function tampilkanTabel(daftar) {
    tabelRiwayat.replaceChildren();

    if (daftar.length === 0) {
        const baris = document.createElement('tr');
        const kolom = document.createElement('td');

        kolom.colSpan = 7;
        kolom.textContent =
            'Belum ada riwayat sesuai filter yang dipilih.';

        baris.append(kolom);
        tabelRiwayat.append(baris);
        return;
    }

    daftar.forEach(function (riwayat) {
        const baris = document.createElement('tr');

        baris.append(
            buatKolom(formatWaktu(riwayat.waktu_perubahan)),
            buatKolom(riwayat.nama_admin),
            buatKolom(riwayat.nama_karyawan),
            buatKolom(riwayat.bulan),
            buatKolom(riwayat.tahun)
        );

        const kolomAksi = document.createElement('td');
        kolomAksi.append(buatBadge(riwayat.aksi));

        const kolomDetail = document.createElement('td');
        const tombol = document.createElement('button');

        tombol.type = 'button';
        tombol.className = 'detail-button';
        tombol.textContent = 'Lihat Detail';

        tombol.addEventListener('click', function () {
            tampilkanDetail(riwayat);
        });

        kolomDetail.append(tombol);
        baris.append(kolomAksi, kolomDetail);

        tabelRiwayat.append(baris);
    });
}

async function muatRiwayat() {
    const permintaan = ++nomorPermintaan;

    panelDetail.hidden = true;
    tabelRiwayat.replaceChildren();

    statusHalaman.classList.remove('error');
    statusHalaman.textContent = 'Memuat riwayat absensi...';

    const parameter = new URLSearchParams({
        bulan: filterBulan.value,
        tahun: filterTahun.value,
        search: filterSearch.value.trim()
    });

    try {
        const respons = await fetch(
            `../api/api_riwayat_absensi.php?${parameter.toString()}`,
            { cache: 'no-store' }
        );

        const data = await respons.json();

        if (permintaan !== nomorPermintaan) return;

        if (!respons.ok) {
            throw new Error(
                data.error || 'Riwayat absensi gagal dimuat.'
            );
        }

        if (!Array.isArray(data.riwayat)) {
            throw new Error('Format riwayat tidak valid.');
        }

        tampilkanTabel(data.riwayat);

        statusHalaman.textContent =
            `Ditemukan ${data.jumlah} riwayat perubahan.`;

        if (data.jumlah >= data.batas) {
            statusHalaman.textContent +=
                ' Menampilkan maksimal 500 riwayat terbaru.';
        }

    } catch (error) {
        if (permintaan !== nomorPermintaan) return;

        statusHalaman.classList.add('error');
        statusHalaman.textContent = error.message;
    }
}

filterForm.addEventListener('submit', function (event) {
    event.preventDefault();
    muatRiwayat();
});

tombolTutup.addEventListener('click', function () {
    panelDetail.hidden = true;
});

filterTahun.value = new Date().getFullYear();
filterBulan.value = '';

muatRiwayat();
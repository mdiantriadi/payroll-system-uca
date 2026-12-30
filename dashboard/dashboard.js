const daftarBulan = [
    'Januari', 'Februari', 'Maret', 'April',
    'Mei', 'Juni', 'Juli', 'Agustus',
    'September', 'Oktober', 'November', 'Desember'
];

const formPeriode = document.querySelector('#period-form');
const pilihanBulan = document.querySelector('#bulan');
const pilihanTahun = document.querySelector('#tahun');
const statusHalaman = document.querySelector('#status');
const inputCari = document.querySelector('#cari-karyawan');
const formCari = document.querySelector('#search-form');

let csrfStatusGaji = '';
let nomorPermintaan = 0;

function formatRupiah(nilai) {
    return 'Rp ' + new Intl.NumberFormat('id-ID', {
        maximumFractionDigits: 0
    }).format(Number(nilai) || 0);
}

async function ambilTokenStatusGaji() {
    const respons = await fetch('../api/api_status_gaji.php', {
        cache: 'no-store'
    });

    const data = await respons.json();

    if (!respons.ok || !data.csrf_token) {
        throw new Error(
            data.error || 'Token keamanan gagal dimuat.'
        );
    }

    csrfStatusGaji = data.csrf_token;
}

function buatKontrolStatus(item) {
    const kolom = document.createElement('td');
    kolom.className = 'detail-cell';

    const idGaji = Number(item.id_gaji);

    if (!idGaji) {
        kolom.textContent = 'Simpan data gaji dahulu';
        return kolom;
    }

    const pilihan = document.createElement('select');

    pilihan.setAttribute(
        'aria-label',
        `Status pembayaran ${item.nama_karyawan}`
    );

    ['Proses', 'Sudah Dibayar', 'Tertunda'].forEach(function (status) {
        const opsi = document.createElement('option');

        opsi.value = status;
        opsi.textContent = status;

        pilihan.append(opsi);
    });

    pilihan.value = item.status_pembayaran ?? 'Proses';

    const tombol = document.createElement('button');

    tombol.type = 'button';
    tombol.textContent = 'Simpan';

    // Pembayaran yang sudah selesai dikunci oleh API.
    if (item.status_pembayaran === 'Sudah Dibayar') {
        pilihan.disabled = true;
        tombol.disabled = true;
    }

    tombol.addEventListener('click', async function () {
        tombol.disabled = true;
        pilihan.disabled = true;

        statusHalaman.textContent = 'Menyimpan status pembayaran...';

        try {
            await ambilTokenStatusGaji();

            const respons = await fetch(
                '../api/api_status_gaji.php',
                {
                    method: 'POST',
                    body: new URLSearchParams({
                        id_gaji: String(idGaji),
                        status_pembayaran: pilihan.value,
                        csrf_token: csrfStatusGaji
                    })
                }
            );

            const data = await respons.json();

            if (!respons.ok) {
                throw new Error(
                    data.error || 'Status gagal disimpan.'
                );
            }

            await muatRingkasan();

            statusHalaman.textContent = data.message;

        } catch (error) {
            statusHalaman.textContent = error.message;

        } finally {
            tombol.disabled = false;
            pilihan.disabled = false;
        }
    });

    kolom.append(pilihan, tombol);

    return kolom;
}

async function muatRingkasan() {
    const bulan = pilihanBulan.value;
    const tahun = pilihanTahun.value;
    const kataCari = inputCari.value.trim();

    const permintaan = ++nomorPermintaan;

    statusHalaman.textContent = 'Memuat ringkasan...';

    try {
        const parameter = new URLSearchParams({
            bulan,
            tahun,
            search: kataCari
        });

        const respons = await fetch(
            `../api/api_dashboard.php?${parameter.toString()}`,
            { cache: 'no-store' }
        );

        const data = await respons.json();

        if (permintaan !== nomorPermintaan) return;

        if (!respons.ok) {
            throw new Error(
                data.error || 'Ringkasan gagal dimuat.'
            );
        }

        document.querySelector('#periode').textContent =
            `Total gaji bersih bulan ${data.bulan} ${data.tahun}`;

        document.querySelector('#total-gaji').textContent =
            formatRupiah(data.summary.total_gaji);

        document.querySelector('#sudah-dibayar').textContent =
            formatRupiah(data.summary.sudah_dibayar);

        document.querySelector('#belum-dibayar').textContent =
            formatRupiah(data.summary.belum_dibayar);

        document.querySelector('#jumlah-karyawan').textContent =
            Number(data.statistik.karyawan).toLocaleString('id-ID');

        document.querySelector('#total-bonus').textContent =
            formatRupiah(data.statistik.bonus);

        document.querySelector('#total-kasbon').textContent =
            formatRupiah(data.statistik.kasbon);

        document.querySelector('#total-alpa').textContent =
            Number(data.statistik.alpa).toLocaleString('id-ID');

        document.querySelector('#total-izin-sakit').textContent =
            Number(data.statistik.izin_sakit).toLocaleString('id-ID');

        const daftarJabatan =
            document.querySelector('#daftar-gaji-jabatan');

        daftarJabatan.replaceChildren();

        if (data.gaji_per_jabatan.length === 0) {
            const pesan = document.createElement('p');

            pesan.textContent =
                'Belum ada data gaji untuk periode ini.';

            pesan.className = 'empty-message';

            daftarJabatan.append(pesan);

        } else {
            data.gaji_per_jabatan.forEach(function (item) {
                const baris = document.createElement('div');
                baris.className = 'job-row';

                const namaJabatan = document.createElement('span');

                namaJabatan.textContent = item.nama_jabatan;
                namaJabatan.className = 'job-name';

                const totalGaji = document.createElement('span');

                totalGaji.textContent =
                    formatRupiah(item.total_per_jabatan);

                totalGaji.className = 'job-total';

                baris.append(namaJabatan, totalGaji);
                daftarJabatan.append(baris);
            });
        }

        const daftarLibur =
            document.querySelector('#daftar-jadwal-libur');

        daftarLibur.replaceChildren();

        if (data.jadwal_libur.length === 0) {
            const pesan = document.createElement('p');

            pesan.textContent = 'Belum ada jadwal libur.';
            pesan.className = 'empty-message';

            daftarLibur.append(pesan);

        } else {
            data.jadwal_libur.forEach(function (item) {
                const baris = document.createElement('div');

                baris.className = 'schedule-row';

                const nama = document.createElement('p');

                nama.textContent = item.nama_karyawan;
                nama.className = 'schedule-name';

                const keterangan = document.createElement('p');

                keterangan.textContent =
                    `${item.hari_libur} - ${item.keterangan_shift || ''}`;

                keterangan.className = 'schedule-detail';

                baris.append(nama, keterangan);
                daftarLibur.append(baris);
            });
        }

        const tabelRincian =
            document.querySelector('#tabel-rincian-karyawan');

        tabelRincian.replaceChildren();

        if (data.rincian_karyawan.length === 0) {
            const barisKosong = document.createElement('tr');
            const pesan = document.createElement('td');

            pesan.colSpan = 11;
            pesan.textContent = 'Belum ada data karyawan.';
            pesan.className = 'empty-cell';

            barisKosong.append(pesan);
            tabelRincian.append(barisKosong);

        } else {
            data.rincian_karyawan.forEach(function (item) {
                const baris = document.createElement('tr');

                baris.className = 'detail-row';

                const nilaiKolom = [
                    item.nama_karyawan ?? '—',
                    item.nama_jabatan ?? '—',
                    item.hadir ?? 0,
                    item.sakit ?? 0,
                    item.izin ?? 0,
                    item.alpa ?? 0,
                    formatRupiah(item.bonus_lembur),
                    formatRupiah(item.potongan_kasbon),
                    formatRupiah(item.total_gaji_bersih),
                    item.status_pembayaran ?? 'Belum diproses'
                ];

                nilaiKolom.forEach(function (nilai) {
                    const kolom = document.createElement('td');

                    kolom.textContent = String(nilai);
                    kolom.className = 'detail-cell';

                    baris.append(kolom);
                });

                baris.append(buatKontrolStatus(item));
                tabelRincian.append(baris);
            });
        }

        statusHalaman.textContent =
            `Ringkasan ${data.bulan} ${data.tahun} berhasil dimuat.`;

    } catch (error) {
        if (permintaan !== nomorPermintaan) return;

        statusHalaman.textContent = error.message;
    }
}

formPeriode.addEventListener('submit', function (event) {
    event.preventDefault();
    muatRingkasan();
});

formCari.addEventListener('submit', function (event) {
    event.preventDefault();
    muatRingkasan();
});

const parameterHalaman = new URLSearchParams(
    window.location.search
);

const bulanDariAlamat = parameterHalaman.get('bulan');
const tahunDariAlamat = Number(parameterHalaman.get('tahun'));

pilihanBulan.value = daftarBulan.includes(bulanDariAlamat)
    ? bulanDariAlamat
    : daftarBulan[new Date().getMonth()];

pilihanTahun.value =
    Number.isInteger(tahunDariAlamat) &&
    tahunDariAlamat >= 2000 &&
    tahunDariAlamat <= 2100
        ? tahunDariAlamat
        : new Date().getFullYear();

muatRingkasan();
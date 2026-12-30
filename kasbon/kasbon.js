const tabelKasbon = document.querySelector('#tabel-kasbon');
const tabelCicilan = document.querySelector('#tabel-cicilan');
const statusHalaman = document.querySelector('#status');
const statusDetail = document.querySelector('#status-detail');
const panelDetail = document.querySelector('#detail-kasbon');
const inputCari = document.querySelector('#cari-kasbon');

let daftarKasbon = [];

function formatRupiah(nilai) {
    return 'Rp ' + new Intl.NumberFormat('id-ID', {
        maximumFractionDigits: 0
    }).format(Number(nilai) || 0);
}

function formatTanggal(tanggal) {
    if (!tanggal) return '—';

    const tanggalObjek = new Date(tanggal + 'T00:00:00');

    if (Number.isNaN(tanggalObjek.getTime())) {
        return '—';
    }

    return tanggalObjek.toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'long',
        year: 'numeric'
    });
}

function buatKolom(nilai) {
    const kolom = document.createElement('td');
    kolom.textContent = nilai ?? '—';
    return kolom;
}

function tampilkanRingkasan() {
    let totalKasbon = 0;
    let totalTerbayar = 0;
    let totalSisa = 0;
    let jumlahAktif = 0;

    daftarKasbon.forEach(function (kasbon) {
        totalKasbon += Number(kasbon.nominal_kasbon) || 0;
        totalTerbayar += Number(kasbon.total_terbayar) || 0;
        totalSisa += Number(kasbon.sisa_kasbon) || 0;

        if (kasbon.status_kasbon === 'Aktif') {
            jumlahAktif++;
        }
    });

    document.querySelector('#total-kasbon').textContent =
        formatRupiah(totalKasbon);

    document.querySelector('#total-terbayar').textContent =
        formatRupiah(totalTerbayar);

    document.querySelector('#total-sisa').textContent =
        formatRupiah(totalSisa);

    document.querySelector('#jumlah-aktif').textContent =
        jumlahAktif;
}

function tampilkanTabel() {
    const kataCari = inputCari.value.trim().toLowerCase();

    const hasilCari = daftarKasbon.filter(function (kasbon) {
        const nama = String(kasbon.nama_karyawan ?? '').toLowerCase();
        const nik = String(kasbon.nik ?? '').toLowerCase();

        return nama.includes(kataCari) || nik.includes(kataCari);
    });

    tabelKasbon.replaceChildren();

    if (hasilCari.length === 0) {
        const baris = document.createElement('tr');
        const kolom = document.createElement('td');

        kolom.colSpan = 9;
        kolom.textContent = kataCari
            ? 'Karyawan tidak ditemukan.'
            : 'Belum ada data kasbon.';

        baris.append(kolom);
        tabelKasbon.append(baris);
        return;
    }

    hasilCari.forEach(function (kasbon) {
        const baris = document.createElement('tr');

        const nilaiKolom = [
            kasbon.nama_karyawan,
            kasbon.nama_jabatan,
            formatTanggal(kasbon.tanggal_kasbon),
            formatRupiah(kasbon.nominal_kasbon),
            formatRupiah(kasbon.cicilan_per_bulan),
            formatRupiah(kasbon.total_terbayar),
            formatRupiah(kasbon.sisa_kasbon)
        ];

        nilaiKolom.forEach(function (nilai) {
            baris.append(buatKolom(nilai));
        });

        const kolomStatus = document.createElement('td');
        const badge = document.createElement('span');

        badge.className = kasbon.status_kasbon === 'Lunas'
            ? 'status-badge status-lunas'
            : 'status-badge status-aktif';

        badge.textContent = kasbon.status_kasbon;
        kolomStatus.append(badge);
        baris.append(kolomStatus);

        const kolomAksi = document.createElement('td');
        const tombolDetail = document.createElement('button');

        tombolDetail.type = 'button';
        tombolDetail.className = 'detail-button';
        tombolDetail.textContent = 'Lihat Cicilan';

        tombolDetail.addEventListener('click', function () {
            muatDetailCicilan(
                kasbon.id_kasbon,
                kasbon.nama_karyawan
            );
        });

        kolomAksi.append(tombolDetail);
        baris.append(kolomAksi);
        tabelKasbon.append(baris);
    });
}

async function muatKasbon() {
    statusHalaman.textContent = 'Memuat data kasbon...';

    try {
        const respons = await fetch('../api/api_kasbon.php', {
            cache: 'no-store'
        });

        const data = await respons.json();

        if (!respons.ok) {
            throw new Error(data.error || 'Data kasbon gagal dimuat.');
        }

        daftarKasbon = data.kasbon ?? [];

        tampilkanRingkasan();
        tampilkanTabel();

        statusHalaman.textContent =
            `Data kasbon berhasil dimuat (${daftarKasbon.length} transaksi).`;

    } catch (error) {
        statusHalaman.textContent = error.message;
    }
}

async function muatDetailCicilan(idKasbon, namaKaryawan) {
    panelDetail.hidden = false;

    document.querySelector('#judul-detail').textContent =
        `Riwayat Cicilan - ${namaKaryawan}`;

    statusDetail.textContent = 'Memuat riwayat cicilan...';
    tabelCicilan.replaceChildren();

    panelDetail.scrollIntoView({
        behavior: 'smooth',
        block: 'start'
    });

    try {
        const parameter = new URLSearchParams({
            id_kasbon: idKasbon
        });

        const respons = await fetch(
            `../api/api_kasbon.php?${parameter.toString()}`,
            { cache: 'no-store' }
        );

        const data = await respons.json();

        if (!respons.ok) {
            throw new Error(
                data.error || 'Riwayat cicilan gagal dimuat.'
            );
        }

        const daftarCicilan = data.cicilan ?? [];

        if (daftarCicilan.length === 0) {
            statusDetail.textContent = 'Belum ada jadwal cicilan.';
            return;
        }

        daftarCicilan.forEach(function (cicilan) {
            const baris = document.createElement('tr');

            baris.append(
                buatKolom(formatTanggal(cicilan.periode)),
                buatKolom(formatRupiah(cicilan.nominal_cicilan))
            );

            const kolomStatus = document.createElement('td');
            const badge = document.createElement('span');

            badge.className = cicilan.status === 'Sudah Dibayar'
                ? 'status-badge status-lunas'
                : 'status-badge status-aktif';

            badge.textContent = cicilan.status;

            kolomStatus.append(badge);
            baris.append(kolomStatus);

            baris.append(
                buatKolom(formatTanggal(cicilan.tanggal_bayar))
            );

            tabelCicilan.append(baris);
        });

        statusDetail.textContent =
            `Total ${daftarCicilan.length} jadwal cicilan.`;

    } catch (error) {
        statusDetail.textContent = error.message;
    }
}

inputCari.addEventListener('input', tampilkanTabel);

document.querySelector('#tutup-detail').addEventListener(
    'click',
    function () {
        panelDetail.hidden = true;
    }
);

muatKasbon();
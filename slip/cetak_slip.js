const parameterHalaman = new URLSearchParams(window.location.search);
const idKaryawan = parameterHalaman.get('id');

const formPeriode = document.querySelector('#periode-form');
const pilihanBulan = document.querySelector('#bulan');
const pilihanTahun = document.querySelector('#tahun');
const statusHalaman = document.querySelector('#status');

function formatRupiah(nilai) {
    const angka = Number(nilai) || 0;

    return 'Rp ' + new Intl.NumberFormat('id-ID', {
        maximumFractionDigits: 0
    }).format(angka);
}

function isiSlip(data) {
    const karyawan = data.karyawan ?? {};
    const kehadiran = data.kehadiran ?? {};
    const gaji = data.gaji ?? {};
    const loyalitas = data.loyalitas ?? {};
    const cutiTahunan = data.cuti_tahunan ?? {};

    document.querySelector('#nik').textContent =
        karyawan.nik ?? '—';

    document.querySelector('#nama-karyawan').textContent =
        karyawan.nama_karyawan ?? '—';

    document.querySelector('#nama-jabatan').textContent =
        karyawan.nama_jabatan ?? '—';

    document.querySelector('#status-loyalitas').textContent =
        `${loyalitas.bpjs ?? '—'} (${loyalitas.tahun ?? 0} Tahun)`;

    document.querySelector('#hadir').textContent =
        `${Number(kehadiran.hadir) || 0} Hari`;

    document.querySelector('#sakit').textContent =
        `${Number(kehadiran.sakit) || 0} Hari`;

    document.querySelector('#izin').textContent =
        `${Number(kehadiran.izin) || 0} Hari`;

    document.querySelector('#alpa').textContent =
        `${Number(kehadiran.alpa) || 0} Hari`;

    const elemenCutiBulanIni = document.querySelector('#cuti-bulan-ini');
    if (elemenCutiBulanIni) {
        elemenCutiBulanIni.textContent =
            `${Number(kehadiran.cuti) || 0} Hari`;
    }

    document.querySelector('#gaji-pokok').textContent =
        formatRupiah(gaji.gaji_pokok);

    document.querySelector('#tunjangan-jabatan').textContent =
        formatRupiah(gaji.tunjangan_jabatan);

    document.querySelector('#bonus-lembur').textContent =
        `+ ${formatRupiah(gaji.bonus_lembur)}`;

    document.querySelector('#bonus-loyalitas').textContent =
        `+ ${formatRupiah(gaji.bonus_loyalitas)}`;

    document.querySelector('#potongan-kasbon').textContent =
        `− ${formatRupiah(gaji.potongan_kasbon)}`;

    document.querySelector('#total-gaji-bersih').textContent =
        formatRupiah(gaji.total_gaji_bersih);

    document.querySelector('#status-pembayaran').textContent =
        gaji.status_pembayaran ?? 'Belum diproses';

    document.querySelector('#baris-bonus-loyalitas').hidden =
        Number(gaji.bonus_loyalitas) <= 0;

    const statusCuti = document.querySelector('#status-cuti-tahunan');
    const jatahCuti = document.querySelector('#jatah-cuti-tahun-ini');
    const sisaCutiSebelumnya = document.querySelector('#sisa-cuti-sebelumnya');
    const cutiTerpakai = document.querySelector('#cuti-terpakai-siklus-ini');
    const sisaCutiTotal = document.querySelector('#sisa-cuti-total');

    const memenuhiSyarat = Boolean(cutiTahunan.memenuhi_syarat);

    if (statusCuti) {
        statusCuti.textContent = memenuhiSyarat
            ? 'Memenuhi syarat cuti tahunan.'
            : 'Belum memenuhi masa kerja satu tahun.';
    }

    if (jatahCuti) {
        jatahCuti.textContent = memenuhiSyarat
            ? `${Number(cutiTahunan.jatah_tahun_ini) || 0} Hari`
            : '—';
    }

    if (sisaCutiSebelumnya) {
        sisaCutiSebelumnya.textContent = memenuhiSyarat
            ? `${Number(cutiTahunan.sisa_dibawa_dari_sebelumnya) || 0} Hari`
            : '—';
    }

    if (cutiTerpakai) {
        cutiTerpakai.textContent = memenuhiSyarat
            ? `${Number(cutiTahunan.dipakai_siklus_ini) || 0} Hari`
            : '—';
    }

    if (sisaCutiTotal) {
        sisaCutiTotal.textContent = memenuhiSyarat
            ? `${Number(cutiTahunan.sisa_total) || 0} Hari`
            : '—';
    }
}

async function muatSlip() {
    if (!idKaryawan) {
        statusHalaman.textContent =
            'ID karyawan tidak ditemukan di alamat halaman.';
        return;
    }

    const bulan = pilihanBulan.value;
    const tahun = pilihanTahun.value;

    statusHalaman.textContent = 'Memuat slip gaji...';

    try {
        const parameterApi = new URLSearchParams({
            id: idKaryawan,
            bulan: bulan,
            tahun: tahun
        });

        const respons = await fetch(
            `../api/api_cetak_slip.php?${parameterApi.toString()}`
        );

        const data = await respons.json();

        if (!respons.ok) {
            throw new Error(data.error || 'Slip gaji gagal dimuat.');
        }

        isiSlip(data);

        statusHalaman.textContent =
            `Slip gaji periode ${data.bulan} ${data.tahun} berhasil dimuat.`;

        const alamatBaru = new URL(window.location.href);
        alamatBaru.searchParams.set('bulan', bulan);
        alamatBaru.searchParams.set('tahun', tahun);

        window.history.replaceState({}, '', alamatBaru);
    } catch (error) {
        statusHalaman.textContent = error.message;
    }
}

formPeriode.addEventListener('submit', function (event) {
    event.preventDefault();
    muatSlip();
});

document.querySelector('#tombol-cetak').addEventListener('click', function () {
    window.print();
});

const bulanSekarang = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];

const bulanDariAlamat = parameterHalaman.get('bulan');
pilihanBulan.value = bulanSekarang.includes(bulanDariAlamat)
    ? bulanDariAlamat
    : bulanSekarang[new Date().getMonth()];

const tahunDariAlamat = parameterHalaman.get('tahun');
pilihanTahun.value = tahunDariAlamat || new Date().getFullYear();

muatSlip();
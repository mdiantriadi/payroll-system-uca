const formKasbon = document.querySelector('#form-kasbon');
const pilihanKaryawan = document.querySelector('#id-karyawan');
const tanggalKasbon = document.querySelector('#tanggal-kasbon');
const nominalKasbon = document.querySelector('#nominal-kasbon');
const cicilanBulanan = document.querySelector('#cicilan-per-bulan');
const infoKelayakan = document.querySelector('#info-kelayakan');
const statusHalaman = document.querySelector('#status');
const tombolSimpan = formKasbon.querySelector('button[type="submit"]');

let daftarKaryawan = [];
let csrfToken = '';
let sedangMenyimpan = false;

function formatRupiah(nilai) {
    return 'Rp ' + new Intl.NumberFormat('id-ID', {
        maximumFractionDigits: 0
    }).format(Number(nilai) || 0);
}

function tanggalLokalSekarang() {
    const sekarang = new Date();
    const tahun = sekarang.getFullYear();
    const bulan = String(sekarang.getMonth() + 1).padStart(2, '0');
    const hari = String(sekarang.getDate()).padStart(2, '0');

    return `${tahun}-${bulan}-${hari}`;
}

function tampilkanStatus(pesan, error = false) {
    statusHalaman.textContent = pesan;
    statusHalaman.classList.toggle('error', error);
}

function cekKelayakan() {
    const karyawan = daftarKaryawan.find(function (item) {
        return String(item.id_karyawan) === pilihanKaryawan.value;
    });

    infoKelayakan.classList.remove('memenuhi', 'belum-memenuhi');

    if (!karyawan || !tanggalKasbon.value) {
        infoKelayakan.textContent =
            'Pilih karyawan dan tanggal kasbon terlebih dahulu.';
        tombolSimpan.disabled = true;
        return false;
    }

    if (!karyawan.tanggal_masuk) {
        infoKelayakan.textContent =
            'Tanggal masuk karyawan belum tersedia.';
        tombolSimpan.disabled = true;
        return false;
    }

    const tanggalMasuk = new Date(
        karyawan.tanggal_masuk + 'T00:00:00'
    );

    if (Number.isNaN(tanggalMasuk.getTime())) {
        infoKelayakan.textContent = 'Tanggal masuk tidak valid.';
        tombolSimpan.disabled = true;
        return false;
    }

    const tanggalLayak = new Date(tanggalMasuk);
    tanggalLayak.setFullYear(tanggalLayak.getFullYear() + 1);

    const tanggalPengajuan = new Date(
        tanggalKasbon.value + 'T00:00:00'
    );

    const memenuhi =
        tanggalPengajuan >= tanggalLayak &&
        tanggalKasbon.value <= tanggalLokalSekarang();

    if (memenuhi) {
        infoKelayakan.textContent =
            'Karyawan memenuhi syarat kasbon minimal 1 tahun.';
        infoKelayakan.classList.add('memenuhi');
    } else {
        infoKelayakan.textContent =
            'Belum memenuhi syarat. Kasbon tersedia mulai ' +
            tanggalLayak.toLocaleDateString('id-ID', {
                day: 'numeric',
                month: 'long',
                year: 'numeric'
            }) + '.';

        infoKelayakan.classList.add('belum-memenuhi');
    }

    tombolSimpan.disabled = !memenuhi || !csrfToken || sedangMenyimpan;

    return memenuhi;
}

function hitungPreview() {
    const total = Number(nominalKasbon.value) || 0;
    const cicilan = Number(cicilanBulanan.value) || 0;

    let jumlah = 0;
    let terakhir = 0;

    if (total > 0 && cicilan > 0 && cicilan <= total) {
        jumlah = Math.ceil(total / cicilan);
        terakhir = total - ((jumlah - 1) * cicilan);
    }

    document.querySelector('#preview-total').textContent =
        formatRupiah(total);

    document.querySelector('#preview-cicilan').textContent =
        formatRupiah(cicilan);

    document.querySelector('#preview-jumlah').textContent =
        `${jumlah} Bulan`;

    document.querySelector('#preview-terakhir').textContent =
        formatRupiah(terakhir);
}

async function muatFormulir() {
    tombolSimpan.disabled = true;

    tampilkanStatus('Memuat daftar karyawan...');

    try {
        const [responsKaryawan, responsKasbon] = await Promise.all([
            fetch('../api/api_karyawan.php', { cache: 'no-store' }),
            fetch('../api/api_kasbon.php', { cache: 'no-store' })
        ]);

        const dataKaryawan = await responsKaryawan.json();
        const dataKasbon = await responsKasbon.json();

        if (!responsKaryawan.ok) {
            throw new Error(
                dataKaryawan.error || 'Daftar karyawan gagal dimuat.'
            );
        }

        if (!responsKasbon.ok) {
            throw new Error(
                dataKasbon.error || 'Data kasbon gagal dimuat.'
            );
        }

        daftarKaryawan = dataKaryawan.karyawan ?? [];
        csrfToken = dataKasbon.csrf_token ?? '';

        if (!csrfToken) {
            throw new Error('Sesi formulir tidak tersedia. Muat ulang halaman.');
        }

        pilihanKaryawan.replaceChildren();

        const pilihanAwal = document.createElement('option');
        pilihanAwal.value = '';
        pilihanAwal.textContent = '-- Pilih Karyawan --';

        pilihanKaryawan.append(pilihanAwal);

        daftarKaryawan.forEach(function (karyawan) {
            const pilihan = document.createElement('option');

            pilihan.value = karyawan.id_karyawan;
            pilihan.textContent =
                `${karyawan.nama_karyawan} (${karyawan.nik})`;

            pilihanKaryawan.append(pilihan);
        });

        if (daftarKaryawan.length === 0) {
            tampilkanStatus('Belum ada data karyawan.');
        } else {
            tampilkanStatus('Silakan pilih karyawan dan isi nominal kasbon.');
        }

        cekKelayakan();

    } catch (error) {
        tampilkanStatus(error.message, true);
        tombolSimpan.disabled = true;
    }
}

formKasbon.addEventListener('submit', async function (event) {
    event.preventDefault();

    if (sedangMenyimpan || !cekKelayakan()) {
        return;
    }

    const total = Number(nominalKasbon.value);
    const cicilan = Number(cicilanBulanan.value);

    if (
        !Number.isSafeInteger(total) ||
        !Number.isSafeInteger(cicilan) ||
        total < 1 ||
        cicilan < 1 ||
        cicilan > total ||
        total > 9999999999
    ) {
        tampilkanStatus('Nominal kasbon atau cicilan tidak valid.', true);
        return;
    }

    if (Math.ceil(total / cicilan) > 360) {
        tampilkanStatus('Jumlah cicilan maksimal 360 bulan.', true);
        return;
    }

    sedangMenyimpan = true;
    tombolSimpan.disabled = true;

    tampilkanStatus('Menyimpan kasbon...');

    try {
        const isiForm = new URLSearchParams(new FormData(formKasbon));
        isiForm.set('csrf_token', csrfToken);

        const respons = await fetch('../api/api_kasbon.php', {
            method: 'POST',
            body: isiForm
        });

        const data = await respons.json();

        if (!respons.ok) {
            throw new Error(data.error || 'Kasbon gagal disimpan.');
        }

        tampilkanStatus(data.message || 'Kasbon berhasil disimpan.');

        window.location.href = 'kasbon.html';

    } catch (error) {
        tampilkanStatus(error.message, true);
        sedangMenyimpan = false;
        cekKelayakan();
    }
});

pilihanKaryawan.addEventListener('change', cekKelayakan);
tanggalKasbon.addEventListener('change', cekKelayakan);

nominalKasbon.addEventListener('input', hitungPreview);
cicilanBulanan.addEventListener('input', hitungPreview);

tanggalKasbon.value = tanggalLokalSekarang();
tanggalKasbon.max = tanggalLokalSekarang();

hitungPreview();
muatFormulir();
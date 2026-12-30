const formAbsensi = document.querySelector('#form-absensi');
const pilihanKaryawan = document.querySelector('#id-karyawan');
const pilihanBulan = document.querySelector('#bulan');
const pilihanTahun = document.querySelector('#tahun');

const inputHadir = document.querySelector('#hadir');
const inputSakit = document.querySelector('#sakit');
const inputIzin = document.querySelector('#izin');
const inputCuti = document.querySelector('#cuti');
const inputAlpa = document.querySelector('#alpa');
const inputKasbon = document.querySelector('#potongan-kasbon');
const inputJamLembur = document.querySelector('#jam-lembur');
const inputBonusLembur = document.querySelector('#bonus-lembur');

const infoBonus = document.querySelector('#info-bonus');
const infoKasbon = document.querySelector('#info-kasbon');
const infoKelayakan = document.querySelector('#info-kelayakan');
const statusHalaman = document.querySelector('#status');

const tombolSimpan = formAbsensi.querySelector(
    'button[type="submit"]'
);

const TARIF_LEMBUR_PER_JAM = 15000;

const daftarBulan = [
    'Januari', 'Februari', 'Maret', 'April',
    'Mei', 'Juni', 'Juli', 'Agustus',
    'September', 'Oktober', 'November', 'Desember'
];

let dataKaryawan = [];
let daftarKasbon = [];

let dataSiap = false;
let sedangMenyimpan = false;
let terkunci = false;
let nomorPermintaan = 0;

let bonusLama = null;

// Token keamanan CSRF.
let csrfAbsensi = '';

// Untuk bonus lama yang tidak bisa dikonversi menjadi jam bulat.
const pilihanUbahBonus = document.createElement('input');

pilihanUbahBonus.type = 'checkbox';
pilihanUbahBonus.id = 'ubah-bonus-lama';

const labelUbahBonus = document.createElement('label');

labelUbahBonus.htmlFor = 'ubah-bonus-lama';
labelUbahBonus.textContent =
    ' Hitung ulang bonus lama dari jam lembur';

infoBonus.after(pilihanUbahBonus, labelUbahBonus);

pilihanUbahBonus.hidden = true;
labelUbahBonus.hidden = true;

function formatRupiah(nilai) {
    return 'Rp ' + new Intl.NumberFormat('id-ID', {
        maximumFractionDigits: 0
    }).format(Number(nilai) || 0);
}

async function ambilJson(url) {
    const respons = await fetch(url, {
        cache: 'no-store'
    });

    const data = await respons.json();

    if (!respons.ok) {
        throw new Error(
            data.error || 'Data gagal dimuat.'
        );
    }

    return data;
}

function isiPeriode() {
    const parameter = new URLSearchParams(
        window.location.search
    );

    const bulan = parameter.get('bulan');
    const tahun = Number(parameter.get('tahun'));

    pilihanBulan.value = daftarBulan.includes(bulan)
        ? bulan
        : daftarBulan[new Date().getMonth()];

    pilihanTahun.value =
        Number.isInteger(tahun) &&
        tahun >= 2000 &&
        tahun <= 2100
            ? tahun
            : new Date().getFullYear();
}

function periodeValid() {
    const tahun = Number(pilihanTahun.value);

    return (
        daftarBulan.includes(pilihanBulan.value) &&
        Number.isInteger(tahun) &&
        tahun >= 2000 &&
        tahun <= 2100
    );
}

function kodePeriode() {
    const nomorBulan =
        daftarBulan.indexOf(pilihanBulan.value) + 1;

    return (
        `${pilihanTahun.value}-` +
        `${String(nomorBulan).padStart(2, '0')}-01`
    );
}

function karyawanSudahSetahun() {
    const karyawan = dataKaryawan.find(function (item) {
        return (
            String(item.id_karyawan) ===
            pilihanKaryawan.value
        );
    });

    if (!karyawan?.tanggal_masuk || !periodeValid()) {
        return false;
    }

    const tanggalMasuk = new Date(
        karyawan.tanggal_masuk + 'T00:00:00'
    );

    if (Number.isNaN(tanggalMasuk.getTime())) {
        return false;
    }

    const tanggalGenap = new Date(tanggalMasuk);

    tanggalGenap.setFullYear(
        tanggalGenap.getFullYear() + 1
    );

    const akhirPeriode = new Date(
        Number(pilihanTahun.value),
        daftarBulan.indexOf(pilihanBulan.value) + 1,
        0
    );

    return tanggalGenap <= akhirPeriode;
}

function perbaruiKelayakan() {
    const memenuhi = karyawanSudahSetahun();

    inputCuti.readOnly = terkunci || !memenuhi;
    inputKasbon.readOnly = true;

    if (!pilihanKaryawan.value || !periodeValid()) {
        infoKelayakan.textContent =
            'Pilih karyawan dan periode terlebih dahulu.';

    } else if (memenuhi) {
        infoKelayakan.textContent =
            'Karyawan memenuhi syarat masa kerja satu tahun.';

    } else {
        inputCuti.value = '0';

        infoKelayakan.textContent =
            'Masa kerja belum genap satu tahun pada periode ini.';
    }
}

function aturBonusLama(bonus, jam) {
    bonusLama = jam === null
        ? Number(bonus)
        : null;

    const perluPilihan = bonusLama !== null;

    pilihanUbahBonus.hidden = !perluPilihan;
    labelUbahBonus.hidden = !perluPilihan;

    pilihanUbahBonus.checked = false;
    pilihanUbahBonus.disabled = terkunci;

    inputJamLembur.disabled =
        terkunci || perluPilihan;

    inputJamLembur.value = jam ?? 0;

    hitungBonusLembur();
}

function hitungBonusLembur() {
    if (
        bonusLama !== null &&
        !pilihanUbahBonus.checked
    ) {
        inputBonusLembur.value = bonusLama;

        infoBonus.textContent =
            `Bonus lama ${formatRupiah(bonusLama)} dipertahankan.`;

        return;
    }

    const jam = Math.max(
        0,
        Number.parseInt(inputJamLembur.value, 10) || 0
    );

    const bonus = jam * TARIF_LEMBUR_PER_JAM;

    inputBonusLembur.value = bonus;

    infoBonus.textContent =
        `${jam} jam × ${formatRupiah(TARIF_LEMBUR_PER_JAM)} = ` +
        formatRupiah(bonus);
}

function aturKunciForm() {
    const kolomAbsensi = [
        inputHadir,
        inputSakit,
        inputIzin,
        inputCuti,
        inputAlpa
    ];

    kolomAbsensi.forEach(function (kolom) {
        kolom.disabled = terkunci;
    });

    pilihanUbahBonus.disabled = terkunci;

    inputJamLembur.disabled =
        terkunci ||
        (
            bonusLama !== null &&
            !pilihanUbahBonus.checked
        );

    tombolSimpan.disabled =
        !dataSiap ||
        terkunci ||
        sedangMenyimpan ||
        !csrfAbsensi;

    perbaruiKelayakan();
}

function resetDataForm() {
    inputHadir.value = '0';
    inputSakit.value = '0';
    inputIzin.value = '0';
    inputCuti.value = '0';
    inputAlpa.value = '0';
    inputKasbon.value = '0';

    terkunci = false;

    aturBonusLama(0, 0);
}

async function ambilTotalCicilan(
    idKaryawan,
    periode
) {
    const pinjaman = daftarKasbon.filter(function (item) {
        return (
            String(item.id_karyawan) ===
            String(idKaryawan)
        );
    });

    const hasil = await Promise.all(
        pinjaman.map(function (item) {
            return ambilJson(
                '../api/api_kasbon.php?id_kasbon=' +
                encodeURIComponent(item.id_kasbon)
            );
        })
    );

    let total = 0;

    hasil.forEach(function (data) {
        if (!Array.isArray(data.cicilan)) {
            throw new Error(
                'Format jadwal cicilan tidak valid.'
            );
        }

        data.cicilan.forEach(function (cicilan) {
            if (cicilan.periode === periode) {
                total += Number(
                    cicilan.nominal_cicilan
                ) || 0;
            }
        });
    });

    return total;
}

async function muatDetailAbsensi() {
    const permintaan = ++nomorPermintaan;

    dataSiap = false;

    // Hapus token lama ketika pilihan berubah.
    csrfAbsensi = '';

    resetDataForm();
    aturKunciForm();

    const idKaryawan = pilihanKaryawan.value;

    if (!idKaryawan || !periodeValid()) {
        statusHalaman.textContent =
            'Pilih karyawan, bulan, dan tahun.';

        infoKasbon.textContent =
            'Pilih periode untuk melihat cicilan.';

        return;
    }

    statusHalaman.textContent =
        'Memuat data absensi...';

    infoKasbon.textContent =
        'Memuat cicilan kasbon...';

    try {
        const parameter = new URLSearchParams({
            detail: '1',
            id_karyawan: idKaryawan,
            bulan: pilihanBulan.value,
            tahun: pilihanTahun.value
        });

        const [detail, totalCicilan] = await Promise.all([
            ambilJson(
                '../api/api_absensi.php?' +
                parameter.toString()
            ),
            ambilTotalCicilan(
                idKaryawan,
                kodePeriode()
            )
        ]);

        // Abaikan hasil lama jika pilihan berubah.
        if (permintaan !== nomorPermintaan) {
            return;
        }

        // Simpan token dari API.
        csrfAbsensi = detail.csrf_token || '';

        if (!csrfAbsensi) {
            throw new Error(
                'Token keamanan tidak tersedia. Muat ulang halaman.'
            );
        }

        const absensi = detail.absensi;

        if (absensi) {
            inputHadir.value =
                Number(absensi.hadir) || 0;

            inputSakit.value =
                Number(absensi.sakit) || 0;

            inputIzin.value =
                Number(absensi.izin) || 0;

            inputCuti.value =
                Number(absensi.cuti) || 0;

            inputAlpa.value =
                Number(absensi.alpa) || 0;
        }

        terkunci = Boolean(detail.terkunci);

        aturBonusLama(
            Number(detail.bonus_lembur) || 0,
            detail.jam_lembur
        );

        const potongan = totalCicilan > 0
            ? totalCicilan
            : Number(detail.potongan_kasbon) || 0;

        inputKasbon.value = potongan;

        infoKasbon.textContent = potongan > 0
            ? (
                'Potongan kasbon periode ini ' +
                formatRupiah(potongan) +
                '.'
            )
            : 'Tidak ada potongan kasbon pada periode ini.';

        if (terkunci) {
            statusHalaman.textContent =
                'Gaji sudah dibayar. Data absensi terkunci.';

        } else if (absensi) {
            statusHalaman.textContent =
                'Data absensi lama berhasil dimuat. Kamu bisa mengeditnya.';

        } else {
            statusHalaman.textContent =
                'Belum ada absensi pada periode ini. Silakan isi formulir.';
        }

        dataSiap = true;

        aturKunciForm();

    } catch (error) {
        if (permintaan !== nomorPermintaan) {
            return;
        }

        statusHalaman.textContent = error.message;

        infoKasbon.textContent =
            'Data gagal dimuat. Muat ulang halaman sebelum menyimpan.';

        dataSiap = false;
        csrfAbsensi = '';

        aturKunciForm();
    }
}

async function muatDaftarKaryawan() {
    tombolSimpan.disabled = true;

    statusHalaman.textContent =
        'Memuat data karyawan...';

    try {
        const [pegawai, kasbon] = await Promise.all([
            ambilJson('../api/api_karyawan.php'),
            ambilJson('../api/api_kasbon.php')
        ]);

        if (
            !Array.isArray(pegawai.karyawan) ||
            !Array.isArray(kasbon.kasbon)
        ) {
            throw new Error(
                'Format data tidak valid.'
            );
        }

        dataKaryawan = pegawai.karyawan;
        daftarKasbon = kasbon.kasbon;

        pilihanKaryawan.replaceChildren();

        const pilihanAwal = document.createElement('option');

        pilihanAwal.value = '';
        pilihanAwal.textContent = '-- Pilih Karyawan --';

        pilihanKaryawan.append(pilihanAwal);

        dataKaryawan.forEach(function (karyawan) {
            const pilihan = document.createElement('option');

            pilihan.value = karyawan.id_karyawan;

            pilihan.textContent =
                `${karyawan.nama_karyawan} (${karyawan.nik})`;

            pilihanKaryawan.append(pilihan);
        });

        const parameter = new URLSearchParams(
            window.location.search
        );

        const idAlamat = parameter.get('id_karyawan');

        if (idAlamat) {
            pilihanKaryawan.value = idAlamat;
        }

        await muatDetailAbsensi();

    } catch (error) {
        statusHalaman.textContent = error.message;

        tombolSimpan.disabled = true;
    }
}

// Perubahan pilihan karyawan dan periode.
pilihanKaryawan.addEventListener(
    'change',
    muatDetailAbsensi
);

pilihanBulan.addEventListener(
    'change',
    muatDetailAbsensi
);

pilihanTahun.addEventListener(
    'input',
    muatDetailAbsensi
);

// Hitung bonus lembur otomatis.
inputJamLembur.addEventListener(
    'input',
    hitungBonusLembur
);

pilihanUbahBonus.addEventListener(
    'change',
    function () {
        inputJamLembur.disabled =
            terkunci || !pilihanUbahBonus.checked;

        if (!pilihanUbahBonus.checked) {
            inputJamLembur.value = '0';
        }

        hitungBonusLembur();
    }
);

// Simpan absensi.
formAbsensi.addEventListener(
    'submit',
    async function (event) {
        event.preventDefault();

        if (
            sedangMenyimpan ||
            !dataSiap ||
            terkunci ||
            !periodeValid()
        ) {
            return;
        }

        // Pastikan token tersedia.
        if (!csrfAbsensi) {
            statusHalaman.textContent =
                'Token keamanan belum tersedia. Muat ulang halaman.';

            return;
        }

        hitungBonusLembur();

        const isiForm = new URLSearchParams(
            new FormData(formAbsensi)
        );

        // Kirim token CSRF.
        isiForm.set('csrf_token', csrfAbsensi);

        // Bonus lama tetap dipakai jika jam belum diubah.
        if (
            bonusLama !== null &&
            !pilihanUbahBonus.checked
        ) {
            isiForm.delete('jam_lembur');
        }

        const parameterKembali = new URLSearchParams({
            bulan: pilihanBulan.value,
            tahun: pilihanTahun.value
        });

        sedangMenyimpan = true;

        tombolSimpan.disabled = true;

        statusHalaman.textContent =
            'Menyimpan absensi dan gaji...';

        try {
            const respons = await fetch(
                '../api/api_absensi.php',
                {
                    method: 'POST',
                    body: isiForm
                }
            );

            const data = await respons.json();

            if (!respons.ok) {
                throw new Error(
                    data.error ||
                    'Data absensi gagal disimpan.'
                );
            }

            statusHalaman.textContent =
                data.message || 'Absensi berhasil disimpan.';

            window.location.href =
                `absensi.html?${parameterKembali.toString()}`;

        } catch (error) {
            statusHalaman.textContent = error.message;

            sedangMenyimpan = false;

            aturKunciForm();
        }
    }
);

// Jalankan saat halaman dibuka.
isiPeriode();
muatDaftarKaryawan();
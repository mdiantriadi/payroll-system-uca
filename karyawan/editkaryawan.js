const formEdit = document.querySelector('#form-edit-karyawan');
const statusHalaman = document.querySelector('#status');
const pilihanJabatan = document.querySelector('#id-jabatan');

const tombolSimpan = formEdit.querySelector(
    'button[type="submit"]'
);

const parameterUrl = new URLSearchParams(
    window.location.search
);

const idKaryawan = parameterUrl.get('id');

let csrfKaryawan = '';
let dataSiap = false;
let sedangMenyimpan = false;

function tampilkanStatus(pesan) {
    statusHalaman.textContent = pesan;
}

async function ambilJson(url, opsi = {}) {
    const respons = await fetch(url, {
        cache: 'no-store',
        ...opsi
    });

    const data = await respons.json();

    if (!respons.ok) {
        throw new Error(
            data.error || 'Permintaan gagal.'
        );
    }

    return data;
}

async function muatFormEdit() {
    tombolSimpan.disabled = true;

    if (!idKaryawan) {
        tampilkanStatus(
            'ID karyawan tidak ditemukan di alamat halaman.'
        );

        return;
    }

    try {
        tampilkanStatus('Memuat data karyawan dan jabatan...');

        const [dataKaryawan, dataJabatan] = await Promise.all([
            ambilJson('../api/api_karyawan.php'),
            ambilJson('../api/api_jabatan.php')
        ]);

        csrfKaryawan = dataKaryawan.csrf_token || '';

        if (!csrfKaryawan) {
            throw new Error(
                'Token keamanan gagal dimuat. Muat ulang halaman.'
            );
        }

        const karyawan = dataKaryawan.karyawan.find(
            function (item) {
                return String(item.id_karyawan) === String(idKaryawan);
            }
        );

        if (!karyawan) {
            throw new Error('Data karyawan tidak ditemukan.');
        }

        document.querySelector('#nik').value =
            karyawan.nik || '';

        document.querySelector('#nama-karyawan').value =
            karyawan.nama_karyawan || '';

        document.querySelector('#jenis-kelamin').value =
            karyawan.jenis_kelamin || '';

        document.querySelector('#tanggal-masuk').value =
            karyawan.tanggal_masuk || '';

        document.querySelector('#no-telepon').value =
            karyawan.no_telepon || '';

        document.querySelector('#alamat').value =
            karyawan.alamat || '';

        pilihanJabatan.replaceChildren();

        const opsiAwal = document.createElement('option');

        opsiAwal.value = '';
        opsiAwal.textContent = '-- Pilih Jabatan --';

        pilihanJabatan.append(opsiAwal);

        dataJabatan.jabatan.forEach(function (jabatan) {
            const opsi = document.createElement('option');

            opsi.value = jabatan.id_jabatan;
            opsi.textContent = jabatan.nama_jabatan;

            pilihanJabatan.append(opsi);
        });

        pilihanJabatan.value = String(karyawan.id_jabatan);

        dataSiap = true;
        tombolSimpan.disabled = false;

        tampilkanStatus('');

    } catch (error) {
        tampilkanStatus(error.message);

        dataSiap = false;
        tombolSimpan.disabled = true;
    }
}

formEdit.addEventListener('submit', async function (event) {
    event.preventDefault();

    if (sedangMenyimpan || !dataSiap) return;

    if (!csrfKaryawan) {
        tampilkanStatus(
            'Token keamanan belum tersedia. Muat ulang halaman.'
        );

        return;
    }

    sedangMenyimpan = true;
    tombolSimpan.disabled = true;

    tampilkanStatus('Menyimpan perubahan...');

    try {
        const isiForm = new URLSearchParams(
            new FormData(formEdit)
        );

        isiForm.set('aksi', 'edit');
        isiForm.set('id_karyawan', idKaryawan);
        isiForm.set('csrf_token', csrfKaryawan);

        const data = await ambilJson(
            '../api/api_karyawan.php',
            {
                method: 'POST',
                body: isiForm
            }
        );

        tampilkanStatus(
            data.message || 'Data karyawan berhasil diperbarui.'
        );

        setTimeout(function () {
            window.location.href = 'karyawan.html';
        }, 800);

    } catch (error) {
        tampilkanStatus(error.message);

        sedangMenyimpan = false;
        tombolSimpan.disabled = false;
    }
});

muatFormEdit();
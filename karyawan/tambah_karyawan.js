const formTambah = document.querySelector('#form-tambah-karyawan');
const statusHalaman = document.querySelector('#status');
const pilihanJabatan = document.querySelector('#id-jabatan');

const tombolSimpan = formTambah.querySelector(
    'button[type="submit"]'
);

let csrfKaryawan = '';
let sedangMenyimpan = false;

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

async function muatJabatan() {
    tombolSimpan.disabled = true;

    try {
        const [dataJabatan, dataKaryawan] = await Promise.all([
            ambilJson('../api/api_jabatan.php'),
            ambilJson('../api/api_karyawan.php')
        ]);

        csrfKaryawan = dataKaryawan.csrf_token || '';

        if (!csrfKaryawan) {
            throw new Error(
                'Token keamanan gagal dimuat. Muat ulang halaman.'
            );
        }

        pilihanJabatan.replaceChildren();

        const opsiAwal = document.createElement('option');

        opsiAwal.value = '';
        opsiAwal.textContent = '-- Pilih Jabatan --';

        pilihanJabatan.append(opsiAwal);

        if (dataJabatan.jabatan.length === 0) {
            opsiAwal.textContent = 'Belum ada jabatan';
            return;
        }

        dataJabatan.jabatan.forEach(function (jabatan) {
            const opsi = document.createElement('option');

            opsi.value = jabatan.id_jabatan;
            opsi.textContent = jabatan.nama_jabatan;

            pilihanJabatan.append(opsi);
        });

        tombolSimpan.disabled = false;

    } catch (error) {
        pilihanJabatan.replaceChildren();

        const opsiError = document.createElement('option');

        opsiError.value = '';
        opsiError.textContent = 'Data gagal dimuat';

        pilihanJabatan.append(opsiError);

        statusHalaman.textContent = error.message;

        tombolSimpan.disabled = true;
    }
}

formTambah.addEventListener('submit', async function (event) {
    event.preventDefault();

    if (sedangMenyimpan) return;

    if (!csrfKaryawan) {
        statusHalaman.textContent =
            'Token keamanan belum tersedia. Muat ulang halaman.';

        return;
    }

    sedangMenyimpan = true;
    tombolSimpan.disabled = true;

    statusHalaman.textContent = 'Menyimpan data karyawan...';

    try {
        const isiForm = new URLSearchParams(
            new FormData(formTambah)
        );

        isiForm.set('aksi', 'tambah');
        isiForm.set('csrf_token', csrfKaryawan);

        const data = await ambilJson(
            '../api/api_karyawan.php',
            {
                method: 'POST',
                body: isiForm
            }
        );

        statusHalaman.textContent =
            data.message || 'Karyawan berhasil ditambahkan.';

        setTimeout(function () {
            window.location.href = 'karyawan.html';
        }, 800);

    } catch (error) {
        statusHalaman.textContent = error.message;

        sedangMenyimpan = false;
        tombolSimpan.disabled = false;
    }
});

muatJabatan();
const formAkun = document.querySelector('#form-akun');
const statusAkun = document.querySelector('#status-akun');
const inputUsername = document.querySelector('#username');

const tombolSimpan = formAkun.querySelector(
    'button[type="submit"]'
);

let csrfAkun = '';
let sedangMenyimpan = false;

async function muatAkun() {
    statusAkun.textContent = 'Memuat informasi akun...';
    tombolSimpan.disabled = true;

    try {
        const respons = await fetch(
            '../api/api_akun.php',
            { cache: 'no-store' }
        );

        const data = await respons.json();

        if (!respons.ok) {
            throw new Error(
                data.error || 'Informasi akun gagal dimuat.'
            );
        }

        csrfAkun = data.csrf_token || '';

        if (!csrfAkun) {
            throw new Error(
                'Token keamanan gagal dimuat. Muat ulang halaman.'
            );
        }

        document.querySelector('#nama-lengkap').textContent =
            data.akun.nama_lengkap;

        document.querySelector('#role-akun').textContent =
            data.akun.role;

        inputUsername.value = data.akun.username;

        statusAkun.textContent = '';
        tombolSimpan.disabled = false;

    } catch (error) {
        csrfAkun = '';
        statusAkun.textContent = error.message;
    }
}

formAkun.addEventListener('submit', async function (event) {
    event.preventDefault();

    if (sedangMenyimpan) return;

    if (!csrfAkun) {
        statusAkun.textContent =
            'Token keamanan belum tersedia. Muat ulang halaman.';
        return;
    }

    sedangMenyimpan = true;
    tombolSimpan.disabled = true;

    statusAkun.textContent = 'Menyimpan perubahan akun...';

    try {
        const isiForm = new URLSearchParams(
            new FormData(formAkun)
        );

        isiForm.set('csrf_token', csrfAkun);

        const respons = await fetch(
            '../api/api_akun.php',
            {
                method: 'POST',
                body: isiForm
            }
        );

        const data = await respons.json();

        if (!respons.ok) {
            throw new Error(
                data.error || 'Perubahan akun gagal disimpan.'
            );
        }

        formAkun.querySelector('#password-sekarang').value = '';
        formAkun.querySelector('#password-baru').value = '';
        formAkun.querySelector('#konfirmasi-password').value = '';

        inputUsername.value = data.username;
        statusAkun.textContent = data.message;

    } catch (error) {
        statusAkun.textContent = error.message;

    } finally {
        sedangMenyimpan = false;
        tombolSimpan.disabled = !csrfAkun;
    }
});

muatAkun();
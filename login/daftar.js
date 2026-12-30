const formDaftar = document.querySelector('#daftar-form');
const statusDaftar = document.querySelector('#status');
const labelCaptcha = document.querySelector('#label-captcha');
const inputJawabanCaptcha = document.querySelector('#jawaban-captcha');
const tombolDaftar = formDaftar.querySelector('button[type="submit"]');

let csrfToken = '';
let sedangMendaftar = false;

async function muatPertanyaanCaptcha() {
    csrfToken = '';
    tombolDaftar.disabled = true;

    labelCaptcha.textContent = 'Memuat pertanyaan verifikasi...';
    inputJawabanCaptcha.value = '';

    try {
        const respons = await fetch('../api/api_daftar.php', {
            cache: 'no-store'
        });

        const data = await respons.json();

        if (!respons.ok) {
            throw new Error(
                data.error || 'Pertanyaan verifikasi gagal dimuat.'
            );
        }

        if (!data.csrf_token) {
            throw new Error('Token keamanan tidak tersedia.');
        }

        csrfToken = data.csrf_token;
        labelCaptcha.textContent = data.pertanyaan;

    } catch (error) {
        labelCaptcha.textContent = 'Verifikasi gagal dimuat.';
        statusDaftar.textContent = error.message;

    } finally {
        tombolDaftar.disabled = !csrfToken || sedangMendaftar;
    }
}

formDaftar.addEventListener('submit', async function (event) {
    event.preventDefault();

    if (sedangMendaftar || !csrfToken) {
        return;
    }

    const password = formDaftar.querySelector('#password').value;
    const konfirmasi = formDaftar.querySelector(
        '#konfirmasi-password'
    ).value;

    if (password !== konfirmasi) {
        statusDaftar.textContent = 'Konfirmasi password tidak cocok.';
        return;
    }

    sedangMendaftar = true;
    tombolDaftar.disabled = true;
    statusDaftar.textContent = 'Membuat akun Penguji...';

    try {
        const isiForm = new URLSearchParams(
            new FormData(formDaftar)
        );

        isiForm.set('csrf_token', csrfToken);

        const respons = await fetch('../api/api_daftar.php', {
            method: 'POST',
            body: isiForm
        });

        const data = await respons.json();

        if (!respons.ok) {
            throw new Error(data.error || 'Pendaftaran gagal.');
        }

        statusDaftar.textContent = data.message;
        formDaftar.reset();
        csrfToken = '';

        setTimeout(function () {
            window.location.href = '../dashboard/kelola_akun.html';
        }, 1200);

    } catch (error) {
        sedangMendaftar = false;
        await muatPertanyaanCaptcha();
        statusDaftar.textContent = error.message;
    }
});

muatPertanyaanCaptcha();
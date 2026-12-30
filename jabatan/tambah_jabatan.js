const formJabatan = document.querySelector('#form-jabatan');
const statusHalaman = document.querySelector('#status');

formJabatan.addEventListener('submit', async function (event) {
    event.preventDefault();

    const tombolSimpan = formJabatan.querySelector(
        'button[type="submit"]'
    );

    tombolSimpan.disabled = true;
    statusHalaman.textContent = 'Menyimpan data jabatan...';

    try {
        // Ambil token dari server.
        const responsToken = await fetch(
            '../api/api_jabatan.php',
            { cache: 'no-store' }
        );

        const dataToken = await responsToken.json();

        if (!responsToken.ok || !dataToken.csrf_token) {
            throw new Error(
                dataToken.error || 'Token keamanan gagal dimuat.'
            );
        }

        const isiForm = new URLSearchParams(
            new FormData(formJabatan)
        );

        isiForm.set('aksi', 'tambah');
        isiForm.set('csrf_token', dataToken.csrf_token);

        const respons = await fetch('../api/api_jabatan.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: isiForm.toString()
        });

        const data = await respons.json();

        if (!respons.ok) {
            throw new Error(
                data.error || 'Jabatan gagal disimpan.'
            );
        }

        statusHalaman.textContent = data.message;
        formJabatan.reset();

        setTimeout(function () {
            window.location.href = 'jabatan.html';
        }, 1000);

    } catch (error) {
        statusHalaman.textContent = error.message;
        tombolSimpan.disabled = false;
    }
});
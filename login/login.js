const formLogin = document.querySelector('#login-form');
const statusLogin = document.querySelector('#status');

formLogin.addEventListener('submit', async function (event) {
    event.preventDefault();

    const tombolMasuk = formLogin.querySelector('button[type="submit"]');
    tombolMasuk.disabled = true;
    statusLogin.textContent = 'Memeriksa login...';

    try {
        const isiForm = new URLSearchParams(
            new FormData(formLogin)
        );

        const respons = await fetch('../api/api_login.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: isiForm.toString()
        });

        const data = await respons.json();

        if (!respons.ok) {
            throw new Error(data.error || 'Login gagal.');
        }

        window.location.href = data.redirect || 'index.php';
    } catch (error) {
        statusLogin.textContent = error.message;
    } finally {
        tombolMasuk.disabled = false;
    }
});
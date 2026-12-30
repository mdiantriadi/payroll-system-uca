const tabelAkun = document.querySelector('#tabel-akun');
const statusKelolaAkun = document.querySelector('#status-kelola-akun');

let csrfToken = '';

function tambahSel(baris, teks) {
    const sel = document.createElement('td');
    sel.textContent = teks ?? '—';
    baris.append(sel);
    return sel;
}

async function muatDaftarAkun() {
    statusKelolaAkun.textContent = 'Memuat daftar akun...';
    tabelAkun.replaceChildren();
    csrfToken = '';

    try {
        const respons = await fetch('../api/api_kelola_akun.php', {
            cache: 'no-store'
        });

        const data = await respons.json();

        if (!respons.ok) {
            throw new Error(data.error || 'Daftar akun gagal dimuat.');
        }

        if (!data.csrf_token || !Array.isArray(data.akun)) {
            throw new Error('Data keamanan atau daftar akun tidak valid.');
        }

        csrfToken = data.csrf_token;

        data.akun.forEach(function (akun) {
            const baris = document.createElement('tr');

            tambahSel(baris, akun.nama_lengkap);
            tambahSel(baris, akun.username);

            const kolomRole = document.createElement('td');
            const pilihanRole = document.createElement('select');

            pilihanRole.setAttribute(
                'aria-label',
                `Role ${akun.nama_lengkap}`
            );

            ['Penguji', 'Manager Operasional'].forEach(function (role) {
                const opsi = document.createElement('option');
                opsi.value = role;
                opsi.textContent = role;
                pilihanRole.append(opsi);
            });

            pilihanRole.value = akun.role;
            kolomRole.append(pilihanRole);
            baris.append(kolomRole);

            const kolomAksi = document.createElement('td');

            if (Number(akun.id_admin) === Number(data.id_admin_saat_ini)) {
                pilihanRole.disabled = true;
                kolomAksi.textContent = 'Akun yang sedang digunakan';

            } else {
                const tombolSimpan = document.createElement('button');

                tombolSimpan.type = 'button';
                tombolSimpan.textContent = 'Simpan';

                tombolSimpan.addEventListener('click', async function () {
                    tombolSimpan.disabled = true;
                    statusKelolaAkun.textContent = 'Menyimpan perubahan role...';

                    try {
                        const respons = await fetch(
                            '../api/api_kelola_akun.php',
                            {
                                method: 'POST',
                                body: new URLSearchParams({
                                    id_admin: akun.id_admin,
                                    role: pilihanRole.value,
                                    csrf_token: csrfToken
                                })
                            }
                        );

                        const hasil = await respons.json();

                        if (!respons.ok) {
                            throw new Error(
                                hasil.error || 'Role gagal diperbarui.'
                            );
                        }

                        await muatDaftarAkun();

                        if (csrfToken) {
                            statusKelolaAkun.textContent = hasil.message;
                        }

                    } catch (error) {
                        statusKelolaAkun.textContent = error.message;
                    } finally {
                        tombolSimpan.disabled = false;
                    }
                });

                kolomAksi.append(tombolSimpan);
            }

            baris.append(kolomAksi);
            tabelAkun.append(baris);
        });

        statusKelolaAkun.textContent =
            `Daftar akun berhasil dimuat (${data.akun.length} akun).`;

    } catch (error) {
        statusKelolaAkun.textContent = error.message;
    }
}

muatDaftarAkun();
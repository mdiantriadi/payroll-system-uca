let csrfJabatan = '';

function formatRupiah(nilai) {
    const angka = Number(nilai) || 0;

    return 'Rp ' + new Intl.NumberFormat('id-ID', {
        maximumFractionDigits: 0
    }).format(angka);
}

async function muatJabatan() {
    const status = document.querySelector('#status');
    const tabel = document.querySelector('#tabel-jabatan');

    status.textContent = 'Memuat data jabatan...';
    tabel.replaceChildren();
    csrfJabatan = '';

    try {
        const respons = await fetch(
            '../api/api_jabatan.php',
            { cache: 'no-store' }
        );

        const data = await respons.json();

        if (!respons.ok) {
            throw new Error(
                data.error || 'Data jabatan gagal dimuat.'
            );
        }

        csrfJabatan = data.csrf_token || '';

        if (data.jabatan.length === 0) {
            const baris = document.createElement('tr');
            const kolom = document.createElement('td');

            kolom.colSpan = 5;
            kolom.textContent = 'Belum ada data jabatan.';

            baris.append(kolom);
            tabel.append(baris);

        } else {
            data.jabatan.forEach(function (jabatan, index) {
                const baris = document.createElement('tr');

                const nilaiKolom = [
                    index + 1,
                    jabatan.nama_jabatan,
                    formatRupiah(jabatan.gaji_pokok),
                    formatRupiah(jabatan.tunjangan_jabatan)
                ];

                nilaiKolom.forEach(function (nilai) {
                    const kolom = document.createElement('td');

                    kolom.textContent = nilai ?? '—';

                    baris.append(kolom);
                });

                const kolomAksi = document.createElement('td');
                const tombolHapus = document.createElement('button');

                tombolHapus.type = 'button';
                tombolHapus.textContent = 'Hapus';
                tombolHapus.className = 'delete-button';

                tombolHapus.addEventListener('click', function () {
                    hapusJabatan(
                        jabatan.id_jabatan,
                        jabatan.nama_jabatan,
                        tombolHapus
                    );
                });

                kolomAksi.append(tombolHapus);
                baris.append(kolomAksi);
                tabel.append(baris);
            });
        }

        status.textContent =
            `Data jabatan berhasil dimuat (${data.jabatan.length} jabatan).`;

    } catch (error) {
        status.textContent = error.message;
    }
}

async function hapusJabatan(
    idJabatan,
    namaJabatan,
    tombolHapus
) {
    const yakin = window.confirm(
        `Yakin ingin menghapus jabatan "${namaJabatan}"?`
    );

    if (!yakin) {
        return;
    }

    const status = document.querySelector('#status');

    tombolHapus.disabled = true;
    status.textContent = 'Menghapus jabatan...';

    try {
        if (!csrfJabatan) {
            throw new Error(
                'Token keamanan tidak tersedia. Muat ulang halaman.'
            );
        }

        const isiForm = new URLSearchParams();

        isiForm.append('aksi', 'hapus');
        isiForm.append('id_jabatan', idJabatan);
        isiForm.append('csrf_token', csrfJabatan);

        const respons = await fetch(
            '../api/api_jabatan.php',
            {
                method: 'POST',
                headers: {
                    'Content-Type':
                        'application/x-www-form-urlencoded'
                },
                body: isiForm.toString()
            }
        );

        const data = await respons.json();

        if (!respons.ok) {
            throw new Error(
                data.error || 'Jabatan gagal dihapus.'
            );
        }

        await muatJabatan();

        status.textContent = data.message;

    } catch (error) {
        status.textContent = error.message;

    } finally {
        tombolHapus.disabled = false;
    }
}

muatJabatan();
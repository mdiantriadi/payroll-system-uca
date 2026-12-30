async function muatKaryawan() {
    const status = document.querySelector('#status');
    const tabel = document.querySelector('#tabel-karyawan');

    status.textContent = 'Memuat data karyawan...';
    tabel.replaceChildren();

    try {
        const respons = await fetch('../api/api_karyawan.php');
        const data = await respons.json();

        if (!respons.ok) {
            throw new Error(data.error || 'Data karyawan gagal dimuat.');
        }

        data.karyawan.forEach(function (karyawan) {
            const baris = document.createElement('tr');

            const nilaiKolom = [
                karyawan.nik,
                karyawan.nama_karyawan,
                karyawan.nama_jabatan,
                karyawan.jenis_kelamin,
                karyawan.tanggal_masuk,
                karyawan.no_telepon
            ];

            nilaiKolom.forEach(function (nilai) {
                const kolom = document.createElement('td');
                kolom.textContent = nilai ?? '—';
                baris.append(kolom);
            });

            const kolomAksi = document.createElement('td');
            const tautanEdit = document.createElement('a');

            tautanEdit.href =
                `editkaryawan.html?id=${encodeURIComponent(karyawan.id_karyawan)}`;
            tautanEdit.textContent = 'Edit';
            tautanEdit.className = 'edit-link';

            kolomAksi.append(tautanEdit);
            baris.append(kolomAksi);
            tabel.append(baris);
        });

        status.textContent =
            `Data karyawan berhasil dimuat (${data.karyawan.length} orang).`;
    } catch (error) {
        status.textContent = error.message;
    }
}

muatKaryawan();
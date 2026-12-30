async function muatDaftarSlip() {
    const status = document.querySelector('#status');
    const tabel = document.querySelector('#tabel-slip-karyawan');

    status.textContent = 'Memuat daftar karyawan...';
    tabel.replaceChildren();

    try {
        const respons = await fetch('../api/api_karyawan.php');
        const data = await respons.json();

        if (!respons.ok) {
            throw new Error(data.error || 'Daftar karyawan gagal dimuat.');
        }

        if (data.karyawan.length === 0) {
            const baris = document.createElement('tr');
            const kolom = document.createElement('td');

            kolom.colSpan = 5;
            kolom.textContent = 'Belum ada data karyawan.';
            baris.append(kolom);
            tabel.append(baris);
        } else {
            data.karyawan.forEach(function (karyawan) {
                const baris = document.createElement('tr');

                const dataBaris = [
                    karyawan.nik,
                    karyawan.nama_karyawan,
                    karyawan.nama_jabatan,
                    karyawan.tanggal_masuk
                ];

                dataBaris.forEach(function (nilai) {
                    const kolom = document.createElement('td');
                    kolom.textContent = nilai ?? '—';
                    baris.append(kolom);
                });

                const kolomAksi = document.createElement('td');
                const tautanSlip = document.createElement('a');

                tautanSlip.href =
                    `cetak_slip.html?id=${encodeURIComponent(karyawan.id_karyawan)}`;
                tautanSlip.target = '_blank';
                tautanSlip.rel = 'noopener';
                tautanSlip.textContent = 'Lihat & Cetak Slip';
                tautanSlip.className = 'slip-link';

                kolomAksi.append(tautanSlip);
                baris.append(kolomAksi);
                tabel.append(baris);
            });
        }

        status.textContent =
            `Daftar karyawan berhasil dimuat (${data.karyawan.length} orang).`;
    } catch (error) {
        status.textContent = error.message;
    }
}

muatDaftarSlip();
const filterForm = document.querySelector('#filter-absensi');
const filterBulan = document.querySelector('#filter-bulan');
const filterTahun = document.querySelector('#filter-tahun');
const statusHalaman = document.querySelector('#status');
const tabelAbsensi = document.querySelector('#tabel-absensi');

const daftarBulan = [
    'Januari', 'Februari', 'Maret', 'April',
    'Mei', 'Juni', 'Juli', 'Agustus',
    'September', 'Oktober', 'November', 'Desember'
];

let permintaanTerakhir = 0;
let csrfAbsensi = '';

function formatRupiah(nilai) {
    return 'Rp ' + new Intl.NumberFormat('id-ID', {
        maximumFractionDigits: 0
    }).format(Number(nilai) || 0);
}

function buatTautanInput(absensi, bulan, tahun, teks) {
    const parameter = new URLSearchParams({
        id_karyawan: absensi.id_karyawan,
        bulan,
        tahun
    });

    const tautan = document.createElement('a');

    tautan.href =
        `tambah_absensi.html?${parameter.toString()}`;

    tautan.textContent = teks;
    tautan.className = 'input-link';

    return tautan;
}

async function muatAbsensi() {
    const bulan = filterBulan.value;
    const tahun = filterTahun.value;

    const nomorPermintaan = ++permintaanTerakhir;

    csrfAbsensi = '';

    statusHalaman.textContent = 'Memuat data absensi...';

    tabelAbsensi.replaceChildren();

    try {
        const parameter = new URLSearchParams({
            bulan,
            tahun
        });

        const respons = await fetch(
            `../api/api_absensi.php?${parameter.toString()}`,
            {
                cache: 'no-store'
            }
        );

        const data = await respons.json();

        if (nomorPermintaan !== permintaanTerakhir) {
            return;
        }

        if (!respons.ok) {
            throw new Error(
                data.error || 'Data absensi gagal dimuat.'
            );
        }

        if (!Array.isArray(data.absensi)) {
            throw new Error(
                'Format data absensi tidak valid.'
            );
        }

        // SIMPAN TOKEN CSRF
        csrfAbsensi = data.csrf_token || '';

        const sudahDiinput = data.absensi.filter(
            function (item) {
                return Boolean(item.id_absensi);
            }
        ).length;

        const belumDiinput =
            data.absensi.length - sudahDiinput;

        if (data.absensi.length === 0) {
            const baris = document.createElement('tr');

            const kolom = document.createElement('td');

            kolom.colSpan = 13;
            kolom.textContent = 'Belum ada data karyawan.';

            baris.append(kolom);
            tabelAbsensi.append(baris);

        } else {
            data.absensi.forEach(function (item) {
                const baris = document.createElement('tr');

                const sudahAdaAbsensi =
                    Boolean(item.id_absensi);

                const sudahDibayar =
                    item.status_pembayaran === 'Sudah Dibayar';

                const nilaiKolom = [
                    item.nama_karyawan ?? '—',
                    item.nama_jabatan ?? '—',
                    item.bulan ?? bulan,
                    item.tahun ?? tahun,

                    sudahAdaAbsensi
                        ? item.hadir ?? 0
                        : '—',

                    sudahAdaAbsensi
                        ? item.sakit ?? 0
                        : '—',

                    sudahAdaAbsensi
                        ? item.izin ?? 0
                        : '—',

                    sudahAdaAbsensi
                        ? item.cuti ?? 0
                        : '—',

                    sudahAdaAbsensi
                        ? item.alpa ?? 0
                        : '—',

                    sudahAdaAbsensi
                        ? formatRupiah(item.bonus_lembur)
                        : '—',

                    sudahAdaAbsensi
                        ? formatRupiah(item.potongan_kasbon)
                        : '—',

                    item.status_input ?? 'Belum diinput'
                ];

                nilaiKolom.forEach(
                    function (nilai, indeks) {
                        const kolom =
                            document.createElement('td');

                        kolom.textContent = String(nilai);

                        if (indeks === 11) {
                            kolom.className =
                                item.status_input === 'Sudah diinput'
                                    ? 'status-input status-selesai'
                                    : 'status-input status-belum';
                        }

                        baris.append(kolom);
                    }
                );

                const kolomAksi =
                    document.createElement('td');

                if (sudahDibayar) {
                    kolomAksi.append(
                        buatTautanInput(
                            item,
                            bulan,
                            tahun,
                            'Lihat'
                        )
                    );

                } else if (sudahAdaAbsensi) {
                    kolomAksi.append(
                        buatTautanInput(
                            item,
                            bulan,
                            tahun,
                            'Edit'
                        )
                    );

                    // Absensi yang terhubung ke gaji
                    // tidak dapat dihapus.
                    if (!item.status_pembayaran) {
                        const tombolHapus =
                            document.createElement('button');

                        tombolHapus.type = 'button';

                        tombolHapus.textContent = 'Hapus';

                        tombolHapus.className =
                            'delete-button';

                        tombolHapus.disabled =
                            !csrfAbsensi;

                        tombolHapus.addEventListener(
                            'click',
                            function () {
                                hapusAbsensi(
                                    item.id_absensi,
                                    tombolHapus
                                );
                            }
                        );

                        kolomAksi.append(
                            ' ',
                            tombolHapus
                        );
                    }

                } else {
                    kolomAksi.append(
                        buatTautanInput(
                            item,
                            bulan,
                            tahun,
                            'Input sekarang'
                        )
                    );
                }

                baris.append(kolomAksi);

                tabelAbsensi.append(baris);
            });
        }

        statusHalaman.textContent =
            `${data.bulan} ${data.tahun}: ` +
            `${sudahDiinput} karyawan sudah diinput, ` +
            `${belumDiinput} belum diinput.`;

    } catch (error) {
        if (nomorPermintaan !== permintaanTerakhir) {
            return;
        }

        statusHalaman.textContent = error.message;
    }
}

async function hapusAbsensi(idAbsensi, tombol) {
    if (!csrfAbsensi) {
        statusHalaman.textContent =
            'Token keamanan belum tersedia. Muat ulang halaman.';

        return;
    }

    const yakin = window.confirm(
        'Yakin ingin menghapus data absensi ini?'
    );

    if (!yakin) {
        return;
    }

    tombol.disabled = true;

    statusHalaman.textContent =
        'Menghapus data absensi...';

    try {
        const isiForm = new URLSearchParams({
            id_absensi: String(idAbsensi),
            csrf_token: csrfAbsensi
        });

        const respons = await fetch(
            '../api/api_absensi.php',
            {
                method: 'POST',
                body: isiForm
            }
        );

        const data = await respons.json();

        if (!respons.ok) {
            throw new Error(
                data.error || 'Data absensi gagal dihapus.'
            );
        }

        await muatAbsensi();

    } catch (error) {
        statusHalaman.textContent = error.message;

        tombol.disabled = false;
    }
}

filterForm.addEventListener(
    'submit',
    function (event) {
        event.preventDefault();

        muatAbsensi();
    }
);

const parameterHalaman = new URLSearchParams(
    window.location.search
);

const bulanDariAlamat =
    parameterHalaman.get('bulan');

const tahunDariAlamat = Number(
    parameterHalaman.get('tahun')
);

filterBulan.value = daftarBulan.includes(bulanDariAlamat)
    ? bulanDariAlamat
    : daftarBulan[new Date().getMonth()];

filterTahun.value =
    Number.isInteger(tahunDariAlamat) &&
    tahunDariAlamat >= 2000 &&
    tahunDariAlamat <= 2100
        ? tahunDariAlamat
        : new Date().getFullYear();

muatAbsensi();
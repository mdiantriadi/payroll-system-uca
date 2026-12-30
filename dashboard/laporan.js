(function () {
    const tombolExcel = document.querySelector('#unduh-excel');
    const tombolPdf = document.querySelector('#unduh-pdf');
    const pilihanBulan = document.querySelector('#bulan');
    const pilihanTahun = document.querySelector('#tahun');

    async function ambilLaporan() {
        const parameter = new URLSearchParams({
            bulan: pilihanBulan.value,
            tahun: pilihanTahun.value,
            search: ''
        });

        const respons = await fetch(
            `../api/api_dashboard.php?${parameter.toString()}`
        );

        let data;

        try {
            data = await respons.json();
        } catch {
            throw new Error(
                'Balasan API tidak valid. Periksa api_dashboard.php.'
            );
        }

        if (!respons.ok) {
            throw new Error(data.error || 'Data laporan gagal dimuat.');
        }

        if (!Array.isArray(data.rincian_karyawan)) {
            throw new Error('Data rincian karyawan tidak ditemukan.');
        }

        return data;
    }

    function angka(nilai) {
        const hasil = Number(nilai);
        return Number.isFinite(hasil) ? hasil : 0;
    }

    function formatRupiah(nilai) {
        return 'Rp ' + new Intl.NumberFormat('id-ID', {
            maximumFractionDigits: 0
        }).format(angka(nilai));
    }

    function amanHtml(nilai) {
        return String(nilai ?? '').replace(/[&<>"']/g, function (karakter) {
            const pengganti = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            };

            return pengganti[karakter];
        });
    }

    function escapeCsv(nilai) {
        let teks = String(nilai ?? '');

        // Mencegah isi teks dibaca sebagai rumus Excel.
        if (/^[=+\-@]/.test(teks)) {
            teks = "'" + teks;
        }

        return '"' + teks.replaceAll('"', '""') + '"';
    }

    function unduhExcel(data) {
        const karyawan = data.rincian_karyawan;

        const baris = [
            [`Laporan Penggajian ${data.bulan} ${data.tahun}`],
            [],
            [
                'No.',
                'Nama Karyawan',
                'Jabatan',
                'Hadir',
                'Sakit',
                'Izin',
                'Alpa',
                'Bonus Lembur',
                'Kasbon',
                'Gaji Bersih',
                'Status'
            ]
        ];

        karyawan.forEach(function (item, indeks) {
            baris.push([
                indeks + 1,
                item.nama_karyawan ?? '',
                item.nama_jabatan ?? '',
                angka(item.hadir),
                angka(item.sakit),
                angka(item.izin),
                angka(item.alpa),
                angka(item.bonus_lembur),
                angka(item.potongan_kasbon),
                angka(item.total_gaji_bersih),
                item.status_pembayaran ?? 'Belum diproses'
            ]);
        });

        if (karyawan.length > 0) {
            const barisPertamaData = 4;
            const barisTerakhirData =
                barisPertamaData + karyawan.length - 1;

            baris.push([
                '',
                'TOTAL',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                `=SUM(J${barisPertamaData}:J${barisTerakhirData})`,
                ''
            ]);
        } else {
            baris.push(['Belum ada data penggajian untuk periode ini.']);
        }

        const isiCsv = '\uFEFF' + baris.map(function (kolom) {
            return kolom.map(function (nilai) {
                if (typeof nilai === 'number') {
                    return String(nilai);
                }

                // Biarkan rumus total tetap terbaca sebagai rumus Excel.
                if (typeof nilai === 'string' && nilai.startsWith('=')) {
                    return nilai;
                }

                return escapeCsv(nilai);
            }).join(';');
        }).join('\r\n');

        const blob = new Blob([isiCsv], {
            type: 'text/csv;charset=utf-8;'
        });

        const alamat = URL.createObjectURL(blob);
        const tautan = document.createElement('a');

        tautan.href = alamat;
        tautan.download =
            `laporan-gaji-${data.bulan}-${data.tahun}.csv`;

        document.body.append(tautan);
        tautan.click();
        tautan.remove();

        setTimeout(function () {
            URL.revokeObjectURL(alamat);
        }, 1000);
    }

    function bukaLaporanPdf(data, jendela) {
        const karyawan = data.rincian_karyawan;

        const isiTabel = karyawan.length > 0
            ? karyawan.map(function (item, indeks) {
                return `
                    <tr>
                        <td>${indeks + 1}</td>
                        <td>${amanHtml(item.nama_karyawan)}</td>
                        <td>${amanHtml(item.nama_jabatan)}</td>
                        <td>${angka(item.hadir)}</td>
                        <td>${angka(item.sakit)}</td>
                        <td>${angka(item.izin)}</td>
                        <td>${angka(item.alpa)}</td>
                        <td>${amanHtml(formatRupiah(item.bonus_lembur))}</td>
                        <td>${amanHtml(formatRupiah(item.potongan_kasbon))}</td>
                        <td>${amanHtml(formatRupiah(item.total_gaji_bersih))}</td>
                        <td>${amanHtml(
                            item.status_pembayaran ?? 'Belum diproses'
                        )}</td>
                    </tr>
                `;
            }).join('')
            : '<tr><td colspan="11">Belum ada data penggajian untuk periode ini.</td></tr>';

        const totalGaji = karyawan.reduce(function (total, item) {
            return total + angka(item.total_gaji_bersih);
        }, 0);

        jendela.document.open();
        jendela.document.write(`
            <!DOCTYPE html>
            <html lang="id">
            <head>
                <meta charset="UTF-8">
                <title>
                    Laporan Penggajian ${amanHtml(data.bulan)}
                    ${amanHtml(data.tahun)}
                </title>
                <style>
                    body {
                        margin: 24px;
                        color: #172033;
                        font-family: Arial, sans-serif;
                    }

                    h1 {
                        margin-bottom: 6px;
                        color: #116b5d;
                    }

                    p {
                        margin-top: 0;
                        color: #526071;
                    }

                    table {
                        width: 100%;
                        border-collapse: collapse;
                        font-size: 12px;
                    }

                    th,
                    td {
                        padding: 8px;
                        border: 1px solid #d7dde5;
                        text-align: left;
                    }

                    th {
                        background: #e8f3f0;
                    }

                    tfoot {
                        font-weight: bold;
                        background: #f1f5f4;
                    }

                    .tombol-cetak {
                        margin: 16px 0;
                        padding: 10px 16px;
                        border: 0;
                        border-radius: 6px;
                        background: #116b5d;
                        color: white;
                        cursor: pointer;
                    }

                    @media print {
                        body {
                            margin: 0;
                        }

                        .tombol-cetak {
                            display: none;
                        }
                    }
                </style>
            </head>
            <body>
                <button
                    class="tombol-cetak"
                    onclick="window.print()"
                >
                    Cetak / Simpan PDF
                </button>

                <h1>Laporan Penggajian Karyawan Cafe UCA</h1>
                <p>
                    Periode ${amanHtml(data.bulan)}
                    ${amanHtml(data.tahun)}
                </p>

                <table>
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Nama</th>
                            <th>Jabatan</th>
                            <th>Hadir</th>
                            <th>Sakit</th>
                            <th>Izin</th>
                            <th>Alpa</th>
                            <th>Bonus lembur</th>
                            <th>Kasbon</th>
                            <th>Gaji bersih</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>${isiTabel}</tbody>
                    <tfoot>
                        <tr>
                            <td colspan="9">Total gaji bersih</td>
                            <td colspan="2">
                                ${amanHtml(formatRupiah(totalGaji))}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </body>
            </html>
        `);
        jendela.document.close();
    }

    tombolExcel.addEventListener('click', async function () {
        tombolExcel.disabled = true;
        tombolExcel.textContent = 'Menyiapkan...';

        try {
            const data = await ambilLaporan();
            unduhExcel(data);
        } catch (error) {
            alert(error.message);
        } finally {
            tombolExcel.disabled = false;
            tombolExcel.textContent = 'Unduh Excel';
        }
    });

    tombolPdf.addEventListener('click', async function () {
        const jendela = window.open('', '_blank');

        if (!jendela) {
            alert('Izinkan pop-up untuk halaman ini, lalu coba lagi.');
            return;
        }

        tombolPdf.disabled = true;
        tombolPdf.textContent = 'Menyiapkan...';

        try {
            const data = await ambilLaporan();
            bukaLaporanPdf(data, jendela);
        } catch (error) {
            jendela.close();
            alert(error.message);
        } finally {
            tombolPdf.disabled = false;
            tombolPdf.textContent = 'Cetak / Simpan PDF';
        }
    });
})();
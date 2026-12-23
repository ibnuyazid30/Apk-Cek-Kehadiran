'use strict';

// Tandai menu yang sedang dibuka: alamat yang paling panjang cocok dengan halaman ini.
(() => {
    const path = location.pathname;
    const cocok = [...document.querySelectorAll('[data-menu]')]
        .filter((a) => {
            const tujuan = a.getAttribute('href');
            return path === tujuan || (tujuan !== '/' && path.startsWith(tujuan + '/'));
        })
        .sort((a, b) => b.getAttribute('href').length - a.getAttribute('href').length);
    cocok[0]?.setAttribute('aria-current', 'page');
})();

// Tombol tampilkan/sembunyikan password.
document.addEventListener('click', (ev) => {
    const tombol = ev.target.closest('[data-lihat-password]');
    if (!tombol) return;
    const input = document.getElementById(tombol.dataset.lihatPassword);
    const tampil = input.type === 'password';
    input.type = tampil ? 'text' : 'password';
    tombol.setAttribute('aria-pressed', String(tampil));
    tombol.querySelector('.bi').className = tampil ? 'bi bi-eye-slash' : 'bi bi-eye';
});

// Dialog konfirmasi untuk formulir ber-atribut data-konfirmasi.
const mintaKonfirmasi = (form) => {
    let dialog = document.getElementById('dialog-konfirmasi');
    if (!dialog) {
        document.body.insertAdjacentHTML('beforeend', `
            <div class="modal fade" id="dialog-konfirmasi" tabindex="-1" aria-labelledby="dialog-konfirmasi-isi">
                <div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-body">
                    <p id="dialog-konfirmasi-isi"></p>
                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="button" class="btn" data-setuju></button>
                    </div>
                </div></div></div>
            </div>`);
        dialog = document.getElementById('dialog-konfirmasi');
    }
    const setuju = dialog.querySelector('[data-setuju]');
    dialog.querySelector('p').textContent = form.dataset.konfirmasi;
    setuju.textContent = form.dataset.tombol || 'Lanjutkan';
    setuju.className = 'btn ' + ('bahaya' in form.dataset ? 'btn-danger' : 'btn-primary');
    setuju.onclick = () => {
        form.dataset.disetujui = '1';
        form.requestSubmit();
    };
    bootstrap.Modal.getOrCreateInstance(dialog).show();
};
document.addEventListener('submit', (ev) => {
    if ('konfirmasi' in ev.target.dataset && !ev.target.dataset.disetujui) {
        ev.preventDefault();
        mintaKonfirmasi(ev.target);
    }
});

// Pilihan yang langsung memuat ulang daftar.
document.addEventListener('change', (ev) => {
    if (ev.target.matches('[data-kirim-otomatis]')) ev.target.form.requestSubmit();
});

// "Hari terakhir di kelas" hanya relevan untuk siswa yang tidak aktif.
(() => {
    const status = document.querySelector('[data-status-siswa]');
    const kolom = document.querySelector('[data-hanya-nonaktif]');
    if (!status || !kolom) return;
    const atur = () => { kolom.hidden = status.value === 'aktif'; };
    status.addEventListener('change', atur);
    atur();
})();

// Import: pilihan semester hanya untuk jenis data yang membutuhkannya.
(() => {
    const jenis = document.querySelector('[data-jenis-import]');
    const kolom = document.querySelector('[data-per-semester]');
    if (!jenis || !kolom) return;
    const atur = () => { kolom.hidden = !kolom.dataset.perSemester.split(' ').includes(jenis.value); };
    jenis.addEventListener('change', atur);
    atur();
})();

// Ingatkan bila ada perubahan yang belum disimpan.
document.querySelectorAll('[data-jaga-perubahan]').forEach((form) => {
    const pesan = form.querySelector('[data-belum-simpan]');
    if (!pesan) return;
    let berubah = false;
    form.addEventListener('change', () => {
        berubah = true;
        pesan.textContent = 'Ada perubahan yang belum disimpan.';
    });
    form.addEventListener('submit', () => { berubah = false; });
    window.addEventListener('beforeunload', (ev) => { if (berubah) ev.preventDefault(); });
});

// Halaman Jam Pelajaran: tambah, hapus, dan salin jam antarhari.
document.querySelectorAll('[data-jam-pelajaran]').forEach((form) => {
    const maks = Number(form.dataset.maks);
    const hariSekolah = form.querySelector('#hari_sekolah');
    const bagian = [...form.querySelectorAll('section[data-hari]')];
    const daftar = (b) => b.querySelector('.jam-daftar');
    const isi = (b) => [...daftar(b).children].map((li) => [li.querySelector('[data-mulai]').value, li.querySelector('[data-selesai]').value]);
    const menit = (w) => { const [j, m] = w.split(':').map(Number); return j * 60 + m; };
    const jam = (m) => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
    const berubah = () => form.dispatchEvent(new Event('change'));

    const tambah = (b, mulai = '', selesai = '') => {
        const i = daftar(b).children.length;
        daftar(b).insertAdjacentHTML('beforeend', b.querySelector('template').innerHTML.replaceAll('[__]', `[${i}]`));
        const li = daftar(b).lastElementChild;
        li.querySelector('.jam-ke').textContent = i + 1;
        li.querySelector('[data-mulai]').value = mulai;
        li.querySelector('[data-selesai]').value = selesai;
        return li;
    };
    const segarkan = (b) => {
        const n = daftar(b).children.length;
        b.querySelector('[data-kosong]').hidden = n > 0;
        const [plus, minus] = [b.querySelector('[data-tambah-jam]'), b.querySelector('[data-hapus-jam]')];
        if (plus) plus.disabled = n >= maks;
        if (minus) minus.disabled = n === 0;
    };
    bagian.forEach(segarkan);

    form.addEventListener('click', (ev) => {
        const b = ev.target.closest('section[data-hari]');
        if (ev.target.matches('[data-tambah-jam]')) {
            // Usulkan kelanjutan jam sebelumnya dengan lama yang sama.
            const [mulai, selesai] = isi(b).at(-1) ?? ['', '07:00'];
            const lama = mulai && selesai ? menit(selesai) - menit(mulai) : 45;
            const akhir = selesai ? menit(selesai) + lama : NaN;
            tambah(b, selesai, lama > 0 && akhir < 1440 ? jam(akhir) : '').querySelector('[data-mulai]').focus();
        } else if (ev.target.matches('[data-hapus-jam]')) {
            daftar(b).lastElementChild?.remove();
        } else {
            return;
        }
        segarkan(b);
        berubah();
    });
    form.addEventListener('change', (ev) => {
        if (ev.target.matches('[data-salin]') && ev.target.value !== '') {
            const asal = ev.target.closest('section[data-hari]');
            const tujuan = bagian.filter((b) => b !== asal && !b.hidden && (ev.target.value === 'semua' || b.dataset.hari === ev.target.value));
            tujuan.forEach((b) => {
                daftar(b).replaceChildren();
                isi(asal).forEach(([m, s]) => tambah(b, m, s));
                segarkan(b);
            });
            ev.target.value = '';
        }
    });
    hariSekolah.addEventListener('change', () => {
        const lima = hariSekolah.value === '5';
        bagian.find((b) => b.dataset.hari === '6').hidden = lima;
        form.querySelectorAll('[data-salin] option[value="6"]').forEach((o) => { o.hidden = lima; });
    });
});

// Halaman Jadwal: daftar pilihan dikirim sekali, lalu dipasang ke setiap slot.
(() => {
    const tabel = document.querySelector('.tabel-jadwal');
    if (!tabel) return;
    const pilihan = document.getElementById('pilihan-jadwal');
    tabel.querySelectorAll('[data-slot]').forEach((s) => {
        const awal = s.value;
        const tersedia = [...pilihan.content.children];
        // Pilihan sekarang tetap ada walaupun gurunya tidak lagi mengampu mapel itu.
        if (tersedia.some((o) => o.value === awal)) s.remove(1);
        s.append(...tersedia.map((o) => o.cloneNode(true)));
        s.value = awal;
        // Nama yang panjang terpotong di kolom sempit; teks lengkapnya tampil saat ditunjuk.
        const keterangan = () => { s.title = s.selectedOptions[0]?.text ?? ''; };
        keterangan();
        s.addEventListener('change', () => {
            keterangan();
            s.classList.toggle('berubah', s.value !== awal);
        });
    });
    document.querySelectorAll('[data-pilih-hari]').forEach((t) => t.addEventListener('click', () => {
        tabel.dataset.hariTampil = t.dataset.pilihHari;
        document.querySelectorAll('[data-pilih-hari]').forEach((x) => x.setAttribute('aria-pressed', String(x === t)));
    }));
})();

// Cegah formulir terkirim dua kali karena tombol ditekan berulang.
document.addEventListener('submit', (ev) => {
    const form = ev.target;
    if (ev.defaultPrevented) return;
    if (form.dataset.terkirim) {
        ev.preventDefault();
        return;
    }
    form.dataset.terkirim = '1';
});
window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-terkirim]').forEach((f) => {
        delete f.dataset.terkirim;
        delete f.dataset.disetujui;
    });
});

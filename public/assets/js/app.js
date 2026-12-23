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

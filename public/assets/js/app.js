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
    document.querySelectorAll('form[data-terkirim]').forEach((f) => delete f.dataset.terkirim);
});

-- Data awal wajib untuk pemasangan baru (bukan data demo).
-- Password default guru dan sekretaris sengaja kosong: Admin mengisinya
-- di Pengaturan Sekolah sebelum membuat akun pertama.

INSERT INTO pengaturan (`key`, `value`) VALUES
    ('kop_instansi', ''),
    ('nama_sekolah', 'Nama Sekolah'),
    ('alamat_sekolah', ''),
    ('logo_sekolah', NULL),
    ('logo_pemda', NULL),
    ('kepala_sekolah_nama', ''),
    ('kepala_sekolah_nip', ''),
    ('zona_waktu', 'Asia/Jakarta'),
    ('password_default_guru', NULL),
    ('password_default_sekretaris', NULL),
    ('batas_hari_edit_guru', '3'),
    ('ambang_rajin', '90'),
    ('ambang_cukup', '70'),
    ('batas_alpa', '3'),
    ('batas_cabut', '4');

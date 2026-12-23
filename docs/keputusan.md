# Keputusan atas spesifikasi

Catatan ini memuat hal yang diputuskan setelah spesifikasi ditulis. Bila berbeda dengan spesifikasi awal, catatan ini yang berlaku.

## Diputuskan pemilik aplikasi

| No. | Hal | Keputusan |
|---|---|---|
| 1 | Perubahan jadwal di semester berjalan | Berlaku mulai **Senin depan**, bukan besok. |
| 2 | Menghapus siswa | Bisa dilakukan **saat pergantian semester**. Karena itu rekap semester lama harus tersimpan sebagai PDF, dalam bentuk rekap bulanan dan semesteran. |
| 3 | Sekretaris per kelas | Maksimal **3**, di aplikasi dan di trigger. |
| 4 | Guru Mapel dan data Sekretaris | Guru Mapel **boleh** menimpa isian Sekretaris. Uji wajib nomor 4 mengikuti aturan ini. |
| 5 | Sekretaris dan jadwal | Sekretaris **boleh** mengubah jadwal kelasnya dan mendapat menu Jadwal Pelajaran. |
| 6 | Siswa masuk/pindah di tengah semester | `anggota_kelas` menyimpan tanggal masuk dan keluar; kehadiran hanya dihitung di antaranya. Setelah pindah kelas, catatan lama tetap ada di riwayat siswa tetapi tidak masuk rekap kelas baru. |
| 7 | Status Lulus/Pindah/Keluar dari kenaikan | Berlaku **saat semester baru diaktifkan**, bukan saat kenaikan diproses. |

## Belum dipastikan

Keputusan nomor 2 punya dua kemungkinan arti, dan perlu dipastikan sebelum fitur hapus siswa dibuat (Tahap 2):

- **Data kehadiran arsip tetap ada di database.** Siswa hilang dari semua daftar dan akunnya mati, tetapi rekap semester lama tetap bisa dibuka. Kolom `siswa.dihapus_at` disiapkan untuk ini.
- **Data benar-benar dihapus dari database** dan hanya PDF yang tersisa. Ini bertentangan dengan aturan "semester arsip tidak bisa diubah" (uji wajib nomor 12), sehingga aturan dan trigger-nya harus dilonggarkan.

## Keputusan teknis

- **Tabel tambahan:** `login_gagal` (penghitung login gagal) dan `arsip_rekap` (daftar PDF rekap semester lama).
- **Kolom tambahan:** ditandai `[tambahan]` di `database/schema.sql`.
- **Foreign key memakai RESTRICT.** Penghapusan berantai tidak menjalankan trigger, sehingga bisa melewati pengaman arsip.
- **Hitungan login gagal** dimulai lagi setelah berhasil masuk, setelah kunci berakhir, atau setelah 5 menit tanpa percobaan.
- **Sesi** menyimpan ID pengguna dan sidik password. Bila password diganti atau di-reset, sesi di perangkat lain berakhir. Peran tidak pernah disimpan di sesi.
- **Password admin** minimal 8 karakter dan tidak mudah ditebak, juga saat diganti lewat web.
- **Password default** tidak punya nilai bawaan. Admin mengisinya di Pengaturan sebelum membuat akun.
- **Wali Kelas yang mengajar di kelasnya sendiri** tercatat sebagai Wali Kelas, tetapi tetap dihitung dalam keaktifan mengajarnya.
- **Data yang sudah diverifikasi** masih bisa dikoreksi Guru Mapel; tanda verifikasinya lalu dilepas.
- **Menu** hanya menampilkan halaman yang sudah tersedia.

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

## Penghapusan siswa (lanjutan keputusan nomor 2)

Data kehadiran arsip **tetap disimpan di database**.

- Siswa yang belum pernah punya data kehadiran dan tidak ada di arsip dihapus sungguhan.
- Siswa yang ada di semester arsip ditandai terhapus (`siswa.dihapus_at`): hilang dari semua daftar dan akunnya mati, tetapi rekap semester lama tidak berubah. Admin bisa memulihkannya lewat filter status "Dihapus".
- Penghapusan ditolak bila siswa sudah tercatat di sesi kehadiran semester berjalan, atau bila PDF rekap bulanan dan semesteran dari semester arsipnya belum lengkap.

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
- **Tanggal masuk kelas** yang dikosongkan diisi otomatis: sejak awal semester bila kelas belum punya data kehadiran, selain itu hari ini. **Tanggal keluar** yang dikosongkan berarti hari ini.
- **Nomor absen** hanya diberikan kepada siswa aktif yang masih di kelas.
- **Username guru** diambil dari nama tanpa gelar di belakang koma. Admin bisa menggantinya.
- **Mengelola semester Draft** (tambah, ubah, hapus) dimajukan ke Tahap 2 karena kelas dan siswa membutuhkannya.

## Jadwal, import, dan hari libur (Tahap 3)

- **Slot kosong yang baru diisi** berlaku sejak awal semester bila kelasnya belum punya data kehadiran. Selain itu sejak Senin minggu ini, supaya minggu lalu tidak mendadak dianggap "belum diisi".
- **Guru yang masih mengajar kelas lain minggu ini** tetapi bebas mulai Senin depan tetap bisa dipilih; perubahannya berlaku Senin depan.
- **Peran Guru Mapel** berarti sudah punya baris jadwal di semester aktif. Guru yang belum punya jadwal sama sekali hanya bisa melihat; slot pertamanya diisi Admin, Wali Kelas, atau sekretaris.
- **Jam pelajaran** hanya bisa dihapus dari yang terakhir, supaya nomor jam di jadwal tidak bergeser.
- **Pratinjau import** menjalankan proses yang sama lalu membatalkannya, sehingga hasilnya sama dengan proses sungguhan selama datanya belum berubah.
- **Kolom kosong di CSV** mempertahankan data lama untuk NIP, email, username, mapel, NIS, kelas, dan wali kelas.
- **Siswa berstatus Pindah, Lulus, atau Keluar** tidak diaktifkan lewat import; barisnya ditolak dengan alasan.
- **CSV hari libur** maksimal 400 baris per berkas. Tanggal dari CSV tercentang otomatis seperti libur nasional.
- **Koneksi database memakai READ COMMITTED**, supaya pemeriksaan setelah menunggu kunci melihat data yang baru disimpan orang lain. Tanpa ini, satu guru bisa masuk ke dua kelas bila disimpan bersamaan.

## Pergantian semester (Tahap 4)

- **Tinggal Kelas:** Admin memilih sendiri kelas barunya, dari kelas dengan tingkat yang sama. Selama belum dipilih, siswanya dihitung belum punya tujuan (keputusan pengguna).
- **Urutan semester:** "semester sebelumnya" ditentukan dari tanggal. Semester Draft yang lebih awal harus diaktifkan atau dihapus dulu.
- **Kenaikan kelas** hanya bisa diatur dari semester aktif, karena anggota kelas semester Draft masih bisa berubah.
- **"Belum diputuskan"** pada pilihan per siswa menahan siswa itu walaupun kelasnya sudah punya tujuan. Bila kelas tujuan dihapus, siswa yang diatur sendiri kembali ke keadaan ini, bukan ikut pilihan kelas.
- **Proses kenaikan diulang** menimpa kelas siswa yang dinaikkan. Siswa baru yang ditambahkan langsung ke semester Draft tidak tersentuh.
- **Siswa yang masuk atau pindah kelas setelah kenaikan diproses** dihitung belum punya tujuan, sehingga aktivasi tertahan sampai dipilihkan.
- **Saat aktivasi ganti tahun ajaran**, akun sekretaris lama dinonaktifkan. Wali kelas baru menunjuk sekretarisnya sendiri.
- **Aktivasi sebelum semester lama berakhir** diperbolehkan dengan peringatan, karena kehadiran semester lama langsung terkunci.
- **PDF rekap bulanan dan semesteran** dibuat di Tahap 6. Semester yang menjadi arsip sebelum itu tetap bisa dibuatkan PDF dari data kehadirannya.

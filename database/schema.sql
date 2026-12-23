-- Struktur database Sistem Kehadiran Siswa
-- Berlaku untuk MySQL 8.0.16+ dan MariaDB 10.6+.
--
-- Pasang dengan: php bin/pasang-database.php
--
-- Catatan:
--   * Foreign key sengaja memakai RESTRICT, bukan CASCADE, karena penghapusan
--     berantai tidak menjalankan trigger dan bisa melewati pengaman arsip.
--   * Baris bertanda [tambahan] tidak ada di daftar spesifikasi awal; alasannya
--     dijelaskan di docs/keputusan.md.

SET NAMES utf8mb4;

CREATE TABLE pengaturan (
    `key`       VARCHAR(64)  NOT NULL,
    `value`     TEXT         NULL,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE guru (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nama        VARCHAR(100) NOT NULL,
    nip         CHAR(18)     NULL,
    email       VARCHAR(150) NULL,
    status      ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_guru_nip (nip),
    KEY ix_guru_nama (nama),
    CONSTRAINT ck_guru_nama CHECK (nama <> ''),
    CONSTRAINT ck_guru_nip CHECK (nip IS NULL OR nip REGEXP '^[0-9]{18}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE siswa (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nama           VARCHAR(100) NOT NULL,
    jenis_kelamin  ENUM('L','P') NOT NULL,
    nis            VARCHAR(20)  NULL,
    nisn           CHAR(10)     NOT NULL,
    status         ENUM('aktif','pindah','lulus','keluar') NOT NULL DEFAULT 'aktif',
    dihapus_at     DATETIME     NULL COMMENT '[tambahan] penghapusan siswa setelah ganti semester',
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_siswa_nis (nis),
    UNIQUE KEY uq_siswa_nisn (nisn),
    KEY ix_siswa_nama (nama),
    CONSTRAINT ck_siswa_nama CHECK (nama <> ''),
    CONSTRAINT ck_siswa_nis CHECK (nis IS NULL OR nis REGEXP '^[0-9]{1,20}$'),
    CONSTRAINT ck_siswa_nisn CHECK (nisn REGEXP '^[0-9]{10}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username              VARCHAR(50)  NOT NULL,
    password_hash         VARCHAR(255) NOT NULL,
    tipe                  ENUM('admin','guru','siswa') NOT NULL,
    guru_id               INT UNSIGNED NULL,
    siswa_id              INT UNSIGNED NULL,
    wajib_ganti_password  TINYINT(1)   NOT NULL DEFAULT 1,
    aktif                 TINYINT(1)   NOT NULL DEFAULT 1,
    last_login_at         DATETIME     NULL,
    password_changed_at   DATETIME     NULL,
    created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_guru (guru_id),
    UNIQUE KEY uq_users_siswa (siswa_id),
    CONSTRAINT fk_users_guru FOREIGN KEY (guru_id) REFERENCES guru (id),
    CONSTRAINT fk_users_siswa FOREIGN KEY (siswa_id) REFERENCES siswa (id),
    -- Username sekretaris berupa NIS/NISN (semua angka), sehingga syarat
    -- "3-50 karakter, minimal satu huruf" hanya berlaku untuk admin dan guru.
    CONSTRAINT ck_users_username CHECK (
        username REGEXP '^[a-z0-9._]{1,50}$'
        AND (tipe = 'siswa' OR (CHAR_LENGTH(username) >= 3 AND username REGEXP '[a-z]'))
    ),
    CONSTRAINT ck_users_pemilik CHECK (
        (tipe = 'admin' AND guru_id IS NULL AND siswa_id IS NULL)
        OR (tipe = 'guru' AND guru_id IS NOT NULL AND siswa_id IS NULL)
        OR (tipe = 'siswa' AND siswa_id IS NOT NULL AND guru_id IS NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- [tambahan] Penghitung login gagal per pasangan username + IP.
-- Kuncinya di-hash supaya password yang salah ketik di kolom username tidak tersimpan.
CREATE TABLE login_gagal (
    kunci            CHAR(64)         NOT NULL,
    jumlah           TINYINT UNSIGNED NOT NULL DEFAULT 0,
    terakhir_at      DATETIME         NOT NULL,
    terkunci_sampai  DATETIME         NULL,
    PRIMARY KEY (kunci),
    KEY ix_login_gagal_terakhir (terakhir_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mapel (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    kode        VARCHAR(20)  NOT NULL,
    nama        VARCHAR(100) NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mapel_kode (kode),
    CONSTRAINT ck_mapel_kode CHECK (kode REGEXP '^[A-Z0-9._-]{1,20}$'),
    CONSTRAINT ck_mapel_nama CHECK (nama <> '')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE guru_mapel (
    guru_id   INT UNSIGNED NOT NULL,
    mapel_id  INT UNSIGNED NOT NULL,
    PRIMARY KEY (guru_id, mapel_id),
    KEY ix_guru_mapel_mapel (mapel_id),
    CONSTRAINT fk_guru_mapel_guru FOREIGN KEY (guru_id) REFERENCES guru (id),
    CONSTRAINT fk_guru_mapel_mapel FOREIGN KEY (mapel_id) REFERENCES mapel (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE semester (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tahun_ajaran          CHAR(9)      NOT NULL,
    semester              ENUM('ganjil','genap') NOT NULL,
    tgl_mulai             DATE         NOT NULL,
    tgl_selesai           DATE         NOT NULL,
    status                ENUM('draft','aktif','arsip') NOT NULL DEFAULT 'draft',
    hari_sekolah          TINYINT UNSIGNED NOT NULL DEFAULT 5 COMMENT '[tambahan] 5 = Senin-Jumat, 6 = Senin-Sabtu',
    kenaikan_diproses_at  DATETIME     NULL COMMENT '[tambahan] dikosongkan lagi bila pilihan kenaikan berubah',
    -- [tambahan] Bernilai 1 hanya saat aktif; unik, sehingga dua aktivasi bersamaan pun tertolak.
    penanda_aktif         TINYINT GENERATED ALWAYS AS (CASE WHEN status = 'aktif' THEN 1 ELSE NULL END) STORED,
    created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_semester (tahun_ajaran, semester),
    UNIQUE KEY uq_semester_aktif (penanda_aktif),
    CONSTRAINT ck_semester_tahun CHECK (
        tahun_ajaran REGEXP '^[0-9]{4}/[0-9]{4}$'
        AND CAST(RIGHT(tahun_ajaran, 4) AS UNSIGNED) = CAST(LEFT(tahun_ajaran, 4) AS UNSIGNED) + 1
    ),
    CONSTRAINT ck_semester_tanggal CHECK (tgl_selesai > tgl_mulai),
    CONSTRAINT ck_semester_hari CHECK (hari_sekolah IN (5, 6))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kelas (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    semester_id    INT UNSIGNED NOT NULL,
    nama           VARCHAR(30)  NOT NULL,
    tingkat        ENUM('VII','VIII','IX','X','XI','XII') NOT NULL,
    wali_kelas_id  INT UNSIGNED NULL,
    jadwal_versi   INT UNSIGNED NOT NULL DEFAULT 1 COMMENT '[tambahan] menolak simpanan jadwal yang memakai data lama',
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_kelas_nama (semester_id, nama),
    UNIQUE KEY uq_kelas_wali (semester_id, wali_kelas_id),
    UNIQUE KEY uq_kelas_id_semester (id, semester_id),
    KEY ix_kelas_wali (wali_kelas_id),
    CONSTRAINT fk_kelas_semester FOREIGN KEY (semester_id) REFERENCES semester (id),
    CONSTRAINT fk_kelas_wali FOREIGN KEY (wali_kelas_id) REFERENCES guru (id),
    CONSTRAINT ck_kelas_nama CHECK (nama <> '')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE anggota_kelas (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    semester_id  INT UNSIGNED NOT NULL,
    kelas_id     INT UNSIGNED NOT NULL,
    siswa_id     INT UNSIGNED NOT NULL,
    no_absen     SMALLINT UNSIGNED NULL,
    tgl_masuk    DATE         NULL COMMENT '[tambahan] NULL = sejak awal semester',
    tgl_keluar   DATE         NULL COMMENT '[tambahan] hari terakhir di kelas; NULL = sampai akhir semester',
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_anggota_siswa (semester_id, siswa_id),
    KEY ix_anggota_kelas (kelas_id, no_absen),
    KEY ix_anggota_siswa (siswa_id),
    CONSTRAINT fk_anggota_kelas FOREIGN KEY (kelas_id, semester_id) REFERENCES kelas (id, semester_id),
    CONSTRAINT fk_anggota_siswa FOREIGN KEY (siswa_id) REFERENCES siswa (id),
    CONSTRAINT ck_anggota_tanggal CHECK (tgl_masuk IS NULL OR tgl_keluar IS NULL OR tgl_keluar >= tgl_masuk)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kenaikan_draft (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    semester_baru_id  INT UNSIGNED NOT NULL,
    siswa_id          INT UNSIGNED NOT NULL,
    kelas_asal_id     INT UNSIGNED NOT NULL,
    tujuan            ENUM('kelas','tinggal','lulus','pindah','keluar') NULL COMMENT 'NULL = belum dipilih',
    kelas_tujuan_id   INT UNSIGNED NULL,
    diatur_per_siswa  TINYINT(1)   NOT NULL DEFAULT 0,
    updated_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_kenaikan_siswa (semester_baru_id, siswa_id),
    KEY ix_kenaikan_asal (kelas_asal_id),
    KEY ix_kenaikan_siswa (siswa_id),
    CONSTRAINT fk_kenaikan_semester FOREIGN KEY (semester_baru_id) REFERENCES semester (id),
    CONSTRAINT fk_kenaikan_siswa FOREIGN KEY (siswa_id) REFERENCES siswa (id),
    CONSTRAINT fk_kenaikan_asal FOREIGN KEY (kelas_asal_id) REFERENCES kelas (id),
    CONSTRAINT fk_kenaikan_tujuan FOREIGN KEY (kelas_tujuan_id, semester_baru_id) REFERENCES kelas (id, semester_id),
    CONSTRAINT ck_kenaikan_tujuan CHECK (
        (tujuan = 'kelas' AND kelas_tujuan_id IS NOT NULL)
        OR tujuan = 'tinggal'
        OR ((tujuan IS NULL OR tujuan IN ('lulus','pindah','keluar')) AND kelas_tujuan_id IS NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sekretaris_kelas (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    kelas_id    INT UNSIGNED NOT NULL,
    siswa_id    INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sekretaris (kelas_id, siswa_id),
    KEY ix_sekretaris_siswa (siswa_id),
    KEY ix_sekretaris_user (user_id),
    CONSTRAINT fk_sekretaris_kelas FOREIGN KEY (kelas_id) REFERENCES kelas (id),
    CONSTRAINT fk_sekretaris_siswa FOREIGN KEY (siswa_id) REFERENCES siswa (id),
    CONSTRAINT fk_sekretaris_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE jam_pelajaran (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    semester_id  INT UNSIGNED NOT NULL,
    hari         TINYINT UNSIGNED NOT NULL COMMENT '1 = Senin ... 6 = Sabtu',
    jam_ke       TINYINT UNSIGNED NOT NULL,
    jam_mulai    TIME         NOT NULL,
    jam_selesai  TIME         NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_jam (semester_id, hari, jam_ke),
    CONSTRAINT fk_jam_semester FOREIGN KEY (semester_id) REFERENCES semester (id),
    CONSTRAINT ck_jam_hari CHECK (hari BETWEEN 1 AND 6),
    CONSTRAINT ck_jam_ke CHECK (jam_ke BETWEEN 1 AND 10),
    CONSTRAINT ck_jam_waktu CHECK (jam_selesai > jam_mulai)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE jadwal (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    semester_id     INT UNSIGNED NOT NULL,
    kelas_id        INT UNSIGNED NOT NULL,
    hari            TINYINT UNSIGNED NOT NULL,
    jam_ke          TINYINT UNSIGNED NOT NULL,
    mapel_id        INT UNSIGNED NOT NULL,
    guru_id         INT UNSIGNED NOT NULL,
    berlaku_mulai   DATE         NULL COMMENT 'NULL = sejak awal semester',
    berlaku_sampai  DATE         NULL COMMENT 'NULL = sampai akhir semester',
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_jadwal_id_kelas (id, kelas_id),
    KEY ix_jadwal_slot (kelas_id, hari, jam_ke),
    KEY ix_jadwal_guru (guru_id, semester_id, hari, jam_ke),
    KEY ix_jadwal_jam (semester_id, hari, jam_ke),
    KEY ix_jadwal_mapel (mapel_id),
    CONSTRAINT fk_jadwal_kelas FOREIGN KEY (kelas_id, semester_id) REFERENCES kelas (id, semester_id),
    CONSTRAINT fk_jadwal_jam FOREIGN KEY (semester_id, hari, jam_ke) REFERENCES jam_pelajaran (semester_id, hari, jam_ke),
    CONSTRAINT fk_jadwal_mapel FOREIGN KEY (mapel_id) REFERENCES mapel (id),
    CONSTRAINT fk_jadwal_guru FOREIGN KEY (guru_id) REFERENCES guru (id),
    CONSTRAINT ck_jadwal_rentang CHECK (berlaku_mulai IS NULL OR berlaku_sampai IS NULL OR berlaku_sampai >= berlaku_mulai)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE hari_libur (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tanggal     DATE         NOT NULL,
    keterangan  VARCHAR(255) NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_hari_libur (tanggal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sesi_kehadiran (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    semester_id        INT UNSIGNED NOT NULL,
    kelas_id           INT UNSIGNED NOT NULL,
    tanggal            DATE         NOT NULL,
    jenis              ENUM('harian','per_jam') NOT NULL,
    jam_ke             TINYINT UNSIGNED NOT NULL DEFAULT 0,
    jadwal_id          INT UNSIGNED NULL,
    diisi_oleh         INT UNSIGNED NOT NULL,
    peran_pengisi      ENUM('admin','wali_kelas','guru_mapel','sekretaris') NOT NULL,
    diverifikasi_oleh  INT UNSIGNED NULL,
    diverifikasi_at    DATETIME     NULL,
    versi              INT UNSIGNED NOT NULL DEFAULT 1 COMMENT '[tambahan] menolak simpanan yang memakai data lama',
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sesi (kelas_id, tanggal, jenis, jam_ke),
    KEY ix_sesi_semester (semester_id, tanggal),
    KEY ix_sesi_jadwal (jadwal_id, tanggal),
    KEY ix_sesi_pengisi (diisi_oleh, tanggal),
    CONSTRAINT fk_sesi_kelas FOREIGN KEY (kelas_id, semester_id) REFERENCES kelas (id, semester_id),
    CONSTRAINT fk_sesi_jadwal FOREIGN KEY (jadwal_id, kelas_id) REFERENCES jadwal (id, kelas_id),
    CONSTRAINT fk_sesi_pengisi FOREIGN KEY (diisi_oleh) REFERENCES users (id),
    CONSTRAINT fk_sesi_verifikator FOREIGN KEY (diverifikasi_oleh) REFERENCES users (id),
    CONSTRAINT ck_sesi_jenis CHECK (
        (jenis = 'harian' AND jam_ke = 0 AND jadwal_id IS NULL)
        OR (jenis = 'per_jam' AND jam_ke BETWEEN 1 AND 10 AND jadwal_id IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Hanya siswa yang TIDAK hadir. Siswa tanpa baris pada sesi yang ada berarti Hadir.
CREATE TABLE kehadiran (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    sesi_id     INT UNSIGNED NOT NULL,
    siswa_id    INT UNSIGNED NOT NULL,
    status      ENUM('S','I','A','D','C') NOT NULL,
    keterangan  VARCHAR(255) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_kehadiran (sesi_id, siswa_id),
    KEY ix_kehadiran_siswa (siswa_id, status),
    CONSTRAINT fk_kehadiran_sesi FOREIGN KEY (sesi_id) REFERENCES sesi_kehadiran (id),
    CONSTRAINT fk_kehadiran_siswa FOREIGN KEY (siswa_id) REFERENCES siswa (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- [tambahan] Berkas PDF rekap bulanan dan semesteran yang disimpan saat ganti semester.
CREATE TABLE arsip_rekap (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    semester_id  INT UNSIGNED NOT NULL,
    kelas_id     INT UNSIGNED NOT NULL,
    jenis        ENUM('bulanan','semesteran') NOT NULL,
    bulan        CHAR(7)      NOT NULL DEFAULT '' COMMENT 'YYYY-MM untuk bulanan, kosong untuk semesteran',
    nama_file    VARCHAR(255) NOT NULL,
    ukuran       INT UNSIGNED NOT NULL,
    sha256       CHAR(64)     NOT NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_arsip_rekap (kelas_id, jenis, bulan),
    CONSTRAINT fk_arsip_rekap_kelas FOREIGN KEY (kelas_id, semester_id) REFERENCES kelas (id, semester_id),
    CONSTRAINT ck_arsip_rekap_bulan CHECK (
        (jenis = 'semesteran' AND bulan = '')
        OR (jenis = 'bulanan' AND bulan REGEXP '^[0-9]{4}-(0[1-9]|1[0-2])$')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE import_log (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id      INT UNSIGNED NULL,
    jenis        ENUM('guru','siswa','mapel','kelas') NOT NULL,
    nama_file    VARCHAR(255) NOT NULL,
    total_baris  INT UNSIGNED NOT NULL DEFAULT 0,
    berhasil     INT UNSIGNED NOT NULL DEFAULT 0,
    diperbarui   INT UNSIGNED NOT NULL DEFAULT 0,
    gagal        INT UNSIGNED NOT NULL DEFAULT 0,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_import_waktu (created_at),
    CONSTRAINT fk_import_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_log (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NULL COMMENT 'NULL = perintah terminal atau akun yang sudah dihapus',
    aksi        VARCHAR(50)  NOT NULL,
    tabel       VARCHAR(50)  NOT NULL,
    record_id   INT UNSIGNED NULL,
    data_lama   JSON         NULL,
    data_baru   JSON         NULL,
    ip          VARCHAR(45)  NULL,
    user_agent  VARCHAR(255) NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_audit_record (tabel, record_id),
    KEY ix_audit_waktu (created_at),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Trigger: pengaman terakhir. Aturan yang sama tetap diperiksa di aplikasi.
-- ---------------------------------------------------------------------------

DELIMITER $$

CREATE TRIGGER trg_guru_mapel_sisip BEFORE INSERT ON guru_mapel FOR EACH ROW
BEGIN
    IF (SELECT COUNT(*) FROM guru_mapel WHERE guru_id = NEW.guru_id) >= 2 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Guru hanya boleh mengampu maksimal 2 mata pelajaran.';
    END IF;
END$$

CREATE TRIGGER trg_guru_mapel_ubah BEFORE UPDATE ON guru_mapel FOR EACH ROW
BEGIN
    IF NEW.guru_id <> OLD.guru_id
        AND (SELECT COUNT(*) FROM guru_mapel WHERE guru_id = NEW.guru_id) >= 2 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Guru hanya boleh mengampu maksimal 2 mata pelajaran.';
    END IF;
END$$

CREATE TRIGGER trg_semester_sisip BEFORE INSERT ON semester FOR EACH ROW
BEGIN
    IF NEW.status = 'aktif' AND EXISTS (SELECT 1 FROM semester WHERE status = 'aktif') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Hanya boleh ada satu semester aktif.';
    END IF;
END$$

CREATE TRIGGER trg_semester_ubah BEFORE UPDATE ON semester FOR EACH ROW
BEGIN
    IF OLD.status = 'arsip' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Semester arsip tidak bisa diubah.';
    END IF;
    IF NEW.status = 'aktif' AND OLD.status <> 'aktif'
        AND EXISTS (SELECT 1 FROM semester WHERE status = 'aktif' AND id <> OLD.id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Hanya boleh ada satu semester aktif.';
    END IF;
END$$

CREATE TRIGGER trg_semester_hapus BEFORE DELETE ON semester FOR EACH ROW
BEGIN
    IF OLD.status <> 'draft' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Hanya semester draft yang bisa dihapus.';
    END IF;
END$$

CREATE TRIGGER trg_sekretaris_sisip BEFORE INSERT ON sekretaris_kelas FOR EACH ROW
BEGIN
    IF (SELECT COUNT(*) FROM sekretaris_kelas WHERE kelas_id = NEW.kelas_id) >= 3 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Satu kelas hanya boleh memiliki maksimal 3 sekretaris.';
    END IF;
END$$

CREATE TRIGGER trg_sekretaris_ubah BEFORE UPDATE ON sekretaris_kelas FOR EACH ROW
BEGIN
    IF NEW.kelas_id <> OLD.kelas_id
        AND (SELECT COUNT(*) FROM sekretaris_kelas WHERE kelas_id = NEW.kelas_id) >= 3 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Satu kelas hanya boleh memiliki maksimal 3 sekretaris.';
    END IF;
END$$

CREATE TRIGGER trg_sesi_sisip BEFORE INSERT ON sesi_kehadiran FOR EACH ROW
BEGIN
    IF EXISTS (SELECT 1 FROM semester WHERE id = NEW.semester_id AND status = 'arsip') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kehadiran semester arsip tidak bisa ditambah.';
    END IF;
END$$

CREATE TRIGGER trg_sesi_ubah BEFORE UPDATE ON sesi_kehadiran FOR EACH ROW
BEGIN
    IF EXISTS (SELECT 1 FROM semester WHERE id IN (OLD.semester_id, NEW.semester_id) AND status = 'arsip') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kehadiran semester arsip tidak bisa diubah.';
    END IF;
    IF NEW.jenis <> OLD.jenis THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Jenis sesi kehadiran tidak bisa diubah.';
    END IF;
END$$

CREATE TRIGGER trg_sesi_hapus BEFORE DELETE ON sesi_kehadiran FOR EACH ROW
BEGIN
    IF EXISTS (SELECT 1 FROM semester WHERE id = OLD.semester_id AND status = 'arsip') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kehadiran semester arsip tidak bisa dihapus.';
    END IF;
END$$

CREATE TRIGGER trg_kehadiran_sisip BEFORE INSERT ON kehadiran FOR EACH ROW
BEGIN
    IF EXISTS (
        SELECT 1 FROM sesi_kehadiran s JOIN semester m ON m.id = s.semester_id
        WHERE s.id = NEW.sesi_id AND m.status = 'arsip'
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kehadiran semester arsip tidak bisa ditambah.';
    END IF;
    IF NEW.status = 'C' AND EXISTS (SELECT 1 FROM sesi_kehadiran WHERE id = NEW.sesi_id AND jenis = 'harian') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Status Cabut hanya untuk kehadiran per jam.';
    END IF;
END$$

CREATE TRIGGER trg_kehadiran_ubah BEFORE UPDATE ON kehadiran FOR EACH ROW
BEGIN
    IF EXISTS (
        SELECT 1 FROM sesi_kehadiran s JOIN semester m ON m.id = s.semester_id
        WHERE s.id IN (OLD.sesi_id, NEW.sesi_id) AND m.status = 'arsip'
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kehadiran semester arsip tidak bisa diubah.';
    END IF;
    IF NEW.status = 'C' AND EXISTS (SELECT 1 FROM sesi_kehadiran WHERE id = NEW.sesi_id AND jenis = 'harian') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Status Cabut hanya untuk kehadiran per jam.';
    END IF;
END$$

CREATE TRIGGER trg_kehadiran_hapus BEFORE DELETE ON kehadiran FOR EACH ROW
BEGIN
    IF EXISTS (
        SELECT 1 FROM sesi_kehadiran s JOIN semester m ON m.id = s.semester_id
        WHERE s.id = OLD.sesi_id AND m.status = 'arsip'
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kehadiran semester arsip tidak bisa dihapus.';
    END IF;
END$$

DELIMITER ;

-- =====================================================================
--  eTiketJoC — skema MySQL / MariaDB
--  Data peribadi (Nama, No IC, No Matrik, No Staf) TIDAK disimpan di sini.
--  Ia disimpan dalam Google Sheets melalui Vault (Apps Script), dirujuk dengan pelajar.ref.
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS pelajar (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ref           CHAR(20)     NOT NULL UNIQUE,          -- rujukan ke baris dalam Sheets
  no_telefon    VARCHAR(20)  NOT NULL UNIQUE,          -- format seragam 60123456789
  emel          VARCHAR(190) NOT NULL,
  emel_sah      TINYINT(1)   NOT NULL DEFAULT 0,       -- 1 selepas OTP berjaya
  profil_lengkap TINYINT(1)  NOT NULL DEFAULT 0,
  dicipta       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  log_masuk_akhir DATETIME   NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staf (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  emel          VARCHAR(190) NOT NULL UNIQUE,
  nama          VARCHAR(150) NOT NULL,
  peranan       ENUM('admin','pic') NOT NULL DEFAULT 'pic',
  kata_laluan   VARCHAR(255) NULL,                     -- password_hash(); NULL = belum ditetapkan
  perlu_tukar   TINYINT(1)   NOT NULL DEFAULT 1,
  aktif         TINYINT(1)   NOT NULL DEFAULT 1,
  dicipta       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  log_masuk_akhir DATETIME   NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS kategori (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama          VARCHAR(150) NOT NULL UNIQUE,
  medan_tambahan VARCHAR(255) NOT NULL DEFAULT '',     -- dipisah koma: NoIC,EmelAlFateh,TarikhMohonIklan,NamaMajikan
  lampiran_wajib TINYINT(1)  NOT NULL DEFAULT 0,
  pic_id        INT UNSIGNED NULL,
  sla_sasaran   TINYINT UNSIGNED NOT NULL DEFAULT 5,
  sla_maks      TINYINT UNSIGNED NOT NULL DEFAULT 7,
  aktif         TINYINT(1)   NOT NULL DEFAULT 1,
  susunan       INT          NOT NULL DEFAULT 0,
  FOREIGN KEY (pic_id) REFERENCES staf(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tiket (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kod           VARCHAR(20)  NOT NULL UNIQUE,          -- JOC-2026-0001
  pelajar_id    INT UNSIGNED NOT NULL,
  kategori_id   INT UNSIGNED NULL,
  kategori_nama VARCHAR(150) NOT NULL,                 -- salinan (kekal walau kategori dipadam)
  keterangan    TEXT         NOT NULL,
  status        VARCHAR(40)  NOT NULL DEFAULT 'Baru',
  pic_id        INT UNSIGNED NULL,
  catatan_pelajar TEXT       NULL,
  dari_chat_id  INT UNSIGNED NULL,
  rating        TINYINT UNSIGNED NULL,
  maklum_balas  TEXT         NULL,
  tarikh_hantar DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  tarikh_kemaskini DATETIME  NOT NULL DEFAULT CURRENT_TIMESTAMP,
  tarikh_selesai DATETIME    NULL,
  KEY (status), KEY (pic_id), KEY (pelajar_id), KEY (tarikh_hantar),
  FOREIGN KEY (pelajar_id) REFERENCES pelajar(id),
  FOREIGN KEY (kategori_id) REFERENCES kategori(id) ON DELETE SET NULL,
  FOREIGN KEY (pic_id) REFERENCES staf(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Medan tambahan bukan peribadi (EmelAlFateh, TarikhMohonIklan, NamaMajikan). NoIC pergi ke Sheets.
CREATE TABLE IF NOT EXISTS tiket_medan (
  tiket_id      INT UNSIGNED NOT NULL,
  kunci         VARCHAR(40)  NOT NULL,
  nilai         VARCHAR(255) NOT NULL,
  PRIMARY KEY (tiket_id, kunci),
  FOREIGN KEY (tiket_id) REFERENCES tiket(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lampiran (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tiket_id      INT UNSIGNED NOT NULL,
  drive_id      VARCHAR(100) NOT NULL DEFAULT '',
  url           VARCHAR(500) NOT NULL,
  nama          VARCHAR(255) NOT NULL,
  oleh          ENUM('pelajar','staf') NOT NULL DEFAULT 'pelajar',
  dicipta       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (tiket_id),
  FOREIGN KEY (tiket_id) REFERENCES tiket(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS log_tiket (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tiket_id      INT UNSIGNED NOT NULL,
  masa          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  tindakan      VARCHAR(255) NOT NULL,
  status_lama   VARCHAR(40)  NOT NULL DEFAULT '',
  status_baru   VARCHAR(40)  NOT NULL DEFAULT '',
  oleh          VARCHAR(190) NOT NULL DEFAULT '',
  catatan       TEXT         NULL,
  paparan       ENUM('Awam','Dalaman') NOT NULL DEFAULT 'Awam',
  emel_dihantar TINYINT(1)   NOT NULL DEFAULT 0,
  KEY (tiket_id),
  FOREIGN KEY (tiket_id) REFERENCES tiket(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS kiraan_tiket (
  tahun         SMALLINT UNSIGNED PRIMARY KEY,
  nombor        INT UNSIGNED NOT NULL
) ENGINE=InnoDB;

-- ---------------- Chatbot ----------------
CREATE TABLE IF NOT EXISTS faq (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  soalan        VARCHAR(500) NOT NULL,
  jawapan       TEXT         NOT NULL,
  kata_kunci    VARCHAR(500) NOT NULL DEFAULT '',
  kategori_id   INT UNSIGNED NULL,
  aktif         TINYINT(1)   NOT NULL DEFAULT 1,
  bil_guna      INT UNSIGNED NOT NULL DEFAULT 0,
  dicipta       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  dikemaskini   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FULLTEXT KEY ft_faq (soalan, jawapan, kata_kunci),
  FOREIGN KEY (kategori_id) REFERENCES kategori(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_sesi (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  token         CHAR(32)     NOT NULL UNIQUE,
  ip_hash       CHAR(64)     NOT NULL,
  dicipta       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  tiket_id      INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_mesej (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  chat_id       INT UNSIGNED NOT NULL,
  peranan       ENUM('user','bot') NOT NULL,
  teks          TEXT         NOT NULL,
  faq_ids       VARCHAR(100) NOT NULL DEFAULT '',
  ada_jawapan   TINYINT(1)   NULL,
  masa          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (chat_id),
  FOREIGN KEY (chat_id) REFERENCES chat_sesi(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS soalan_tak_terjawab (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  soalan        VARCHAR(1000) NOT NULL,
  chat_id       INT UNSIGNED NULL,
  status        ENUM('baru','dijadikan_faq','diabaikan') NOT NULL DEFAULT 'baru',
  masa          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cache jawapan AI untuk soalan yang sama (jimat kuota Groq). Dikosongkan bila FAQ berubah.
CREATE TABLE IF NOT EXISTS cache_jawapan (
  hash          CHAR(64)     PRIMARY KEY,
  jawapan_json  TEXT         NOT NULL,
  masa          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------- Keselamatan & sistem ----------------
CREATE TABLE IF NOT EXISTS otp (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  no_telefon    VARCHAR(20)  NOT NULL,
  emel          VARCHAR(190) NOT NULL,
  kod_hash      CHAR(64)     NOT NULL,
  cubaan        TINYINT UNSIGNED NOT NULL DEFAULT 0,
  tamat         DATETIME     NOT NULL,
  digunakan     TINYINT(1)   NOT NULL DEFAULT 0,
  dicipta       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (no_telefon, dicipta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS had_kadar (
  kunci         VARCHAR(120) NOT NULL,
  masa          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (kunci, masa)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS templat_emel (
  kod           VARCHAR(40)  PRIMARY KEY,
  subjek        VARCHAR(255) NOT NULL,
  badan         TEXT         NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tetapan (
  kunci         VARCHAR(60)  PRIMARY KEY,
  nilai         TEXT         NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------- Data asal ----------------
INSERT IGNORE INTO tetapan (kunci, nilai) VALUES
 ('NAMA_SISTEM', 'MySiswa@JoC'),
 ('EMEL_ADMIN', ''),
 ('GROQ_MODEL', 'llama-3.1-8b-instant'),
 ('GROQ_MODEL_SANDARAN', 'llama-3.3-70b-versatile'),
 ('CHAT_AKTIF', '1'),
 ('MESEJ_ALUAN', 'Assalamualaikum! Saya pembantu maya MySiswa@JoC. Tanya apa-apa soalan, dan jika saya tidak dapat menjawab, anda boleh terus membuka tiket aduan.');

INSERT IGNORE INTO kategori (nama, medan_tambahan, lampiran_wajib, susunan) VALUES
 ('Tiada Enrolmen di MyMoHES', 'NoIC,EmelAlFateh', 1, 1),
 ('Mohon Kelulusan Iklan', 'TarikhMohonIklan', 0, 2),
 ('Tolak Tawaran Latihan', 'NamaMajikan', 0, 3),
 ('Tuntutan Elaun', '', 0, 4),
 ('Lain-lain Aduan', '', 0, 99);

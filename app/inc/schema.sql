-- Datenbankstruktur (MariaDB). Das Setup spielt sie ein; nach einem Update läuft sie von selbst noch einmal.
-- Deshalb muss jede Anweisung wiederholbar sein. Neue Spalten unten mit ADD COLUMN IF NOT EXISTS ergänzen und
-- die Nummer in der letzten Zeile sowie SCHEMA_VERSION in boot.php erhöhen.
CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NULL, -- NULL = E-Mail-Adresse noch nicht bestätigt
  remind_days TINYINT UNSIGNED NOT NULL DEFAULT 14, -- 0 = keine Erinnerungen
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subscriptions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  name VARCHAR(100) NOT NULL,
  category VARCHAR(20) NOT NULL,
  payment_method VARCHAR(20) NOT NULL,
  price_cents INT UNSIGNED NOT NULL,
  new_price_cents INT UNSIGNED NULL, -- letzte oder angekündigte Preisänderung
  new_price_from DATE NULL,
  billing_interval VARCHAR(3) NOT NULL, -- Schlüssel aus INTERVALS in app/inc/abo.php
  first_payment DATE NOT NULL, -- alle weiteren Zahlungen werden davon ausgehend berechnet
  contract VARCHAR(10) NOT NULL, -- open | fixed | trial | cancelled
  term_end DATE NULL, -- bei trial das Ende der Probezeit
  renew_months TINYINT UNSIGNED NOT NULL DEFAULT 0, -- 0 = endet automatisch
  notice_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
  notice_unit VARCHAR(5) NOT NULL DEFAULT 'month', -- day | week | month
  note VARCHAR(500) NOT NULL DEFAULT '',
  reminded_for DATE NULL, -- Kündigungsfrist, an die zuletzt erinnert wurde
  price_reminded_for DATE NULL, -- Preiserhöhung, auf die zuletzt hingewiesen wurde
  KEY (user_id),
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tokens (
  token_hash CHAR(64) NOT NULL PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  expires_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attempts (
  bucket CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  KEY (bucket, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS schema_version (
  version INT UNSIGNED NOT NULL PRIMARY KEY
) ENGINE=InnoDB;

ALTER TABLE subscriptions ADD COLUMN IF NOT EXISTS person VARCHAR(50) NOT NULL DEFAULT '' AFTER name;

INSERT IGNORE INTO schema_version (version) VALUES (2);

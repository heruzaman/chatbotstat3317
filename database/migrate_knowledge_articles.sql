ALTER TABLE knowledge_articles
  MODIFY title VARCHAR(255) NULL,
  MODIFY content LONGTEXT NULL,
  ADD COLUMN tahun SMALLINT UNSIGNED NULL,
  ADD COLUMN turunan_tahun VARCHAR(100) NULL,
  ADD COLUMN nama_indikator VARCHAR(255) NULL,
  ADD COLUMN judul_baris VARCHAR(500) NULL,
  ADD COLUMN daftar_baris VARCHAR(255) NULL,
  ADD COLUMN unit VARCHAR(100) NULL,
  ADD COLUMN nilai DECIMAL(20, 6) NULL,
  ADD INDEX idx_knowledge_articles_period_indicator (tahun, turunan_tahun, nama_indikator);

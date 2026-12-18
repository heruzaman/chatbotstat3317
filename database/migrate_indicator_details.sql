ALTER TABLE knowledge_articles
  ADD COLUMN turunan_tahun VARCHAR(100) NULL,
  ADD COLUMN judul_baris VARCHAR(500) NULL,
  ADD COLUMN daftar_baris VARCHAR(255) NULL,
  ADD COLUMN unit VARCHAR(100) NULL,
  ADD INDEX idx_knowledge_articles_period_indicator (tahun, turunan_tahun, nama_indikator);

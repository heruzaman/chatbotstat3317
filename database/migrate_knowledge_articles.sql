ALTER TABLE knowledge_articles
  MODIFY title VARCHAR(255) NULL,
  MODIFY content LONGTEXT NULL,
  ADD COLUMN nama_indikator VARCHAR(255) NULL,
  ADD COLUMN tahun SMALLINT UNSIGNED NULL,
  ADD COLUMN nilai DECIMAL(20, 6) NULL,
  ADD INDEX idx_knowledge_articles_indikator_tahun (nama_indikator, tahun);

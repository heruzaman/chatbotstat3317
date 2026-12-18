CREATE DATABASE IF NOT EXISTS rag_demo
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE rag_demo;

CREATE TABLE IF NOT EXISTS knowledge_articles (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nama_indikator VARCHAR(255) NOT NULL,
  tahun SMALLINT UNSIGNED NOT NULL,
  nilai DECIMAL(20, 6) NOT NULL,
  KEY idx_knowledge_articles_indikator_tahun (nama_indikator, tahun)
);

INSERT INTO knowledge_articles (nama_indikator, tahun, nilai) VALUES
  ('TPT', 2023, 12.5),
  ('TPT', 2024, 14.2),
  ('TPT', 2025, 87.3);

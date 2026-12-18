CREATE DATABASE IF NOT EXISTS rag_demo
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE rag_demo;

CREATE TABLE IF NOT EXISTS knowledge_articles (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tahun SMALLINT UNSIGNED NOT NULL,
  turunan_tahun VARCHAR(100) NOT NULL,
  nama_indikator VARCHAR(255) NOT NULL,
  judul_baris VARCHAR(500) NOT NULL,
  daftar_baris VARCHAR(255) NOT NULL,
  unit VARCHAR(100) NOT NULL,
  nilai DECIMAL(20, 6) NOT NULL,
  KEY idx_knowledge_articles_period_indicator (tahun, turunan_tahun, nama_indikator)
);

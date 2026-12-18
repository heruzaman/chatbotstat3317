# RAG PHP + Neuron AI + MySQL + Ollama

Starter project RAG lokal: Neuron AI mengelola retrieval dan chat, MySQL menjadi sumber dokumen, Ollama menjalankan model chat serta embedding di komputer sendiri. Vector index disimpan lokal di `storage/vectors`.

## Pendekatan skema data BPS

Chatbot ini dikembangkan dengan pendekatan yang menyesuaikan skema tabel dinamis seperti yang digunakan pada website BPS. Data statistik diperlakukan sebagai pasangan indikator, tahun, dan nilai, bukan sebagai artikel dengan format tetap. Pada skema contoh proyek ini, ketiganya direpresentasikan oleh kolom `nama_indikator`, `tahun`, dan `nilai`.

Nama tabel dan kolom sumber dapat diatur melalui `MYSQL_TABLE` dan `MYSQL_COLUMNS`, sehingga proses indexing dapat diarahkan ke tabel data yang sesuai. Penyesuaian ini dilakukan melalui konfigurasi; proyek ini tidak otomatis menemukan atau membaca semua variasi skema BPS.

## Kebutuhan

- PHP 8.1+ dengan ekstensi `curl`, `pdo_mysql`, dan `mbstring`
- Composer
- MySQL
- Ollama

## Menjalankan

1. Salin `.env.example` menjadi `.env`, lalu isi kredensial MySQL dan nama tabel/kolom.
2. Pasang dependensi:

   ```powershell
   composer install
   ```

3. Siapkan contoh database (atau arahkan konfigurasi `.env` ke tabel yang sudah ada):

   ```powershell
   mysql -u root -p < database/schema.sql
   ```

   Tabel contoh `knowledge_articles` memakai kolom `nama_indikator`, `tahun`, dan `nilai`. Jika tabel lama sudah ada dengan kolom `title` dan `content`, backup database lalu jalankan migrasi satu kali:

   ```powershell
   mysql -u root -p rag_demo < database/migrate_knowledge_articles.sql
   ```

   Migrasi mempertahankan kolom lama dan membuatnya nullable. Isi kolom indikator yang baru sebelum indexing:

   ```sql
   INSERT INTO knowledge_articles (nama_indikator, tahun, nilai)
   VALUES ('Indikator Contoh A', 2025, 15.7);
   ```

4. Jalankan Ollama dan unduh model gratis/lokal:

   ```powershell
   ollama pull qwen2.5:3b
   ollama pull nomic-embed-text
   ```

5. Indeks data MySQL. Jalankan ulang perintah ini setelah data sumber berubah:

   ```powershell
   php bin/index-mysql.php
   ```

6. Jalankan endpoint lokal:

   ```powershell
   php -S 127.0.0.1:8000 -t public
   ```

7. Tanyakan ke chatbot menggunakan file PHP:

   ```powershell
   php examples\ask.php "Apa isi artikel contoh?"
   ```

   Jika tanpa argumen, skrip akan meminta pertanyaan secara interaktif:

   ```powershell
   php examples\ask.php
   ```

   Pastikan API pada langkah sebelumnya tetap berjalan di terminal lain. URL API dapat diubah lewat environment variable `RAG_API_URL`.

## Menggunakan tabel MySQL sendiri

Atur `MYSQL_TABLE` dan `MYSQL_COLUMNS` ke nama tabel serta daftar kolom yang memuat teks berguna. Untuk contoh ini, konfigurasi kolomnya adalah `nama_indikator,tahun,nilai`. Kolom dipilih secara eksplisit; identifier divalidasi sebelum dimasukkan ke query. Gunakan akun MySQL read-only dengan hak `SELECT` hanya pada tabel yang diindeks.

Setiap proses indexing membaca maksimal `MYSQL_MAX_ROWS` baris, mengubah nilai skalar menjadi teks, memecah teks menjadi potongan, lalu mengganti index untuk tabel tersebut. Data MySQL tidak dikirim ke layanan cloud; chat dan embedding diarahkan ke URL Ollama di `OLLAMA_URL`. Perubahan model embedding memerlukan indexing ulang.

Endpoint menerima `POST` JSON `{ "question": "..." }`. Batasi akses endpoint dengan autentikasi dan jaringan yang sesuai sebelum dipublikasikan.

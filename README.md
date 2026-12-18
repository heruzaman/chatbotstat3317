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

6. Konfigurasikan token API pada `.env`. Buat token acak minimal 32 karakter; contoh PowerShell:

   ```powershell
   $token = php -r "echo bin2hex(random_bytes(32));"
   Add-Content .env "`nAPI_TOKEN=$token"
   ```

   Jangan masukkan token ke GitHub atau bagikan di tempat publik.

7. Jalankan endpoint lokal:

   ```powershell
   php -S 127.0.0.1:8000 -t public
   ```

8. Tanyakan ke chatbot menggunakan file PHP. Set `RAG_API_TOKEN` di terminal:

   ```powershell
   $env:RAG_API_TOKEN = (Get-Content .env | Where-Object { $_ -like 'API_TOKEN=*' }).Split('=', 2)[1]
   php examples\ask.php "Apa isi artikel contoh?"
   ```

   Jika tanpa argumen, skrip akan meminta pertanyaan secara interaktif:

   ```powershell
   php examples\ask.php
   ```

   Pastikan API pada langkah sebelumnya tetap berjalan di terminal lain. URL API dapat diubah lewat environment variable `RAG_API_URL`.

## Membuka API sementara melalui Cloudflare

Quick Tunnel memberi URL publik sementara tanpa membuka port router. API tetap dilindungi Bearer token; bagikan token hanya secara privat kepada teman penguji.

1. Pasang Cloudflare Tunnel CLI di Windows:

   Unduh dan pasang MSI Windows 64-bit dari [rilis resmi Cloudflare](https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-windows-amd64.msi), lalu buka ulang PowerShell dan verifikasi:

   ```powershell
   cloudflared --version
   ```

2. Pastikan Ollama berjalan, data sudah diindeks, dan API lokal aktif pada `127.0.0.1:8000`.
3. Buka terminal PowerShell kedua dan mulai tunnel:

   ```powershell
   cloudflared tunnel --url http://127.0.0.1:8000
   ```

   Cloudflare akan menampilkan URL acak seperti `https://contoh.trycloudflare.com`. Biarkan terminal tunnel dan server PHP tetap berjalan; URL ini hanya aktif selama tunnel berjalan dan dapat berubah saat tunnel dimulai ulang.

4. Teman dapat mengirim `POST` JSON ke URL tersebut dengan header `Authorization: Bearer <API_TOKEN>` dan body seperti `{"question":"Berapa nilai indikator pada tahun 2024?"}`. Contoh memakai klien PHP:

   ```powershell
   $env:RAG_API_URL = 'https://contoh.trycloudflare.com/'
   $env:RAG_API_TOKEN = '<API_TOKEN yang dibagikan pemilik>'
   php examples\ask.php "Berapa nilai indikator pada tahun 2024?"
   ```

Quick Tunnel cocok untuk uji coba singkat, bukan layanan produksi. Matikan proses `cloudflared` setelah pengujian selesai, dan jangan pernah membuka Ollama atau MySQL langsung ke internet.

## Menggunakan tabel MySQL sendiri

Atur `MYSQL_TABLE` dan `MYSQL_COLUMNS` ke nama tabel serta daftar kolom yang memuat teks berguna. Untuk contoh ini, konfigurasi kolomnya adalah `nama_indikator,tahun,nilai`. Kolom dipilih secara eksplisit; identifier divalidasi sebelum dimasukkan ke query. Gunakan akun MySQL read-only dengan hak `SELECT` hanya pada tabel yang diindeks.

Setiap proses indexing membaca maksimal `MYSQL_MAX_ROWS` baris, mengubah nilai skalar menjadi teks, memecah teks menjadi potongan, lalu mengganti index untuk tabel tersebut. Data MySQL tidak dikirim ke layanan cloud; chat dan embedding diarahkan ke URL Ollama di `OLLAMA_URL`. Perubahan model embedding memerlukan indexing ulang.

Endpoint menerima `POST` JSON `{ "question": "..." }`. Batasi akses endpoint dengan autentikasi dan jaringan yang sesuai sebelum dipublikasikan.

# RAG PHP + Neuron AI + MySQL + Ollama

Starter project RAG lokal: Neuron AI mengelola retrieval dan chat, MySQL menjadi sumber dokumen, Ollama menjalankan model chat serta embedding di komputer sendiri. Vector index disimpan lokal di `storage/vectors`.

## Pendekatan skema data BPS

Chatbot ini dikembangkan dengan pendekatan yang menyesuaikan skema tabel dinamis seperti yang digunakan pada website BPS. Data statistik disimpan sebagai satu observasi per baris, dengan periode, indikator, judul kelompok, nama baris, unit, dan nilai. Pada skema proyek ini, kolomnya adalah `tahun`, `turunan_tahun`, `nama_indikator`, `judul_baris`, `daftar_baris`, `unit`, dan `nilai`.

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

   Tabel `knowledge_articles` memakai kolom `tahun`, `turunan_tahun`, `nama_indikator`, `judul_baris`, `daftar_baris`, `unit`, dan `nilai`. Jika tabel lama masih memakai kolom `title` dan `content`, backup database lalu jalankan migrasi:

   ```powershell
   mysql -u root -p rag_demo < database/migrate_knowledge_articles.sql
   ```

   Jika database sudah memakai versi sebelumnya dengan `nama_indikator`, `tahun`, dan `nilai`, gunakan migrasi tambahan ini:

   ```powershell
   mysql -u root -p rag_demo < database/migrate_indicator_details.sql
   ```

   Kedua migrasi mempertahankan data/kolom lama dan menambahkan kolom baru sebagai nullable. Isi kolom-kolom baru sebelum indexing. Setiap komponen `daftar_baris` disimpan sebagai baris tersendiri, dengan `nilai` angka untuk komponen tersebut dan `judul_baris` yang sama untuk kelompoknya. Contoh bentuk datanya:

   | tahun | turunan_tahun | nama_indikator | judul_baris | daftar_baris | unit | nilai |
   |---:|---|---|---|---|---|---:|
   | 2026 | Triwulan 1 | Sumber Pertumbuhan (Y-on-Y) Produk Domestik Regional Bruto (PDRB) Triwulanan Atas Dasar Harga Konstan (2010=100) Menurut Lima Komponen Pengeluaran Kabupaten Rembang | Komponen PDRB Menurut Pengeluaran (5 Komponen) | Konsumsi Rumah Tangga | persen | Nilai komponen |
   | 2026 | Triwulan 1 | Sumber Pertumbuhan (Y-on-Y) Produk Domestik Regional Bruto (PDRB) Triwulanan Atas Dasar Harga Konstan (2010=100) Menurut Lima Komponen Pengeluaran Kabupaten Rembang | Komponen PDRB Menurut Pengeluaran (5 Komponen) | Konsumsi LNPRT | persen | Nilai komponen |
   | 2026 | Triwulan 1 | Sumber Pertumbuhan (Y-on-Y) Produk Domestik Regional Bruto (PDRB) Triwulanan Atas Dasar Harga Konstan (2010=100) Menurut Lima Komponen Pengeluaran Kabupaten Rembang | Komponen PDRB Menurut Pengeluaran (5 Komponen) | Konsumsi Pemerintah | persen | Nilai komponen |
   | 2026 | Triwulan 1 | Sumber Pertumbuhan (Y-on-Y) Produk Domestik Regional Bruto (PDRB) Triwulanan Atas Dasar Harga Konstan (2010=100) Menurut Lima Komponen Pengeluaran Kabupaten Rembang | Komponen PDRB Menurut Pengeluaran (5 Komponen) | PMTB | persen | Nilai komponen |
   | 2026 | Triwulan 1 | Sumber Pertumbuhan (Y-on-Y) Produk Domestik Regional Bruto (PDRB) Triwulanan Atas Dasar Harga Konstan (2010=100) Menurut Lima Komponen Pengeluaran Kabupaten Rembang | Komponen PDRB Menurut Pengeluaran (5 Komponen) | Lainnya | persen | Nilai komponen |
   | 2026 | Triwulan 1 | Sumber Pertumbuhan (Y-on-Y) Produk Domestik Regional Bruto (PDRB) Triwulanan Atas Dasar Harga Konstan (2010=100) Menurut Lima Komponen Pengeluaran Kabupaten Rembang | Komponen PDRB Menurut Pengeluaran (5 Komponen) | Produk Domestik Regional Bruto | persen | Nilai komponen |

4. Jalankan Ollama dan unduh model gratis/lokal:

   ```powershell
   ollama pull qwen2.5:3b
   ollama pull nomic-embed-text
   ```

5. Untuk mengimpor JSON BPS, isi `BPS_JSON_URL` di `.env` dengan URL Web API BPS lengkap, atau berikan URL sebagai argumen. Format URL data BPS mencakup domain, ID variabel, tahun, dan API key, misalnya `https://webapi.bps.go.id/v1/api/list/model/data/domain/3317/var/734/th/126/key/{BPS_API_KEY}?lang=ind`. Simpan API key di `.env`, jangan commit atau membagikan URL yang berisi key:

   ```powershell
   php bin\import-bps-json.php
   ```

   ```powershell
   php bin\import-bps-json.php "https://url-json-bps-anda"
   ```

   Script memetakan label `var` ke `nama_indikator`, `unit` ke `unit`, `labelvervar` ke `judul_baris`, label `vervar` ke `daftar_baris`, label `tahun` ke `tahun`, label `turtahun` ke `turunan_tahun`, dan nilai `datacontent` ke `nilai`. Kode `datacontent` diurai memakai ID `vervar`, `var`, `turvar`, `tahun`, dan `turtahun`. Semua label `vervar`, termasuk agregat PDRB, diimpor sebagai baris tersendiri. Import berulang mengganti baris untuk indikator, judul, tahun, dan periode yang sama.

6. Indeks data MySQL. Jalankan ulang perintah ini setelah data sumber berubah:

   ```powershell
   php bin/index-mysql.php
   ```

7. Konfigurasikan token API pada `.env`. Buat token acak minimal 32 karakter; contoh PowerShell:

   ```powershell
   $token = php -r "echo bin2hex(random_bytes(32));"
   Add-Content .env "`nAPI_TOKEN=$token"
   ```

   Jangan masukkan token ke GitHub atau bagikan di tempat publik.

8. Jalankan endpoint lokal:

   ```powershell
   php -S 127.0.0.1:8000 -t public
   ```

9. Tanyakan ke chatbot menggunakan file PHP. Set `RAG_API_TOKEN` di terminal:

   ```powershell
   $env:RAG_API_TOKEN = (Get-Content .env | Where-Object { $_ -like 'API_TOKEN=*' }).Split('=', 2)[1]
   php examples\ask.php "Apa isi artikel contoh?"
   ```

   Jika tanpa argumen, skrip akan meminta pertanyaan secara interaktif:

   ```powershell
   php examples\ask.php
   ```

   Pastikan API pada langkah sebelumnya tetap berjalan di terminal lain. URL API dapat diubah lewat environment variable `RAG_API_URL`.

## Aplikasi desktop Windows

Monitor desktop native dapat memantau dan menjalankan Ollama serta PHP RAG API. Aplikasi memeriksa endpoint lokal secara berkala dan hanya dapat menghentikan proses yang dimulainya sendiri; layanan yang sudah berjalan dari proses lain tidak akan dihentikan.

Jalankan dari folder proyek dengan .NET 10 SDK:

```powershell
dotnet run --project desktop\RagServiceMonitor
```

Tombol Start API menjalankan `php -S 127.0.0.1:8000 -t public` dari folder proyek. Pastikan PHP dan Ollama tersedia di `PATH` (Ollama juga dideteksi pada lokasi instalasi Windows standar). Aplikasi desktop ini tidak mengelola MySQL atau Cloudflare Tunnel.

## Web chat client

Buka `http://127.0.0.1:8000/chat.html` saat server PHP berjalan, atau buka `/chat.html` pada domain Cloudflare yang sedang aktif. Isi API URL dan Bearer token terbaru dari `.env`, lalu masukkan pertanyaan dan tekan **Kirim pertanyaan**. Token hanya digunakan oleh halaman selama request dan tidak disimpan. Gunakan URL API HTTPS jika halaman diakses melalui HTTPS; untuk menghindari masalah CORS, gunakan API URL yang sama dengan host halaman.

## Menggunakan domain khusus melalui Cloudflare

Untuk URL tetap, gunakan Named Tunnel. Domain `apichat.bpsrembang.my.id` harus berada pada zona Cloudflare yang sudah aktif di akun yang digunakan saat login.

1. Login ke Cloudflare. Perintah ini membuka browser untuk memilih akun dan domain:

   ```powershell
   & "$env:LOCALAPPDATA\Programs\cloudflared\cloudflared.exe" tunnel login
   ```

2. Buat tunnel dan arahkan DNS domain ke tunnel:

   ```powershell
   & "$env:LOCALAPPDATA\Programs\cloudflared\cloudflared.exe" tunnel create bpsrembang-rag-api
   & "$env:LOCALAPPDATA\Programs\cloudflared\cloudflared.exe" tunnel route dns bpsrembang-rag-api apichat.bpsrembang.my.id
   ```

   Simpan Tunnel UUID yang ditampilkan oleh perintah `create`.

3. Buat `%USERPROFILE%\.cloudflared\config.yml`, ganti `<TUNNEL_UUID>` dengan UUID dari langkah sebelumnya dan `<WINDOWS_USER>` dengan nama folder user Windows:

   ```yaml
   tunnel: <TUNNEL_UUID>
   credentials-file: 'C:\Users\<WINDOWS_USER>\.cloudflared\<TUNNEL_UUID>.json'
   ingress:
     - hostname: apichat.bpsrembang.my.id
       service: http://127.0.0.1:8000
     - service: http_status:404
   ```

4. Jalankan server PHP lokal dan Named Tunnel. Biarkan kedua proses tetap aktif:

   ```powershell
   php -S 127.0.0.1:8000 -t public
   ```

   ```powershell
   & "$env:LOCALAPPDATA\Programs\cloudflared\cloudflared.exe" --config "$env:USERPROFILE\.cloudflared\config.yml" tunnel run bpsrembang-rag-api
   ```

API akan tersedia di `https://apichat.bpsrembang.my.id/`. Berikan Bearer token API kepada penguji secara privat. Jangan bagikan file kredensial tunnel atau token Cloudflare, dan jangan commit keduanya ke Git.

## Membuka API sementara melalui Quick Tunnel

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

Atur `MYSQL_TABLE` dan `MYSQL_COLUMNS` ke nama tabel serta daftar kolom yang memuat teks berguna. Untuk contoh ini, kolomnya `tahun,turunan_tahun,nama_indikator,judul_baris,daftar_baris,unit,nilai`. Kolom dipilih secara eksplisit; identifier divalidasi sebelum dimasukkan ke query. Gunakan akun MySQL read-only dengan hak `SELECT` hanya pada tabel yang diindeks.

Setiap proses indexing membaca maksimal `MYSQL_MAX_ROWS` baris, mengubah nilai skalar menjadi teks, memecah teks menjadi potongan, lalu mengganti index untuk tabel tersebut. Data MySQL tidak dikirim ke layanan cloud; chat dan embedding diarahkan ke URL Ollama di `OLLAMA_URL`. Perubahan model embedding memerlukan indexing ulang.

Endpoint menerima `POST` JSON `{ "question": "..." }`. Batasi akses endpoint dengan autentikasi dan jaringan yang sesuai sebelum dipublikasikan.

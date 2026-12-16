# Menjalankan Lisna dengan Docker Compose

Persyaratan: Docker Engine dan Docker Compose v2. Siapkan DNS domain/subdomain terlebih dahulu:
buat record **A** (dan record **AAAA** hanya jika IPv6 server benar-benar aktif) yang mengarah ke IP publik server.

```sh
cp .env.example .env
```

Edit `.env` dan isi domain/subdomain serta email valid untuk Let's Encrypt. Ganti juga semua password contoh. Setelah DNS propagasi dan firewall mengizinkan TCP **80** dan **443**, jalankan:

```sh
docker compose up --build -d
```

Akses aplikasi lewat `https://<DOMAIN>` yang diisi pada `.env`. Service Traefik di Compose akan menerima traffic pada port 80/443, merutekan domain ke container aplikasi, mengalihkan HTTP ke HTTPS, dan mengurus sertifikat Let's Encrypt secara otomatis. Sertifikat disimpan di volume `lisna_certs`.

## Persyaratan port dan Nginx host

Traefik membutuhkan port host `80` dan `443` agar domain dapat diakses tanpa nomor port dan tantangan HTTP Let's Encrypt dapat berhasil. Jika Nginx/Apache lain di server sudah menggunakan port tersebut, Compose tidak dapat mengikat portnya. Pilih salah satu:

1. Jadikan Traefik Compose sebagai reverse proxy publik dan hentikan/nonaktifkan Nginx host pada port 80/443; atau
2. Pertahankan Nginx host sebagai reverse proxy dan atur Nginx host meneruskan domain ke proxy Compose. Untuk mode ini, set `HTTP_PORT`/`HTTPS_PORT` ke port host alternatif di `.env`, lalu konfigurasi proxy host serta terminasi TLS/sertifikatnya sendiri. Jangan berharap Let’s Encrypt HTTP-01 otomatis berhasil melalui port alternatif kecuali port publik 80 tetap diteruskan ke Traefik.

Port 3306 database tidak dipublikasikan ke host. MySQL Compose hanya tersedia pada jaringan privat Docker dengan hostname `db`, jadi tidak bentrok dengan MariaDB host pada port 3306. Container web mengakses database Compose tersebut.

## Instalasi dan data

Saat MySQL sehat, container web menjalankan `tools/install.php` otomatis satu kali: schema, seed akun awal, dan tabel semua instansi dibuat. Penanda instalasi, database, foto, dan sertifikat persisten pada volume Compose masing-masing.

Login demo awal (segera ganti password setelah login):

- `superadmin@lisna.test` / `Superadmin@2026`
- `admin@lisna.test` / `Admin@2026`
- `staff@lisna.test` / `Staff@2026`
- `petugas@lisna.test` / `Petugas@2026`

`docker compose down` menghentikan layanan tanpa menghapus data. Untuk menghapus database, foto, penanda instalasi, dan sertifikat (operasi destruktif), gunakan `docker compose down -v`.

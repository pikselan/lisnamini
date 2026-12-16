# Menjalankan Lisna lewat nginx-proxy SSL Companion

Compose utama (`docker-compose.yml`) menggunakan proxy SSL eksternal `jwilder/nginx-proxy` + `letsencrypt-nginx-proxy-companion`. Compose Lisna **tidak** menjalankan Traefik dan tidak mengikat port host 80/443; ia bergabung ke external Docker network `multi_domain_network` dan mendaftarkan domain ke proxy lewat environment `VIRTUAL_HOST`, `LETSENCRYPT_HOST`, dan `LETSENCRYPT_EMAIL`.

## Persiapan

1. Jalankan stack `nginx-proxy` dan companion seperti konfigurasi proxy Anda. Pastikan kedua layanan terhubung ke external network `multi_domain_network` dan proxy sudah memakai port host 80/443.
2. Jika network itu belum ada, buat sekali:

   ```sh
   docker network create multi_domain_network
   ```

   Bila proxy Compose Anda mendefinisikan `multi_domain_network` sebagai network eksternal, network harus sudah dibuat sebelum stack proxy dijalankan.
3. Buat record DNS **A** untuk domain/subdomain yang mengarah ke IP publik server. Gunakan record **AAAA** hanya jika IPv6 server telah dikonfigurasi benar.
4. Di direktori proyek Lisna:

   ```sh
   cp .env.example .env
   ```

   Isi `DOMAIN` dengan domain/subdomain, `ACME_EMAIL` dengan email valid, serta ganti semua password contoh.
5. Pastikan firewall mengizinkan TCP 80 dan 443 menuju server. Port tersebut dimiliki proxy SSL eksternal, bukan Compose Lisna.

## Jalankan aplikasi

Pastikan `DOMAIN` dan `ACME_EMAIL` di `.env` sudah diisi. Compose memakai nilai `.invalid` sebagai fallback agar perintah administrasi seperti `docker compose down -v` tetap bisa membaca konfigurasi walaupun `.env` tidak memiliki DOMAIN/ACME_EMAIL. Nilai fallback ini bukan domain produksi dan tidak akan menghasilkan sertifikat yang valid.

```sh
docker compose up --build -d
```

Buka `https://<DOMAIN>` sesuai nilai `.env`. Nginx proxy mendeteksi container web lewat `VIRTUAL_HOST`; companion menggunakan `LETSENCRYPT_HOST` dan `LETSENCRYPT_EMAIL` untuk meminta/memperbarui sertifikat. Container web dan proxy harus berada pada network Docker yang sama.

Sebagai akses HTTP sementara, Compose juga memetakan port host `${WEB_PORT:-9000}` ke port 80 container. Misalnya dengan `WEB_PORT=9000`, aplikasi bisa dicoba di `http://<IP-PUBLIK>:9000` tanpa menunggu sertifikat. Pastikan port host tersebut bebas dan firewall mengizinkannya; bila sudah dipakai, ubah `WEB_PORT` ke port lain di `.env`. Akses IP langsung ini tidak menggunakan HTTPS dan tidak menggantikan pemeriksaan routing domain/proxy.

Database MySQL Compose tidak mempublikasikan port 3306 ke host; hanya container aplikasi yang mengaksesnya melalui jaringan privat Compose (`DB_HOST=db`). Karena itu tidak bentrok dengan MariaDB host di port 3306.

## Alternatif: Traefik

Konfigurasi Traefik disimpan terpisah di `docker-compose.traefik.yml`. Gunakan file itu hanya jika ingin Traefik menjadi proxy publik untuk aplikasi ini dan port host 80/443 tersedia:

```sh
docker compose -f docker-compose.traefik.yml up --build -d
```

Jangan menjalankan Traefik alternatif bersama proxy SSL yang sama-sama mengikat port host 80/443.

## Instalasi dan data

Saat MySQL sehat, container web menjalankan `tools/install.php` otomatis satu kali: schema, seed akun awal, dan tabel semua instansi dibuat. Penanda instalasi, database, dan foto tersimpan pada volume Compose.

Login demo awal (segera ganti password setelah login):

- `superadmin@lisna.test` / `Superadmin@2026`
- `admin@lisna.test` / `Admin@2026`
- `staff@lisna.test` / `Staff@2026`
- `petugas@lisna.test` / `Petugas@2026`

`docker compose down` menghentikan layanan tanpa menghapus data. Untuk menghapus database, foto, dan status instalasi (operasi destruktif), gunakan `docker compose down -v`.

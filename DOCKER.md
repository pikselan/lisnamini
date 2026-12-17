# Menjalankan Lisna lewat nginx-proxy SSL Companion

Compose utama (`docker-compose.yml`) menggunakan proxy SSL eksternal `jwilder/nginx-proxy` + `letsencrypt-nginx-proxy-companion`. Compose Lisna **tidak** menjalankan Traefik dan tidak mengikat port host 80/443; service web dan Adminer bergabung ke external Docker network `multi_domain_network` dan mendaftarkan domain masing-masing ke proxy lewat environment `VIRTUAL_HOST`, `LETSENCRYPT_HOST`, dan `LETSENCRYPT_EMAIL`.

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

   Isi `DOMAIN` untuk aplikasi dan `ADMINER_DOMAIN` untuk Adminer (masing-masing DNS A mengarah ke IP publik server), isi `ACME_EMAIL` dengan email valid, serta ganti semua password contoh.
5. Pastikan firewall mengizinkan TCP 80 dan 443 menuju server. Port tersebut dimiliki proxy SSL eksternal, bukan Compose Lisna. Jika perlu akses langsung melalui IP sementara, izinkan juga TCP 9000 (web) dan TCP 9001 (Adminer), sebaiknya hanya dari IP tepercaya.

## Jalankan aplikasi

Pastikan `DOMAIN`, `ADMINER_DOMAIN`, dan `ACME_EMAIL` di `.env` sudah diisi. Compose memakai nilai `.invalid` sebagai fallback agar perintah administrasi seperti `docker compose down -v` tetap bisa membaca konfigurasi walaupun variabel domain/email belum ada. Nilai fallback ini bukan domain produksi dan tidak akan menghasilkan sertifikat yang valid.

```sh
docker compose up --build -d
```

Buka `https://<DOMAIN>` untuk aplikasi dan `https://<ADMINER_DOMAIN>` untuk Adminer. Nginx proxy mendeteksi kedua container lewat `VIRTUAL_HOST`; companion menggunakan `LETSENCRYPT_HOST` dan `LETSENCRYPT_EMAIL` untuk meminta/memperbarui sertifikat. Container-container tersebut dan proxy harus berada pada network Docker yang sama.

Adminer memakai image `adminer:6` dan diarahkan ke host database `db`. Login menggunakan nama database, user, dan password dari `.env` (atau root MySQL bila benar-benar diperlukan). Selain subdomain TLS, Adminer juga dipetakan langsung ke port host `${ADMINER_PORT:-9001}:8080`. Dengan nilai default, akses sementara melalui `http://<IP-PUBLIK>:9001`. Karena port ini menggunakan HTTP biasa dan Adminer adalah antarmuka administrasi database, batasi akses port 9001 di firewall hanya untuk IP tepercaya atau gunakan subdomain TLS dengan pembatasan akses. Gunakan password kuat dan hindari login root untuk pemakaian harian.

Akun aplikasi `DB_USER` dibuat dengan hak akses ke database yang diset pada `DB_NAME` (default `lisnatel_single`), bukan otomatis ke semua database server. Pada halaman login Adminer pilih **MySQL**, server `db`, username/password dari `.env`, dan isi field **Database** dengan `DB_NAME`. Akun itu hanya akan melihat database yang diizinkan. Jika tabel tetap kosong setelah memilih database, periksa sebagai root dengan `docker compose exec db mysql -uroot -p -e "SHOW DATABASES; SHOW TABLES FROM lisnatel_single;"` dan cek log installer dengan `docker compose logs web`. Untuk stack Traefik, tambahkan `-f docker-compose.traefik.yml` setelah `docker compose` pada perintah pemeriksaan.

Compose memetakan port host `${WEB_PORT:-9000}` ke port 80 aplikasi. Dengan nilai default aplikasi dapat dicoba di `http://<IP-PUBLIK>:9000` tanpa menunggu sertifikat. Pastikan kedua port host bebas dan firewall mengizinkan akses; ubah `WEB_PORT` atau `ADMINER_PORT` di `.env` jika port tersebut sudah dipakai. Akses IP langsung tidak memakai HTTPS dan hanya untuk alternatif sementara.

## Folder upload dan migrasi dari named volume lama

Compose sekarang bind-mount folder proyek `./uploads` ke `/app/uploads` di container. File foto baru akan terlihat langsung di folder `uploads` di host. Folder tersebut diabaikan Git. Skrip container menyiapkan permission direktori saat start.

Jika sebelumnya sudah menjalankan versi Compose yang menyimpan foto di named volume `lisna_uploads`, **salin dulu isi volume lama sebelum container web dibuat ulang dengan bind mount**. Setelah `git pull` versi terbaru, jalankan dari direktori proyek. Jika stack lama dijalankan dengan `docker-compose.traefik.yml`, tambahkan `-f docker-compose.traefik.yml` ke setiap perintah `docker compose` di langkah berikut agar mengacu ke stack/container yang benar:

```sh
# Simpan ID container yang masih memakai volume lama, lalu hentikan web.
WEB_CID=$(docker compose ps -q web)
test -n "$WEB_CID" || { echo "Container web lama tidak ditemukan"; exit 1; }
docker compose stop web

# Salin (bukan pindahkan) isi /app/uploads dari volume lama ke folder host.
mkdir -p ./uploads
docker cp "${WEB_CID}:/app/uploads/." ./uploads/

# Periksa salinan sebelum beralih ke bind mount.
du -sh ./uploads
find ./uploads -type f | head
```

Setelah jumlah/ukuran file terlihat benar, mulai ulang service memakai Compose baru:

```sh
docker compose up -d --build web
```

Pastikan file dapat dilihat di host (`find ./uploads -type f`) dan dari container (`docker compose exec web find /app/uploads -type f | head`), lalu uji buka foto dari aplikasi. Perintah `docker cp` menyalin file; volume lama tidak dihapus dan dapat dipakai untuk rollback. Jangan jalankan `docker compose down -v` sebelum verifikasi—perintah itu menghapus volume database/state yang dideklarasikan Compose juga. Jika perlu rollback, hentikan web dan ubah mount kembali ke `lisna_uploads:/app/uploads` (deklarasikan lagi volume itu), lalu start service.

Database MySQL Compose tidak mempublikasikan port 3306 ke host; hanya container aplikasi yang mengaksesnya melalui jaringan privat Compose (`DB_HOST=db`). Karena itu tidak bentrok dengan MariaDB host di port 3306.

## Alternatif: Traefik

Konfigurasi Traefik disimpan terpisah di `docker-compose.traefik.yml`. Gunakan file itu hanya jika ingin Traefik menjadi proxy publik untuk aplikasi ini dan port host 80/443 tersedia:

```sh
docker compose -f docker-compose.traefik.yml up --build -d
```

Jangan menjalankan Traefik alternatif bersama proxy SSL yang sama-sama mengikat port host 80/443.

## Instalasi dan data

Saat MySQL sehat, container web menjalankan `tools/install.php` otomatis satu kali: schema, seed akun awal, dan tabel semua instansi dibuat. Database dan penanda instalasi tersimpan pada volume Compose; foto ada di folder bind mount `./uploads`.

Login demo awal (segera ganti password setelah login):

- `superadmin@lisna.test` / `Superadmin@2026`
- `admin@lisna.test` / `Admin@2026`
- `staff@lisna.test` / `Staff@2026`
- `petugas@lisna.test` / `Petugas@2026`

`docker compose down` menghentikan layanan tanpa menghapus data. `docker compose down -v` menghapus volume database dan status instalasi; folder bind mount `./uploads` tetap berada di host, tetapi selalu buat cadangan sebelum operasi destruktif.

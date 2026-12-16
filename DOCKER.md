# Menjalankan Lisna dengan Docker Compose

Persyaratan: Docker Engine dan Docker Compose v2.

```sh
docker compose up --build -d
```

Aplikasi tersedia di `http://localhost:8080` (port dapat diubah dengan `WEB_PORT`).
Saat MySQL sudah sehat, container web menjalankan `tools/install.php` otomatis satu kali:
installer membuat database schema, seed akun awal, dan tabel seluruh instansi. Penanda instalasi
tersimpan di volume `lisna_state`; foto dan database juga persisten pada volume masing-masing.

## Kredensial dan konfigurasi

Sebelum dipakai di luar mesin pengembangan, buat file `.env` di direktori proyek dan ganti
semua nilai contoh password:

```dotenv
MYSQL_ROOT_PASSWORD=password-root-kuat
DB_NAME=lisnatel_single
DB_USER=lisna
DB_PASS=password-aplikasi-kuat
WEB_PORT=8080
APP_DEBUG=0
```

Login demo awal (segera ganti password setelah login):

- `superadmin@lisna.test` / `Superadmin@2026`
- `admin@lisna.test` / `Admin@2026`
- `staff@lisna.test` / `Staff@2026`
- `petugas@lisna.test` / `Petugas@2026`

Perintah `docker compose down` menghentikan layanan tanpa menghapus data. Untuk menghapus
seluruh database, foto, serta status instalasi (operasi destruktif), gunakan `docker compose down -v`.

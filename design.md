# Design Sistem — AMR dan Assessment Lisna

Dokumen ini berisi rancangan sistem dan rencana pembuatan aplikasi web **AMR dan Assessment Lisna** (PHP native + MySQL/MariaDB) beserta API untuk aplikasi Android.

---

## 1. Ringkasan

Aplikasi ini menggantikan 4 aplikasi/database terpisah (Laravel + Voyager) menjadi **satu aplikasi PHP native** dengan **satu database tunggal** yang mendukung banyak instansi/subsistem.

| Subsistem lama | Database lama | Tabel laporan |
|---|---|---|
| Teluk Naga AMR | `lisnateluknaga_amr` | `lisnatel_laporan` |
| Cikupa AMR | `lisnacikupa_amr` | `lisnatel_laporan_cikupa` |
| Cikupa Assessment | `lisnacikupa_assesment` | `lisnatel_laporan_cikupaassesent` |
| Banten Utara AMR | `lisnabanterutara_amr` | `lisnatel_laporan_bantenutara` |

Setelah konsolidasi:

| Kode instansi | Nama | Jenis kegiatan | Database | Prefix tabel |
|---|---|---|---|---|
| `teluknaga_amr` | Teluk Naga AMR | AMR | `lisnatel_single` | `lisnatel_laporan` |
| `cikupa_amr` | Cikupa AMR | AMR | `lisnatel_single` | `lisnatel_laporan_cikupa` |
| `cikupa_assessment` | Cikupa Assessment | Assessment | `lisnatel_single` | `lisnatel_laporan_cikupaassesent` |
| `banter_amr` | Banten Utara AMR | AMR | `lisnatel_single` | `lisnatel_laporan_bantenutara` |

> Nama tabel laporan **tetap sama** dengan database lama (kompatibilitas file upload dan data lama), tetapi semuanya berada dalam satu database `lisnatel_single` dan diberi kolom penanda `instansi_id`. Setiap instansi punya:
> - tabel pelanggan `{prefix}_pelanggans`
> - tabel kegiatan `{prefix}_data_kegiatans`
> - tabel kategori kegiatan `{prefix}_kegiatans` (opsional; default dari master `jenis_kegiatan`)

Superadmin dapat menambah instansi baru (kode, nama, prefix tabel, jenis kegiatan AMR/Assessment, direktori upload) **tanpa membuat database baru** — tabel pelanggan & kegiatan dibuat otomatis oleh "migrator instansi" (DDL dari template yang sama dengan dump lama).

---

## 2. Arsitektur

```
+----------------------------+        +---------------------------+
| Browser (web app PHP)      |        | Aplikasi Android (nanti)  |
|  - Layout responsif        |        |  - memakai API /api/v1    |
+-------------+--------------+        +-------------+-------------+
              |  session cookie                    | Bearer token
              v                                    v
+---------------------------------------------------------------+
|  PHP native (tanpa framework)                                 |
|  public/index.php  -> router                                  |
|    - halaman web (session + CSRF)                             |
|    - api/v1/*.php  (JSON + token)                             |
|  app/  (core: Database, Auth, Acl, Upload, Import, Export...) |
+-----------------------------+---------------------------------+
                              | mysqli (prepared statements)
                              v
+---------------------------------------------------------------+
|  MySQL / MariaDB — database tunggal `lisnatel_single`         |
|   instansi, users, user_instansi, roles, jenis_kegiatan       |
|   {prefix}_pelanggans, {prefix}_data_kegiatans, {prefix}_kegiatans |
|   api_tokens, activity_logs, import_logs                      |
+---------------------------------------------------------------+
                              |
                              v
+---------------------------------------------------------------+
| File upload: /uploads/data_kegiatans/{tahun} {bulan}/{id_pel}/{tgl}/{random}.jpeg
+---------------------------------------------------------------+
```

### Struktur direktori

```
/index.php              front controller web (index.php?r=route) — session + CSRF
/router.php             router untuk PHP built-in server (php -S 0.0.0.0:8080 router.php)
/.htaccess              proteksi folder internal, URL ramah, header keamanan
/config/
  config.php            konfigurasi utama (db, upload, session, app)
  config.local.example.php  contoh override; salin -> config.local.php (tidak di-commit)
/app/
  bootstrap.php         autoloader, timezone, error handling
  helpers.php           e(), url(), asset(), upload_url(), flash(), dll.
  Database.php          koneksi mysqli tunggal + prepared statement helper
  Auth.php              login/logout/session, manajemen user, user_instansi
  Acl.php               matriks role & izin
  Csrf.php              token CSRF
  Audit.php             activity log
  Instansi.php          master instansi/subsistem + pembuat tabel per-instansi
  Options.php           (Batch 2) master opsi dropdown form & jenis kegiatan
  Pelanggan.php         (Batch 2) CRUD + cari/snapshot pelanggan per instansi
  Upload.php            (Batch 2) penyimpanan foto format lama (path + nama acak)
  Kegiatan.php          (Batch 2) validasi, simpan, ubah, hapus, statistik kegiatan
  Csv.php               (Batch 3) utilitas CSV: deteksi delimiter, tulis baris, notasi ilmiah, bersih nilai
  ImportCsv.php         (Batch 3) import pelanggan (upsert per ID Pelanggan, batch insert/update, log import)
  ExportCsv.php         (Batch 3) export pelanggan (19 kolom) & kegiatan range tanggal (64 kolom), generator streaming
  Users.php             (Batch 4) query daftar pengguna dengan scope per role + pilihan role/instansi
  Navigation.php        daftar menu sidebar
  View.php              rendering view + layout + render_error()
  controllers/
    AuthController.php       login (dropdown subsistem), logout, ganti instansi
    DashboardController.php  statistik ringkas per / lintas instansi (+ per jenis kegiatan)
    PelangganController.php  (Batch 2) daftar/cari/CRUD pelanggan + JSON cek pelanggan
    KegiatanController.php   (Batch 2) daftar/filter/CRUD kegiatan + layani foto (cek akses)
    ImportController.php     (Batch 3) upload CSV pelanggan, template, ringkasan hasil & riwayat import
    LaporanController.php    (Batch 3) halaman laporan (rekap jenis/petugas/tanggal) + unduh CSV pelanggan & kegiatan
    UserController.php       (Batch 4) manajemen pengguna: daftar/filter, tambah/ubah/hapus (staff hanya tambah petugas)
    InstansiController.php   (Batch 4) master instansi/subsistem (superadmin) + pembuatan tabel otomatis
    MasterController.php     (Batch 4) master jenis kegiatan & opsi dropdown form (superadmin)
/assets/
  css/app.css           tema gelap responsif (mengikuti UI Android) + style form/tabel/foto
  js/app.js             menu mobile, konfirmasi hapus, cek pelanggan (fetch), field kondisional,
                        validasi GPS, preview foto, reset form
  img/logo.png, favicon.png, logo-192.png
/views/
  layout/main.php, layout/auth.php
  auth/login.php, dashboard/index.php, errors/error.php
  pelanggan/index.php, pelanggan/form.php       (Batch 2)
  kegiatan/index.php, kegiatan/form.php, kegiatan/view.php  (Batch 2)
  import/index.php                              (Batch 3) upload CSV, template, hasil & riwayat import
  laporan/index.php                             (Batch 3) rekap laporan + form export CSV
  users/index.php, users/form.php               (Batch 4) manajemen pengguna
  instansi/index.php, instansi/form.php         (Batch 4) master instansi/subsistem
  master/index.php                              (Batch 4) master jenis kegiatan & opsi dropdown
/api/v1/                endpoint JSON + token Bearer (Batch 5): instansi, login, logout, me, jenis_kegiatan, form_options,
                        pelanggan, pelanggan_detail, kegiatan, kegiatan_detail, upload_foto, foto, dashboard,
                        export_pelanggan, export_kegiatan, import_pelanggan (lihat docs/API.md)
/sql/schema.sql         skema database tunggal (tabel master)
/sql/seed.sql           seed awal (roles, 4 instansi, jenis kegiatan, form_options, akun demo)
/tools/install.php      installer: buat database + schema + seed + tabel per-instansi
app/LegacyDump.php      (Batch 6) pembaca dump SQL legacy + penjajaran kolom baris "data dipertahankan"
/tools/migrate_legacy.php  impor data dari dump database lama (Batch 6)
/uploads/               penyimpanan foto (format path lama dipertahankan)
/docs/                  dokumentasi sistem & API
```

**Rencana modul berikutnya (ditambahkan per batch):**

| File / modul | Batch | Fungsi |
|---|---|---|
| ~~`app/Pelanggan.php`, `PelangganController.php`, `views/pelanggan/*`~~ ✅ | 2 | CRUD pelanggan per instansi (selesai) |
| ~~`app/Kegiatan.php`, `app/Options.php`, `app/Upload.php`, `KegiatanController.php`, `views/kegiatan/*`~~ ✅ | 2 | Form kegiatan lengkap + upload foto (selesai) |
| ~~`app/Csv.php`, `app/ImportCsv.php`, `app/ExportCsv.php`, `ImportController.php`, `LaporanController.php`, `views/import/*`, `views/laporan/*`~~ ✅ | 3 | Import pelanggan, export pelanggan & kegiatan (selesai) |
| ~~`app/Users.php`, `UserController.php`, `InstansiController.php`, `MasterController.php`, `views/users/*`, `views/instansi/*`, `views/master/*`~~ ✅ | 4 | Manajemen pengguna, instansi, master form (selesai) |
| ~~`app/Api.php`, `app/controllers/ApiController.php`, `api/v1/*.php`, `docs/API.md`~~ ✅ | 5 | API JSON v1 untuk Android (selesai) |
| ~~`app/LegacyDump.php`, `tools/migrate_legacy.php`~~ ✅ | 6 | Migrasi data lama dari dump SQL (selesai) |

---

## 3. Skema Database Tunggal (`lisnatel_single`)

### 3.1 Master

```sql
instansi (
  id INT UNSIGNED PK AI,
  kode VARCHAR(50) UNIQUE,            -- teluknaga_amr, cikupa_amr, cikupa_assessment, banter_amr
  nama VARCHAR(120),                  -- Teluk Naga AMR
  jenis ENUM('AMR','ASSESSMENT') DEFAULT 'AMR',
  prefix_tabel VARCHAR(60),           -- lisnatel_laporan (nama tabel sesuai dump lama)
  direktori_upload VARCHAR(120),      -- uploads/data_kegiatans
  aktif TINYINT(1) DEFAULT 1,
  urutan INT DEFAULT 0,
  created_at, updated_at
)

roles (id, kode UNIQUE, nama)         -- superadmin, admin, staff, petugas
users (id, role_id, name, email UNIQUE, password_hash, aktif, created_at, updated_at)
user_instansi (user_id, instansi_id)  -- akses user ke instansi (N:M); superadmin = semua
jenis_kegiatan (id, nama, aktif, urutan) -- Ganti Modem, Restart Modem, Pemeriksaan, dst.
form_options (id, grup, nama, aktif, urutan) -- opsi dropdown form (kondisi_box, kondisi_meter, dst.)
api_tokens (id, user_id, token_hash, nama, instansi_id, last_used_at, expires_at, revoked_at)
activity_logs (id, user_id, instansi_id, aksi, tabel, record_id, detail JSON, ip, created_at)
import_logs (id, user_id, instansi_id, filename, total, inserted, updated, skipped, created_at)
```

### 3.2 Tabel per-instansi (template sama dengan dump lama)

`{prefix}_pelanggans` — kolom persis seperti `pelanggans` di dump (ditambah `instansi_id`):

```
id, instansi_id, id_pelanggan, nama, alamat, nomor_meter, merk_meter, type_meter,
gsm, provider, nomor_modem, merk_modem, type_modem, bulk_stage,
created_at, updated_at, deleted_at, tarif_daya, berkas, nomor_box, nomor_urut,
kode_box, nomor_map
UNIQUE KEY (instansi_id, id_pelanggan)
```

`{prefix}_data_kegiatans` — kolom persis seperti `data_kegiatans` di dump (79 kolom + `instansi_id`):

```
id, instansi_id, kegiatan_id (FK ke {prefix}_kegiatans),
data_sesudah, no_ba, pelanggan_id, koordinat,
kondisi_box, kondisi_meter, shuntrip, pembatas, merek_pembatas, arus_pembatas,
ratio_ct, cosphi, arus_r, arus_s, arus_t, tegangan_r, tegangan_s, tegangan_t,
wbp, lwbp1, lwbp2, total, kvarh,
pintu_luar_atas, pintu_luar_bawah, terminal_kwh, modem, peruntukan, kesimpulan,
foto_kwh, foto_mcb, foto_box_app, foto_modem, foto_ba, foto_bangunan, foto_1, foto_2,
created_at, updated_at, deleted_at, user_id,
nomor_modem_baru, merk_modem_baru, type_modem_baru, gsm_baru, provider_baru,
telepon_pelanggan,
-- snapshot data pelanggan saat input (seperti dump lama)
id_pelanggan, nama, alamat, nomor_meter, merk_meter, type_meter,
gsm, provider, nomor_modem, merk_modem, type_modem, tarif_daya, data_box,
nomor_box, nomor_urut, segel_lama, segel_baru, kondisi_sr, pemakaian,
kode_box, nomor_map, input_tegangan, foto_3, foto_4,
petugas, kegiatan_jenis,
error_kwh, error_ct_r, error_ct_s, error_ct_t
INDEX (instansi_id, pelanggan_id), INDEX (instansi_id, created_at), INDEX (id_pelanggan)
```

`{prefix}_kegiatans (id, nama, created_at, updated_at, deleted_at)` — padanan tabel `kegiatans` lama.

### 3.3 Konsolidasi data lama

`tools/migrate_legacy.php` (dibantu pembaca dump `app/LegacyDump.php`) membaca dump SQL database lama dan memasukkannya ke database tunggal:

| Tabel lama | Tabel baru | Catatan |
|---|---|---|
| `pelanggans` (22 kolom) | `{prefix}_pelanggans` (+ `instansi_id`) | kunci dedupe `id_pelanggan` |
| `data_kegiatans` (79 kolom; 75 di Banten Utara) | `{prefix}_data_kegiatans` (+ `instansi_id`, `kegiatan_id` baru, `pelanggan_id` hasil lookup) | kunci dedupe `id_pelanggan + created_at + no_ba + kegiatan_jenis`; jenis tak dikenal ditambahkan ke master `jenis_kegiatan` |
| `kegiatans` (daftar jenis: `jenis`) | `{prefix}_kegiatans` (kolom `nama`) | padanan per-instansi |
| `users` (11 kolom) | `users` | `role_id` dipetakan dari nama/email (superadmin/admin/staff/petugas, fallback `--role-default`), hash password bcrypt lama dipertahankan, `user_instansi` diisi untuk role non-superadmin; `email_verified_at`/`remember_token`/`settings` diabaikan (tidak dipakai) |
| `roles` | tidak diimpor | role aplikasi baru sudah tetap (4 role) |

**Dua bentuk baris yang didukung `LegacyDump`:**
1. **Dump SQL standar** — `USE db;`, `CREATE TABLE`, `INSERT INTO t VALUES (...),(...);` atau `INSERT INTO t (kolom,…) VALUES (...)` (mis. dump per database dari cPanel/phpMyAdmin). Sumber ditentukan dari `USE` / nama database → dipetakan ke instansi lewat `instansi.prefix_tabel` (cocok persis, variasi ejaan `_assessment/_assesent/_assesment`, atau akhiran `asses*`); bisa dipaksa dengan `--dari-db=NAMA`.
2. **Bagian "data dipertahankan"** pada `database-2026-09-26_edited.sql` (setelah `USE mysql;`) — tuple `('v1''v2'…)` tanpa koma yang hanya memuat kolom berisi nilai (baris tampak 3–52 nilai dari 79 kolom). `LegacyDump::align()` menjajarkan nilai ke kolom tabel dengan program dinamis (skor tipe/nilai: datetime→`*_at`, path `.jpeg`→`foto_*`, `$2y$`→password, `12 digit`→`id_pelanggan`, `15 digit`→`gsm`, `18 digit`→`nomor_modem`, `TARIF/DAYA`→`tarif_daya`, `BA …`→`no_ba`, nama jenis master→`kegiatan_jenis`, dll.) dan mempertahankan urutan kolom. Karena blok ini berada setelah `USE mysql;`, pemiliknya ambigu → migrasi wajib satu instansi (`--instansi=KODE`); `--semua` menolak blok retained bila tidak ada data per-DB.

**Opsi CLI:** `--file=`, `--instansi=KODE` / `--semua`, `--users`, `--only=pelanggans,data_kegiatans,kegiatans,users`, `--baca=auto|retained|db|semua`, `--dari-db=`, `--role-default=petugas|staff|admin`, `--no-update`, `--restore`, `--limit=N`, `--dry-run`, `--verbose`, `--force`.

**Perilaku:** idempoten (jalankan ulang = update pelanggan/users/jenis, kegiatan duplikat dilewati); setiap tabel dilaporkan total/baru/diperbarui/dilewati/gagal; `--dry-run` tidak menulis apa pun; INSERT kegiatan memakai batch 40 baris dengan fallback per baris; setelah selesai dilaporkan jumlah path foto yang dirujuk vs file yang ditemukan di `uploads/` (file foto lama harus disalin manual dengan struktur sama `data_kegiatans/{YYYY} {M}/{id_pelanggan}/{YYYY-MM-DD HH.MM.SS}/{acak}.jpeg`).

Contoh:
```bash
php tools/migrate_legacy.php --file=database-2026-09-26_edited.sql --instansi=teluknaga_amr --dry-run
php tools/migrate_legacy.php --file=database-2026-09-26_edited.sql --instansi=teluknaga_amr --users
php tools/migrate_legacy.php --file=dump_4db.sql --semua --baca=db --dry-run
```

---

## 4. Konsolidasi Modul & Mapping Form (dari screenshot Android)

Urutan field form (mengikuti screenshot `form_kegiatan.jpeg`):

| # | Field UI | Kolom DB | Tipe input | Wajib | Validasi/catatan |
|---|---|---|---|---|---|
| 1 | ID Pelanggan + tombol Cek | `pelanggan_id` (FK) + snapshot | text | ya | Cek ke `{prefix}_pelanggans`; otomatis isi Nama/Alamat/Tarif-Daya/No Meter/No Modem/No GSM/Data Box/Kode Box/Nomor Map |
| 2 | Nama | `nama` | readonly | - | dari pelanggan |
| 3 | Alamat | `alamat` | readonly | - | |
| 4 | Tarif/Daya | `tarif_daya` | readonly | - | gabungan `tarif_daya` pelanggan |
| 5 | No Meter | `nomor_meter` | readonly | - | |
| 6 | No Modem | `nomor_modem` | readonly | - | |
| 7 | No GSM | `gsm` | readonly | - | |
| 8 | Data Box | `data_box` | readonly | - | |
| 9 | Kode Box | `kode_box` | readonly | - | |
| 10 | Nomor Map | `nomor_map` | readonly | - | |
| 11 | Pilih Jenis Kegiatan | `kegiatan_id` + `kegiatan_jenis` | dropdown | ya | dari master `jenis_kegiatan` |
| 12 | Lokasi GPS + Cek | `koordinat` | text | tidak | format `lat,lng` (opsional), tombol Cek = validasi / geolocation |
| 13 | No BA | `no_ba` | text | tidak | |
| 14 | Data Sesudah Perubahan | `data_sesudah` | text | tidak | |
| 15 | No Modem Baru | `nomor_modem_baru` | text | kondisional | wajib jika jenis kegiatan "Ganti Modem"/"Pasang Modem" |
| 16 | Merk Modem Baru | `merk_modem_baru` | text | kondisional | |
| 17 | Tipe Modem Baru | `type_modem_baru` | text | kondisional | |
| 18 | Provider GSM Baru | `provider_baru` | text | kondisional | wajib jika kegiatan "Ganti GSM" |
| 19 | Nomor GSM Baru | `gsm_baru` | text | kondisional | numerik |
| 20 | Segel Lama | `segel_lama` | text | tidak | |
| 21 | Segel Baru | `segel_baru` | text | tidak | |
| 22 | Kondisi Box | `kondisi_box` | dropdown | ya | opsi `form_options.grup=kondisi_box` (BOx Oke, Box Pengukurang Langsung, BOX Oka, dst.) |
| 23 | Kondisi Meter | `kondisi_meter` | dropdown | ya | Baik, Blank, Terbakar, ... |
| 24 | Kondisi SR | `kondisi_sr` | dropdown | ya | Transparan, Dalam Bangunan, ... |
| 25 | Shuntrip | `shuntrip` | dropdown | ya | Tidak Terpasang, Terpasang |
| 26 | Pembatas | `pembatas` | dropdown | ya | MCB, MCCB, Relay, NH Fuse |
| 27 | Pemakaian | `pemakaian` | dropdown | ya | isi, kosong |
| 28 | Merek Pembatas | `merek_pembatas` | text | tidak | Schneider, ABB, ... |
| 29 | Arus Pembatas | `arus_pembatas` | angka | tidak | numerik, mis. 35 |
| 30 | Ratio CT | `ratio_ct` | text | tidak | mis. `1x`, `20/5` |
| 31 | Cosphi | `cosphi` | text/angka | tidak | mis. 0.85 |
| 32 | Tegangan Phasa R/S/T | `tegangan_r/s/t` | angka | tidak | float |
| 33 | Arus Phasa R/S/T | `arus_r/s/t` | angka | tidak | float |
| 34 | Stand kWh: WBP, LWBP 1, LWBP 2, Total, Kvarh | `wbp`, `lwbp1`, `lwbp2`, `total`, `kvarh` | angka | tidak | float |
| 35 | Pengukuran Error: Error CT R/S/T, Error KWH | `error_ct_r`, `error_ct_s`, `error_ct_t`, `error_kwh` | text | tidak | string (mis. `+0,098`) |
| 36 | Nomor Segel: Pintu Luar Atas/Bawah, Terminal kWh, Modem | `pintu_luar_atas`, `pintu_luar_bawah`, `terminal_kwh`, `modem` | text | tidak | |
| 37 | Peruntukan | `peruntukan` | text | tidak | |
| 38 | Telepon Pelanggan | `telepon_pelanggan` | text | tidak | |
| 39 | Kesimpulan | `kesimpulan` | textarea | tidak | |
| 40 | Foto KWH, MCB, Box, Modem, BA, Bangunan | `foto_kwh`, `foto_mcb`, `foto_box_app`, `foto_modem`, `foto_ba`, `foto_bangunan` | upload | tidak | jpeg/jpg/png, maks 5 MB |
| 41 | Foto Modem Sesudah, Error KWH, Error CT, Faser | `foto_1`, `foto_2`, `foto_3`, `foto_4` | upload | tidak | nama field lama tetap dipakai untuk kompatibilitas |

Aturan format nama file & direktori (sama seperti dump lama):
```
uploads/data_kegiatans/{YYYY} {M}/{id_pelanggan}/{YYYY-MM-DD HH.MM.SS}/{16-char-random}.jpeg
```
Contoh: `uploads/data_kegiatans/2026 9/546100032853/2026-09-17 07.53.26/LovAqIJanizBXXBURAq9.jpeg`

Kolom `foto_*` menyimpan **path relatif** (tanpa `uploads/`), contoh `data_kegiatans/2026 9/.../xxx.jpeg` — sama dengan isi dump lama. Web & API melayani file dari `/uploads/{path}` dengan pengecekan hak akses instansi.

---

## 5. Role & Hak Akses (RBAC)

| Fitur | superadmin | admin | staff | petugas |
|---|---|---|---|---|
| Akses semua instansi | ✅ | ❌ (hanya instansi sendiri) | ❌ | ❌ |
| Master instansi (CRUD) | ✅ | ❌ | ❌ | ❌ |
| Master jenis kegiatan & opsi form | ✅ | ❌ | ❌ | ❌ |
| Manajemen user | semua user & semua role | staff+petugas instansi sendiri | tambah petugas instansi sendiri | ❌ |
| Pelanggan: lihat | semua | instansi sendiri | instansi sendiri | instansi sendiri (readonly) |
| Pelanggan: tambah/edit/hapus | ✅ | ✅ | tambah/edit | ❌ |
| Pelanggan: import CSV | ✅ | ✅ | ✅ | ❌ |
| Pelanggan: export CSV | ✅ | ✅ | ✅ | ❌ |
| Kegiatan: lihat | semua | instansi sendiri | instansi sendiri | instansi sendiri |
| Kegiatan: tambah/edit/hapus | ✅ | ✅ | ✅ | tambah/edit |
| Kegiatan: export range tanggal | ✅ | ✅ | ✅ | ✅ |
| Dashboard lintas instansi | ✅ | instansi sendiri | instansi sendiri | instansi sendiri |
| API token | semua endpoint | instansi sendiri | instansi sendiri | instansi sendiri |

Aturan implementasi:
- Semua query data operasional selalu difilter `instansi_id IN (akses user)`; superadmin: tanpa filter (bisa pilih "Semua instansi").
- Setiap request web memeriksa session + CSRF untuk POST; setiap request API memeriksa `Authorization: Bearer <token>` dan scope instansi token.
- Login: pilih subsistem via dropdown (diisi dari `instansi` aktif yang boleh diakses user tersebut). Jika user hanya punya 1 instansi, dropdown otomatis terpilih.

---

## 6. Spreadsheet / CSV

Format CSV mengikuti file contoh (delimiter `;`, UTF-8, header persis):

**Import pelanggan terbaru** (`import_data_pelanggan_terbaru.csv`):
```
BERKAS;NOMOR BOX;NOMOR URUT;ID PELANGGAN;NAME;ADDRESS;TARIF;DAYA;NO METER;MERK METER;TYPE METER;NO COMM DEVICE;MERK COMM DEVICE;TYPE COMM DEVICE;NO SIM;PROVIDER;KODE BOX;NOMOR MAP
```
- Upsert berdasarkan `id_pelanggan` per instansi (perbarui jika ada, tambah jika belum).
- Baris tanpa ID PELANGGAN / baris kosong dilewati dan dihitung `skipped`.
- Mendukung delimiter `;` atau `,` dan header huruf besar/kecil.
- Menyimpan ringkasan di `import_logs`.

Implementasi (Batch 3 — `app/ImportCsv.php`, `app/Csv.php`):
- Header dicocokkan case-insensitive; alias format export (`ID Pel`, `Nama Pelanggan`, `Nomor Modem`, `Nomor GSM`, `Alamat`, `Tipe Meter`, `Tipe Modem`, `Merk Modem`, `Provider GSM`, `Nomor Meter`) juga dikenali sehingga hasil export bisa diimpor ulang.
- Nilai `"null"` literal dan akhiran ` null` (artefak data lama, mis. `KP KAWARON ILIR null null`) dibersihkan saat import.
- Notasi ilmiah pada ID/nomor (`8.66496E+14`) diubah ke bentuk angka biasa sebelum disimpan.
- Kolom kosong di CSV **tidak menimpa** data lama saat update; `TARIF` + `DAYA` digabung ke `tarif_daya`.
- Pelanggan yang pernah dihapus (soft delete) dipulihkan (`deleted_at = NULL`).
- Performa: daftar pelanggan yang ada dimuat sekali (keyset chunk 500), baris baru di-INSERT batch 100/query, baris update di-UPDATE batch 50/query (CASE per kolom); duplikat ID dalam satu file → baris terakhir menang. 3.000 baris ≈ 2–4 detik.
- Bila satu batch gagal, otomatis diulang per baris agar baris lain tetap masuk; error ditampilkan maks 50 baris pertama.
- Template CSV 18 kolom dapat diunduh dari halaman Import Pelanggan (`?r=import&aksi=template`).

**Export pelanggan** (`export_semua_data_pelanggan.csv`):
```
No;ID Pel;Nama Pelanggan;Alamat;Tarif;Daya;Nomor Meter;Merk Meter;Tipe Meter;Nomor Modem;Merk Modem;Tipe Modem;Provider GSM;Nomor GSM;Berkas;Nomor Box;Nomor Urut;Kode Box;Nomor Map
```
Nilai Tarif/Daya dipisah dari kolom `tarif_daya` (`"B2/23000"` -> Tarif `B2`, Daya `23000`).

**Export kegiatan range tanggal** (`export_data_kegiatan_range_tanggal.csv`) — 64 kolom:
```
No;No BA;Jenis Kegiatan;ID Pel;Tarif;Daya;Nama Pelanggan;Alamat;Merk Meter;Tipe Meter;Nomor Meter;
Merk Modem;Tipe Modem;Nomor Modem;Provider GSM;Nomor GSM;Lokasi;Telepon Pelanggan;Berkas;
Nomor Box;Nomor Urut;Segel Lama;Segel Baru;Nomor Modem Baru;Merk Modem Baru;Tipe Modem Baru;
Provider GSM Baru;Nomor GSM Baru;Jenis Box;Kondisi Meter;Kondisi SR;Shuntrip;Pembatas;
Merek Pembatas;Arus Pembatas;Ratio CT;Cosphi;Pemakaian;Kode Box;Nomor Map;Arus R;Arus S;Arus T;
Tegangan R;Tegangan S;Tegangan T;Error KWH;Error CT R;Error CT S;Error CT T;Input Tegangan;
WBP;LWBP1;LWBP2;Total;kVarh;Pintu Luar Atas;Pintu Luar Bawah;Terminal kWh;Modem;Peruntukan;
Kesimpulan;Tanggal;Petugas
```
- Difilter `created_at` antara `dari` 00:00:00 s/d `sampai` 23:59:59, dibatasi instansi sesuai hak akses.
- Nama file unduhan: `export_kegiatan_{instansi}_{dari}_{sampai}.csv`.
- Implementasi (Batch 3 — `app/ExportCsv.php`): file di-stream bertahap memakai generator + keyset pagination (chunk 100 baris) sehingga aman untuk data besar; BOM UTF-8 ditulis agar Excel membaca karakter dengan benar; sel yang diawali `=`, `+`, `@` diberi awalan `'` (pencegahan formula injection; tanda `-` dibiarkan agar koordinat negatif tetap utuh). Export pelanggan menerima filter `q` opsional; export kegiatan menerima `dari`, `sampai`, `jenis`, `petugas`, `q`.

---

## 7. API Endpoint (JSON) — ringkasan

Base URL: `/api/v1`. Autentikasi: login untuk token (Bearer), atau `Authorization: Bearer <token>` di semua endpoint terproteksi. Respons sukses: `{"success":true,"message":...,"data":...}`, gagal: `{"success":false,"message":...,"errors":{...}}` dengan status HTTP sesuai (200, 201, 400, 401, 403, 404, 409, 422, 500).

| Method | Endpoint | Fungsi | Role |
|---|---|---|---|
| GET | `/api/v1/instansi.php` | daftar subsistem/instansi (untuk dropdown login) | publik |
| POST | `/api/v1/login.php` | login email+password+instansi -> token | publik |
| POST | `/api/v1/logout.php` | revoke token | semua |
| GET | `/api/v1/me.php` | profil user + instansi yang boleh diakses | semua |
| GET | `/api/v1/jenis_kegiatan.php` | master jenis kegiatan | semua |
| GET | `/api/v1/pelanggan.php` | cari/daftar pelanggan (q, per_page, page, instansi_code) | semua |
| GET | `/api/v1/pelanggan_detail.php?id_pelanggan=...` | detail 1 pelanggan (untuk tombol Cek) | semua |
| POST | `/api/v1/pelanggan.php` | tambah pelanggan | superadmin, admin, staff |
| PUT/PATCH | `/api/v1/pelanggan.php` | ubah pelanggan | superadmin, admin, staff |
| DELETE | `/api/v1/pelanggan.php` | hapus (soft) pelanggan | superadmin, admin |
| GET | `/api/v1/kegiatan.php` | daftar kegiatan (filter tanggal, id_pelanggan, jenis, instansi) | semua |
| GET | `/api/v1/kegiatan_detail.php?id=...` | detail kegiatan | semua |
| POST | `/api/v1/kegiatan.php` | buat kegiatan (JSON) | superadmin, admin, staff, petugas |
| PUT/PATCH | `/api/v1/kegiatan.php` | ubah kegiatan | superadmin, admin, staff, petugas |
| DELETE | `/api/v1/kegiatan.php` | hapus (soft) kegiatan | superadmin, admin, staff |
| POST | `/api/v1/upload_foto.php` | upload 1 foto (multipart: kegiatan_id, kolom, file) | superadmin, admin, staff, petugas |
| GET | `/api/v1/dashboard.php` | ringkasan statistik | semua |
| GET | `/api/v1/export_pelanggan.php` | export CSV pelanggan | bukan petugas |
| GET | `/api/v1/export_kegiatan.php?dari=&sampai=` | export CSV kegiatan | semua |
| POST | `/api/v1/import_pelanggan.php` | import CSV pelanggan (multipart file) | superadmin, admin, staff |
| GET | `/api/v1/form_options.php` | opsi dropdown form per grup (tambahan implementasi) | semua |
| GET | `/api/v1/foto.php?id=&kolom=` | layani foto kegiatan berizin (Bearer atau `?access_token=`) | semua |

Dokumentasi detail (parameter, contoh request/response, kode error) ada di `docs/API.md`.

**Implementasi Batch 5 (`app/Api.php`, `app/controllers/ApiController.php`, `api/v1/*.php`):**
- `Api` — helper inti: CORS + preflight `OPTIONS` 204, exception & fatal handler (JSON 500), input JSON/form (`Api::input()`), override method (`X-HTTP-Method-Override` / `_method`), `Api::ok()/fail()`, Bearer auth (`authenticate()` → validasi hash token, revoked/expired, user aktif, instansi token), `Api::requirePermission()` (matriks `Acl` sama dengan web), `Api::instansi()` (default instansi token; superadmin boleh `instansi_code`/`instansi_id`; non-superadmin terikat token → 403), `createToken()/revokeToken()`, dekorasi pelanggan (`tarif`/`daya`) & kegiatan (`foto` path + `foto_url`), normalisasi `hapus_foto` & `file_base64`.
- `ApiController` — 19 aksi endpoint memakai logika bisnis web (`Pelanggan`, `Kegiatan`, `Upload`, `Options`, `ImportCsv`, `ExportCsv`, `Instansi`, `Audit`); update pelanggan/kegiatan bersifat **parsial** (gabung data lama + input); `upload_foto` mendukung multipart & base64; `kegiatan` mendukung JSON, multipart dengan foto inline, atau upload terpisah; semua aksi tercatat di audit (termasuk `api.login`/`api.logout`).
- `api/v1/*.php` — 16 file tipis pemanggil controller + `_bootstrap.php` (diblokir HTTP); `router.php` kini mengembalikan JSON 404 untuk path `/api/` yang tidak dikenal.

---

## 8. Keamanan

- Password: `password_hash()` bcrypt, verifikasi `password_verify()`.
- Session: cookie `HttpOnly`, `SameSite=Lax`, regenerasi ID saat login, timeout idle.
- CSRF token di semua form POST web.
- API token: 64 hex acak disimpan hash SHA-256 di `api_tokens`, bisa dicabut/diatur kedaluwarsa.
- mysqli prepared statements untuk semua query (tidak ada konkatenasi input user ke SQL).
- Validasi upload: whitelist ekstensi (jpg/jpeg/png), `getimagesize`, batas ukuran, nama file acak 16 karakter alfanumerik.
- Escaping output `htmlspecialchars` di semua view.
- Pengecekan instansi pada setiap akses record (IDOR-safe): record harus milik instansi yang boleh diakses user.

---

## 9. Rencana Pengerjaan per Batch

| Batch | Isi | Status |
|---|---|---|
| 1 | Fondasi: skema DB konsolidasi, config, core (Database/Auth/Acl/Csrf/Audit/Instansi/View), installer, halaman login (dropdown subsistem), dashboard awal (per instansi & lintas instansi), seed master | ✅ selesai |
| 2 | Modul pelanggan (CRUD + cari), modul kegiatan web (form lengkap sesuai screenshot + upload foto + validasi), dashboard statistik lengkap | ✅ selesai |
| 3 | Spreadsheet: import pelanggan CSV, export pelanggan, export kegiatan range tanggal (+ log import) | ✅ selesai |
| 4 | Manajemen user & instansi (superadmin), master jenis kegiatan & opsi form | ✅ selesai |
| 5 | API v1 lengkap + autentikasi token + dokumentasi API | ✅ selesai |
| 6 | Migrasi data lama dari dump SQL, optimasi, uji end-to-end, dokumentasi final | ✅ selesai |

Setiap batch diakhiri commit + push ke branch `arena/7c3273a9-lisna` lalu menunggu konfirmasi.

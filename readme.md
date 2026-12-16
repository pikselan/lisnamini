# AMR dan Assessment Lisna

Aplikasi web **PHP native (tanpa framework)** + **MySQL/MariaDB** untuk pencatatan dan pengelolaan kegiatan lapangan kWh meter / kelistrikan rumah tangga (AMR & Assessment), dengan **satu database tunggal** untuk semua instansi/subsistem dan rencana **API endpoint** untuk aplikasi Android.

Aplikasi ini menggantikan 4 aplikasi/database terpisah:

| Subsistem lama | Database lama | Kode instansi baru | Prefix tabel di database tunggal |
|---|---|---|---|
| Teluk Naga AMR | `lisnateluknaga_amr` → `lisnatel_laporan` | `teluknaga_amr` | `lisnatel_laporan` |
| Cikupa AMR | `lisnacikupa_amr` → `lisnatel_laporan_cikupa` | `cikupa_amr` | `lisnatel_laporan_cikupa` |
| Cikupa Assessment | `lisnacikupa_assesment` → `lisnatel_laporan_cikupaassesent` | `cikupa_assessment` | `lisnatel_laporan_cikupaassesent` |
| Banten Utara AMR | `lisnabanterutara_amr` → `lisnatel_laporan_bantenutara` | `banter_amr` | `lisnatel_laporan_bantenutara` |

Semua data berada di satu database **`lisnatel_single`**; superadmin dapat menambah instansi/subsistem baru tanpa membuat database terpisah.

---

## 1. Status pengerjaan (per batch)

| Batch | Fokus | Status |
|---|---|---|
| 1 | Fondasi: database tunggal, core, installer, login (dropdown subsistem), dashboard awal, dokumen | ✅ Selesai |
| 2 | Modul pelanggan (CRUD + cari) & modul kegiatan (form lengkap + upload foto) | ✅ Selesai |
| 3 | Spreadsheet: import pelanggan CSV, export pelanggan, export kegiatan range tanggal | ✅ Selesai |
| 4 | Manajemen user & instansi (superadmin), master jenis kegiatan & opsi form | ✅ Selesai |
| 5 | API endpoint v1 untuk aplikasi Android + token | ✅ Selesai |
| 6 | Migrasi data lama dari dump SQL, uji end-to-end, dokumentasi final | ✅ Selesai |

Detail rencana: [`design.md`](design.md). Catatan pengerjaan: [`progress.md`](progress.md).

---

## 2. Persyaratan server

- PHP **≥ 7.4** (disarankan 8.1+) dengan ekstensi `mysqli`, `mbstring`, `fileinfo`, `gd`/`exif` (untuk foto)
- MySQL **≥ 5.7** atau MariaDB **≥ 10.3**
- Web server Apache (`.htaccess` disertakan) / Nginx / PHP built-in server untuk pengembangan
- Ruang tulis untuk folder `uploads/`

---

## 3. Instalasi

1. **Unggah/salin** seluruh file proyek ke direktori web (mis. `public_html/lisna`).
2. **Konfigurasi database** — salin `config/config.local.example.php` menjadi `config/config.local.php`, lalu isi kredensial:
   ```php
   return [
       'db' => [
           'host' => '127.0.0.1',
           'port' => 3306,
           'name' => 'lisnatel_single',
           'user' => 'db_user',
           'pass' => 'db_password',
       ],
   ];
   ```
   (Bisa juga lewat environment variable `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`.)
3. **Jalankan installer** (pilih salah satu):
   - CLI: `php tools/install.php`
   - Browser: buka `https://domain-anda/lisna/tools/install.php`
   - Installer membuat database `lisnatel_single`, tabel master, seed awal (roles, 4 instansi, jenis kegiatan, opsi form, akun demo), serta tabel per-instansi (`{prefix}_pelanggans`, `{prefix}_data_kegiatans`, `{prefix}_kegiatans`).
   - Opsi: `php tools/install.php --fresh` (hapus & buat ulang database — **menghapus data**), `--seed=0` (tanpa seed).
4. **Hapus/amankan** `tools/install.php` setelah selesai (`.htaccess` membatasi; `router.php` hanya mengizinkan `install.php`).
5. **Login** di halaman utama memakai akun demo lalu **ganti password**:

| Email | Password | Role | Akses |
|---|---|---|---|
| `superadmin@lisna.test` | `Superadmin@2026` | superadmin | semua instansi |
| `admin@lisna.test` | `Admin@2026` | admin | Teluk Naga AMR |
| `staff@lisna.test` | `Staff@2026` | staff | Teluk Naga AMR |
| `petugas@lisna.test` | `Petugas@2026` | petugas | Teluk Naga AMR |

### Menjalankan lokal (pengembangan)

```bash
# terminal 1 — PHP built-in server dengan router
php -S 0.0.0.0:8080 router.php

# jalankan installer terlebih dahulu (butuh MySQL/MariaDB aktif)
php tools/install.php

# buka http://localhost:8080/index.php?r=login
```

Dengan environment variable (mis. database lokal di port lain):

```bash
DB_HOST=127.0.0.1 DB_PORT=3306 DB_USER=root DB_PASS= DB_NAME=lisnatel_single php tools/install.php
```

---

## 4. Alur login & subsistem

1. Pengguna membuka halaman login → memilih **Subsistem / Instansi** dari dropdown (daftar `instansi` aktif yang dibuat superadmin).
2. Mengisi email + password → sistem memverifikasi password dan **hak akses instansi** (tabel `user_instansi`; superadmin bebas semua instansi).
3. Setelah masuk, seluruh data yang tampil dibatasi pada instansi aktif. Bila pengguna punya akses lebih dari satu instansi, tersedia dropdown **ganti subsistem aktif** di topbar.
4. Superadmin dapat melihat dashboard mode **Semua Instansi** untuk ringkasan lintas instansi.

---

## 5. Role & hak akses

| Fitur | superadmin | admin | staff | petugas |
|---|---|---|---|---|
| Akses semua instansi | ✅ | ❌ (instansi sendiri) | ❌ | ❌ |
| Master instansi / subsistem | ✅ | ❌ | ❌ | ❌ |
| Master jenis kegiatan & opsi form | ✅ | ❌ | ❌ | ❌ |
| Manajemen pengguna | semua user & role | staff + petugas instansi sendiri | tambah petugas | ❌ |
| Pelanggan: lihat | semua | instansi sendiri | instansi sendiri | instansi sendiri |
| Pelanggan: tambah/edit/hapus | ✅ | ✅ | tambah/edit | ❌ |
| Pelanggan: import CSV | ✅ | ✅ | ✅ | ❌ |
| Kegiatan: tambah/edit | ✅ | ✅ | ✅ | ✅ |
| Kegiatan: hapus | ✅ | ✅ | ✅ | ❌ |
| Kegiatan: export range tanggal | ✅ | ✅ | ✅ | ✅ |
| API token | ✅ | instansi sendiri | instansi sendiri | instansi sendiri |

Matriks izin teknis ada di `app/Acl.php` (konstanta `MATRIX`).

---

## 5a. Modul web yang sudah aktif

### Data Pelanggan (`index.php?r=pelanggan`)

- Daftar pelanggan instansi aktif dengan **pencarian** (ID pelanggan, nama, alamat, no meter, no modem, GSM) dan **paginasi** 25 baris/halaman.
- **Tambah/Ubah** pelanggan (form: ID Pelanggan, Nama, Alamat, Tarif/Daya format `B2/23000`, No Meter, Merk/Tipe Meter, No/Merk/Tipe Modem, No GSM + Provider, Data Box/Berkas, Kode Box, Nomor Box, Nomor Urut, Nomor Map).
- **Hapus** = soft delete (`deleted_at`), hanya untuk superadmin/admin.
- **Endpoint JSON tombol Cek** (dipakai form kegiatan & bisa dipakai aplikasi lain):
  `GET index.php?r=pelanggan&aksi=cek&id_pelanggan=546401377028` → `{"success":true,"data":{...}}` (404 bila tidak ada);
  `GET index.php?r=pelanggan&aksi=cek&q=AJAN` → 15 hasil pencarian untuk saran.
- Hak akses: lihat = semua role; tambah/ubah = superadmin, admin, staff; hapus = superadmin, admin.

### Data Kegiatan (`index.php?r=kegiatan`)

- **Daftar kegiatan** dengan filter: kata kunci (ID pelanggan, nama, no BA, petugas, jenis), jenis kegiatan, rentang tanggal `dari`–`sampai`, petugas; paginasi 25 baris.
- **Form Data Kegiatan** (mengikuti urutan screenshot aplikasi Android):
  1. **Data Pelanggan** — isi ID Pelanggan → tombol **Cek** (AJAX `aksi=cek`) → Nama, Alamat, Tarif/Daya, No Meter, No Modem, No GSM, Data Box, Kode Box, Nomor Map terisi otomatis (read-only).
  2. **Data Kegiatan** — Pilih Jenis Kegiatan (dropdown master), Lokasi GPS + tombol **Cek** (validasi format `lat,lng` atau ambil dari GPS browser), No BA, Data Sesudah, blok kondisional:
     - *Ganti/Pasang Modem* → wajib No Modem Baru, Merk Modem Baru, Tipe Modem Baru;
     - *Ganti/Pasang GSM* → wajib Provider GSM Baru + Nomor GSM Baru (format 6–20 angka);
     - *Segel* → wajib Segel Lama & Segel Baru.
  3. **Data Kondisi** — dropdown Kondisi Box, Kondisi Meter, Kondisi SR, Shuntrip, Pembatas, Pemakaian (dari master `form_options`), teks Merek Pembatas, Arus Pembatas (angka), Ratio CT, Cosphi.
  4. **Tegangan** (R/S/T) dan **Arus** (R/S/T) — angka (menerima koma desimal, mis. `229,5`).
  5. **Stand KWH** — WBP, LWBP 1, LWBP 2, Total, Kvarh.
  6. **Error** — Error CT R/S/T, Error KWH (teks, mis. `+0,098`).
  7. **Nomor Segel** — Pintu Luar Atas, Pintu Luar Bawah, Terminal KWH, Modem.
  8. **Lainnya** — Peruntukan, Telepon Pelanggan, Kesimpulan, Petugas (default nama akun login).
  9. **Upload Data Foto** — 10 slot: Foto KWH, Foto MCB, Foto Box, Foto Modem, Foto BA, Foto Bangunan, Foto Modem Sesudah, Foto Error KWH, Foto Error CT, Foto Faser; preview sebelum kirim; saat edit bisa centang "Hapus foto lama" atau unggah pengganti (file lama dihapus).
  10. Tombol **Kirim / Reset Form**; saat edit tombol menjadi **Simpan Perubahan**.
- **Detail kegiatan** (`aksi=view&id=`) menampilkan snapshot data pelanggan, seluruh field kegiatan, dan galeri foto.
- **Foto** dilayani lewat `index.php?r=kegiatan&aksi=foto&id=&kolom=` dengan pengecekan login, izin `kegiatan.view`, dan instansi (foto instansi lain → 404).
- **Hapus** = soft delete; foto tetap disimpan sebagai arsip.
- Hak akses: lihat/tambah/ubah & unggah foto = semua role termasuk petugas; hapus = superadmin, admin, staff.

### Manajemen Pengguna (`index.php?r=users`)

- Daftar pengguna dengan filter **kata kunci** (nama/email), **role**, **instansi**; paginasi 25 baris; kolom Status & Login Terakhir.
- Cakupan daftar: superadmin melihat **semua user**; admin & staff melihat akun sendiri + user non-superadmin pada instansi yang boleh diaksesnya.
- **Tambah pengguna** (`aksi=create`): nama, email, password, role, aktif, centang instansi yang boleh diakses.
  - **staff hanya bisa membuat petugas** (pilihan role diganti teks "Petugas Lapangan");
  - **admin** hanya bisa membuat/mengubah **staff** dan **petugas**;
  - **superadmin** bisa semua role; instansi yang tampil = instansi yang boleh diakses aktor.
- **Ubah** (`aksi=edit&id=`) — password kosong berarti tidak diubah; admin tidak dapat membuka/mengubah akun superadmin/admin lain; staff tidak bisa mengubah user.
- **Hapus** (`aksi=delete`, POST) — dengan konfirmasi; akun yang dihapus kehilangan akses login.
- Hak akses: lihat = superadmin/admin/staff (petugas 403); tambah/ubah/hapus = superadmin/admin; staff hanya tambah petugas.

### Master Instansi / Subsistem (`index.php?r=instansi`) — superadmin

- Daftar instansi/subsistem dengan statistik jumlah user, pelanggan, kegiatan, status aktif, kode & prefix tabel.
- **Tambah instansi** (`aksi=create`): kode, nama, jenis (`AMR`/`ASSESSMENT`), prefix tabel, direktori upload, keterangan, urutan, aktif.
  - Menyimpan otomatis membuat 3 tabel: `{prefix}_pelanggans`, `{prefix}_data_kegiatans`, `{prefix}_kegiatans` — **tanpa membuat database baru**; instansi langsung muncul di dropdown subsistem pada halaman login.
- **Ubah** (`aksi=edit&id=`): validasi kode & prefix unik (prefix yang dipakai instansi lain ditolak).
- **Hapus** (`aksi=delete`): instansi yang sedang aktif dipakai login tidak dapat dihapus; instansi yang sudah berisi data pelanggan/kegiatan ditolak oleh `Instansi::delete()`.
- Hak akses: khusus **superadmin**.

### Master Form (`index.php?r=master`) — superadmin

- Tab **Jenis Kegiatan**: CRUD `jenis_kegiatan` (nama unik, urutan, aktif) — sumber dropdown **Pilih Jenis Kegiatan** pada form Data Kegiatan & untuk API; kolom "Dipakai" menunjukkan berapa kegiatan memakai jenis tersebut.
- Tab **Opsi Dropdown** (`tab=opsi`): CRUD `form_options` per grup — Kondisi Box, Kondisi Meter, Kondisi SR, Shuntrip, Pembatas, Pemakaian, Provider GSM; nama unik per grup; urutan & aktif/nonaktif.
- Perubahan langsung berlaku di form Data Kegiatan (dropdown dibaca dari database saat form dibuka); menghapus opsi/jenis tidak mengubah data kegiatan lama.
- Hak akses: khusus **superadmin**.

---

## 6. Struktur data (ringkas)

**Tabel master** (satu database `lisnatel_single`):
`roles`, `instansi`, `users`, `user_instansi`, `jenis_kegiatan`, `form_options`, `api_tokens`, `activity_logs`, `import_logs`.

**Tabel per instansi** (prefix = `instansi.prefix_tabel`, dibuat otomatis):
- `{prefix}_pelanggans` — data pelanggan (kolom sama dengan tabel `pelanggans` lama + `instansi_id`)
- `{prefix}_data_kegiatans` — data kegiatan lapangan (79 kolom sama dengan `data_kegiatans` lama + `instansi_id`)
- `{prefix}_kegiatans` — master kategori kegiatan per instansi (kompatibilitas tabel `kegiatans` lama)

Skema lengkap: [`sql/schema.sql`](sql/schema.sql) dan penjelasan di [`design.md`](design.md) bagian 3.

---

## 7. Format file upload (kompatibel data lama)

Foto kegiatan disimpan dengan pola path dan nama file yang sama seperti aplikasi lama:

```
uploads/data_kegiatans/{YYYY} {M}/{id_pelanggan}/{YYYY-MM-DD HH.MM.SS}/{16-karakter-acak}.jpeg
contoh: uploads/data_kegiatans/2026 9/546100032853/2026-09-17 07.53.26/LovAqIJanizBXXBURAq9.jpeg
```

Nilai yang disimpan di kolom `foto_*` adalah path relatif tanpa `uploads/` (mis. `data_kegiatans/2026 9/.../xxx.jpeg`), persis seperti dump lama.

Kolom foto & label form (mengikuti screenshot aplikasi Android):

| Kolom DB | Label form |
|---|---|
| `foto_kwh` | Foto KWH |
| `foto_mcb` | Foto MCB |
| `foto_box_app` | Foto Box |
| `foto_modem` | Foto Modem |
| `foto_ba` | Foto BA |
| `foto_bangunan` | Foto Bangunan |
| `foto_1` | Foto Modem Sesudah |
| `foto_2` | Foto Error KWH |
| `foto_3` | Foto Error CT |
| `foto_4` | Foto Faser |

---

## 8. Spreadsheet (CSV) — import & export

Semua CSV memakai delimiter `;`, akhir baris CRLF, encode UTF-8 (dengan BOM saat diunduh agar Excel membaca benar).

### 8.1 Import pelanggan terbaru — menu **Import Pelanggan** (`index.php?r=import`)

- Unggah file `.csv` (maks 20 MB) → pelanggan dicocokkan berdasarkan **ID PELANGGAN** di instansi aktif:
  - belum ada → **ditambahkan**; sudah ada → **diperbarui** (hanya kolom yang berisi nilai; kolom kosong di CSV tidak menimpa data lama); pelanggan yang pernah dihapus dipulihkan.
  - baris tanpa ID PELANGGAN / baris kosong → dilewati (`skipped`); ID ganda dalam satu file → baris terakhir menang.
- Header sesuai file contoh: `BERKAS;NOMOR BOX;NOMOR URUT;ID PELANGGAN;NAME;ADDRESS;TARIF;DAYA;NO METER;MERK METER;TYPE METER;NO COMM DEVICE;MERK COMM DEVICE;TYPE COMM DEVICE;NO SIM;PROVIDER;KODE BOX;NOMOR MAP`. Alias header format export (`ID Pel`, `Nama Pelanggan`, `Nomor Modem`, `Nomor GSM`, dst.) juga dikenali.
- Delimiter `;` atau `,` dideteksi otomatis; notasi ilmiah (`8.66496E+14`) diubah ke angka biasa; nilai `null` literal/akhiran ` null` dibersihkan; `TARIF` + `DAYA` digabung menjadi `tarif_daya` (`B2/16500`).
- Tombol **Unduh Template CSV** menyediakan 18 kolom contoh.
- Setelah import tampil ringkasan (total, baru, diperbarui, dilewati, delimiter, jumlah kolom, daftar baris error maks 50) dan riwayat tersimpan di tabel `import_logs`.
- Cepat: 3.000 baris ≈ 2–4 detik (INSERT/UPDATE batch).
- Hak akses: superadmin, admin, staff (petugas tidak boleh).

### 8.2 Export — menu **Laporan & Export** (`index.php?r=laporan`)

- Halaman laporan menampilkan rekap per rentang tanggal: total kegiatan & pelanggan, rekap per jenis kegiatan, per petugas, dan per tanggal (15 terakhir).
- **Export kegiatan (range tanggal)** — pilih `Dari`, `Sampai` (wajib), opsional jenis kegiatan & petugas → CSV **64 kolom** sesuai `export_data_kegiatan_range_tanggal.csv` (`No;No BA;Jenis Kegiatan;…;Kesimpulan;Tanggal;Petugas`). Nama file `export_kegiatan_{kode}_{dari}_{sampai}.csv`.
- **Export semua pelanggan** — opsional kata kunci → CSV **19 kolom** sesuai `export_semua_data_pelanggan.csv` (`No;ID Pel;Nama Pelanggan;…;Kode Box;Nomor Map`), Tarif/Daya dipisah dari `tarif_daya`. Nama file `export_pelanggan_{kode}_{waktu}.csv`.
- Export di-stream bertahap (aman untuk puluhan ribu baris), sel yang diawali `=`, `+`, `@` diamankan dari formula injection.
- Hak akses: export kegiatan = semua role termasuk petugas; export pelanggan = superadmin, admin, staff.

---

## 8a. Migrasi data lama dari dump SQL (CLI)

Tool: `php tools/migrate_legacy.php` (dibantu pembaca dump `app/LegacyDump.php`). Dipakai saat pindah dari aplikasi lama ke database tunggal — tidak lewat browser.

```bash
# 1) selalu mulai dengan dry-run
php tools/migrate_legacy.php --file=database-2026-09-26_edited.sql --instansi=teluknaga_amr --dry-run

# 2) eksekusi (termasuk akun users + hak instansi)
php tools/migrate_legacy.php --file=database-2026-09-26_edited.sql --instansi=teluknaga_amr --users

# 3) dump berisi banyak database (mis. dump 4 DB lama) → satu perintah untuk semua instansi
php tools/migrate_legacy.php --file=dump_4db.sql --semua --baca=db --dry-run
```

- **Yang dipindahkan**: `pelanggans` → `{prefix}_pelanggans`; `data_kegiatans` → `{prefix}_data_kegiatans`; `kegiatans` (daftar jenis) → `{prefix}_kegiatans`; `users` → `users` (role ditebak dari nama/email → superadmin/admin/staff/petugas, fallback `--role-default`; hash password bcrypt lama tetap bisa dipakai login; `user_instansi` diisi otomatis). Peran lama `roles` tidak diimpor karena aplikasi baru sudah punya 4 role tetap.
- **Sumber data**: dump SQL standar (`USE db;` + `INSERT`) dipetakan ke instansi lewat `prefix_tabel`; khusus file `database-2026-09-26_edited.sql` ada bagian **"data dipertahankan"** (10 baris terakhir per tabel, ditulis `('a''b''c')` tanpa koma dan hanya kolom berisi nilai) yang disejajarkan otomatis ke kolom tabel. Karena bagian ini tidak menyebut nama database, migrasi wajib per instansi (`--instansi=KODE`).
- **Idempoten**: jalankan ulang tidak menggandakan — pelanggan/users/jenis diperbarui, kegiatan duplikat (kombinasi `id_pelanggan + created_at + no_ba + jenis`) dilewati.
- **Laporan akhir**: jumlah total/baru/diperbarui/dilewati/gagal per tabel + jumlah path foto yang dirujuk vs file yang ditemukan.
- **File foto**: dump hanya memuat path relatif (`data_kegiatans/{YYYY} {M}/{id}/{YYYY-MM-DD HH.MM.SS}/{acak}.jpeg`); salin folder foto lama ke `uploads/` dengan struktur sama agar foto & unduhan tampil.
- **Opsi lain**: `--only=pelanggans,data_kegiatans,kegiatans,users`, `--baca=auto|retained|db|semua`, `--dari-db=NAMA`, `--no-update`, `--restore`, `--limit=N`, `--verbose`, `--force` (instansi nonaktif). Detail teknis: `design.md` §3.3 dan `docs/SISTEM.md` §2.9.

---

## 9. API untuk aplikasi Android (`/api/v1`)

API JSON native PHP di folder `api/v1/` (memakai database yang sama dengan web). Base URL `https://{host}/{folder-aplikasi}/api/v1/`.

- **Autentikasi**: `POST login.php` (email, password, `instansi_code`) → **token Bearer** (berlaku 30 hari, disimpan hash SHA-256 di `api_tokens`, bisa dicabut via `logout.php`). Token dikirim `Authorization: Bearer <token>`; untuk library gambar/unduhan boleh `?access_token=<token>`.
- **Respons seragam**: `{"success":true,"message":"...","data":...}` / `{"success":false,"message":"...","errors":{...}}` dengan status HTTP 200/201/400/401/403/404/405/422/500.
- **Scope instansi**: token terikat satu instansi; superadmin boleh override `instansi_code`/`instansi_id`; role lain → 403.
- **Endpoint** (19): `instansi`, `login`, `logout`, `me`, `jenis_kegiatan`, `form_options`, `pelanggan` (GET list/cari/`since` sinkronisasi, POST, PUT/PATCH, DELETE), `pelanggan_detail`, `kegiatan` (GET/POST/PUT/PATCH/DELETE), `kegiatan_detail`, `upload_foto` (multipart atau JSON `file_base64`), `foto` (unduh foto berizin), `dashboard`, `export_pelanggan`, `export_kegiatan`, `import_pelanggan`.
- **Fitur khusus mobile**: update parsial pelanggan/kegiatan; sinkronisasi pelanggan incremental `?since=YYYY-MM-DD HH:MM:SS` (termasuk `deleted_at`); foto inline multipart pada create/update kegiatan atau upload per kolom; `hapus_foto[]`; override method (`X-HTTP-Method-Override` / `_method`) untuk klien GET/POST saja; CORS + preflight `OPTIONS`.
- **Format foto & CSV sama persis** dengan web (path `data_kegiatans/{YYYY} {M}/{id}/{waktu}/{16 acak}.jpeg`, CSV 19/64 kolom).
- **Izin** mengikuti matriks role yang sama dengan web (`me.php` menyertakan `permissions`).
- Dokumentasi lengkap (parameter, contoh request/response, kode error, alur Android): [`docs/API.md`](docs/API.md).

---

## 10. Keamanan

- Password bcrypt (`password_hash` / `password_verify`), session cookie `HttpOnly` + `SameSite=Lax`, regenerasi ID saat login.
- CSRF token pada semua form POST web.
- Semua query memakai **prepared statement** (mysqli), tidak ada konkatenasi input user ke SQL.
- Otorisasi per record: setiap akses data dicek terhadap instansi yang boleh diakses user (anti-IDOR).
- Upload: whitelist ekstensi (jpg/jpeg/png), validasi `getimagesize`, batas ukuran 5 MB, nama file acak 16 karakter.
- Folder internal (`app/`, `config/`, `sql/`, `views/`, `docs/`, `tools/`) diblokir dari akses HTTP lewat `.htaccess` & `router.php`.
- API token disimpan sebagai hash SHA-256, dapat dicabut & kedaluwarsa.

---

## 11. Dokumentasi

| File | Isi |
|---|---|
| [`design.md`](design.md) | Rancangan sistem: arsitektur, skema database tunggal, mapping form Android, RBAC, format CSV, rencana API, keamanan, rencana batch |
| [`progress.md`](progress.md) | Catatan batch/step yang sudah dikerjakan |
| [`readme.md`](readme.md) | Dokumentasi sistem: instalasi, alur login, role, struktur data, upload, keamanan |
| [`docs/API.md`](docs/API.md) | Dokumentasi API endpoint v1 (19 endpoint, auth token, contoh request/response, kode error) |
| [`docs/SISTEM.md`](docs/SISTEM.md) | Daftar modul, fungsi, alur proses, hubungan antar-modul |

---

## 12. Lisensi & kepemilikan

Aplikasi internal **Lisna Group** — "AMR dan Assessment Lisna". Logo utama: `assets/img/logo.png`.

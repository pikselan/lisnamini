# Dokumentasi Sistem — AMR dan Assessment Lisna

Dokumen ini menjelaskan **daftar modul, fungsi, alur proses, dan hubungan antar-modul**.
Diperbarui setiap batch. Status: **Batch 6** (fondasi + Data Pelanggan + Data Kegiatan + upload foto + import/export CSV + manajemen pengguna + master instansi + master form + API v1 + migrasi data lama + uji end-to-end + dokumentasi final).

---

## 1. Daftar modul & status

| # | Modul | Controller / file | Fungsi | Status |
|---|---|---|---|---|
| 1 | Autentikasi | `AuthController`, `Auth`, `Csrf` | Login dengan pilihan subsistem/instansi, logout, ganti subsistem aktif, session aman | ✅ Batch 1 |
| 2 | Manajemen pengguna | `Users`, `UserController`, `Auth`, `Acl`, `views/users/*` | CRUD user sesuai role (superadmin: semua; admin: staff/petugas; staff: petugas), set instansi, filter & paginasi | ✅ Batch 4 |
| 3 | Master instansi/subsistem | `Instansi`, `InstansiController`, `views/instansi/*` | CRUD instansi, prefix tabel, pembuatan tabel per-instansi otomatis, statistik | ✅ Batch 4 |
| 4 | Master form | `jenis_kegiatan`, `form_options`, `Options`, `MasterController`, `views/master/*` | CRUD dropdown jenis kegiatan + opsi kondisi box/meter/SR/shuntrip/pembatas/pemakaian/provider; dipakai form kegiatan & API | ✅ Batch 4 |
| 5 | Data pelanggan | `Pelanggan`, `PelangganController`, `views/pelanggan/*` | CRUD + pencarian + paginasi + snapshot pelanggan per instansi | ✅ Batch 2 |
| 6 | Data kegiatan | `Kegiatan`, `KegiatanController`, `views/kegiatan/*` | Form input lengkap sesuai aplikasi Android (10 foto, validasi kondisional, filter, detail) | ✅ Batch 2 |
| 7 | Upload foto | `Upload` | Simpan/hapus/layani foto dengan format path & nama file lama | ✅ Batch 2 |
| 8 | Import/Export CSV | `Csv`, `ImportCsv`, `ExportCsv`, `ImportController`, `LaporanController`, `views/import/*`, `views/laporan/*` | Import pelanggan terbaru (upsert), export pelanggan (19 kolom), export kegiatan range tanggal (64 kolom), log import, rekap laporan | ✅ Batch 3 |
| 9 | Dashboard | `DashboardController` | Ringkasan statistik pelanggan/kegiatan per instansi, lintas instansi (superadmin), dan per jenis kegiatan | ✅ Batch 1–2 |
| 10 | API v1 | `Api`, `ApiController`, `api/v1/*.php`, `docs/API.md` | 19 endpoint JSON + token Bearer untuk Android (login, pelanggan, kegiatan, upload foto, dashboard, export/import CSV) | ✅ Batch 5 |
| 11 | Audit log | `Audit` | Catat aksi pengguna (login, CRUD, import) | ✅ Batch 1 (tabel & helper) |
| 12 | Migrasi data lama | `LegacyDump`, `tools/migrate_legacy.php` | Impor dump database lama (per-DB atau bagian "data dipertahankan") ke database tunggal: pelanggan, kegiatan, jenis kegiatan, users + pemetaan role & hak instansi | ✅ Batch 6 |

---

## 2. Alur proses utama

### 2.1 Login & pemilihan subsistem

```
[Buka aplikasi]
      │
      ▼
[Sudah login?] --tidak--> [Halaman login]
                              │ pilih Subsistem/Instansi (dropdown dari tabel instansi aktif)
                              │ isi email + password
                              ▼
                    Auth::attempt(email, password, instansi_id)
                              │
              ┌───────────────┼─────────────────────────┐
              ▼               ▼                         ▼
     password valid?   user punya akses?        instansi aktif?
              │               │                         │
             YA ──────────────┴─────────── YA ──────────┘
              │
              ▼
     Session dibuat (instansi_id aktif), audit log 'auth.login'
              │
              ▼
     [Dashboard dibatasi instansi aktif]
```

### 2.2 Ganti subsistem (multi-instansi)

- Dropdown topbar → POST `index.php?r=switch-instansi` + CSRF → `Auth::setInstansi()` (cek `Instansi::allowedFor`) → flash + kembali ke halaman asal.
- Superadmin melihat semua instansi; user lain hanya yang terdaftar di `user_instansi`.

### 2.3 Menambah instansi baru (✅ berjalan — menu Instansi, superadmin)

```
Superadmin → form Instansi (kode, nama, jenis AMR/ASSESSMENT, prefix_tabel)
    │
    ▼
Instansi::validate() → cek format kode/prefix, keunikan
    │
    ▼
Instansi::create()
    ├─ INSERT instansi
    └─ createTables(prefix):
         ├─ {prefix}_pelanggans
         ├─ {prefix}_data_kegiatans
         └─ {prefix}_kegiatans
    │
    ▼
Instansi baru muncul di dropdown login & switcher; tidak perlu database baru.
```

### 2.3b Manajemen pengguna (✅ berjalan — menu Pengguna)

```
superadmin → form Pengguna (semua role, semua instansi)
admin      → form Pengguna (hanya role staff & petugas; instansi miliknya)
staff      → form Pengguna (pilihan role terkunci petugas; instansi miliknya)
    │  UserController::form() → validasi CSRF + izin + Acl::canManageRole()
    ▼
Auth::createUser()/updateUser()/deleteUser()
    ├─ validasi nama/email unik/password/role (Acl::assignableRoles)
    ├─ INSERT/UPDATE users
    ├─ sinkron user_instansi (irisan dengan instansi yang boleh diakses aktor)
    └─ Audit: user.create / user.update / user.delete
    ▼
Daftar pengguna: Users::paginate() — superadmin semua; lainnya akun sendiri +
user non-superadmin pada instansi yang boleh diakses (filter q / role / instansi)
```

### 2.3a Data pelanggan (✅ berjalan)

```
Staff/Admin → Data Pelanggan → [Tambah Pelanggan] / [Ubah]
    │  form: ID Pelanggan, Nama, Alamat, Tarif/Daya, No Meter,
    │        Merk/Tipe Meter, No/Merk/Tipe Modem, No GSM + Provider,
    │        Data Box (berkas), Kode Box, Nomor Box, Nomor Urut, Nomor Map
    ▼
Pelanggan::validate() → ID Pelanggan wajib & unik per instansi, Nama wajib
    ├─ gagal → 422 + error per field
    └─ valid → create/update (+ audit) → daftar pelanggan
Daftar: pencarian q (ID, nama, alamat, no meter, no modem, GSM), paginasi 25/hal
Hapus: soft delete (hanya superadmin/admin); pelanggan terhapus tidak bisa dipilih di form kegiatan
Snapshot: saat kegiatan disimpan, data pelanggan disalin ke baris kegiatan
          (nama, alamat, tarif_daya, nomor_meter, merk/type_meter, gsm, provider,
           nomor_modem, merk/type_modem, data_box←berkas, nomor_box, nomor_urut,
           kode_box, nomor_map) → riwayat tetap utuh walau pelanggan berubah
```

### 2.4 Input data kegiatan (✅ berjalan, mengikuti UI Android)

```
Petugas/Staff/Admin buka form (index.php?r=kegiatan&aksi=create)
    │
    ▼
Isi ID Pelanggan → tombol [Cek]
    │  fetch GET index.php?r=pelanggan&aksi=cek&id_pelanggan=...
    ▼
Sistem cari di {prefix}_pelanggans (instansi aktif)
    ├─ ketemu → JSON data pelanggan → JS isi otomatis:
    │            Nama, Alamat, Tarif/Daya, No Meter, No Modem, No GSM,
    │            Data Box, Kode Box, Nomor Map (panel read-only)
    └─ tidak    → pesan "Pelanggan ... tidak ditemukan"
    │
    ▼
Pilih Jenis Kegiatan (dropdown master jenis_kegiatan)
    │  JS menandai blok kondisional yang relevan
    ├─ Ganti/Pasang Modem → wajib No Modem Baru, Merk, Tipe
    ├─ Ganti/Pasang GSM   → wajib Provider GSM Baru + Nomor GSM Baru (6-20 angka)
    └─ Segel              → wajib Segel Lama & Segel Baru
    │
    ▼
Isi Data Kondisi (dropdown dari form_options), Tegangan/Arus R/S/T,
Stand KWH (WBP/LWBP1/LWBP2/Total/Kvarh), Error CT/KWH, Nomor Segel,
Lainnya (Peruntukan, Telepon, Kesimpulan, Petugas), upload 10 foto (preview)
    │
    ▼
POST multipart → Csrf::requireValid() → Auth::requirePermission('kegiatan.create')
    │
    ▼
Kegiatan::validate()
    ├─ ID Pelanggan wajib ada di {prefix}_pelanggans instansi aktif
    ├─ jenis kegiatan wajib
    ├─ field kondisional wajib sesuai jenis
    ├─ angka (koma Indonesia diterima: 229,5 → 229.5)
    ├─ koordinat "lat,lng" valid (lat -90..90, lng -180..180)
    ├─ panjang teks ≤ 255
    └─ file foto: JPEG/PNG valid (getimagesize), ≤ 5 MB
    │  gagal → 422, form tampil lagi dengan pesan per field (nilai terisi ulang)
    ▼ valid
Kegiatan::create()
    ├─ Upload::store() per foto:
    │    uploads/data_kegiatans/{YYYY} {M}/{id_pelanggan}/{YYYY-MM-DD HH.MM.SS}/{acak16}.jpeg
    │    (format direktori & nama sama dengan aplikasi lama)
    ├─ INSERT {prefix}_data_kegiatans (kolom form + snapshot pelanggan + user_id + petugas)
    └─ gagal DB → file yang sudah tersimpan dihapus (rollback)
    │
    ▼
Redirect detail kegiatan (aksi=view&id=...) + audit 'kegiatan.create'

Edit (aksi=edit&id=):
    ├─ unggah foto baru → file lama dihapus setelah DB sukses
    ├─ centang "Hapus foto lama" → kolom di-NULL-kan & file dihapus
    └─ ganti ID pelanggan → snapshot pelanggan diperbarui

Hapus (aksi=delete): soft delete (deleted_at) → foto tetap tersimpan sebagai arsip
Foto (aksi=foto&id=&kolom=): cek login + izin kegiatan.view + instansi → stream file
```

### 2.5 Import pelanggan dari CSV (✅ berjalan)

```
Staff/Admin → menu Import Pelanggan (index.php?r=import)
    │  (opsional) unduh Template CSV 18 kolom
    │  pilih file .csv (delimiter ; atau ,) → [Import Sekarang]
    ▼
POST import&aksi=upload → Csrf::requireValid() → Auth::requirePermission('pelanggan.import')
    │  cek ekstensi (.csv/.txt), ukuran ≤ 20 MB, is_uploaded_file
    ▼
ImportCsv::import()
    ├─ deteksi delimiter (Csv::detectDelimiter), baca header (normalisasi + alias)
    │    header wajib memuat kolom ID PELANGGAN (ID PELANGGAN / ID PEL)
    ├─ muat peta pelanggan yang ada (keyset chunk 500: id, id_pelanggan, deleted_at)
    └─ per baris CSV:
         ├─ bersihkan nilai (Csv::cleanValue: buang "null", akhiran " null", rapikan spasi)
         ├─ ekspansi notasi ilmiah (8.66496E+14 → 866496000000000)
         ├─ TARIF + DAYA → tarif_daya; NO COMM DEVICE → nomor_modem; NO SIM → gsm; BERKAS → berkas
         ├─ ID kosong → skipped
         ├─ ID sudah ada → antrean UPDATE batch (50/query, CASE per kolom, COALESCE
         │                 agar kolom kosong tidak menimpa data lama; pulihkan deleted_at)
         └─ ID belum ada → antrean INSERT batch (100/query; duplikat dalam file → baris terakhir)
    ├─ batch gagal → otomatis diulang per baris (baris lain tetap masuk)
    ├─ INSERT import_logs (total, inserted, updated, skipped, filename, user, instansi)
    └─ Audit::log('pelanggan.import')
    ▼
redirect ke halaman import → kartu hasil terakhir (total/baru/diperbarui/dilewati,
    delimiter, jumlah kolom, maks 50 error dengan nomor baris) + riwayat import
```

### 2.6 Export & laporan (✅ berjalan)

```
Menu Laporan & Export (index.php?r=laporan)
    │
    ├─ Filter dari/sampai → rekap:
    │     total kegiatan (rentang), total pelanggan,
    │     per jenis kegiatan, per petugas, per tanggal (15 terakhir)
    │
    ├─ [Unduh CSV Kegiatan] → laporan&aksi=export_kegiatan&dari=&sampai=[&jenis=&petugas=&q=]
    │     Auth::requirePermission('kegiatan.export')
    │     ExportCsv::kegiatanRows() generator (keyset chunk 100, filter created_at 00:00:00..23:59:59)
    │     ExportCsv::stream() → header 64 kolom + BOM UTF-8 + CRLF, angka tanpa nol berlebih
    │     → file export_kegiatan_{kode}_{dari}_{sampai}.csv  (+ audit 'kegiatan.export')
    │
    └─ [Unduh CSV Pelanggan] → laporan&aksi=export_pelanggan[&q=]
          Auth::requirePermission('pelanggan.export')
          ExportCsv::pelangganRows() generator → CSV 19 kolom (Tarif/Daya dipisah)
          → file export_pelanggan_{kode}_{waktu}.csv  (+ audit 'pelanggan.export')

Catatan: setiap sel yang diawali =, +, @ diberi awalan ' (cegah formula injection Excel);
tanda - dibiarkan agar koordinat negatif & strip data lama tetap utuh.
```

### 2.7 Master Form — jenis kegiatan & opsi dropdown (✅ berjalan — menu Master Form, superadmin)

```
Superadmin → Master Form
  tab Jenis Kegiatan → CRUD jenis_kegiatan (nama unik, urutan, aktif)
  tab Opsi Dropdown  → CRUD form_options per grup
                       (kondisi_box, kondisi_meter, kondisi_sr, shuntrip,
                        pembatas, pemakaian, provider)
    │  MasterController::handlePost() → CSRF + izin master.manage + validasi duplikat
    ▼
Database → langsung terbaca Options::jenisKegiatan() / Options::byGroup()
           pada form Data Kegiatan web (dan disiapkan untuk API batch 5)
```

- Menghapus jenis/opsi tidak mengubah data kegiatan lama (nilai disimpan sebagai teks di kolom kegiatan).
- Kolom "Dipakai" pada tab jenis kegiatan menghitung jumlah kegiatan yang memakai jenis tersebut di semua tabel instansi.

### 2.8 API v1 untuk aplikasi Android (✅ berjalan — `/api/v1/`)

```
Aplikasi Android
    │ 1. GET  /api/v1/instansi.php            (dropdown subsistem, publik)
    │ 2. POST /api/v1/login.php               (email+password+instansi_code) → token Bearer
    │ 3. Authorization: Bearer <token>  di semua request berikutnya
    ▼
api/v1/*.php → _bootstrap.php (Api::boot(): CORS, handler error)
    ▼
ApiController (aksi per endpoint)
    ├─ Api::authenticate()  → hash SHA-256 token di api_tokens; cek revoked/expired; user aktif; instansi token
    ├─ Api::requirePermission() → matriks Acl sama dengan web (403 bila tidak berhak)
    ├─ Api::instansi()      → instansi token; superadmin boleh instansi_code/instansi_id; lainnya 403
    └─ logika bisnis web    → Pelanggan/Kegiatan/Upload/Options/ImportCsv/ExportCsv + Audit
    ▼
JSON {success, message, data|errors} dengan status 200/201/400/401/403/404/405/422/500
```

- Token: 64 hex acak, disimpan sebagai hash di `api_tokens` (`user_id`, `instansi_id`, `nama` perangkat, `expires_at` 30 hari, `revoked_at`), `last_used_at` diperbarui maks tiap 60 detik.
- Update pelanggan & kegiatan lewat API bersifat **parsial** (field yang tidak dikirim memakai nilai lama) agar aplikasi mobile cukup mengirim yang berubah.
- Foto: `POST upload_foto.php` (multipart `file` atau JSON `file_base64`) memakai `Upload::store()` sehingga path & nama file sama dengan web; foto dilayani `GET foto.php?id=&kolom=` dengan Bearer atau `?access_token=`; kegiatan juga menerima foto inline pada multipart create/update; `hapus_foto[]` menghapus foto terpilih.
- Sinkronisasi pelanggan offline: `GET pelanggan.php?since=YYYY-MM-DD HH:MM:SS&per_page=200` mengembalikan baris yang berubah (termasuk `deleted_at` terisi untuk penanda hapus di klien).
- Endpoint export/import memakai `ExportCsv`/`ImportCsv` yang sama dengan web sehingga format CSV identik.
- Dokumentasi lengkap parameter, contoh request/response dan kode error: `docs/API.md`.

### 2.9 Migrasi data lama (`tools/migrate_legacy.php`)

```
php tools/migrate_legacy.php --file=<dump.sql> --instansi=<kode> [--users] [--dry-run]
    │
    ├─ LegacyDump::parse()  → skema CREATE TABLE + semua blok INSERT (format SQL standar & "data dipertahankan")
    ├─ tentukan sumber per instansi:
    │     • --baca=db        → INSERT dari database lama; nama DB dipetakan ke instansi lewat prefix_tabel
    │     • --baca=retained  → blok "data dipertahankan" (tuple tanpa koma) → LegacyDump::align() ke kolom tabel
    │     • --baca=auto      → keduanya (default); --semua mengabaikan blok retained yang ambigu
    ├─ pelanggans     → {prefix}_pelanggans      upsert per id_pelanggan, simpan peta id_pelanggan → id baru
    ├─ kegiatans      → {prefix}_kegiatans       upsert per nama (kolom lama `jenis` → `nama`)
    ├─ data_kegiatans → {prefix}_data_kegiatans  dedupe (id_pelanggan, created_at, no_ba, jenis), pelanggan_id diisi,
    │                                            kegiatan_jenis dicocokkan/ditambahkan ke master jenis_kegiatan
    ├─ users          → users                    role dari nama/email (fallback --role-default), hash bcrypt lama dipakai,
    │                                            user_instansi diisi untuk role non-superadmin
    └─ laporan        → total/baru/diperbarui/dilewati/gagal per tabel + laporan ketersediaan file foto di uploads/
```

Sifat: idempoten (aman dijalankan ulang), `--dry-run` tidak menulis apa pun, `--only` membatasi tabel, `--no-update` melewati baris yang sudah ada, `--restore` memulihkan baris soft-deleted, `--limit=N` untuk uji coba. File foto lama disalin manual ke `uploads/` dengan struktur yang sama (`data_kegiatans/{YYYY} {M}/{id_pelanggan}/{YYYY-MM-DD HH.MM.SS}/{acak}.jpeg`) karena dump hanya memuat path relatifnya.

---

## 3. Hubungan antar-modul

```
                         ┌──────────────────────┐
                         │   instansi (master)  │
                         │  id, kode, prefix    │
                         └──────────┬───────────┘
              ┌─────────────────────┼──────────────────────────┐
              ▼                     ▼                          ▼
    {prefix}_pelanggans   {prefix}_data_kegiatans   {prefix}_kegiatans
        (pelanggan)            (kegiatan)            (kategori)
              │                     │
              │ pelanggan_id (FK logis)                   kegiatan_id (logis)
              └──────────◄──────────┘                          │
                                                            ▼
                                                   jenis_kegiatan (master)
                         ┌──────────────────────┐
                         │  users  ──► roles    │
                         │    │                 │
                         │ user_instansi ◄──────┤ (hak akses instansi)
                         └────┼─────────────────┘
                              │ user_id (pelaku input)
                              ▼
                    {prefix}_data_kegiatans.user_id
                              │
                              ▼
                    activity_logs / api_tokens / import_logs
```

Relasi kunci:
- **instansi ↔ semua tabel data**: filter `instansi_id` di setiap tabel per-instansi; prefix tabel ditentukan `instansi.prefix_tabel`.
- **pelanggans ↔ data_kegiatans**: `data_kegiatans.pelanggan_id` = `pelanggans.id` (logis, tanpa FK fisik agar kompatibel dump lama) + snapshot kolom pelanggan disalin ke kegiatan saat input.
- **data_kegiatans.kegiatan_id ↔ jenis_kegiatan.id**: dropdown "Pilih Jenis Kegiatan"; nama disimpan juga di `kegiatan_jenis`.
- **users ↔ instansi**: via `user_instansi` (N:M); superadmin implisit semua instansi.
- **form_options**: mengisi dropdown kondisi_box, kondisi_meter, kondisi_sr, shuntrip, pembatas, pemakaian, provider (dibaca lewat `Options`).
- **Upload / foto**: file disimpan di `uploads/` dengan path lama; kolom `foto_*` menyimpan path relatif; foto dilayani lewat route berizin (`kegiatan&aksi=foto`).
- **api_tokens → users**: token Bearer Android; `instansi_id` pada token membatasi scope API.
- **import_logs → instansi/users**: riwayat setiap import pelanggan (file, jumlah baris, pelaku).
- **Csv → ImportCsv/ExportCsv**: format file yang sama dipakai untuk membaca (import) dan menulis (export) sehingga file export bisa diimpor ulang.
- **LaporanController → Kegiatan/Pelanggan + ExportCsv**: rekap laporan dan file unduhan memakai tabel per-instansi aktif dan filter yang sama dengan daftar kegiatan.
- **UserController → Users/Auth/Acl**: daftar & perubahan pengguna difilter oleh `Users::paginate()` dan dibatasi `Acl::canManageRole()`; `Auth::createUser/updateUser/deleteUser` menyinkronkan `user_instansi`.
- **InstansiController → Instansi**: tambah instansi memanggil `Instansi::create()` yang otomatis membuat `{prefix}_pelanggans`, `{prefix}_data_kegiatans`, `{prefix}_kegiatans`; hapus memakai `Instansi::delete()` yang menolak instansi berdata.
- **MasterController → jenis_kegiatan/form_options → Options → Kegiatan**: CRUD master langsung memengaruhi dropdown form kegiatan & sumber data API.
- **Api / ApiController → semua modul inti**: API memakai kelas bisnis yang sama dengan web (Pelanggan, Kegiatan, Upload, Options, ImportCsv, ExportCsv, Instansi, Acl, Audit) dan tabel yang sama, sehingga input web & Android selalu konsisten; `api_tokens` menjadi sesi perangkat Android (bisa dicabut per token, terikat instansi).
- **migrate_legacy → LegacyDump → semua tabel data**: membaca dump lama di luar aplikasi (tidak lewat HTTP), menulis langsung ke `{prefix}_pelanggans`, `{prefix}_data_kegiatans`, `{prefix}_kegiatans`, `users`, `user_instansi`, `jenis_kegiatan`; hasilnya langsung terbaca web, API, import/export CSV, dan laporan karena memakai tabel dan format path foto yang sama.

---

## 4. Komponen teknis per modul

| Komponen | File | Catatan |
|---|---|---|
| Bootstrap & autoload | `app/bootstrap.php` | Memuat config, timezone, autoload kelas `app/` & `app/controllers/` |
| Helper | `app/helpers.php` | `config()`, `e()`, `url()`, `asset()`, `upload_url()`, `flash()`, `old()`, `json_input()` |
| Database | `app/Database.php` | Singleton mysqli, prepared statement, transaksi, `tableExists()` |
| Pembaca dump legacy | `app/LegacyDump.php` | Parser dump SQL lama (format standar + baris "data dipertahankan") & penjajaran nilai→kolom `align()` |
| Migrasi data lama | `tools/migrate_legacy.php` | CLI migrasi per instansi / `--semua`: pelanggan, kegiatan, jenis kegiatan, users; idempoten + `--dry-run` |
| Auth | `app/Auth.php` | Session, attempt/login/logout, requireLogin/requirePermission, user CRUD |
| ACL | `app/Acl.php` | Matriks izin & assignable roles |
| CSRF | `app/Csrf.php` | Token per session, `requireValid()` |
| Instansi | `app/Instansi.php` | Master instansi, `forUser()`, `allowedFor()`, `createTables()` |
| Audit | `app/Audit.php` | Insert activity_logs (tidak menggagalkan operasi utama) |
| View | `app/View.php` | `View::render()`, partial, `render_error()` |
| Navigasi | `app/Navigation.php` | Menu sidebar + flag `ready` per modul (pelanggan, kegiatan, import, laporan, pengguna, instansi, master sudah `ready`) |
| Opsi form | `app/Options.php` | `jenisKegiatan()`, `byGroup()`, `allGroups()`, `values()` — sumber dropdown form kegiatan |
| Pelanggan | `app/Pelanggan.php` | `paginate()`, `find()`, `findByPelangganId()`, `validate()`, `create/update/delete`, `snapshot()`, `splitTarifDaya()` |
| Kegiatan | `app/Kegiatan.php` | `validate()`, `toFloat()`, `conditionalRules()`, `create/update/delete`, `withPelanggan()`, `stats()` |
| Upload foto | `app/Upload.php` | `FOTO_FIELDS` (10 kolom), `relativeDir()`, `randomName()`, `validateUploadedFile()`, `store()`, `delete()`, `absolutePath()` |
| CSV | `app/Csv.php` | `detectDelimiter()`, `normalizeHeader()`, `writeRow()`, `isScientific()`, `expandScientific()`, `cleanValue()` |
| Import pelanggan | `app/ImportCsv.php` | `import()`, `loadExistingMap()`, `flushInserts()`, `flushUpdates()`, `rowToData()`, `TEMPLATE_HEADERS` |
| Export CSV | `app/ExportCsv.php` | `pelangganRows()` & `kegiatanRows()` (generator, keyset chunk), `stream()`, `PELANGGAN_HEADERS`, `KEGIATAN_HEADERS`, `guardFormula()` |
| Controller import | `app/controllers/ImportController.php` | halaman import, upload, template, hasil terakhir, riwayat `import_logs` |
| Controller laporan | `app/controllers/LaporanController.php` | rekap laporan, export pelanggan, export kegiatan |
| Daftar pengguna | `app/Users.php` | `paginate()` ber-scope role (filter q/role/instansi), `find()`, `instansiChoices()`, `roleChoices()` |
| Controller pengguna | `app/controllers/UserController.php` | daftar/form/hapus pengguna, batas role per aktor (`Acl::canManageRole`) |
| Controller instansi | `app/controllers/InstansiController.php` | daftar + statistik, tambah (auto-create tabel), ubah, hapus (blokir aktif/berdata) |
| Controller master | `app/controllers/MasterController.php` | CRUD jenis kegiatan & opsi dropdown form |
| Inti API | `app/Api.php` | boot/CORS, respons JSON, Bearer auth, scope instansi, token CRUD, dekorasi pelanggan/kegiatan |
| Controller API | `app/controllers/ApiController.php` | 19 aksi endpoint API v1 memakai logika bisnis web |
| Endpoint API | `api/v1/*.php` | File tipis per endpoint + `_bootstrap.php` (diblokir HTTP) |
| Router web | `index.php` | Switch `$_GET['r']` → controller (`login`, `logout`, `switch-instansi`, `dashboard`, `pelanggan`, `kegiatan`, `import`, `laporan`, `users`, `instansi`, `master`) |
| Router dev | `router.php` | Untuk `php -S`; blokir folder internal, layani aset & API |
| Proteksi Apache | `.htaccess` | RedirectMatch 404 folder internal, header keamanan, URL ramah |

---

## 5. Aturan keamanan yang diterapkan di setiap modul

1. **Autentikasi**: semua route web (kecuali login) memanggil `Auth::requireLogin()`; API memakai `Authorization: Bearer`.
2. **Otorisasi role**: `Auth::requirePermission('...')` / `Acl::can()`.
3. **Otorisasi instansi**: setiap query data memfilter instansi yang boleh diakses user (`Instansi::forUser` / `allowedFor`), dan record dicek kepemilikannya sebelum update/delete.
4. **CSRF**: setiap POST form web wajib `Csrf::requireValid()`.
5. **SQL**: prepared statement di semua tempat.
6. **Output**: semua echo data user melalui `e()`.
7. **Upload**: validasi ekstensi + isi gambar + ukuran; nama file acak.
8. **Audit**: aksi penting dicatat di `activity_logs` (termasuk `pelanggan.import`, `pelanggan.export`, `kegiatan.export`).
9. **Import/Export**: validasi ekstensi & ukuran file, header wajib, escape CSV (quote otomatis) dan proteksi formula injection; data yang diimpor tetap lewat prepared statement/batch terparameter.
10. **API**: token Bearer disimpan hash SHA-256, kedaluwarsa 30 hari, dapat dicabut; setiap request memeriksa user aktif + izin role + kecocokan instansi token (record instansi lain → 403/404); upload foto divalidasi isi gambar & ukuran; akses berkas foto lewat endpoint berizin (bukan URL publik langsung).

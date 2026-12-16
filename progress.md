# Progress Pengerjaan

Catatan batch/step yang sudah selesai dan sedang berjalan.

---

## Batch 1 — Fondasi sistem ✅ (selesai)

- [x] Analisis referensi: SQL dump 4 database lama, screenshot form Android, 3 CSV (import pelanggan, export pelanggan, export kegiatan), logo
- [x] Merancang database tunggal `lisnatel_single` + penggabungan 4 subsistem (lihat `design.md`)
- [x] Membuat & memperbarui `design.md`, `progress.md`, `readme.md`
- [x] Konfigurasi `config/config.php` + `config/config.local.example.php` (override lokal)
- [x] Core: `app/Database.php` (mysqli + prepared statement), `app/Auth.php`, `app/Acl.php`, `app/Csrf.php`, `app/Audit.php`, `app/Instansi.php`, `app/View.php`, `app/helpers.php`, `app/Navigation.php`
- [x] Skema `sql/schema.sql` (tabel master) dan seed `sql/seed.sql` (roles, 4 instansi, 12 jenis kegiatan, opsi form, 4 akun demo)
- [x] `tools/install.php` — membuat database `lisnatel_single`, tabel master, seed, dan tabel per-instansi (`{prefix}_pelanggans`, `{prefix}_data_kegiatans`, `{prefix}_kegiatans`)
- [x] Halaman login dengan dropdown subsistem/instansi + validasi hak akses instansi (user_instansi)
- [x] Dashboard: statistik pelanggan/kegiatan per instansi & mode "Semua Instansi" (superadmin), tabel status modul
- [x] Layout responsif tema gelap, CSS & JS dasar, logo/favicon
- [x] Front controller `index.php` + `router.php` (built-in server) + `.htaccess`
- [x] Uji lokal: lint semua PHP, install DB (MySQL 5.7), login superadmin & admin, validasi akses instansi salah ditolak, dashboard semua instansi

### File utama batch 1
- `index.php`, `router.php`, `.htaccess`, `.gitignore`
- `config/config.php`, `config/config.local.example.php`
- `app/*.php`, `app/controllers/AuthController.php`, `app/controllers/DashboardController.php`
- `views/layout/*`, `views/auth/login.php`, `views/dashboard/index.php`, `views/errors/error.php`
- `assets/css/app.css`, `assets/js/app.js`, `assets/img/*`
- `sql/schema.sql`, `sql/seed.sql`, `tools/install.php`

### Akun demo (seed)
| Email | Password | Role | Instansi |
|---|---|---|---|
| superadmin@lisna.test | Superadmin@2026 | superadmin | semua instansi |
| admin@lisna.test | Admin@2026 | admin | Teluk Naga AMR |
| staff@lisna.test | Staff@2026 | staff | Teluk Naga AMR |
| petugas@lisna.test | Petugas@2026 | petugas | Teluk Naga AMR |

---

## Batch 2 — Data Pelanggan & Data Kegiatan ✅ (selesai)

- [x] Model `app/Pelanggan.php`: daftar + pencarian (ID pelanggan, nama, alamat, no meter, no modem, GSM) + paginasi 25/halaman, detail, cari berdasarkan ID Pelanggan (tombol Cek), validasi (ID wajib & unik per instansi, nama wajib), `cleanInput`, `create/update/delete` (soft delete via `deleted_at`), `snapshot()` untuk disalin ke kegiatan, `splitTarifDaya()`/`joinTarifDaya()`, audit log (`pelanggan.create/update/delete`)
- [x] Model `app/Options.php`: `jenisKegiatan()` dari master `jenis_kegiatan`, opsi dropdown per grup dari `form_options` (kondisi_box, kondisi_meter, kondisi_sr, shuntrip, pembatas, pemakaian, provider)
- [x] Model `app/Upload.php`: format direktori & file lama dipertahankan — `uploads/data_kegiatans/{YYYY} {M}/{id_pelanggan}/{YYYY-MM-DD HH.MM.SS}/{16-acak}.jpeg`; validasi `getimagesize` + JPEG/PNG, maks 5 MB, nama acak 16 karakter, `store/delete/absolutePath`; nilai DB path relatif tanpa `uploads/`
- [x] Model `app/Kegiatan.php`: `TEXT_FIELDS`/`NUMERIC_FIELDS`, aturan kondisional (Ganti/Pasang Modem → No/Merk/Tipe Modem Baru; Ganti/Pasang GSM → Provider & Nomor GSM Baru; Segel → Segel Lama & Baru), konversi angka format Indonesia (`0,85` → `0.85`), validasi koordinat GPS `lat,lng`, validasi panjang teks & file foto, `create/update/delete` (foto disimpan dulu, rollback file bila DB gagal; update hapus file lama yang diganti atau dicentang `hapus_foto`), `withPelanggan()`, `stats()`
- [x] Controller `app/controllers/PelangganController.php`: daftar/cari/paginasi, tambah/ubah/hapus, endpoint JSON `aksi=cek` (`?r=pelanggan&aksi=cek&id_pelanggan=...` atau `&q=...`), izin `pelanggan.view/create/update/delete`, CSRF di semua POST
- [x] Controller `app/controllers/KegiatanController.php`: daftar + filter (kata kunci, jenis, tanggal dari–sampai, petugas) + paginasi, form tambah/ubah (multipart), detail, hapus (soft), layani foto `aksi=foto&id=&kolom=` dengan cek instansi & izin `kegiatan.view` (foto instansi lain → 404), izin `kegiatan.view/create/update/delete`
- [x] View `views/pelanggan/index.php` (tabel + cari + paginasi + aksi sesuai role) dan `views/pelanggan/form.php` (kelompok Data Pelanggan, Modem & GSM, Box & Arsip)
- [x] View `views/kegiatan/form.php` — mengikuti screenshot Android: Data Pelanggan (ID Pelanggan + tombol **Cek**, panel read-only Nama/Alamat/Tarif-Daya/No Meter/No Modem/No GSM/Data Box/Kode Box/Nomor Map terisi otomatis via JS), Data Kegiatan (Pilih Jenis Kegiatan, Lokasi GPS + tombol Cek, No BA, Data Sesudah, blok kondisional modem/GSM/segel), Data Kondisi (dropdown dari master opsi), Tegangan R/S/T, Arus R/S/T, Stand KWH (WBP, LWBP1, LWBP2, Total, Kvarh), Error CT/KWH, Nomor Segel (Pintu Luar Atas/Bawah, Terminal KWH, Modem), Lainnya (Peruntukan, Telepon, Kesimpulan, Petugas), 10 slot foto dengan preview & centang hapus foto lama, tombol **Kirim / Reset Form**
- [x] View `views/kegiatan/index.php` (filter + tabel + jumlah foto per kegiatan) dan `views/kegiatan/view.php` (detail snapshot pelanggan + seluruh field + galeri foto)
- [x] JS `assets/js/app.js`: tombol Cek pelanggan (fetch JSON), Cek/validasi GPS (termasuk ambil `navigator.geolocation` jika kosong), tampil/sembunyi blok kondisional berdasarkan jenis kegiatan, preview foto sebelum upload, reset form, konfirmasi hapus
- [x] CSS `assets/css/app.css`: filter bar, tabel data, form-card/fieldset, grid read-only pelanggan, blok kondisional, grid upload foto, galeri foto, detail-list, tombol sticky Kirim/Reset
- [x] Routing `index.php`: tambah route `pelanggan` dan `kegiatan`; menu sidebar `Data Pelanggan` & `Data Kegiatan` aktif (`ready => true`); perbaikan `app/bootstrap.php` memuat `app/View.php` agar `render_error()` selalu tersedia (403 dari `Auth::requirePermission`)
- [x] Dashboard: tabel "Kegiatan per Jenis (Instansi Aktif)" + tautan ID pelanggan → detail kegiatan + status modul batch 2 = Selesai
- [x] Uji lokal (PHP 8.5 wasm + MySQL 5.7): lint semua PHP OK; login admin → daftar pelanggan kosong → tambah pelanggan → cari → JSON cek pelanggan (200/404); form kegiatan (10 slot foto, 12 jenis) → submit multipart dengan 2 foto → file tersimpan `uploads/data_kegiatans/2026 12/546401377028/2026-12-16 10.49.40/<acak>.jpeg` → detail menampilkan 2 foto → route foto 200 byte-identik; edit kegiatan (ganti jenis ke Ganti GSM, hapus foto_mcb, ganti foto_kwh) → file lama terhapus, file baru tersimpan; validasi 422 (koordinat, ID pelanggan tak ditemukan, field modem wajib, file bukan gambar); petugas: pelanggan create → 403, kegiatan form → 200; superadmin pindah instansi → data kegiatan/pelanggan instansi lain tidak terlihat (foto 404, detail 302); hapus kegiatan (soft) → tidak tampil; pelanggan ID duplikat → 422

### File utama batch 2
- `app/Options.php`, `app/Pelanggan.php`, `app/Upload.php`, `app/Kegiatan.php`
- `app/controllers/PelangganController.php`, `app/controllers/KegiatanController.php`
- `views/pelanggan/index.php`, `views/pelanggan/form.php`
- `views/kegiatan/form.php`, `views/kegiatan/index.php`, `views/kegiatan/view.php`
- Diperbarui: `index.php`, `app/Navigation.php`, `app/bootstrap.php`, `app/controllers/DashboardController.php`, `views/dashboard/index.php`, `assets/css/app.css`, `assets/js/app.js`

### Route baru (web)
| Route | Keterangan |
|---|---|
| `index.php?r=pelanggan` | daftar pelanggan + cari (`q`) + `page` |
| `index.php?r=pelanggan&aksi=create` / `aksi=edit&id=` | form tambah / ubah pelanggan (GET form, POST simpan) |
| `index.php?r=pelanggan&aksi=delete` | POST hapus (soft) |
| `index.php?r=pelanggan&aksi=cek&id_pelanggan=` (atau `q=`) | JSON pencarian pelanggan untuk tombol Cek / saran |
| `index.php?r=kegiatan` | daftar kegiatan + filter `q`, `jenis`, `dari`, `sampai`, `petugas`, `page` |
| `index.php?r=kegiatan&aksi=create` / `aksi=edit&id=` | form input / ubah kegiatan (multipart, 10 foto) |
| `index.php?r=kegiatan&aksi=view&id=` | detail kegiatan + galeri foto |
| `index.php?r=kegiatan&aksi=delete` | POST hapus (soft) |
| `index.php?r=kegiatan&aksi=foto&id=&kolom=` | layani file foto (login + izin `kegiatan.view`, cek instansi) |

### Catatan implementasi batch 2
- Foto **tidak** dihapus saat kegiatan di-soft-delete (arsip tetap aman); foto dihapus saat diganti/dicentang hapus pada form edit.
- Kolom `foto_kwh`..`foto_4` yang kosong disimpan `NULL` (bukan string `"null"` seperti data lama; data lama tetap terbaca dan ditampilkan).
- ID Pelanggan wajib sudah ada di `{prefix}_pelanggans` instansi aktif sebelum kegiatan bisa disimpan; snapshot pelanggan (nama, alamat, tarif/daya, no meter/modem/GSM, box, map) disalin ke baris kegiatan saat simpan.
- Nomor GSM baru divalidasi format `6–20` karakter angka/`+`/`-`/spasi.
- Angka pengukuran menerima koma desimal Indonesia (mis. `229,5` → `229.5`).

---

## Batch 3 — Spreadsheet: Import & Export CSV ✅ (selesai)

- [x] `app/Csv.php` — utilitas CSV: deteksi delimiter (`;`/`,`/tab), normalisasi header (hapus BOM, huruf besar), penulis baris CSV (quote otomatis, CRLF), deteksi & ekspansi notasi ilmiah (`8.66496E+14` → angka biasa), pembersih nilai (`null` literal, akhiran ` null`)
- [x] `app/ImportCsv.php` — import pelanggan dari CSV ke instansi aktif:
  - header 18 kolom sesuai `import_data_pelanggan_terbaru.csv` + alias header format export
  - upsert per `ID PELANGGAN` (update hanya kolom berisi nilai, kolom kosong tidak menimpa data lama)
  - `TARIF` + `DAYA` → `tarif_daya` (`B2/16500`); `NO COMM DEVICE` → nomor modem; `MERK/TYPE COMM DEVICE` → merk/tipe modem; `NO SIM` → GSM; `BERKAS` → data box
  - baris tanpa ID / baris kosong → `skipped`; duplikat ID dalam satu file → baris terakhir menang
  - pelanggan yang pernah dihapus (soft delete) dipulihkan
  - performa: peta pelanggan dimuat sekali (chunk 500), INSERT batch 100 baris/query, UPDATE batch 50 baris/query (CASE), fallback per baris bila batch gagal — **3.000 baris baru ≈ 2,2 detik, 3.000 baris update ≈ 3,8 detik**
  - catat ringkasan ke `import_logs` + audit `pelanggan.import`; maks 50 error ditampilkan dengan nomor baris
- [x] `app/ExportCsv.php` — export CSV dengan header & urutan kolom persis file contoh:
  - **pelanggan** 19 kolom (`No;ID Pel;Nama Pelanggan;Alamat;Tarif;Daya;…;Kode Box;Nomor Map`), Tarif/Daya dipisah dari `tarif_daya`, filter `q` opsional
  - **kegiatan** 64 kolom (`No;No BA;Jenis Kegiatan;…;Kesimpulan;Tanggal;Petugas`), filter `dari`, `sampai`, `jenis`, `petugas`, `q`; angka ditulis tanpa nol berlebih (`229.5`, `4.21`, `1210.5`)
  - streaming bertahap via generator + keyset pagination (chunk 100 baris) → 6.000+ baris ≈ 0,4 detik tanpa memuat semua baris ke memori
  - BOM UTF-8 di awal file, CRLF, cegah formula injection (`=`, `+`, `@` diberi awalan `'`), nama file `export_pelanggan_{kode}_{waktu}.csv` dan `export_kegiatan_{kode}_{dari}_{sampai}.csv`
- [x] `app/controllers/ImportController.php` + `views/import/index.php`:
  - halaman upload CSV, tombol **Unduh Template CSV** (18 kolom + contoh baris), kartu hasil import terakhir (total/baru/diperbarui/dilewati + delimiter + jumlah kolom + daftar baris error), tabel riwayat import (`import_logs` + nama user), penjelasan aturan & format kolom
  - validasi: CSRF, ekstensi `.csv`/`.txt`, ukuran maks 20 MB, header wajib memuat kolom ID PELANGGAN; cegah submit ganda (`data-once-submit`)
- [x] `app/controllers/LaporanController.php` + `views/laporan/index.php`:
  - halaman Laporan & Export: filter rentang tanggal, kartu Total Kegiatan (rentang) & Total Pelanggan, rekap **per jenis kegiatan**, **per petugas**, **per tanggal** (15 terakhir)
  - form **Export Kegiatan (Range Tanggal)** — dari/sampai wajib, jenis & petugas opsional
  - form **Export Semua Pelanggan** — kata kunci opsional
- [x] Routing: `index.php` tambah route `import` dan `laporan`; sidebar `Import Pelanggan` & `Laporan & Export` aktif (ready); status modul dashboard batch 3 = Selesai
- [x] Perbaikan inti: `Database::query()/first()` memakai query langsung tanpa prepared statement bila tidak ada parameter (lebih cepat) dan membebaskan hasil; `begin()/commit()/rollback()` memakai pernyataan SQL `START TRANSACTION`/`COMMIT`/`ROLLBACK`; `ImportCsv` didesain ulang agar tidak memakai transaksi DB (aman untuk file besar & batas waktu server)
- [x] Uji lokal (PHP 8.5 + MySQL 5.7):
  - import file contoh `import_data_pelanggan_terbaru.csv` → 9 baris diproses: 8 baru, 1 diperbarui (ID 546401377028 sudah ada), 0 dilewati; data tampil benar di daftar pelanggan (`B2/53000`, `866496078405589`, `HEXING/HXM300`)
  - import ulang file sama → 0 baru, 9 diperbarui (idempoten); total pelanggan tetap 9
  - CSV delimiter koma + header format export (alias) dengan notasi ilmiah, koma/kutip/titik koma dalam sel, duplikat ID dalam file, baris tanpa ID → 4 baris diproses: 2 baru, 1 diperbarui, 1 dilewati; `8.66496E+14` → `866496000000000`; alamat berkoma & tanda kutip tersimpan benar
  - CSV tanpa kolom ID PELANGGAN → pesan error jelas, tidak ada data berubah; upload tanpa CSRF → 419; ekstensi bukan CSV → ditolak
  - CSV besar 3.000 baris baru → 2,2 detik (3.000 baru, 0 dilewati); import ulang 3.000 baris → 3,8 detik (3.000 diperbarui)
  - pelanggan soft-delete lalu diimpor ulang → dipulihkan (deleted_at NULL) dan nilainya diperbarui
  - export pelanggan 6.011 baris → 0,4 detik, 6.012 baris CSV (header + data), 19 kolom; filter `q` → 1 baris
  - export kegiatan range 2026-12-01..31 → 64 kolom sesuai header contoh, baris berisi `5545/BA AMR /2025 TLN;Restart Modem;…;4.21;3.98;4.05;229.5;230.1;229.8;…;Warkop;…;2026-12-16 10:52:46;Samlawi`
  - hak akses: petugas → halaman import 403, export pelanggan 403, export kegiatan 200, laporan 200 (form export pelanggan tidak tampil); staff → import 200, export pelanggan 200; tanpa login → 302 login
  - daftar pelanggan 6.011 baris: paginasi 241 halaman, halaman 241 tampil benar, pencarian ID uji ketemu
  - data uji besar (6.002 pelanggan uji) dihapus kembali dari DB lokal; tersisa 9 pelanggan hasil import file contoh

### File utama batch 3
- `app/Csv.php`, `app/ImportCsv.php`, `app/ExportCsv.php`
- `app/controllers/ImportController.php`, `app/controllers/LaporanController.php`
- `views/import/index.php`, `views/laporan/index.php`
- Diperbarui: `index.php`, `app/Navigation.php`, `app/Database.php`, `views/dashboard/index.php`, `assets/css/app.css`, `assets/js/app.js`

### Route baru (web)
| Route | Keterangan |
|---|---|
| `index.php?r=import` | halaman import pelanggan: upload CSV, template, hasil terakhir, riwayat |
| `index.php?r=import&aksi=upload` | POST multipart field `file` → import CSV ke instansi aktif |
| `index.php?r=import&aksi=template` | unduh template CSV import (18 kolom) |
| `index.php?r=laporan` | halaman laporan: filter `dari`/`sampai`, rekap jenis/petugas/tanggal, form export |
| `index.php?r=laporan&aksi=export_pelanggan` | unduh CSV 19 kolom semua pelanggan instansi aktif (opsional `q`) |
| `index.php?r=laporan&aksi=export_kegiatan` | unduh CSV 64 kolom kegiatan (`dari`, `sampai`, opsional `jenis`, `petugas`, `q`) |

### Catatan implementasi batch 3
- Format angka hasil export kegiatan memakai titik desimal & tanpa nol berlebih (`229.5`, `4`), mengikuti data numerik DB; kolom kosong ditulis kosong (bukan `null`).
- Export kegiatan memakai `created_at` sebagai kolom Tanggal (sesuai data input web); kolom `No` selalu urut dari 1.
- Import mengenali header huruf besar/kecil dan spasi ganda; BOM UTF-8 diabaikan; file encoding non-UTF-8 dikonversi dari Windows-1252.
- Kolom `bulk_stage` tidak disentuh import/export (tidak ada di format CSV contoh).

## Batch 4 — Manajemen Pengguna, Master Instansi, Master Form ✅ (selesai)

- [x] `app/Users.php` — query daftar pengguna ber-scope role:
  - superadmin melihat semua user; admin/staff melihat **akun sendiri + user non-superadmin pada instansi yang boleh diakses**
  - filter `q` (nama/email), `role`, `instansi`; paginasi 25/halaman
  - `instansiChoices()` & `roleChoices()`: staff hanya `petugas`, admin `staff`/`petugas`, superadmin semua role
- [x] `app/controllers/UserController.php` + `views/users/index.php`, `views/users/form.php`:
  - daftar (izin `user.view`): tabel Nama/Email/Role/Instansi/Status/Login Terakhir/Aksi + filter bar + paginasi
  - tambah (izin `user.manage` atau `user.create_petugas`): staff **hanya bisa membuat petugas** (role dipaksa `petugas`, form tanpa pilihan role lain); admin dibatasi role `staff`/`petugas`; superadmin semua role
  - ubah/hapus butuh `user.manage` + `Acl::canManageRole()` — admin tidak dapat membuka/mengubah akun superadmin atau admin lain (403); staff ditolak (403)
  - instansi yang bisa dipilih = irisan dengan instansi yang boleh diakses aktor; password opsional saat edit (kosong = tidak diubah); `aktif` toggle; hapus lewat konfirmasi `data-confirm`
  - semua kegagalan validasi dari `Auth::createUser()/updateUser()/deleteUser()` ditampilkan per-field (422)
- [x] `app/controllers/InstansiController.php` + `views/instansi/index.php`, `views/instansi/form.php` (izin `instansi.manage`, superadmin):
  - daftar instansi/subsistem + statistik jumlah user, pelanggan, kegiatan + status aktif
  - tambah: `Instansi::create()` **otomatis membuat 3 tabel** `{prefix}_pelanggans`, `{prefix}_data_kegiatans`, `{prefix}_kegiatans` (baris `<prefix>_data_kegiatans` tetap menjadi tabel kegiatan per-instansi) → instansi baru langsung tampil di dropdown login
  - ubah: nama/jenis/direktori/keterangan/aktif/urutan; `kode` & `prefix_tabel` unik (validasi 422)
  - hapus: instansi yang sedang aktif dipakai (subsistem login) ditolak; hapus permanen + Audit
  - validasi `Instansi::validate()` (kode, nama, jenis AMR/ASSESSMENT, prefix tabel valid & unik, direktori upload)
- [x] `app/controllers/MasterController.php` + `views/master/index.php` (izin `master.manage`, superadmin):
  - tab **Jenis Kegiatan**: CRUD `jenis_kegiatan` (nama unik, urutan, aktif) — dipakai dropdown "Pilih Jenis Kegiatan" pada form kegiatan web & disiapkan untuk API; kolom "Dipakai" menghitung pemakaian dari semua tabel kegiatan instansi
  - tab **Opsi Dropdown**: CRUD `form_options` per grup (`kondisi_box`, `kondisi_meter`, `kondisi_sr`, `shuntrip`, `pembatas`, `pemakaian`, `provider`) dengan label ramah (Kondisi Box, Kondisi Meter, Kondisi SR, Shuntrip, Pembatas, Pemakaian, Provider GSM); nama unik per grup; aktif/nonaktif; urutan
  - perubahan langsung berlaku di form Data Kegiatan (dropdown dibaca dari DB setiap render)
- [x] Perbaikan inti: `render_error()` kini mengirim `http_response_code()` (sebelumnya halaman 403/419/422 dikirim dengan status 200)
- [x] Routing: `index.php` tambah route `users`, `instansi`, `master`; sidebar `Pengguna`, `Instansi`, `Master Form` aktif (ready); dashboard menandai modul batch 4 = Selesai (8 modul Selesai)
- [x] Zona tampilan: CSS `.checkbox-grid`, `.checkbox-item`, `.inline-edit/.inline-input` (form edit inline di tabel master)
- [x] Uji lokal (PHP 8.5 + MySQL 5.7, 4 akun contoh):
  - halaman pengguna: superadmin 200 (4 user), admin 200 (3 user), staff 200 (3 user, tombol "+ Tambah Petugas"), petugas 403
  - instansi & master: superadmin 200, admin/staff/petugas 403
  - admin tambah staff / petugas → 302 sukses; admin coba buat superadmin → 422 "Anda tidak berhak membuat user dengan role ini." (role tidak dibuat)
  - admin buka edit superadmin → 403; staff buka edit siapa pun → 403; superadmin edit admin → 200
  - admin ubah staff (nonaktifkan) → 302; admin hapus staff → 302; user baru (staff/petugas) tersimpan dengan instansi `teluknaga_amr`
  - superadmin buat instansi baru `serang_amr` (`lisnatel_laporan_serang`) → 302; tabel `lisnatel_laporan_serang_pelanggans/_data_kegiatans/_kegiatans` terbentuk; instansi tampil di daftar & dropdown login
  - edit instansi ubah nama/urutan → 302; prefix/kode duplikat → 422 dengan pesan per-field
  - hapus instansi kosong → 302 (terhapus); hapus instansi yang sedang aktif (subsistem login) → ditolak dengan pesan; hapus instansi yang punya data pelanggan/kegiatan → blocker `Instansi::delete()` (instansi berdata tidak dihapus)
  - master: tambah jenis `Ganti Segel` → tampil di dropdown form kegiatan; duplikat nama → ditolak; ubah nama/urutan → tersimpan; hapus → kembali 12 jenis
  - master opsi: tambah `BOX Rusak` di grup `kondisi_box` → tampil di form kegiatan; grup tak dikenal → ditolak; hapus → bersih
  - seluruh data uji (user/instansi/jenis/opsi) dihapus kembali dari DB lokal; 4 akun contoh tersisa
  - lint seluruh file PHP: OK

### File utama batch 4
- `app/Users.php`
- `app/controllers/UserController.php`, `app/controllers/InstansiController.php`, `app/controllers/MasterController.php`
- `views/users/index.php`, `views/users/form.php`, `views/instansi/index.php`, `views/instansi/form.php`, `views/master/index.php`
- Diperbarui: `index.php`, `app/Navigation.php`, `app/View.php` (status HTTP pada `render_error`), `views/dashboard/index.php`, `assets/css/app.css`

### Route baru (web)
| Route | Keterangan |
|---|---|
| `index.php?r=users` | daftar pengguna + filter `q`, `role`, `instansi`, `page` |
| `index.php?r=users&aksi=create` | GET form tambah / POST simpan pengguna baru |
| `index.php?r=users&aksi=edit&id=N` | GET form ubah / POST simpan perubahan |
| `index.php?r=users&aksi=delete` | POST hapus pengguna (field `id`) |
| `index.php?r=instansi` | daftar instansi/subsistem + statistik |
| `index.php?r=instansi&aksi=create` | GET form tambah / POST simpan instansi (auto-create tabel) |
| `index.php?r=instansi&aksi=edit&id=N` | GET form ubah / POST simpan perubahan |
| `index.php?r=instansi&aksi=delete` | POST hapus instansi (ditolak bila sedang aktif/berdata) |
| `index.php?r=master` | tab jenis kegiatan (default) |
| `index.php?r=master&tab=opsi` | tab opsi dropdown form |
| `index.php?r=master` (POST `aksi=jenis_add\|jenis_update\|jenis_delete\|opsi_add\|opsi_update\|opsi_delete`) | simpan perubahan master |

### Catatan implementasi batch 4
- Jenis kegiatan & opsi dropdown disimpan di DB (`jenis_kegiatan`, `form_options`) sehingga API batch 5 tinggal membaca tabel yang sama.
- Menghapus jenis/opsi tidak memengaruhi data kegiatan lama (kolom menyimpan nama teks, bukan foreign key).
- Instansi baru otomatis punya tabel kosong; untuk memindahkan data lama ke instansi/prefix baru, gunakan dump SQL sesuai `design.md` §Migrasi.

## Batch 5 — API v1 untuk aplikasi Android ✅ (selesai)

- [x] `app/Api.php` — inti API:
  - `boot()`: CORS (`Access-Control-Allow-Origin: *`, header/method yang diizinkan), preflight `OPTIONS` → 204, exception handler & shutdown handler yang selalu mengembalikan JSON (500)
  - `ok()/fail()`: format seragam `{"success":true|false,"message":...,"data"|"errors":...}` + kode status HTTP
  - `method()`: dukungan override method (`X-HTTP-Method-Override`, field `_method` untuk multipart)
  - `input()/param()`: baca JSON body / form / query
  - `bearer()/authenticate()`: validasi token hash SHA-256 di `api_tokens` (revoked/expired), user aktif, instansi token; `last_used_at` dibatasi 1× per 60 detik
  - `requirePermission()`: matriks `Acl` yang sama dengan web
  - `instansi()`: default instansi token; superadmin boleh `instansi_code`/`instansi_id`; role lain terikat token (403)
  - `createToken()/revokeToken()`: token 64 hex, masa berlaku 30 hari (config `api.token_ttl_days`), nama perangkat
  - `decoratePelanggan()` (tarif/daya), `decorateKegiatan()` (peta `foto` path + `foto_url`), `normalizeHapusFoto()`, `instansiPayload()`, `userPayload()`
- [x] `app/controllers/ApiController.php` — 19 aksi endpoint memakai logika bisnis web yang sama:
  - `instansi` (publik), `login` (email+password+instansi → token; pesan 401 vs 403 bila instansi tidak diizinkan), `logout`, `me` (profil + instansi_list + permissions)
  - `jenis_kegiatan`, `form_options` (7 grup)
  - `pelanggan`: GET list/cari (`q`, `page`, `per_page` ≤200, `since` untuk sinkronisasi incremental termasuk `deleted_at`, `include_deleted`), POST (201), PUT/PATCH **parsial** (gabung data lama), DELETE (soft)
  - `pelanggan_detail`: `id_pelanggan` atau `id`
  - `kegiatan`: GET list (filter `q`, `jenis`, `dari`, `sampai`, `petugas`, `id_pelanggan`), POST (JSON atau multipart dengan foto inline), PUT/PATCH **parsial** + `hapus_foto[]`, DELETE (soft)
  - `kegiatan_detail`: detail + snapshot `pelanggan` + `foto`/`foto_url`
  - `upload_foto`: multipart `file`/`foto` atau JSON `file_base64` (data URL), simpan lewat `Upload::store()` (format path & nama file lama), hapus foto lama
  - `foto`: layani gambar berizin (Bearer/`access_token`), 401 tanpa token
  - `dashboard`: ringkasan statistik + 10 kegiatan terbaru
  - `export_pelanggan`, `export_kegiatan`, `import_pelanggan` memakai `ExportCsv`/`ImportCsv` yang sama dengan web
- [x] `api/v1/*.php` — 16 file tipis per endpoint + `_bootstrap.php` (diblokir HTTP; `Api::boot()`)
- [x] Perbaikan inti:
  - `Upload::store()` fallback `copy()+unlink()` bila `rename()` gagal pada file sementara (upload base64 API)
  - `router.php`: path `/api/` yang tidak dikenal → JSON 404 (sebelumnya jatuh ke redirect login web)
  - `Api::decorateKegiatan()`/list kegiatan mengembalikan `foto` sebagai objek `{}` (bukan array `[]`) bila kosong
- [x] Dokumentasi: `docs/API.md` ditulis lengkap (19 endpoint, parameter, contoh request/response, kode error, matriks izin, alur Android + contoh sinkronisasi `since`, uji cURL)
- [x] Dashboard: teks status modul diperbarui Batch 1–5 + API v1
- [x] Uji lokal (PHP 8.5 + MySQL 5.7, curl):
  - `GET instansi.php` → 4 instansi (publik, 200); `me.php` tanpa token → 401 JSON
  - `POST login.php` (JSON) → token; `me.php` → user + permissions; login password salah → 401; login instansi tidak diizinkan → 403; login GET → 405
  - `jenis_kegiatan` 12 item; `form_options` 7 grup (9/3/2/2/4/2/3 opsi); `dashboard` total pelanggan 9, kegiatan 1
  - `pelanggan` GET 9 item (per_page 3 → 3), detail by `id_pelanggan` OK (`tarif B2`, `daya 16500`); POST 201 id 6012; duplikat `id_pelanggan` → 422; PUT parsial (hanya `alamat`) → nama/nilai lain tetap; update via `_method=PUT` form OK; PUT id tak ada → 404; DELETE 200; detail setelah hapus → 404; `since=2026-12-16 00:00:00&include_deleted=1` → 10 baris termasuk yang `deleted_at` terisi
  - `kegiatan` POST validasi kondisional: `Ganti Modem` tanpa field modem → 422 (3 error); POST valid → 201 id 3 (snapshot pelanggan OK, `tegangan_r` "229,5"→229.5, `total` 1534.5); detail OK; PUT parsial (kesimpulan/arus_s/kondisi_box) → field lain tetap; `hapus_foto:["foto_kwh"]` → foto kosong; POST multipart dengan `foto_mcb` inline → 201 + foto tersimpan; `upload_foto` JSON `file_base64` (data URL) → OK; DELETE kegiatan → 200, detail → 404
  - `upload_foto` multipart (`foto_kwh`) → path `data_kegiatans/2026 12/546401377028/2026-12-16 11.36.54/Oh7vOsDaBiAjRI0m.jpeg`; `foto.php` Bearer → 200 image/jpeg identik dengan file asli (385 B); via `access_token` → 200; tanpa token → 401; kolom tidak valid → 422; file non-gambar → 422
  - Matriks role: petugas → view pelanggan 200, create pelanggan 403, delete pelanggan 403, export pelanggan 403, import 403, export kegiatan 200, PUT kegiatan 200, DELETE kegiatan 403; staff → create pelanggan 201, delete 403; admin → export pelanggan 200
  - Override instansi: superadmin `instansi_code=cikupa_amr` → 200 (total 0, instansi `cikupa_amr`); admin → 403; admin `instansi_code` sama → 200
  - Token invalid → 401; logout → token berikutnya 401 "Token sudah dicabut"; OPTIONS preflight → 204 + Allow-Methods; endpoint tak dikenal `/api/v1/nope.php` → JSON 404; `_bootstrap.php` → 404
  - Export kegiatan via API → CSV 64 kolom diawali BOM, 3 baris (2 kegiatan); export pelanggan `q=PELANGGAN IMPORT` → 1 baris data; import via API (CSV contoh 1 baris) → total 1, inserted 1; import file bukan CSV → 422 pesan header
  - Data uji API (pelanggan 999000111222/777000111/555000111222, kegiatan id 3–4, semua token, foto uji) dihapus kembali; DB kembali 9 pelanggan, 2 kegiatan, 0 token
  - lint seluruh file PHP (termasuk `api/v1/*.php`): ALL PHP LINT OK

### File utama batch 5
- `app/Api.php`, `app/controllers/ApiController.php`
- `api/v1/_bootstrap.php` + 16 endpoint: `instansi.php`, `login.php`, `logout.php`, `me.php`, `jenis_kegiatan.php`, `form_options.php`, `pelanggan.php`, `pelanggan_detail.php`, `kegiatan.php`, `kegiatan_detail.php`, `upload_foto.php`, `foto.php`, `dashboard.php`, `export_pelanggan.php`, `export_kegiatan.php`, `import_pelanggan.php`
- `docs/API.md` (baru)
- Diperbarui: `app/Upload.php`, `router.php`, `views/dashboard/index.php`, `design.md`, `readme.md`, `docs/SISTEM.md`, `docs/README.md`

### Catatan implementasi batch 5
- Token mentah hanya ditampilkan sekali saat login; DB menyimpan hash SHA-256 sehingga token tidak bisa direkonstruksi dari database.
- `instansi_list` di respons login memakai daftar instansi aktif yang boleh diakses user (sama dengan dropdown web).
- Update parsial API: field yang tidak ada di body tidak berubah; field yang dikirim kosong (`""`) dikosongkan.
- `since` sinkronisasi memakai `updated_at`/`created_at`/`deleted_at`; aplikasi Android disarankan menyimpan `server_time` dari respons sebagai `since` berikutnya.
- Format path & nama foto API identik dengan web karena memakai `Upload::store()`; kolom `foto_*` menyimpan path relatif tanpa `uploads/`.

## Batch 6 — Migrasi data lama + uji end-to-end + dokumentasi final ✅ (selesai)

**Tujuan:** memindahkan data aplikasi lama dari dump SQL ke database tunggal, menguji seluruh alur end-to-end, dan menutup dokumentasi.

### Yang dikerjakan
- Menulis pembaca dump `app/LegacyDump.php`:
  - `LegacyDump::parse()` membaca `USE`, `CREATE TABLE` (nama tabel + daftar kolom), dan seluruh blok `INSERT` (satu atau banyak baris; baris bisa multi-baris di file).
  - Mendeteksi dua format `VALUES`: SQL standar `('a','b'),('c','d')` (termasuk escape `''` dan `\'`, `NULL`, angka) dan format hasil edit `('a''b''c')` tanpa koma (bagian "data dipertahankan" di `database-2026-09-26_edited.sql`).
  - `LegacyDump::align($kolom, $nilai)` menjajarkan baris yang hanya memuat sebagian kolom ke skema tabel dengan DP (skor tipe/kategori kolom: datetime→`*_at`, path foto→`foto_*`, `$2y$`→password, email, avatar, 12 digit→`id_pelanggan`/`nomor_meter`, 15 digit→`gsm`, 18 digit→`nomor_modem`, `TARIF/DAYA`→`tarif_daya`, `BA …`→`no_ba`, nama master jenis→`kegiatan_jenis`, kode kondisi box/meter/SR/shuntrip/pembatas/pemakaian, error `±0,xxx`, segel/door code).
- Menulis tool migrasi `tools/migrate_legacy.php` (CLI):
  - Pindah `pelanggans` → `{prefix}_pelanggans`, `data_kegiatans` → `{prefix}_data_kegiatans`, `kegiatans` (jenis) → `{prefix}_kegiatans` (`jenis`→`nama`), `users` → `users` + `user_instansi`.
  - Pemetaan instansi → database lama di dump otomatis dari `prefix_tabel` (cocok persis, variasi ejaan `_assessment/_assesent`, akhiran `asses*`); bisa dipaksa `--dari-db=`.
  - Sumber data: `--baca=auto|retained|db|semua`; blok "data dipertahankan" (di bawah `USE mysql;`, kepemilikan ambigu) wajib migrasi satu instansi (`--instansi=`), ditolak untuk `--semua` bila tidak ada data per-DB.
  - Idempoten: pelanggan/users/jenis diperbarui per kunci alami; kegiatan di-dedupe pada `(id_pelanggan, created_at, no_ba, kegiatan_jenis)`; jenis kegiatan yang belum ada di master ditambahkan otomatis.
  - `role_id` ditentukan dari nama/email (superadmin/admin/staff/petugas; fallback `--role-default`), hash bcrypt lama dipertahankan, `user_instansi` diisi untuk non-superadmin.
  - Laporan per tabel (total/baru/diperbarui/dilewati/gagal), ringkasan akhir, cek ketersediaan file foto dirujuk di `uploads/`; opsi `--dry-run`, `--only=`, `--no-update`, `--restore`, `--limit=`, `--verbose`, `--force`.
- Menguji pada database terpisah `lisnatel_mig_test` (install → migrasi → ulang → idempoten):
  - Dump `database-2026-09-26_edited.sql` (bagian retained): 10 pelanggan, 10 kegiatan, 10 jenis, 10 users masuk; pemetaan kolom benar (mis. `pintu_luar_atas/bawah` = 00700/00201, `ratio_ct` 40/5, `error_kwh` +0,098, `petugas` Abdul Jawad, `kegiatan_jenis` Pemeriksaan → `kegiatan_id` 10).
  - Dump SQL standar buatan (2 DB, 2 pelanggan, kegiatan dengan `''` escape, jenis baru) via `--semua --baca=db`: semua masuk ke instansi yang benar; `cikupa_assessment` & `banter_amr` tidak lagi salah ambil data.
- Uji end-to-end di server kedua (:18082) dengan DB hasil migrasi:
  - Web: login superadmin & admin hasil migrasi (password lama di-set), dashboard, daftar pelanggan/kegiatan (data lama tampil), cek pelanggan AJAX, input kegiatan baru + 2 foto (jpeg & png) → tersimpan dengan path format lama, foto dilayani hanya untuk user login; import CSV `import_data_pelanggan_terbaru.csv` (9 baris non-kosong → 9 baru); export pelanggan (19 kolom) & kegiatan range 2026-09 (64 kolom, nilai hasil migrasi benar); laporan; users; instansi; master; admin ditolak di `master` (403).
  - API: login users hasil migrasi (petugas Abdul Jawad) → token; daftar & `since` pelanggan; daftar kegiatan; create kegiatan (201); `upload_foto` base64 & multipart → `path`/`url`; foto via Bearer & `?access_token=`; login superadmin → export CSV (64 & 19 kolom) via API; logout → token 401.
- Membersihkan artefak uji (foto uji di `uploads/`, data uji DB tersendiri), lalu memperbarui dokumentasi final.

### File utama batch 6
- `app/LegacyDump.php` (baru)
- `tools/migrate_legacy.php` (baru)
- Diperbarui: `design.md` (§3.3 konsolidasi data lama sesuai implementasi + koreksi nama tabel `{prefix}_pelanggans`/`{prefix}_data_kegiatans`/`{prefix}_kegiatans`, roadmap Batch 6 ✅), `docs/SISTEM.md` (status Batch 6, modul 12 ✅, §2.9 alur migrasi, relasi & komponen teknis), `readme.md` (§8a migrasi, roadmap ✅, tabel dokumentasi), `docs/README.md`, `progress.md`.

### Catatan implementasi batch 6
- Dump `database-2026-09-26_edited.sql` adalah hasil edit: skema 8 database (4 backup + 4 live + mysql) + bagian "Data dipertahankan: maksimal 10 baris terakhir per tabel" setelah `USE mysql;`. Barisnya BUKAN SQL valid: tidak ada daftar kolom, pemisah field `''` tanpa koma, kolom auto-increment & NULL dihilangkan sehingga jumlah field bervariasi (3–52 dari 79/22/11 kolom).
- Nama database `lisnatel_laporan_cikupa_assessment` di dump berbeda dari seed (`lisnatel_laporan_cikupaassesent`) → pencocokan prefix dinormalisasi (Levenshtein ≤ 2).
- File foto tidak ada di dump; path relatif di kolom `foto_*` dipakai apa adanya sehingga begitu folder foto lama disalin ke `uploads/`, foto langsung tampil di web & API.
- Tabel `users` lama punya `email_verified_at`, `remember_token`, `settings` yang tidak ada di skema baru → diabaikan saat migrasi.
- Uji E2E memakai database `lisnatel_mig_test` & server :18082 agar database pengembangan `lisnatel_single` (:18080) tidak berubah.

---
## Batch berikutnya (menunggu konfirmasi)

- [x] ~~**Batch 2**: CRUD pelanggan, form kegiatan lengkap + upload foto (format path lama), dashboard statistik lengkap~~ ✅
- [x] ~~**Batch 3**: Import CSV pelanggan (upsert), export pelanggan, export kegiatan range tanggal (+ log import)~~ ✅
- [x] ~~**Batch 4**: Manajemen user (per role), master instansi (superadmin), master jenis kegiatan/opsi form~~ ✅
- [x] ~~**Batch 5**: API v1 lengkap + token Bearer + dokumentasi API (docs/API.md)~~ ✅
- [x] ~~**Batch 6**: Migrasi data legacy dari dump SQL + uji end-to-end + dokumentasi final~~ ✅

---

## Catatan teknis

- Referensi struktur tabel: `data_kegiatans` (79 kolom di database live, 75 kolom di backup) dan `pelanggans` (22 kolom). Kolom baru `instansi_id` ditambahkan di setiap tabel per-instansi; kolom `kegiatans` lama dipertahankan sebagai master kategori per-instansi.
- Format path foto dipertahankan: `data_kegiatans/{YYYY} {M}/{id_pelanggan}/{YYYY-MM-DD HH.MM.SS}/{random16}.jpeg` (disimpan tanpa prefix `uploads/`, sama seperti dump lama).
- Tabel laporan memakai nama lama sebagai prefix per instansi: `lisnatel_laporan`, `lisnatel_laporan_cikupa`, `lisnatel_laporan_cikupaassesent`, `lisnatel_laporan_bantenutara`, dengan akhiran `_pelanggans` / `_data_kegiatans` / `_kegiatans`.
- Database default: `lisnatel_single` (dapat diubah lewat `config/config.local.php` atau env `DB_NAME`/`DB_USER`/`DB_PASS`/`DB_PORT`).
- Kompatibilitas: PHP ≥ 7.4 (diuji pada PHP 8.3–8.5), MySQL ≥ 5.7 / MariaDB ≥ 10.3.

# Dokumentasi API v1 — AMR dan Assessment Lisna

API JSON untuk aplikasi Android (dan integrasi lain). Dibangun dengan **PHP native** di folder `api/v1/`, memakai database yang sama dengan web (`lisnatel_single`) sehingga data yang diinput lewat web/API langsung sinkron.

Status: **Batch 5 — selesai (aktif)**.

---

## 1. Ringkasan

| Item | Nilai |
|---|---|
| Base URL | `https://{host}/{folder-aplikasi}/api/v1/` (lokal: `http://localhost:8080/api/v1/`) |
| Format | JSON UTF-8 (`Content-Type: application/json; charset=utf-8`) |
| Autentikasi | `Authorization: Bearer <token>` (token dari `POST login.php`) |
| CORS | `Access-Control-Allow-Origin: *`, preflight `OPTIONS` dijawab `204` |
| Upload | `multipart/form-data` (foto, CSV) **atau** JSON `file_base64` (foto) |
| Zona waktu | Semua tanggal/waktu `YYYY-MM-DD HH:MM:SS` zona `Asia/Jakarta` |

### Format respons

Sukses:
```json
{
  "success": true,
  "message": "Daftar pelanggan.",
  "data": { "items": [], "total": 9, "page": 1, "pages": 1, "per_page": 25 }
}
```

Gagal:
```json
{
  "success": false,
  "message": "Validasi gagal.",
  "errors": { "id_pelanggan": "ID Pelanggan wajib diisi." }
}
```

`errors` selalu objek (bisa `{}` bila tidak ada error per-field).

### Kode status HTTP

| Kode | Arti |
|---|---|
| 200 | OK |
| 201 | Dibuat (create) |
| 400 | Request/upload rusak |
| 401 | Token tidak ada / tidak valid / kedaluwarsa / dicabut; kredensial login salah |
| 403 | Tidak berhak (role/izin) atau token terikat instansi lain / akun tidak aktif |
| 404 | Data/instansi/endpoint tidak ditemukan |
| 405 | Method HTTP salah |
| 422 | Validasi gagal (detail di `errors`) |
| 500 | Kesalahan server |

---

## 2. Autentikasi & token

1. **`GET instansi.php`** (publik) → daftar subsistem aktif untuk dropdown login.
2. **`POST login.php`** dengan email + password + `instansi_code` (atau `instansi_id`) → mengembalikan **token Bearer**.
3. Token dikirim di setiap request berikutnya:
   ```
   Authorization: Bearer 6f6244029b6f4c0f...
   ```
4. **`POST logout.php`** mencabut token (kolom `revoked_at` diisi); token yang dicabut langsung `401`.
5. Token disimpan di tabel `api_tokens` sebagai **hash SHA-256** (token mentah hanya dikirim sekali saat login), berlaku **30 hari** (`config api.token_ttl_days`), terikat pada user + instansi (scope).
6. Untuk klien yang tidak bisa memasang header (mis. library gambar Android / unduhan browser), token boleh dikirim lewat query `?access_token=<token>`.

### Aturan scope instansi
- Token login terikat pada **satu instansi**. Semua endpoint data memakai instansi token secara default.
- **Superadmin** boleh menyasar instansi lain dengan menambah `instansi_code=<kode>` (atau `instansi_id=<id>`) di query/body pada endpoint data.
- Role lain yang mengirim `instansi_code` berbeda dari instansi token → `403`.

### Metode HTTP untuk klien sederhana
Bila klien hanya mendukung `GET`/`POST` (mis. beberapa HTTP client Android), gunakan override:
- header `X-HTTP-Method-Override: PUT` (atau `DELETE`/`PATCH`), atau
- field `_method=PUT` pada body `POST` (multipart/form/urlencoded).

---

## 3. Daftar endpoint

| Method | Endpoint | Fungsi | Izin |
|---|---|---|---|
| GET | `instansi.php` | daftar subsistem/instansi aktif | publik |
| POST | `login.php` | login → token Bearer | publik |
| POST | `logout.php` | cabut token aktif | semua |
| GET | `me.php` | profil user, instansi token, daftar instansi, izin | semua |
| GET | `jenis_kegiatan.php` | master jenis kegiatan aktif | semua |
| GET | `form_options.php` | opsi dropdown form per grup | semua |
| GET | `pelanggan.php` | daftar/cari pelanggan (paginasi) | `pelanggan.view` |
| POST | `pelanggan.php` | tambah pelanggan | `pelanggan.create` |
| PUT/PATCH | `pelanggan.php` | ubah pelanggan (parsial) | `pelanggan.update` |
| DELETE | `pelanggan.php` | hapus (soft) pelanggan | `pelanggan.delete` |
| GET | `pelanggan_detail.php` | detail 1 pelanggan (tombol Cek) | `pelanggan.view` |
| GET | `kegiatan.php` | daftar kegiatan (filter lengkap) | `kegiatan.view` |
| POST | `kegiatan.php` | buat kegiatan (JSON/multipart, foto opsional) | `kegiatan.create` |
| PUT/PATCH | `kegiatan.php` | ubah kegiatan (parsial, `hapus_foto`) | `kegiatan.update` |
| DELETE | `kegiatan.php` | hapus (soft) kegiatan | `kegiatan.delete` |
| GET | `kegiatan_detail.php` | detail kegiatan + snapshot pelanggan + foto | `kegiatan.view` |
| POST | `upload_foto.php` | unggah 1 foto kegiatan (multipart/base64) | `kegiatan.upload_foto` |
| GET | `foto.php` | layani berkas foto kegiatan berizin | `kegiatan.view` |
| GET | `dashboard.php` | ringkasan statistik instansi | `dashboard.view` |
| GET | `export_pelanggan.php` | unduh CSV pelanggan 19 kolom | `pelanggan.export` |
| GET | `export_kegiatan.php` | unduh CSV kegiatan 64 kolom (range tanggal) | `kegiatan.export` |
| POST | `import_pelanggan.php` | import CSV pelanggan (upsert) | `pelanggan.import` |

Endpoint lain di `/api/` yang tidak ada → JSON `404`. File internal `_bootstrap.php` diblokir (`404`).

### Matriks izin per role

| Izin | superadmin | admin | staff | petugas |
|---|---|---|---|---|
| Lihat pelanggan/kegiatan/dashboard, jenis kegiatan, form options, foto | ✅ | ✅ | ✅ | ✅ |
| Tambah/ubah pelanggan | ✅ | ✅ | ✅ | ❌ |
| Hapus pelanggan | ✅ | ✅ | ❌ | ❌ |
| Import pelanggan (CSV) | ✅ | ✅ | ✅ | ❌ |
| Export pelanggan (CSV) | ✅ | ✅ | ✅ | ❌ |
| Tambah/ubah kegiatan + upload foto | ✅ | ✅ | ✅ | ✅ |
| Hapus kegiatan | ✅ | ✅ | ✅ | ❌ |
| Export kegiatan (CSV) | ✅ | ✅ | ✅ | ✅ |

---

## 4. Endpoint publik

### 4.1 `GET instansi.php`

Daftar instansi/subsistem **aktif** untuk dropdown login.

```bash
curl http://localhost:8080/api/v1/instansi.php
```
```json
{
  "success": true,
  "message": "Daftar instansi aktif.",
  "data": [
    { "id": 1, "kode": "teluknaga_amr", "nama": "Teluk Naga AMR", "jenis": "AMR",
      "direktori_upload": "data_kegiatans", "keterangan": "Subsistem AMR Teluk Naga (lisnatel_laporan)" }
  ]
}
```

### 4.2 `POST login.php`

Body JSON / form: `email`, `password`, dan `instansi_code` (atau `instansi_id`); opsional `device_name` (disimpan sebagai nama token).

```bash
curl -X POST http://localhost:8080/api/v1/login.php \
  -H 'Content-Type: application/json' \
  -d '{"email":"petugas@lisna.test","password":"Petugas@2026","instansi_code":"teluknaga_amr","device_name":"Samsung A52"}'
```
```json
{
  "success": true,
  "message": "Login berhasil.",
  "data": {
    "token": "c8aaeb90…f103cc0ea",
    "token_type": "Bearer",
    "expires_at": "2027-01-15 11:35:38",
    "user": { "id": 4, "name": "Petugas Lapangan", "email": "petugas@lisna.test", "role": "petugas", "role_label": "Petugas Lapangan" },
    "instansi": { "id": 1, "kode": "teluknaga_amr", "nama": "Teluk Naga AMR", "jenis": "AMR", "direktori_upload": "data_kegiatans", "keterangan": "…" },
    "instansi_list": [ { "id": 1, "kode": "teluknaga_amr", "nama": "Teluk Naga AMR", "…": "…" } ]
  }
}
```

Error:
- `422` — email/password kosong atau instansi belum dipilih
- `404` — instansi tidak ditemukan/nonaktif
- `401` `{"message":"Email atau password salah."}` — kredensial salah / akun nonaktif
- `403` `{"message":"Akun Anda tidak memiliki akses ke instansi/subsistem ini."}` — kredensial benar tetapi instansi tidak diizinkan untuk user

---

## 5. Endpoint terautentikasi (umum)

### 5.1 `POST logout.php`
Mencabut token yang dipakai. Respons `{"success":true,"message":"Logout berhasil.","data":null}`.

### 5.2 `GET me.php`
Profil user + instansi token + daftar instansi yang boleh diakses + `permissions` (daftar izin role, untuk menyembunyikan tombol di aplikasi).

```json
{
  "success": true,
  "message": "Profil pengguna.",
  "data": {
    "user": { "id": 4, "name": "Petugas Lapangan", "email": "petugas@lisna.test", "role": "petugas", "role_label": "Petugas Lapangan" },
    "instansi": { "id": 1, "kode": "teluknaga_amr", "nama": "Teluk Naga AMR", "jenis": "AMR" },
    "instansi_list": [ … ],
    "token": { "nama": "Samsung A52", "expires_at": "2027-01-15 11:35:38", "last_used_at": "2026-12-16 11:36:54" },
    "permissions": ["pelanggan.view","kegiatan.view","kegiatan.create","kegiatan.update","kegiatan.export","kegiatan.upload_foto"]
  }
}
```

### 5.3 `GET jenis_kegiatan.php`
Master jenis kegiatan aktif (sumber dropdown **Pilih Jenis Kegiatan**):
```json
{ "success": true, "message": "Daftar jenis kegiatan.",
  "data": [ { "id": 1, "nama": "Ganti Modem" }, { "id": 2, "nama": "Ganti kWh Meter" } ] }
```

### 5.4 `GET form_options.php`
Semua grup opsi dropdown form (sumber dropdown Kondisi Box/Meter/SR, Shuntrip, Pembatas, Pemakaian, Provider GSM):
```json
{ "success": true, "message": "Opsi dropdown form.",
  "data": [
    { "grup": "kondisi_box", "label": "Kondisi Box", "options": [ { "id": 1, "nama": "Baik" } ] },
    { "grup": "kondisi_meter", "label": "Kondisi Meter", "options": [] },
    { "grup": "kondisi_sr", "label": "Kondisi SR", "options": [] },
    { "grup": "shuntrip", "label": "Shuntrip", "options": [] },
    { "grup": "pembatas", "label": "Pembatas", "options": [] },
    { "grup": "pemakaian", "label": "Pemakaian", "options": [] },
    { "grup": "provider", "label": "Provider GSM", "options": [] }
  ] }
```

### 5.5 `GET dashboard.php`
Ringkasan statistik instansi token: jumlah pelanggan, kegiatan (total, bulan ini, hari ini), rekap per jenis kegiatan, 10 kegiatan terbaru.

---

## 6. Pelanggan

### 6.1 `GET pelanggan.php` — daftar/cari & sinkronisasi

Query parameter:

| Param | Default | Keterangan |
|---|---|---|
| `q` | – | cari di ID pelanggan, nama, alamat, no meter, no modem, GSM |
| `page` | 1 | halaman |
| `per_page` | 25 | 1–200 |
| `since` | – | `YYYY-MM-DD HH:MM:SS` → hanya pelanggan yang `updated_at`/`created_at`/`deleted_at` ≥ waktu tsb (untuk sinkronisasi incremental, termasuk yang dihapus) |
| `include_deleted` | 0 | `1` = sertakan pelanggan soft-delete (kolom `deleted_at` terisi) |
| `instansi_code` | – | override instansi (superadmin) |

Setiap item berisi seluruh kolom tabel pelanggan + turunan `tarif` dan `daya` (dipecah dari `tarif_daya`).

```bash
curl -H "Authorization: Bearer $TOKEN" \
  "http://localhost:8080/api/v1/pelanggan.php?q=AJAN&per_page=10"
```
```json
{
  "success": true,
  "message": "Daftar pelanggan.",
  "data": {
    "items": [
      { "id": 1, "id_pelanggan": "546401377028", "nama": "AJAN B OTANG", "alamat": "KP KAWARON ILIR",
        "nomor_meter": "24331744805", "merk_meter": "WASION", "type_meter": "AMETER300",
        "gsm": "0859199852930", "provider": "XL", "nomor_modem": "866496078405589",
        "tarif_daya": "B2/16500", "tarif": "B2", "daya": "16500",
        "berkas": "isi", "nomor_box": "B-01", "nomor_urut": "1", "kode_box": "007", "nomor_map": "M-01",
        "updated_at": "2026-12-16 11:09:13", "deleted_at": null }
    ],
    "total": 1, "page": 1, "pages": 1, "per_page": 10,
    "instansi": { "id": 1, "kode": "teluknaga_amr", "nama": "Teluk Naga AMR", "jenis": "AMR" },
    "server_time": "2026-12-16 12:00:00"
  }
}
```

**Sinkronisasi incremental (disarankan untuk mode offline Android):**
1. Saat sinkron pertama: `GET pelanggan.php?per_page=200&page=1..N` (atau `since=2000-01-01 00:00:00`).
2. Sinkron berikutnya: `GET pelanggan.php?since=<server_time terakhir>&per_page=200&page=1..N`.
3. Item dengan `deleted_at != null` → hapus dari database lokal aplikasi.
4. Simpan `server_time` dari respons sebagai `since` berikutnya.

### 6.2 `GET pelanggan_detail.php` — detail (tombol Cek)
Parameter: `id_pelanggan=<ID>` atau `id=<id DB>`. Tidak ada/terhapus → `404`.
```bash
curl -H "Authorization: Bearer $TOKEN" \
  "http://localhost:8080/api/v1/pelanggan_detail.php?id_pelanggan=546401377028"
```

### 6.3 `POST pelanggan.php` — tambah pelanggan

Field (semua string; `id_pelanggan` & `nama` wajib):

| Field | Keterangan |
|---|---|
| `id_pelanggan` | ID pelanggan (unik per instansi) |
| `nama` | nama pelanggan (wajib) |
| `alamat` | alamat |
| `nomor_meter`, `merk_meter`, `type_meter` | data meter |
| `gsm`, `provider` | nomor & provider GSM |
| `nomor_modem`, `merk_modem`, `type_modem` | data modem/comm device |
| `tarif_daya` | gabungan `B2/16500` — atau kirim `tarif` + `daya` terpisah (`"B2"`, `"16500"`) |
| `berkas` (alias `data_box`), `nomor_box`, `nomor_urut`, `kode_box`, `nomor_map` | data box/berkas |

```bash
curl -X POST http://localhost:8080/api/v1/pelanggan.php \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"id_pelanggan":"999000111222","nama":"PELANGGAN BARU","alamat":"JL. UJI","tarif":"B2","daya":"23000"}'
```
Sukses `201` dengan `data` = pelanggan tersimpan (termasuk `id`, `tarif`, `daya`). Error validasi `422`, mis. `{"id_pelanggan":"ID Pelanggan sudah terdaftar di instansi ini."}`.

### 6.4 `PUT/PATCH pelanggan.php` — ubah pelanggan (parsial)
Body wajib `id` (id DB). Hanya field yang dikirim yang diubah; field lain mempertahankan nilai lama. Validasi `id_pelanggan` unik mengabaikan record sendiri. `404` bila tidak ada, `422` bila validasi gagal.

```bash
curl -X PUT http://localhost:8080/api/v1/pelanggan.php \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"id":6012,"alamat":"JL. UBAH API"}'
```
Klien tanpa PUT: `POST pelanggan.php` dengan `_method=PUT` (form) atau header `X-HTTP-Method-Override: PUT`.

### 6.5 `DELETE pelanggan.php` — hapus (soft)
`id` lewat query `?id=6012` atau body. Role: superadmin/admin (`403` untuk staff/petugas). Respons `{"success":true,"message":"Pelanggan dihapus.","data":{"id":6012}}`; `404` bila tidak ada.

---

## 7. Kegiatan

### 7.1 Field data kegiatan

`POST`/`PUT kegiatan.php` menerima field berikut (semua opsional kecuali yang ditandai; nilai kosong = `null`):

**Relasi & umum**
| Field | Keterangan |
|---|---|
| `id_pelanggan` | **wajib** — harus ada di daftar pelanggan instansi (snapshot nama/alamat/meter/modem, dst. disalin otomatis) |
| `kegiatan_id` | **wajib salah satu** — id dari `jenis_kegiatan.php` (atau `kegiatan_jenis` = nama jenis) |
| `kegiatan_jenis` | nama jenis (boleh dikirim langsung; bila `kegiatan_id` ada, nama diambil dari master) |
| `petugas` | nama petugas (default: nama akun token saat create; update tanpa nilai = nilai lama) |
| `no_ba` | nomor berita acara |
| `data_sesudah` | data sesudah |
| `koordinat` | GPS `"lat,lng"` (alias `lokasi`, `gps`) — divalidasi rentang −90..90 / −180..180 |

**Field kondisional** (wajib bila jenis kegiatan mengandung kata kunci):
| Jenis (kata kunci) | Field wajib |
|---|---|
| `ganti modem` / `pasang modem` | `nomor_modem_baru`, `merk_modem_baru`, `type_modem_baru` |
| `ganti gsm` / `pasang gsm` | `provider_baru`, `gsm_baru` (6–20 digit, boleh `+ - spasi`) |
| `segel` | `segel_lama`, `segel_baru` |

**Kondisi & pengukuran**
| Field | Tipe |
|---|---|
| `kondisi_box`, `kondisi_meter`, `kondisi_sr`, `shuntrip`, `pembatas`, `pemakaian` | teks (opsi dari `form_options.php`) |
| `merek_pembatas` | teks |
| `ratio_ct`, `cosphi` | teks |
| `arus_pembatas` | angka |
| `tegangan_r`, `tegangan_s`, `tegangan_t` | angka |
| `arus_r`, `arus_s`, `arus_t` | angka |
| `wbp`, `lwbp1`, `lwbp2`, `total`, `kvarh` | angka |
| `error_kwh`, `error_ct_r`, `error_ct_s`, `error_ct_t` | teks (mis. `+0,098`) |
| `pintu_luar_atas`, `pintu_luar_bawah`, `terminal_kwh`, `modem` | teks (nomor segel) |
| `peruntukan`, `telepon_pelanggan` | teks |
| `kesimpulan` | teks |

Angka menerima format Indonesia (`"229,5"` → `229.5`) dan titik desimal (`229.5`). Field angka yang tidak valid → `422 {"tegangan_r":"Harus berupa angka."}`. Panjang teks maks 255 karakter (kecuali kesimpulan/alamat).

**Foto (opsional saat create/update)**: kirim sebagai multipart dengan nama field sesuai kolom (lihat 7.4): `foto_kwh`, `foto_mcb`, `foto_box_app`, `foto_modem`, `foto_ba`, `foto_bangunan`, `foto_1`, `foto_2`, `foto_3`, `foto_4`.

**`hapus_foto`** (PUT/PATCH): array nama kolom yang fotonya dihapus, mis. `"hapus_foto":["foto_kwh","foto_mcb"]`.

### 7.2 `GET kegiatan.php` — daftar kegiatan

Query: `q` (ID pelanggan/nama/no BA/petugas/jenis), `id_pelanggan`, `jenis` (id jenis), `dari`, `sampai` (`YYYY-MM-DD`, filter `created_at`), `petugas`, `page`, `per_page` (1–100), `instansi_code` (superadmin).

```bash
curl -H "Authorization: Bearer $TOKEN" \
  "http://localhost:8080/api/v1/kegiatan.php?dari=2026-12-01&sampai=2026-12-31&jenis=1&per_page=10"
```
```json
{
  "success": true,
  "message": "Daftar kegiatan.",
  "data": {
    "items": [
      { "id": 2, "id_pelanggan": "546401377028", "nama": "AJAN B OTANG", "no_ba": "5545/BA AMR /2025 TLN",
        "kegiatan_id": 9, "kegiatan_jenis": "Restart Modem", "kondisi_box": "Baik", "kondisi_meter": "Baik",
        "petugas": "Samlawi", "created_at": "2026-12-16 10:52:46",
        "foto": { "foto_kwh": "data_kegiatans/2026 12/…/qTPn1cvSDeY29mv9.jpeg" } }
    ],
    "total": 1, "page": 1, "pages": 1, "per_page": 10,
    "filters": { "q": "", "jenis": 1, "dari": "2026-12-01", "sampai": "2026-12-31", "petugas": "" },
    "instansi": { "id": 1, "kode": "teluknaga_amr", "nama": "Teluk Naga AMR", "jenis": "AMR" }
  }
}
```
`foto` berisi peta `kolom → path relatif` (objek `{}` bila tidak ada foto). Detail lengkap (semua field + `foto_url`) ada di `kegiatan_detail.php`.

### 7.3 `POST kegiatan.php` — buat kegiatan
Body JSON (disarankan) atau `multipart/form-data` (bila sekaligus mengirim foto `foto_*`). Contoh:

```bash
curl -X POST http://localhost:8080/api/v1/kegiatan.php \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{
    "id_pelanggan":"546401377028",
    "kegiatan_id":1,
    "nomor_modem_baru":"866000999888777","merk_modem_baru":"HUAWEI","type_modem_baru":"HG8245",
    "no_ba":"BA API 001","koordinat":"-6.233418,106.522042",
    "tegangan_r":"229,5","tegangan_s":230,"tegangan_t":231,
    "wbp":1234.5,"lwbp1":100,"lwbp2":200,"total":1534.5,"kvarh":12.5,
    "kondisi_box":"Baik","kondisi_meter":"Baik","kesimpulan":"Selesai"
  }'
```
Sukses `201`, `data` = kegiatan lengkap dengan snapshot `pelanggan`, `foto` (path relatif per kolom), dan `foto_url` (URL berizin untuk mengunduh foto).

Contoh multipart (sekaligus foto):
```bash
curl -X POST http://localhost:8080/api/v1/kegiatan.php \
  -H "Authorization: Bearer $TOKEN" \
  -F "id_pelanggan=546401377028" -F "kegiatan_id=2" -F "no_ba=BA 002" \
  -F "foto_kwh=@kwh.jpg;type=image/jpeg" -F "foto_mcb=@mcb.jpg;type=image/jpeg"
```

Validasi (contoh `422`):
```json
{ "success": false, "message": "Validasi gagal.",
  "errors": { "id_pelanggan": "ID Pelanggan tidak ditemukan di daftar pelanggan instansi ini.",
              "nomor_modem_baru": "No Modem Baru wajib diisi untuk pergantian modem." } }
```

### 7.4 `PUT/PATCH kegiatan.php` — ubah kegiatan (parsial)
Body `id` wajib. Field yang tidak dikirim mempertahankan nilai lama; field yang dikirim kosong dikosongkan.
- Ganti foto: kirim multipart field `foto_<kolom>` (file lama otomatis dihapus).
- Hapus foto tanpa pengganti: `"hapus_foto":["foto_kwh"]`.
Contoh:
```bash
curl -X PUT http://localhost:8080/api/v1/kegiatan.php \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"id":3,"kesimpulan":"Diubah via PUT","arus_s":2.5,"hapus_foto":["foto_kwh"]}'
```
`404` bila kegiatan tidak ada; `422` bila validasi gagal.

### 7.5 `DELETE kegiatan.php` — hapus (soft)
`id` di query/body. Role: superadmin/admin/staff (`petugas` → `403`). Foto tetap disimpan sebagai arsip. `404` bila tidak ada.

### 7.6 `GET kegiatan_detail.php?id=...`
Detail 1 kegiatan: semua kolom kegiatan + `pelanggan` (objek data pelanggan dengan `tarif`/`daya`) + `foto` + `foto_url`:
```json
{ "id": 3, "id_pelanggan": "546401377028", "kegiatan_jenis": "Ganti Modem", "tegangan_r": 229.5, "…": "…",
  "pelanggan": { "id": 1, "nama": "AJAN B OTANG", "tarif": "B2", "daya": "16500", "…": "…" },
  "foto": { "foto_kwh": "data_kegiatans/2026 12/…/Oh7vOsDaBiAjRI0m.jpeg" },
  "foto_url": { "foto_kwh": "/api/v1/foto.php?id=3&kolom=foto_kwh" } }
```

---

## 8. Upload & unduh foto

### 8.1 Kolom foto (10)
`foto_kwh` (Foto KWH), `foto_mcb` (MCB), `foto_box_app` (Box), `foto_modem` (Modem), `foto_ba` (BA), `foto_bangunan` (Bangunan), `foto_1` (Modem Sesudah), `foto_2` (Error KWH), `foto_3` (Error CT), `foto_4` (Faser).

### 8.2 `POST upload_foto.php`

| Sumber | Field |
|---|---|
| Multipart | `kegiatan_id`, `kolom`, file di field `file` (atau `foto`) |
| JSON | `kegiatan_id`, `kolom`, `file_base64` (`data:image/jpeg;base64,…` atau base64 murni) |

Validasi: JPEG/PNG asli (`getimagesize`), ukuran ≤ 5 MB (`config upload.max_size`). Path & nama file mengikuti format lama:
```
uploads/data_kegiatans/{YYYY} {M}/{id_pelanggan}/{YYYY-MM-DD HH.MM.SS}/{16-karakter-acak}.jpeg
```
yang disimpan ke DB sebagai path relatif tanpa `uploads/` (contoh `data_kegiatans/2026 12/546401377028/2026-12-16 11.36.54/Oh7vOsDaBiAjRI0m.jpeg`).

Contoh:
```bash
curl -X POST http://localhost:8080/api/v1/upload_foto.php \
  -H "Authorization: Bearer $TOKEN" \
  -F "kegiatan_id=3" -F "kolom=foto_kwh" -F "file=@kwh.jpg;type=image/jpeg"
```
```json
{ "success": true, "message": "Foto diunggah.",
  "data": { "kegiatan_id": 3, "kolom": "foto_kwh",
            "path": "data_kegiatans/2026 12/546401377028/2026-12-16 11.36.54/Oh7vOsDaBiAjRI0m.jpeg",
            "url": "/api/v1/foto.php?id=3&kolom=foto_kwh" } }
```
Bila kolom sudah berisi foto, file lama dihapus setelah foto baru tersimpan. Error: `422` kolom tidak valid / file bukan gambar / file kosong; `404` kegiatan tidak ditemukan.

### 8.3 `GET foto.php?id=<kegiatan_id>&kolom=<kolom>`
Menyajikan berkas gambar asli (`Content-Type: image/jpeg|png`) dengan cek izin `kegiatan.view` + instansi token. Cocok untuk library gambar Android (Glide/Picasso) karena token bisa lewat `?access_token=`:
```
GET /api/v1/foto.php?id=3&kolom=foto_kwh&access_token=<token>
```
`401` tanpa token, `404` bila foto/berkas tidak ada.

---

## 9. Export & import (CSV)

Sama persis dengan fitur web (format kolom mengikuti file contoh pengguna, delimiter `;`, CRLF, BOM UTF-8).

### 9.1 `GET export_pelanggan.php?q=`
Unduh CSV 19 kolom semua pelanggan instansi (`Content-Type: text/csv`, `Content-Disposition: attachment`). Izin `pelanggan.export` (petugas `403`).

### 9.2 `GET export_kegiatan.php?dari=&sampai=&jenis=&petugas=&q=`
Unduh CSV 64 kolom kegiatan; `dari`/`sampai` filter `created_at`. Izin `kegiatan.export` (semua role).
```bash
curl -H "Authorization: Bearer $TOKEN" -o kegiatan.csv \
  "http://localhost:8080/api/v1/export_kegiatan.php?dari=2026-12-01&sampai=2026-12-31"
```

### 9.3 `POST import_pelanggan.php`
Multipart field `file` (`.csv`/`.txt`, maks 20 MB), header wajib memuat `ID PELANGGAN`. Upsert per `ID PELANGGAN` (baris baru ditambah, yang ada diperbarui tanpa menimpa kolom dengan sel kosong; pelanggan terhapus dipulihkan). Izin `pelanggan.import`.
```bash
curl -X POST http://localhost:8080/api/v1/import_pelanggan.php \
  -H "Authorization: Bearer $TOKEN" -F "file=@import_data_pelanggan_terbaru.csv;type=text/csv"
```
```json
{ "success": true, "message": "Import selesai.",
  "data": { "total": 9, "inserted": 8, "updated": 1, "skipped": 0,
            "errors": [], "delimiter": ";", "headers": ["BERKAS","NOMOR BOX","…"] } }
```
Hasil tersimpan di `import_logs`; bila header tidak memuat `ID PELANGGAN` → `422`.

---

## 10. Alur tipikal aplikasi Android

```
1. Buka aplikasi → GET instansi.php → isi dropdown subsistem.
2. POST login.php (email, password, instansi_code) → simpan token + user + instansi.
3. GET me.php → cek izin (permissions) untuk menampilkan menu.
4. GET jenis_kegiatan.php + GET form_options.php → isi dropdown form (cache lokal).
5. Sinkron pelanggan: GET pelanggan.php?since=…&per_page=200 (paginate) → simpan lokal;
   butuh cari cepat saat input: GET pelanggan_detail.php?id_pelanggan=…
6. Isi form kegiatan → POST kegiatan.php (JSON) untuk simpan cepat tanpa foto,
   atau multipart dengan foto_*; foto menyusul via POST upload_foto.php per kolom.
7. Daftar & detail: GET kegiatan.php?... / GET kegiatan_detail.php?id=…
8. Edit: PUT kegiatan.php (atau POST + _method=PUT) → tambah/ganti foto via upload_foto.php.
9. Tampilkan foto: GET foto.php?id=…&kolom=…&access_token=…
10. Logout: POST logout.php (token dicabut).
```

### Error handling yang disarankan
- `401` → token kedaluwarsa/dicabut → arahkan ke layar login.
- `403` → tampilkan pesan `message` (user tidak berhak/instansi salah).
- `422` → tampilkan `errors` di field terkait.
- `404` → data sudah dihapus di server (mis. kegiatan dihapus admin web) → refresh daftar.

---

## 11. Catatan keamanan & kompatibilitas

- Semua query memakai prepared statement mysqli; input divalidasi sebelum simpan.
- Token hanya disimpan sebagai hash SHA-256; token mentah tidak bisa diambil ulang dari database.
- Setiap akses record memeriksa instansi (`instansi_id` token) — mencegah akses data instansi lain (IDOR).
- Foto tidak bisa diakses tanpa token; nama file acak 16 karakter; path dicek agar tidak keluar folder `uploads/`.
- Request web (session + CSRF) dan request API (Bearer) memakai logika bisnis yang sama (`Pelanggan`, `Kegiatan`, `Upload`, `ImportCsv`, `ExportCsv`) sehingga hasil input keduanya identik, termasuk format path foto dan kolom CSV.
- Perubahan master (jenis kegiatan, opsi dropdown, pelanggan) dari web langsung terlihat di API tanpa restart.

### Uji cepat dengan cURL

```bash
# 1) login
TOKEN=$(curl -s -X POST http://localhost:8080/api/v1/login.php \
  -H 'Content-Type: application/json' \
  -d '{"email":"admin@lisna.test","password":"Admin@2026","instansi_code":"teluknaga_amr"}' \
  | sed -n 's/.*"token":"\([a-f0-9]*\)".*/\1/p')

# 2) cek token
curl -s -H "Authorization: Bearer $TOKEN" http://localhost:8080/api/v1/me.php

# 3) daftar pelanggan
curl -s -H "Authorization: Bearer $TOKEN" "http://localhost:8080/api/v1/pelanggan.php?per_page=5"
```

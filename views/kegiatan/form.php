<?php
/** @var array $instansi */
/** @var ?array $kegiatan */
/** @var array $old */
/** @var array $errors */
/** @var array $fotoLama */
/** @var array $jenisList */
/** @var array $options */
/** @var array $fotoFields */
$isEdit = $kegiatan !== null;
$val = static function (string $k, string $default = '') use ($old) {
    return (string) ($old[$k] ?? $default);
};
$sel = static function (string $k, string $option) use ($val): string {
    return mb_strtolower(trim($val($k))) === mb_strtolower(trim($option)) ? 'selected' : '';
};
$err = static function (string $k) use ($errors): string {
    return isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
};
$hasErr = static function (string $k) use ($errors): string {
    return isset($errors[$k]) ? 'has-error' : '';
};
$snapshot = static function (string $k) use ($old, $kegiatan): string {
    // Nilai snapshot dari data kegiatan / data pelanggan terkait
    if (isset($old[$k]) && $old[$k] !== null && $old[$k] !== '') {
        return (string) $old[$k];
    }
    if ($kegiatan && !empty($kegiatan['pelanggan'][$k])) {
        return (string) $kegiatan['pelanggan'][$k];
    }
    return '';
};
?>
<div class="page-head">
    <div>
        <h1><?= $isEdit ? 'Ubah Data Kegiatan' : 'Form Data Kegiatan' ?></h1>
        <p class="muted">Subsistem: <strong><?= e($instansi['nama']) ?></strong></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-ghost" href="<?= e(url('kegiatan')) ?>">← Kembali</a>
    </div>
</div>

<?php if (!empty($errors['_global'])): ?>
    <div class="alert alert-danger"><?= e($errors['_global']) ?></div>
<?php endif; ?>
<?php if ($errors && empty($errors['_global'])): ?>
    <div class="alert alert-danger">Periksa kembali isian yang ditandai merah. <strong><?= count($errors) ?></strong> field belum valid.</div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" id="form-kegiatan"
      action="<?= e(url('kegiatan', $isEdit ? ['aksi' => 'edit', 'id' => $kegiatan['id']] : ['aksi' => 'create'])) ?>"
      class="form-card" novalidate>
    <?= Csrf::field() ?>

    <!-- ======================= DATA PELANGGAN ======================= -->
    <fieldset>
        <legend>Data Pelanggan</legend>
        <div class="cek-row">
            <label class="field <?= $hasErr('id_pelanggan') ?>" style="flex:1">
                <span class="required">ID Pelanggan</span>
                <input type="text" name="id_pelanggan" id="inp-id-pelanggan" value="<?= e($val('id_pelanggan')) ?>"
                       required autocomplete="off" placeholder="ID Pelanggan" inputmode="numeric">
                <?= $err('id_pelanggan') ?>
            </label>
            <button type="button" class="btn btn-primary cek-btn" id="btn-cek-pelanggan">Cek</button>
        </div>
        <div id="cek-status" class="muted small" aria-live="polite"></div>

        <div class="readonly-grid" id="pelanggan-info">
            <div class="ro-item"><span>Nama</span><strong id="ro-nama"><?= e($snapshot('nama')) ?: '-' ?></strong></div>
            <div class="ro-item"><span>Alamat</span><strong id="ro-alamat"><?= e($snapshot('alamat')) ?: '-' ?></strong></div>
            <div class="ro-item"><span>Tarif/Daya</span><strong id="ro-tarif_daya"><?= e($snapshot('tarif_daya')) ?: '-' ?></strong></div>
            <div class="ro-item"><span>No Meter</span><strong id="ro-nomor_meter"><?= e($snapshot('nomor_meter')) ?: '-' ?></strong></div>
            <div class="ro-item"><span>No Modem</span><strong id="ro-nomor_modem"><?= e($snapshot('nomor_modem')) ?: '-' ?></strong></div>
            <div class="ro-item"><span>No GSM</span><strong id="ro-gsm"><?= e($snapshot('gsm')) ?: '-' ?></strong></div>
            <div class="ro-item"><span>Data Box</span><strong id="ro-data_box"><?= e($snapshot('data_box')) ?: '-' ?></strong></div>
            <div class="ro-item"><span>Kode Box</span><strong id="ro-kode_box"><?= e($snapshot('kode_box')) ?: '-' ?></strong></div>
            <div class="ro-item"><span>Nomor Map</span><strong id="ro-nomor_map"><?= e($snapshot('nomor_map')) ?: '-' ?></strong></div>
        </div>
    </fieldset>

    <!-- ======================= DATA KEGIATAN ======================= -->
    <fieldset>
        <legend>Data Kegiatan</legend>
        <label class="field <?= $hasErr('kegiatan_id') ?>">
            <span class="required">Pilih Jenis Kegiatan</span>
            <select name="kegiatan_id" id="inp-jenis" required>
                <option value="">— Pilih Jenis Kegiatan —</option>
                <?php foreach ($jenisList as $j): ?>
                    <option value="<?= (int) $j['id'] ?>" <?= ((string) $val('kegiatan_id') === (string) $j['id']) ? 'selected' : '' ?>><?= e($j['nama']) ?></option>
                <?php endforeach; ?>
            </select>
            <?= $err('kegiatan_id') ?>
        </label>

        <div class="cek-row">
            <label class="field <?= $hasErr('koordinat') ?>" style="flex:1">
                <span>Lokasi GPS</span>
                <input type="text" name="koordinat" id="inp-koordinat" value="<?= e($val('koordinat')) ?>" placeholder="mis. -6.233418,106.522042" autocomplete="off">
                <?= $err('koordinat') ?>
            </label>
            <button type="button" class="btn btn-primary cek-btn" id="btn-cek-gps">Cek</button>
        </div>

        <div class="field-row">
            <label class="field <?= $hasErr('no_ba') ?>">
                <span>No BA</span>
                <input type="text" name="no_ba" value="<?= e($val('no_ba')) ?>">
                <?= $err('no_ba') ?>
            </label>
            <label class="field <?= $hasErr('data_sesudah') ?>">
                <span>Data Sesudah Perubahan</span>
                <input type="text" name="data_sesudah" value="<?= e($val('data_sesudah')) ?>">
                <?= $err('data_sesudah') ?>
            </label>
        </div>

        <div class="conditional-block" data-rule="modem">
            <h3>Jika Pergantian Modem <span class="req-star">*</span></h3>
            <div class="field-row">
                <label class="field <?= $hasErr('nomor_modem_baru') ?>">
                    <span>No Modem Baru</span>
                    <input type="text" name="nomor_modem_baru" value="<?= e($val('nomor_modem_baru')) ?>">
                    <?= $err('nomor_modem_baru') ?>
                </label>
                <label class="field <?= $hasErr('merk_modem_baru') ?>">
                    <span>Merk Modem Baru</span>
                    <input type="text" name="merk_modem_baru" value="<?= e($val('merk_modem_baru')) ?>">
                    <?= $err('merk_modem_baru') ?>
                </label>
                <label class="field <?= $hasErr('type_modem_baru') ?>">
                    <span>Tipe Modem Baru</span>
                    <input type="text" name="type_modem_baru" value="<?= e($val('type_modem_baru')) ?>">
                    <?= $err('type_modem_baru') ?>
                </label>
            </div>
        </div>

        <div class="conditional-block" data-rule="gsm">
            <h3>Jika Pergantian Nomor GSM <span class="req-star">*</span></h3>
            <div class="field-row">
                <label class="field <?= $hasErr('provider_baru') ?>">
                    <span>Provider GSM Baru</span>
                    <input type="text" name="provider_baru" value="<?= e($val('provider_baru')) ?>" list="dl-provider">
                    <?= $err('provider_baru') ?>
                </label>
                <label class="field <?= $hasErr('gsm_baru') ?>">
                    <span>Nomor GSM Baru</span>
                    <input type="text" name="gsm_baru" value="<?= e($val('gsm_baru')) ?>" inputmode="tel">
                    <?= $err('gsm_baru') ?>
                </label>
            </div>
        </div>

        <div class="conditional-block" data-rule="segel">
            <h3>Jika Pergantian Segel <span class="req-star">*</span></h3>
            <div class="field-row">
                <label class="field <?= $hasErr('segel_lama') ?>">
                    <span>Segel Lama</span>
                    <input type="text" name="segel_lama" value="<?= e($val('segel_lama')) ?>">
                    <?= $err('segel_lama') ?>
                </label>
                <label class="field <?= $hasErr('segel_baru') ?>">
                    <span>Segel Baru</span>
                    <input type="text" name="segel_baru" value="<?= e($val('segel_baru')) ?>">
                    <?= $err('segel_baru') ?>
                </label>
            </div>
        </div>
    </fieldset>

    <!-- ======================= DATA KONDISI ======================= -->
    <fieldset>
        <legend>Data Kondisi</legend>
        <div class="field-row">
            <label class="field <?= $hasErr('kondisi_box') ?>">
                <span class="required">Kondisi Box</span>
                <select name="kondisi_box" required>
                    <option value="">— Kondisi Box —</option>
                    <?php foreach (($options['kondisi_box'] ?? []) as $o): ?>
                        <option value="<?= e($o['nama']) ?>" <?= $sel('kondisi_box', $o['nama']) ?>><?= e($o['nama']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $err('kondisi_box') ?>
            </label>
            <label class="field <?= $hasErr('kondisi_meter') ?>">
                <span class="required">Kondisi Meter</span>
                <select name="kondisi_meter" required>
                    <option value="">— Kondisi Meter —</option>
                    <?php foreach (($options['kondisi_meter'] ?? []) as $o): ?>
                        <option value="<?= e($o['nama']) ?>" <?= $sel('kondisi_meter', $o['nama']) ?>><?= e($o['nama']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $err('kondisi_meter') ?>
            </label>
        </div>
        <div class="field-row">
            <label class="field <?= $hasErr('kondisi_sr') ?>">
                <span class="required">Kondisi SR</span>
                <select name="kondisi_sr" required>
                    <option value="">— Kondisi SR —</option>
                    <?php foreach (($options['kondisi_sr'] ?? []) as $o): ?>
                        <option value="<?= e($o['nama']) ?>" <?= $sel('kondisi_sr', $o['nama']) ?>><?= e($o['nama']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $err('kondisi_sr') ?>
            </label>
            <label class="field <?= $hasErr('shuntrip') ?>">
                <span class="required">Shuntrip</span>
                <select name="shuntrip" required>
                    <option value="">— Shuntrip —</option>
                    <?php foreach (($options['shuntrip'] ?? []) as $o): ?>
                        <option value="<?= e($o['nama']) ?>" <?= $sel('shuntrip', $o['nama']) ?>><?= e($o['nama']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $err('shuntrip') ?>
            </label>
        </div>
        <div class="field-row">
            <label class="field <?= $hasErr('pembatas') ?>">
                <span class="required">Pembatas</span>
                <select name="pembatas" required>
                    <option value="">— Pembatas —</option>
                    <?php foreach (($options['pembatas'] ?? []) as $o): ?>
                        <option value="<?= e($o['nama']) ?>" <?= $sel('pembatas', $o['nama']) ?>><?= e($o['nama']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $err('pembatas') ?>
            </label>
            <label class="field <?= $hasErr('pemakaian') ?>">
                <span class="required">Pemakaian</span>
                <select name="pemakaian" required>
                    <option value="">— Pemakaian —</option>
                    <?php foreach (($options['pemakaian'] ?? []) as $o): ?>
                        <option value="<?= e($o['nama']) ?>" <?= $sel('pemakaian', $o['nama']) ?>><?= e($o['nama']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $err('pemakaian') ?>
            </label>
        </div>
        <div class="field-row">
            <label class="field <?= $hasErr('merek_pembatas') ?>">
                <span>Merek Pembatas</span>
                <input type="text" name="merek_pembatas" value="<?= e($val('merek_pembatas')) ?>" placeholder="mis. Schneider">
                <?= $err('merek_pembatas') ?>
            </label>
            <label class="field <?= $hasErr('arus_pembatas') ?>">
                <span>Arus Pembatas</span>
                <input type="text" name="arus_pembatas" value="<?= e($val('arus_pembatas')) ?>" inputmode="decimal" placeholder="mis. 35">
                <?= $err('arus_pembatas') ?>
            </label>
        </div>
        <div class="field-row">
            <label class="field <?= $hasErr('ratio_ct') ?>">
                <span>Ratio CT</span>
                <input type="text" name="ratio_ct" value="<?= e($val('ratio_ct')) ?>" placeholder="mis. 1x / 20/5">
                <?= $err('ratio_ct') ?>
            </label>
            <label class="field <?= $hasErr('cosphi') ?>">
                <span>Cosphi</span>
                <input type="text" name="cosphi" value="<?= e($val('cosphi')) ?>" inputmode="decimal" placeholder="mis. 0.85">
                <?= $err('cosphi') ?>
            </label>
        </div>
    </fieldset>

    <!-- ======================= PENGUKURAN ======================= -->
    <fieldset>
        <legend>Hasil Pengukuran Tegangan</legend>
        <div class="field-row three">
            <label class="field <?= $hasErr('tegangan_r') ?>">
                <span>Phasa R</span>
                <input type="text" name="tegangan_r" value="<?= e($val('tegangan_r')) ?>" inputmode="decimal">
                <?= $err('tegangan_r') ?>
            </label>
            <label class="field <?= $hasErr('tegangan_s') ?>">
                <span>Phasa S</span>
                <input type="text" name="tegangan_s" value="<?= e($val('tegangan_s')) ?>" inputmode="decimal">
                <?= $err('tegangan_s') ?>
            </label>
            <label class="field <?= $hasErr('tegangan_t') ?>">
                <span>Phasa T</span>
                <input type="text" name="tegangan_t" value="<?= e($val('tegangan_t')) ?>" inputmode="decimal">
                <?= $err('tegangan_t') ?>
            </label>
        </div>
    </fieldset>

    <fieldset>
        <legend>Hasil Pengukuran Arus</legend>
        <div class="field-row three">
            <label class="field <?= $hasErr('arus_r') ?>">
                <span>Phasa R</span>
                <input type="text" name="arus_r" value="<?= e($val('arus_r')) ?>" inputmode="decimal">
                <?= $err('arus_r') ?>
            </label>
            <label class="field <?= $hasErr('arus_s') ?>">
                <span>Phasa S</span>
                <input type="text" name="arus_s" value="<?= e($val('arus_s')) ?>" inputmode="decimal">
                <?= $err('arus_s') ?>
            </label>
            <label class="field <?= $hasErr('arus_t') ?>">
                <span>Phasa T</span>
                <input type="text" name="arus_t" value="<?= e($val('arus_t')) ?>" inputmode="decimal">
                <?= $err('arus_t') ?>
            </label>
        </div>
    </fieldset>

    <fieldset>
        <legend>Stand KWH Meter</legend>
        <div class="field-row three">
            <label class="field <?= $hasErr('wbp') ?>">
                <span>WBP</span>
                <input type="text" name="wbp" value="<?= e($val('wbp')) ?>" inputmode="decimal">
                <?= $err('wbp') ?>
            </label>
            <label class="field <?= $hasErr('lwbp1') ?>">
                <span>LWBP 1</span>
                <input type="text" name="lwbp1" value="<?= e($val('lwbp1')) ?>" inputmode="decimal">
                <?= $err('lwbp1') ?>
            </label>
            <label class="field <?= $hasErr('lwbp2') ?>">
                <span>LWBP 2</span>
                <input type="text" name="lwbp2" value="<?= e($val('lwbp2')) ?>" inputmode="decimal">
                <?= $err('lwbp2') ?>
            </label>
        </div>
        <div class="field-row">
            <label class="field <?= $hasErr('total') ?>">
                <span>Total</span>
                <input type="text" name="total" value="<?= e($val('total')) ?>" inputmode="decimal">
                <?= $err('total') ?>
            </label>
            <label class="field <?= $hasErr('kvarh') ?>">
                <span>Kvarh</span>
                <input type="text" name="kvarh" value="<?= e($val('kvarh')) ?>" inputmode="decimal">
                <?= $err('kvarh') ?>
            </label>
        </div>
    </fieldset>

    <fieldset>
        <legend>Pengukuran Error</legend>
        <div class="field-row three">
            <label class="field <?= $hasErr('error_ct_r') ?>">
                <span>Error CT R</span>
                <input type="text" name="error_ct_r" value="<?= e($val('error_ct_r')) ?>" placeholder="mis. +0,098">
                <?= $err('error_ct_r') ?>
            </label>
            <label class="field <?= $hasErr('error_ct_s') ?>">
                <span>Error CT S</span>
                <input type="text" name="error_ct_s" value="<?= e($val('error_ct_s')) ?>" placeholder="mis. +0,469">
                <?= $err('error_ct_s') ?>
            </label>
            <label class="field <?= $hasErr('error_ct_t') ?>">
                <span>Error CT T</span>
                <input type="text" name="error_ct_t" value="<?= e($val('error_ct_t')) ?>" placeholder="mis. +0,870">
                <?= $err('error_ct_t') ?>
            </label>
        </div>
        <div class="field-row three">
            <label class="field <?= $hasErr('error_kwh') ?>">
                <span>Error KWH</span>
                <input type="text" name="error_kwh" value="<?= e($val('error_kwh')) ?>" placeholder="mis. +0,472">
                <?= $err('error_kwh') ?>
            </label>
        </div>
    </fieldset>

    <fieldset>
        <legend>Nomor Segel</legend>
        <div class="field-row">
            <label class="field <?= $hasErr('pintu_luar_atas') ?>">
                <span>Pintu Luar Atas</span>
                <input type="text" name="pintu_luar_atas" value="<?= e($val('pintu_luar_atas')) ?>">
                <?= $err('pintu_luar_atas') ?>
            </label>
            <label class="field <?= $hasErr('pintu_luar_bawah') ?>">
                <span>Pintu Luar Bawah</span>
                <input type="text" name="pintu_luar_bawah" value="<?= e($val('pintu_luar_bawah')) ?>">
                <?= $err('pintu_luar_bawah') ?>
            </label>
        </div>
        <div class="field-row">
            <label class="field <?= $hasErr('terminal_kwh') ?>">
                <span>Terminal KWH</span>
                <input type="text" name="terminal_kwh" value="<?= e($val('terminal_kwh')) ?>">
                <?= $err('terminal_kwh') ?>
            </label>
            <label class="field <?= $hasErr('modem') ?>">
                <span>Modem</span>
                <input type="text" name="modem" value="<?= e($val('modem')) ?>">
                <?= $err('modem') ?>
            </label>
        </div>
    </fieldset>

    <fieldset>
        <legend>Lainnya</legend>
        <div class="field-row">
            <label class="field <?= $hasErr('peruntukan') ?>">
                <span>Peruntukan</span>
                <input type="text" name="peruntukan" value="<?= e($val('peruntukan')) ?>" placeholder="mis. Indomaret / Gudang / Rumah tinggal">
                <?= $err('peruntukan') ?>
            </label>
            <label class="field <?= $hasErr('telepon_pelanggan') ?>">
                <span>Telepon Pelanggan</span>
                <input type="text" name="telepon_pelanggan" value="<?= e($val('telepon_pelanggan')) ?>" inputmode="tel">
                <?= $err('telepon_pelanggan') ?>
            </label>
        </div>
        <label class="field <?= $hasErr('kesimpulan') ?>">
            <span>Kesimpulan</span>
            <textarea name="kesimpulan" rows="2"><?= e($val('kesimpulan')) ?></textarea>
            <?= $err('kesimpulan') ?>
        </label>
        <label class="field">
            <span>Petugas</span>
            <input type="text" name="petugas" value="<?= e($val('petugas')) ?>">
            <small class="muted">Nama petugas lapangan yang mengerjakan (default: nama akun login).</small>
        </label>
    </fieldset>

    <!-- ======================= UPLOAD FOTO ======================= -->
    <fieldset>
        <legend>Upload Data Foto</legend>
        <p class="muted small">Format JPEG/PNG, maks 5 MB per foto. Foto otomatis dikompresi saat disimpan: sisi terpanjang maks 1024px, JPEG quality 30%, metadata (EXIF/GPS) dihapus. Foto tersimpan dengan format direktori lama <code>data_kegiatans/{tahun} {bulan}/{id_pelanggan}/{waktu}/{acak}.jpeg</code>.</p>
        <div class="foto-grid">
            <?php foreach ($fotoFields as $col => $label): ?>
                <?php $lama = $fotoLama[$col] ?? ''; ?>
                <div class="foto-slot <?= isset($errors[$col]) ? 'has-error' : '' ?>" data-col="<?= e($col) ?>">
                    <div class="foto-label"><?= e($label) ?></div>
                    <label class="foto-box">
                        <input type="file" name="<?= e($col) ?>" accept="image/jpeg,image/png" class="foto-input" data-preview="prev-<?= e($col) ?>">
                        <img id="prev-<?= e($col) ?>" class="foto-preview <?= $lama ? 'show' : '' ?>"
                             src="<?= $lama ? e('index.php?' . http_build_query(['r' => 'kegiatan', 'aksi' => 'foto', 'id' => $kegiatan['id'], 'kolom' => $col])) : '' ?>"
                             alt="">
                        <span class="foto-plus <?= $lama ? 'hidden' : '' ?>">+</span>
                    </label>
                    <?php if ($lama): ?>
                        <label class="foto-remove">
                            <input type="checkbox" name="hapus_foto[<?= e($col) ?>]" value="1"> Hapus foto lama
                        </label>
                    <?php endif; ?>
                    <?= $err($col) ?>
                </div>
            <?php endforeach; ?>
        </div>
    </fieldset>

    <div class="form-actions sticky-actions">
        <button type="submit" class="btn btn-primary btn-lg" id="btn-kirim"><?= $isEdit ? 'Simpan Perubahan' : 'Kirim' ?></button>
        <?php if (!$isEdit): ?>
            <button type="reset" class="btn btn-secondary btn-lg" id="btn-reset">Reset Form</button>
        <?php endif; ?>
    </div>
</form>

<datalist id="dl-provider">
    <option value="TELKOMSEL"></option>
    <option value="XL"></option>
    <option value="INDOSAT"></option>
</datalist>

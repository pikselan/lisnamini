/* AMR dan Assessment Lisna — JS aplikasi */
(function () {
    'use strict';

    /* ------------------------------------------------------------------
     * Toggle tema gelap/terang.
     * Tema aktif: atribut data-theme pada <html> (di-set inline di <head>
     * sebelum CSS dimuat). Pilihan disimpan di localStorage 'lisna-theme'.
     * ------------------------------------------------------------------ */
    function currentTheme() {
        return document.documentElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
    }
    function paintThemeToggle() {
        var btn = document.getElementById('theme-toggle');
        if (!btn) return;
        var isLight = currentTheme() === 'light';
        var icon = btn.querySelector('.theme-icon');
        var label = btn.querySelector('.theme-label');
        // Tombol menampilkan aksi: saat gelap → tawarkan "Terang", sebaliknya.
        if (icon) icon.textContent = isLight ? '🌙' : '☀️';
        if (label) label.textContent = isLight ? 'Gelap' : 'Terang';
        btn.setAttribute('aria-pressed', isLight ? 'true' : 'false');
    }
    function setTheme(theme) {
        document.documentElement.setAttribute('data-theme', theme);
        try { localStorage.setItem('lisna-theme', theme); } catch (e) {}
        paintThemeToggle();
    }
    paintThemeToggle();
    document.addEventListener('click', function (ev) {
        var btn = ev.target && ev.target.closest ? ev.target.closest('#theme-toggle') : null;
        if (!btn) return;
        setTheme(currentTheme() === 'light' ? 'dark' : 'light');
    });


    /* ------------------------------------------------------------------
     * Sort kolom tabel: aktif untuk seluruh tabel web tanpa perlu reload.
     * Daftar paginasi utama (Pelanggan) memakai link sort server-side sendiri.
     * ------------------------------------------------------------------ */
    var tableSortState = new WeakMap();
    function cellValue(row, index) {
        var cell = row.cells[index];
        return cell ? cell.textContent.trim().replace(/\s+/g, ' ') : '';
    }
    function parseSortValue(value) {
        // Tanggal tampilan dd/mm/yyyy [hh:mm] atau ISO yyyy-mm-dd.
        var dmy = value.match(/^(\d{1,2})[\/-](\d{1,2})[\/-](\d{4})(?:\s+(\d{1,2}):(\d{2}))?$/);
        if (dmy) return { type: 'date', value: new Date(+dmy[3], +dmy[2] - 1, +dmy[1], +(dmy[4] || 0), +(dmy[5] || 0)).getTime() };
        var iso = value.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/);
        if (iso) return { type: 'date', value: new Date(+iso[1], +iso[2] - 1, +iso[3], +(iso[4] || 0), +(iso[5] || 0), +(iso[6] || 0)).getTime() };
        var normalized = value.replace(/\./g, '').replace(',', '.').replace(/[^\d+\-.]/g, '');
        if (normalized && /^[-+]?\d+(?:\.\d+)?$/.test(normalized)) return { type: 'number', value: Number(normalized) };
        return { type: 'text', value: value };
    }
    document.querySelectorAll('.table thead').forEach(function (thead) {
        var table = thead.closest('table');
        if (!table || !table.tBodies.length || !thead.rows.length) return;
        Array.prototype.forEach.call(thead.rows[0].cells, function (th, index) {
            // Header dengan anchor sudah mengirim parameter sort server-side; kolom aksi tidak diurutkan.
            if (th.querySelector('a') || th.classList.contains('actions-col') || th.hasAttribute('data-no-sort')) return;
            th.classList.add('sortable');
            var label = th.textContent.trim();
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'table-sort-trigger';
            button.setAttribute('aria-label', 'Urutkan berdasarkan ' + label);
            button.innerHTML = '<span></span><span class="sort-arrow" aria-hidden="true">↕</span>';
            button.querySelector('span').textContent = label;
            th.textContent = '';
            th.appendChild(button);
            th.addEventListener('click', function (ev) {
                if (ev.target.closest('button') !== button) return;
                var previous = tableSortState.get(table);
                var direction = previous && previous.index === index && previous.direction === 1 ? -1 : 1;
                tableSortState.set(table, { index: index, direction: direction });
                Array.prototype.forEach.call(thead.rows[0].cells, function (other) {
                    other.removeAttribute('aria-sort');
                    var arrow = other.querySelector('.sort-arrow');
                    if (arrow) arrow.textContent = '↕';
                    other.classList.remove('sorted');
                });
                th.setAttribute('aria-sort', direction === 1 ? 'ascending' : 'descending');
                th.classList.add('sorted');
                button.querySelector('.sort-arrow').textContent = direction === 1 ? '▲' : '▼';
                Array.prototype.forEach.call(table.tBodies, function (tbody) {
                    var rows = Array.prototype.slice.call(tbody.rows);
                    rows.sort(function (a, b) {
                        var av = parseSortValue(cellValue(a, index));
                        var bv = parseSortValue(cellValue(b, index));
                        var cmp;
                        if (av.type === 'number' && bv.type === 'number' || av.type === 'date' && bv.type === 'date') {
                            cmp = av.value - bv.value;
                        } else {
                            cmp = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' }).compare(String(av.value), String(bv.value));
                        }
                        return direction * cmp;
                    });
                    rows.forEach(function (row) { tbody.appendChild(row); });
                });
            });
        });
    });

    // Konfirmasi aksi hapus
    document.addEventListener('submit', function (ev) {
        var form = ev.target;
        if (form && form.dataset && form.dataset.confirm) {
            if (!window.confirm(form.dataset.confirm)) {
                ev.preventDefault();
            }
        }
    });

    // Tutup menu mobile saat klik di luar sidebar
    document.addEventListener('click', function (ev) {
        if (!document.body.classList.contains('nav-open')) return;
        var sidebar = document.querySelector('.sidebar');
        var toggle = document.querySelector('.menu-toggle');
        if (sidebar && !sidebar.contains(ev.target) && toggle && !toggle.contains(ev.target)) {
            document.body.classList.remove('nav-open');
        }
    });

    // Auto-hide alert setelah 6 detik
    document.querySelectorAll('.alert').forEach(function (el) {
        if (el.classList.contains('alert-danger')) return;
        setTimeout(function () {
            el.style.transition = 'opacity .5s ease';
            el.style.opacity = '0';
            setTimeout(function () { el.remove(); }, 600);
        }, 6000);
    });

    /* ------------------------------------------------------------------
     * Form Data Kegiatan (views/kegiatan/form.php)
     * ------------------------------------------------------------------ */
    var formKegiatan = document.getElementById('form-kegiatan');
    if (!formKegiatan) return;

    var inpIdPel = document.getElementById('inp-id-pelanggan');
    var btnCekPel = document.getElementById('btn-cek-pelanggan');
    var cekStatus = document.getElementById('cek-status');

    function setStatus(text, cls) {
        if (!cekStatus) return;
        cekStatus.textContent = text || '';
        cekStatus.className = 'small ' + (cls || 'muted');
    }

    function fillPelanggan(data) {
        var map = {
            nama: 'ro-nama',
            alamat: 'ro-alamat',
            tarif_daya: 'ro-tarif_daya',
            nomor_meter: 'ro-nomor_meter',
            nomor_modem: 'ro-nomor_modem',
            gsm: 'ro-gsm',
            berkas: 'ro-data_box',
            kode_box: 'ro-kode_box',
            nomor_map: 'ro-nomor_map'
        };
        Object.keys(map).forEach(function (key) {
            var el = document.getElementById(map[key]);
            if (!el) return;
            var v = data ? data[key] : '';
            el.textContent = (v === null || v === undefined || v === '') ? '-' : String(v);
        });
    }

    function cekPelanggan() {
        if (!inpIdPel) return;
        var id = inpIdPel.value.trim();
        if (!id) {
            setStatus('Masukkan ID Pelanggan terlebih dahulu.', 'field-error');
            inpIdPel.focus();
            return;
        }
        setStatus('Mencari pelanggan…', 'muted');
        fetch('index.php?r=pelanggan&aksi=cek&id_pelanggan=' + encodeURIComponent(id), {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        })
            .then(function (res) { return res.json().then(function (j) { return { ok: res.ok, body: j }; }); })
            .then(function (r) {
                if (r.ok && r.body && r.body.success) {
                    fillPelanggan(r.body.data);
                    // Server selalu mengembalikan data TERBARU untuk id_pelanggan
                    // tsb (created_at terbaru); tampilkan tanggalnya agar jelas.
                    var msg = 'Pelanggan ditemukan: ' + (r.body.data.nama || id);
                    if (r.body.data.created_at) {
                        var d = new Date(String(r.body.data.created_at).replace(' ', 'T'));
                        if (!isNaN(d.getTime())) {
                            var pad = function (n) { return (n < 10 ? '0' : '') + n; };
                            msg += ' (data terbaru: ' + pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + '/' + d.getFullYear()
                                + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes()) + ')';
                        }
                    }
                    setStatus(msg, 'success-text');
                    // singkirkan pesan error pada field ID pelanggan
                    if (inpIdPel.closest('.field')) {
                        inpIdPel.closest('.field').classList.remove('has-error');
                    }
                } else {
                    fillPelanggan(null);
                    setStatus((r.body && r.body.message) || 'Pelanggan tidak ditemukan.', 'field-error');
                }
            })
            .catch(function () {
                setStatus('Gagal menghubungi server. Coba lagi.', 'field-error');
            });
    }

    if (btnCekPel) {
        btnCekPel.addEventListener('click', cekPelanggan);
    }
    if (inpIdPel) {
        inpIdPel.addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter') {
                ev.preventDefault();
                cekPelanggan();
            }
        });
        inpIdPel.addEventListener('blur', function () {
            // isi otomatis jika ID pelanggan diubah dan dikosongkan
            if (!inpIdPel.value.trim()) {
                fillPelanggan(null);
                setStatus('', 'muted');
            }
        });
    }

    /* ----------------------------- GPS ----------------------------- */
    var inpKoordinat = document.getElementById('inp-koordinat');
    var btnCekGps = document.getElementById('btn-cek-gps');
    if (btnCekGps) {
        btnCekGps.addEventListener('click', function () {
            var val = (inpKoordinat && inpKoordinat.value || '').trim();
            if (val) {
                var m = val.match(/^\s*(-?\d+(?:[.,]\d+)?)\s*[,; ]\s*(-?\d+(?:[.,]\d+)?)\s*$/);
                if (!m) {
                    alert('Format koordinat tidak valid. Gunakan "lat,lng" mis. -6.233418,106.522042.');
                    return;
                }
                var lat = parseFloat(m[1].replace(',', '.'));
                var lng = parseFloat(m[2].replace(',', '.'));
                if (lat < -90 || lat > 90 || lng < -180 || lng > 180) {
                    alert('Koordinat di luar rentang valid (lat -90..90, lng -180..180).');
                    return;
                }
                setStatus('Koordinat valid: ' + lat.toFixed(6) + ', ' + lng.toFixed(6), 'success-text');
                return;
            }
            // ambil dari browser (jika diizinkan)
            if (!navigator.geolocation) {
                alert('Browser tidak mendukung geolocation. Isi koordinat manual.');
                return;
            }
            setStatus('Mengambil lokasi GPS…', 'muted');
            navigator.geolocation.getCurrentPosition(function (pos) {
                inpKoordinat.value = pos.coords.latitude.toFixed(6) + ',' + pos.coords.longitude.toFixed(6);
                setStatus('Lokasi terisi dari GPS perangkat.', 'success-text');
            }, function () {
                setStatus('Izin lokasi ditolak / tidak tersedia. Isi koordinat manual.', 'field-error');
            }, { enableHighAccuracy: true, timeout: 10000 });
        });
    }

    /* ------------------- Field kondisional jenis kegiatan ------------------- */
    var selJenis = document.getElementById('inp-jenis');
    function applyRules() {
        var nama = selJenis ? (selJenis.options[selJenis.selectedIndex] ? selJenis.options[selJenis.selectedIndex].text : '') : '';
        var j = (nama || '').toLowerCase();
        var rules = {
            modem: j.indexOf('ganti modem') !== -1 || j.indexOf('pasang modem') !== -1,
            gsm: j.indexOf('ganti gsm') !== -1 || j.indexOf('pasang gsm') !== -1,
            segel: j.indexOf('segel') !== -1
        };
        document.querySelectorAll('.conditional-block').forEach(function (block) {
            var rule = block.getAttribute('data-rule');
            if (rules[rule]) {
                block.classList.add('active');
            } else {
                block.classList.remove('active');
            }
        });
    }
    if (selJenis) {
        selJenis.addEventListener('change', applyRules);
        applyRules();
    }

    /* --------------------------- Preview foto --------------------------- */
    document.querySelectorAll('.foto-input').forEach(function (input) {
        input.addEventListener('change', function () {
            var file = input.files && input.files[0];
            var img = document.getElementById(input.getAttribute('data-preview'));
            var plus = input.parentElement ? input.parentElement.querySelector('.foto-plus') : null;
            if (!img) return;
            if (!file) {
                return;
            }
            var reader = new FileReader();
            reader.onload = function (ev) {
                img.src = ev.target.result;
                img.classList.add('show');
                if (plus) plus.classList.add('hidden');
            };
            reader.readAsDataURL(file);
        });
    });

    /* --------------------- Reset form (kembalikan tampilan) --------------------- */
    var btnReset = document.getElementById('btn-reset');
    if (btnReset) {
        btnReset.addEventListener('click', function () {
            setTimeout(function () {
                fillPelanggan(null);
                setStatus('', 'muted');
                document.querySelectorAll('.foto-input').forEach(function (input) {
                    var img = document.getElementById(input.getAttribute('data-preview'));
                    var plus = input.parentElement ? input.parentElement.querySelector('.foto-plus') : null;
                    if (img) {
                        img.classList.remove('show');
                        img.removeAttribute('src');
                    }
                    if (plus) plus.classList.remove('hidden');
                });
                applyRules();
            }, 0);
        });
    }
})();

/* Cegah submit ganda pada form bertanda data-once-submit (import) */
(function () {
    'use strict';
    document.querySelectorAll('form[data-once-submit]').forEach(function (form) {
        form.addEventListener('submit', function () {
            var btn = form.querySelector('button[type=submit]');
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Memproses…';
            }
        });
    });
})();

<?php
/** GET /api/v1/me.php — profil pengguna + daftar instansi yang boleh diakses + izin. */
require __DIR__ . '/_bootstrap.php';
(new ApiController())->me();

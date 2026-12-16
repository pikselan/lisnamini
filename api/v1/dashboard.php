<?php
/** GET /api/v1/dashboard.php — ringkasan statistik instansi (pelanggan, kegiatan, per jenis, terbaru). */
require __DIR__ . '/_bootstrap.php';
(new ApiController())->dashboard();

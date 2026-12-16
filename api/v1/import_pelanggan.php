<?php
/** POST /api/v1/import_pelanggan.php — multipart file CSV → upsert pelanggan ke instansi token. */
require __DIR__ . '/_bootstrap.php';
(new ApiController())->importPelanggan();

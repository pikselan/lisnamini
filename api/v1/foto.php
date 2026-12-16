<?php
/** GET /api/v1/foto.php?id=...&kolom=foto_kwh — layani foto kegiatan berizin (Bearer atau ?access_token=). */
require __DIR__ . '/_bootstrap.php';
(new ApiController())->foto();

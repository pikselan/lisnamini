<?php
/** POST /api/v1/upload_foto.php — unggah 1 foto kegiatan (multipart `file`/`foto` + kegiatan_id + kolom, atau JSON file_base64). */
require __DIR__ . '/_bootstrap.php';
(new ApiController())->uploadFoto();

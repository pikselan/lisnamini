<?php
/** GET /api/v1/form_options.php — semua opsi dropdown form (kondisi_box, kondisi_meter, kondisi_sr, shuntrip, pembatas, pemakaian, provider). */
require __DIR__ . '/_bootstrap.php';
(new ApiController())->formOptions();

<?php
/** POST /api/v1/login.php — login email + password + instansi_code/instansi_id → token Bearer. */
require __DIR__ . '/_bootstrap.php';
(new ApiController())->login();

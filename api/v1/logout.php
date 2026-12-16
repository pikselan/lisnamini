<?php
/** POST /api/v1/logout.php — cabut token yang sedang dipakai (Bearer). */
require __DIR__ . '/_bootstrap.php';
(new ApiController())->logout();

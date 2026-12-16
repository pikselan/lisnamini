<?php
/**
 * Bootstrap bersama untuk semua endpoint API v1 (/api/v1/*.php).
 *
 * File diawali underscore sehingga tidak dapat diakses langsung lewat HTTP
 * (diblokir router.php & .htaccess).
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

Api::boot();

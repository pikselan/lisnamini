<?php
/**
 * Proteksi CSRF untuk form web (session based).
 */
class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(24));
        }
        return $_SESSION['_csrf'];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(self::token()) . '">';
    }

    public static function verify(?string $token): bool
    {
        $expected = $_SESSION['_csrf'] ?? '';
        return $expected !== '' && is_string($token) && hash_equals($expected, $token);
    }

    /**
     * Wajibkan token CSRF valid untuk request POST web; jika tidak, 419.
     */
    public static function requireValid(): void
    {
        $token = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        if (!self::verify($token)) {
            http_response_code(419);
            echo 'Sesi form kedaluwarsa. Muat ulang halaman lalu coba lagi.';
            exit;
        }
    }
}

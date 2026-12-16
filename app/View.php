<?php
/**
 * Helper rendering view.
 */
class View
{
    /**
     * Render view dengan layout.
     * $view: nama file di views/ tanpa .php (mis. 'dashboard/index')
     * $layout: 'layout/main' | 'layout/auth' | null
     */
    public static function render(string $view, array $data = [], ?string $layout = 'layout/main'): void
    {
        $data['_view'] = $view;
        $content = self::capture(LISNA_ROOT . '/views/' . $view . '.php', $data);
        if ($layout === null) {
            echo $content;
            return;
        }
        $data['_content'] = $content;
        echo self::capture(LISNA_ROOT . '/views/' . $layout . '.php', $data);
    }

    public static function capture(string $file, array $data = []): string
    {
        if (!is_file($file)) {
            throw new RuntimeException('View tidak ditemukan: ' . $file);
        }
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }

    /**
     * Partial di views/partials/.
     */
    public static function partial(string $name, array $data = []): void
    {
        echo self::capture(LISNA_ROOT . '/views/partials/' . $name . '.php', $data);
    }
}

/**
 * Render halaman error sederhana (dipanggil dari mana saja).
 */
function render_error(int $code, string $title, string $message): void
{
    if (!headers_sent() && $code >= 400) {
        http_response_code($code);
    }
    $file = LISNA_ROOT . '/views/errors/error.php';
    if (!is_file($file)) {
        echo "<h1>$code $title</h1><p>" . e($message) . "</p>";
        return;
    }
    extract(['code' => $code, 'title' => $title, 'message' => $message]);
    require $file;
}

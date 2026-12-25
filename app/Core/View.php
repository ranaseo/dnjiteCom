<?php
declare(strict_types=1);

namespace App\Core;

final class View
{
    public static function render(string $template, array $data = [], ?string $layout = 'layouts/app'): string
    {
        $content = self::partial($template, $data);
        if ($layout === null) {
            return $content;
        }
        return self::partial($layout, $data + ['content' => $content]);
    }

    public static function partial(string $template, array $data = []): string
    {
        $file = BASE_PATH . '/views/' . $template . '.php';
        $en = BASE_PATH . '/views/_en/' . $template . '.php';
        $useEn = is_file($en) && \App\Services\Lang::isEnglish();
        if ($useEn) {
            $file = $en;
        }
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: $template");
        }
        $__lang = \App\Services\Lang::setRendering($useEn);
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            include $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        } finally {
            \App\Services\Lang::setRendering($__lang);
        }
        return (string) ob_get_clean();
    }
}

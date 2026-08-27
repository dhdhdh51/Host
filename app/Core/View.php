<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Plain PHP template renderer with layout support.
 *
 * Templates live in /templates and receive data as extracted variables. All
 * output inside templates must be escaped with e().
 */
final class View
{
    /** @var array<string,mixed> */
    private static array $shared = [];

    public static function share(string $key, mixed $value): void
    {
        self::$shared[$key] = $value;
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function render(string $template, array $data = []): string
    {
        $file = self::path($template);
        if (!is_file($file)) {
            throw new RuntimeException('View not found: ' . $template);
        }

        $data = array_merge(self::$shared, $data);

        // A template may set $__layout / $__layout_data to be wrapped.
        $content = self::capture($file, $data);

        $layout = $data['layout'] ?? null;
        if (is_string($layout) && $layout !== '') {
            $layoutFile = self::path('layouts/' . $layout);
            if (!is_file($layoutFile)) {
                throw new RuntimeException('Layout not found: ' . $layout);
            }
            $content = self::capture($layoutFile, array_merge($data, ['content' => $content]));
        }

        return $content;
    }

    /**
     * Renders a partial from inside a template.
     *
     * @param array<string,mixed> $data
     */
    public static function partial(string $template, array $data = []): string
    {
        $file = self::path($template);
        if (!is_file($file)) {
            return '';
        }

        return self::capture($file, array_merge(self::$shared, $data));
    }

    public static function exists(string $template): bool
    {
        return is_file(self::path($template));
    }

    private static function path(string $template): string
    {
        $template = str_replace(['..', "\0"], '', $template);

        return BASE_PATH . '/templates/' . ltrim($template, '/') . '.php';
    }

    /**
     * @param array<string,mixed> $data
     */
    private static function capture(string $file, array $data): string
    {
        $render = static function (string $__file, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            include $__file;

            return (string) ob_get_clean();
        };

        return $render($file, $data);
    }
}

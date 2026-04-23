<?php

declare(strict_types=1);

namespace App\Views;

class View
{
    /**
     * Render a template with data
     */
    public static function render(string $template, array $data = []): string
    {
        $path = __DIR__ . '/../../templates/' . $template . '.php';

        if (!file_exists($path)) {
            throw new \RuntimeException("Template not found: templates/{$template}.php");
        }

        extract($data, EXTR_SKIP);
        ob_start();
        require $path;
        return ob_get_clean();
    }
}

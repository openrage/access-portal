<?php

declare(strict_types=1);

namespace App\Http;

class Flash
{
    public static function set(string $type, string $message): void
    {
        $_SESSION['flash'] = [
            'type' => $type,      // 'success', 'error', 'info'
            'message' => $message
        ];
    }

    public static function get(): ?array
    {
        if (isset($_SESSION['flash'])) {
            $flash = $_SESSION['flash'];
            unset($_SESSION['flash']);
            return $flash;
        }
        return null;
    }
}

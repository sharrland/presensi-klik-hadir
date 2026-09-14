<?php

namespace App\Support;

/**
 * Flashes a message into the session that the shared Blade layout picks up
 * and renders as a SweetAlert2 toast (see resources/views/components/toast.blade.php).
 */
class Toast
{
    public static function success(string $message): void
    {
        self::flash('success', $message);
    }

    public static function error(string $message): void
    {
        self::flash('error', $message);
    }

    public static function info(string $message): void
    {
        self::flash('info', $message);
    }

    public static function warning(string $message): void
    {
        self::flash('warning', $message);
    }

    private static function flash(string $type, string $message): void
    {
        session()->flash('toast', [
            'type' => $type,
            'message' => $message,
        ]);
    }
}

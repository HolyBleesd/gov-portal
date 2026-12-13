<?php
/**
 * includes/flash.php — simple flash messages.
 */

if (!function_exists('flash_set')) {
    function flash_set(string $key, $value): void {
        $_SESSION['_flash'][$key] = $value;
    }
    function flash_get(string $key, $default = null) {
        if (isset($_SESSION['_flash'][$key])) {
            $v = $_SESSION['_flash'][$key];
            unset($_SESSION['_flash'][$key]);
            return $v;
        }
        return $default;
    }
    function flash_has(string $key): bool {
        return isset($_SESSION['_flash'][$key]);
    }
}
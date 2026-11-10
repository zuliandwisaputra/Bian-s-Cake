<?php
/**
 * Perlindungan CSRF sederhana untuk form dan aksi POST.
 * Membutuhkan session yang sudah berjalan dan includes/helpers.php (fungsi e()).
 *
 *   di form      : <?= csrf_field() ?>
 *   di pemroses  : if (!csrf_verify($_POST['csrf_token'] ?? null)) { ...tolak... }
 */

require_once __DIR__ . '/helpers.php';

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('csrf_verify')) {
    function csrf_verify($token): bool
    {
        return is_string($token)
            && $token !== ''
            && !empty($_SESSION['csrf_token'])
            && is_string($_SESSION['csrf_token'])
            && hash_equals($_SESSION['csrf_token'], $token);
    }
}
<?php
require 'db.php';

// Очищаємо всі дані сесії
$_SESSION = [];

// Видаляємо cookie сесії
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $params['path'] ?: '/',
        'domain' => $params['domain'],
        'secure' => $params['secure'],
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

// Видаляємо cookie "Запам'ятати мене"
setcookie('remember_me', '', ['expires'=>time()-3600,'path'=>'/','secure'=>$sessionSecure,'httponly'=>true,'samesite'=>'Lax']);

// Знищуємо сесію
session_destroy();

// Перенаправляємо на головну сторінку
header("Location: index.php");
exit;

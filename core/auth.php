<?php
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/db.php';

class Auth {
    public static function check(): bool {
        return isset($_SESSION['user_id']);
    }

    public static function login(int $user_id, string $username): void {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user_id;
        $_SESSION['username'] = $username;
    }

    public static function logout(): void {
        $_SESSION = [];
        session_destroy();
    }
}
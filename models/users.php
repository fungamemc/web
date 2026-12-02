<?php
require_once __DIR__ . '/../config/database.php';

class User {
    
    public static function getById(int $id): ?array {
        $conn = Database::getConnection();
        $stmt = $conn->prepare("SELECT id, username, email, mc_nick, role, coins, created_at FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function updateCoins(int $id, int $amount): bool {
        $conn = Database::getConnection();
        $stmt = $conn->prepare("UPDATE users SET coins = coins + ? WHERE id = ?");
        return $stmt->execute([$amount, $id]);
    }

    public static function setMinecraftNick(int $id, string $nick): bool {
        $conn = Database::getConnection();
        $stmt = $conn->prepare("UPDATE users SET mc_nick = ? WHERE id = ?");
        return $stmt->execute([$nick, $id]);
    }
}
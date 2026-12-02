<?php
require_once __DIR__ . '/../config/database.php';

class Product {
    
    public static function getById(int $id): ?array {
        $conn = Database::getConnection();
        $stmt = $conn->prepare("SELECT * FROM productos WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function getByCategory(string $category): array {
        $conn = Database::getConnection();
        if ($category === 'destacados') {
            $stmt = $conn->prepare("SELECT * FROM productos WHERE destacado = 1 AND estado = 'activo' ORDER BY orden ASC");
            $stmt->execute();
        } else {
            $stmt = $conn->prepare("SELECT * FROM productos WHERE categoria = ? AND estado = 'activo' ORDER BY orden ASC");
            $stmt->execute([$category]);
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
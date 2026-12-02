<?php
require_once __DIR__ . '/../config/database.php';

class Post {
    
    public static function getLatestPublished(int $limit = 3): array {
        $conn = Database::getConnection();
        $stmt = $conn->prepare("SELECT id, titulo, subtitulo, categoria, imagen, destacado, created_at FROM posts WHERE estado = 'publicado' ORDER BY destacado DESC, created_at DESC LIMIT ?");
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getById(int $id): ?array {
        $conn = Database::getConnection();
        $stmt = $conn->prepare("SELECT * FROM posts WHERE id = ? AND estado = 'publicado' LIMIT 1");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
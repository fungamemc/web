-- Migración: perfiles de usuario + reacciones a mensajes
-- Ejecuta esto en phpMyAdmo/consola si YA habías instalado la versión anterior.
-- Si vas a instalar desde cero, usa directamente schema.sql (ya actualizado) y no necesitas esto.

ALTER TABLE users
  ADD COLUMN display_name VARCHAR(50) DEFAULT NULL AFTER username,
  ADD COLUMN status VARCHAR(140) DEFAULT NULL AFTER display_name,
  ADD COLUMN avatar_color VARCHAR(7) DEFAULT '#3ba7a0' AFTER status;

CREATE TABLE IF NOT EXISTS message_reactions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  message_id INT NOT NULL,
  user_id INT NOT NULL,
  emoji VARCHAR(10) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_user_message (message_id, user_id),
  FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

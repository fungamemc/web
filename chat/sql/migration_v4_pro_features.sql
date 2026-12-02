-- Migración v4: mejoras "profesionales"
-- Ejecútala si ya tenías instalada cualquier versión anterior.
-- Si instalas desde cero, usa schema.sql que ya lo incluye todo.

ALTER TABLE users
  ADD COLUMN avatar_photo VARCHAR(255) DEFAULT NULL AFTER avatar_color,
  ADD COLUMN last_seen_at DATETIME DEFAULT NULL AFTER avatar_photo,
  ADD COLUMN failed_login_attempts INT NOT NULL DEFAULT 0 AFTER last_seen_at,
  ADD COLUMN locked_until DATETIME DEFAULT NULL AFTER failed_login_attempts;

ALTER TABLE messages
  ADD COLUMN message_type ENUM('text','image') NOT NULL DEFAULT 'text' AFTER body,
  ADD COLUMN image_path VARCHAR(255) DEFAULT NULL AFTER message_type;

CREATE TABLE IF NOT EXISTS message_reads (
  message_id INT NOT NULL,
  user_id INT NOT NULL,
  read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (message_id, user_id),
  FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS message_deletions (
  message_id INT NOT NULL,
  user_id INT NOT NULL,
  deleted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (message_id, user_id),
  FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS typing_status (
  conversation_id INT NOT NULL,
  user_id INT NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (conversation_id, user_id),
  FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS user_blocks (
  blocker_id INT NOT NULL,
  blocked_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (blocker_id, blocked_id),
  FOREIGN KEY (blocker_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (blocked_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

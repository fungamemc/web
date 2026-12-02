-- Migración v3: responder mensajes y borrarlos (estilo WhatsApp)
-- Solo necesaria si ya tenías instaladas las versiones anteriores.
-- Si instalas desde cero, usa schema.sql que ya lo incluye todo.

ALTER TABLE messages
  ADD COLUMN reply_to_id INT DEFAULT NULL AFTER sender_id,
  ADD COLUMN is_deleted TINYINT(1) NOT NULL DEFAULT 0 AFTER body,
  ADD CONSTRAINT fk_reply_to FOREIGN KEY (reply_to_id) REFERENCES messages(id) ON DELETE SET NULL;

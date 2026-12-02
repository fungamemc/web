<?php
require_once __DIR__ . '/includes/auth.php';
require_login();
$me = current_user();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">
<title><?= h(APP_NAME) ?></title>
<link rel="stylesheet" href="assets/css/style.css?v=6">
</head>
<body>
<div id="app" data-me-id="<?= (int)$me['id'] ?>" data-me-name="<?= h($me['username']) ?>">

  <!-- Panel de lista de conversaciones -->
  <div id="panel-list" class="panel">
    <div class="topbar">
      <div id="my-avatar" class="avatar avatar-sm" title="Mi perfil"></div>
      <span class="topbar-title"><?= h(APP_NAME) ?></span>
      <div class="topbar-actions">
        <button id="btn-my-profile" title="Mi perfil">👤</button>
        <button id="btn-new-chat" title="Nuevo chat">✏️</button>
        <button id="btn-logout" title="Salir">⎋</button>
      </div>
    </div>
    <div id="conversation-list" class="conversation-list"></div>
  </div>

  <!-- Panel de conversación activa -->
  <div id="panel-chat" class="panel panel-chat hidden">
    <div class="topbar">
      <button id="btn-back" class="icon-btn">←</button>
      <div id="chat-header-info" class="chat-header-info">
        <div id="chat-avatar" class="avatar avatar-sm"></div>
        <div class="chat-header-text">
          <span class="topbar-title" id="chat-title">Chat</span>
          <span id="chat-subtitle" class="chat-subtitle"></span>
        </div>
      </div>
    </div>
    <div id="screenshot-banner" class="screenshot-banner hidden"></div>
    <div id="messages" class="messages"></div>
    <div id="reply-preview" class="reply-preview hidden">
      <div class="reply-preview-bar"></div>
      <div class="reply-preview-text">
        <div id="reply-preview-name" class="reply-preview-name"></div>
        <div id="reply-preview-body" class="reply-preview-body"></div>
      </div>
      <button id="reply-preview-cancel">✕</button>
    </div>
    <div id="image-preview" class="image-upload-preview hidden">
      <img src="" alt="preview">
      <div class="preview-name"></div>
      <button type="button" id="image-preview-cancel">✕</button>
    </div>
    <form id="form-send" class="send-form">
      <label for="input-image" class="attach-btn" title="Enviar imagen">📷</label>
      <input type="file" id="input-image" accept="image/*" hidden>
      <input type="text" id="input-message" placeholder="Escribe un mensaje..." autocomplete="off" maxlength="2000">
      <button type="submit">➤</button>
    </form>
    <div id="blocked-banner" class="blocked-banner hidden"></div>
  </div>

  <!-- Menú de acciones de un mensaje (···) -->
  <div id="msg-action-sheet" class="modal hidden">
    <div class="modal-content action-sheet-content">
      <div id="action-sheet-reactions" class="action-sheet-reactions"></div>
      <button id="action-reply" class="action-sheet-btn">↩️ Responder</button>
      <button id="action-delete-me" class="action-sheet-btn">🙈 Eliminar para mí</button>
      <button id="action-delete-everyone" class="action-sheet-btn action-danger hidden">🗑️ Eliminar para todos</button>
      <button id="action-cancel" class="action-sheet-btn action-cancel">Cancelar</button>
    </div>
  </div>

  <!-- Modal: mi perfil -->
  <div id="modal-my-profile" class="modal hidden">
    <div class="modal-content">
      <div class="modal-header">
        <span>Mi perfil</span>
        <button id="profile-close">✕</button>
      </div>
      <div class="profile-avatar-picker">
        <div id="profile-avatar-preview" class="avatar avatar-lg"></div>
        <div class="profile-photo-actions">
          <label for="input-avatar-photo" class="mini-link-btn">Subir foto</label>
          <input type="file" id="input-avatar-photo" accept="image/*" hidden>
          <button type="button" id="btn-remove-photo" class="mini-link-btn">Quitar foto</button>
        </div>
        <div id="color-picker" class="color-picker"></div>
      </div>
      <input type="text" id="profile-display-name" placeholder="Nombre a mostrar" maxlength="50">
      <input type="text" id="profile-status" placeholder="Descripción (aparece bajo tu nombre en tus chats)" maxlength="140">
      <button id="btn-save-profile">Guardar</button>
    </div>
  </div>

  <!-- Modal: mini perfil de contacto -->
  <div id="modal-contact-profile" class="modal hidden">
    <div class="modal-content contact-profile-content">
      <div class="modal-header">
        <span>Perfil</span>
        <button id="contact-profile-close">✕</button>
      </div>
      <div id="contact-avatar" class="avatar avatar-lg contact-profile-avatar"></div>
      <div id="contact-name" class="contact-profile-name"></div>
      <div id="contact-username" class="contact-profile-username"></div>
      <div id="contact-presence" class="contact-profile-presence"></div>
      <div id="contact-status" class="contact-profile-status"></div>
      <button id="btn-toggle-block" class="action-sheet-btn action-danger chat-s1"></button>
    </div>
  </div>

  <!-- Modal: nuevo chat -->
  <div id="modal-new-chat" class="modal hidden">
    <div class="modal-content">
      <div class="modal-header">
        <span>Nuevo chat</span>
        <button id="modal-close">✕</button>
      </div>
      <div class="modal-tabs">
        <button class="tab-btn active" data-tab="direct">Chat 1 a 1</button>
        <button class="tab-btn" data-tab="group">Grupo</button>
      </div>

      <div id="tab-direct" class="tab-panel">
        <input type="text" id="search-user" placeholder="Buscar usuario...">
        <div id="search-results" class="search-results"></div>
      </div>

      <div id="tab-group" class="tab-panel hidden">
        <input type="text" id="group-name" placeholder="Nombre del grupo">
        <input type="text" id="search-user-group" placeholder="Buscar usuarios para añadir...">
        <div id="search-results-group" class="search-results"></div>
        <div id="group-selected" class="group-selected"></div>
        <button id="btn-create-group">Crear grupo</button>
      </div>
    </div>
  </div>

</div>
<script src="assets/js/app.js?v=6"></script>
</body>
</html>

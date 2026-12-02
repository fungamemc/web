(() => {
  const appEl = document.getElementById('app');
  const meId = parseInt(appEl.dataset.meId, 10);

  const panelList = document.getElementById('panel-list');
  const panelChat = document.getElementById('panel-chat');
  const convListEl = document.getElementById('conversation-list');
  const messagesEl = document.getElementById('messages');
  const chatTitleEl = document.getElementById('chat-title');
  const screenshotBanner = document.getElementById('screenshot-banner');
  const formSend = document.getElementById('form-send');
  const inputMessage = document.getElementById('input-message');
  const inputImage = document.getElementById('input-image');
  const blockedBanner = document.getElementById('blocked-banner');

  let activeConversationId = null;
  let activeConversationType = null;
  let seenScreenshotEventIds = new Set();
  let listPollTimer = null;
  let chatPollTimer = null;
  let renderedMessageEls = new Map(); // message_id -> DOM element
  let lastRenderedDateKey = null;     // para los separadores de fecha
  let activeBlockStatus = { i_blocked: false, blocked_by_other: false };
  let pendingImageFile = null;

  // ---------- Helpers ----------
  function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
  }

  function formatTime(iso) {
    const d = new Date(iso.replace(' ', 'T'));
    return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
  }

  function dateKeyOf(iso) {
    return iso.split(' ')[0];
  }

  function formatDateLabel(dateKey) {
    const d = new Date(dateKey + 'T00:00:00');
    const today = new Date();
    const yesterday = new Date();
    yesterday.setDate(today.getDate() - 1);
    const sameDay = (a, b) => a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
    if (sameDay(d, today)) return 'Hoy';
    if (sameDay(d, yesterday)) return 'Ayer';
    return d.toLocaleDateString([], { day: '2-digit', month: 'long', year: 'numeric' });
  }

  function avatarStyleAttrs(photoPath, color) {
    if (photoPath) return `style="background-image:url('${photoPath}')"`;
    return `style="background:${color || '#54606d'}"`;
  }

  function avatarHtml(initialsText, color, photoPath, online, sizeClass) {
    sizeClass = sizeClass || 'avatar-md';
    const dot = online ? '<span class="avatar-online-dot"></span>' : '';
    return `<span class="avatar-wrap"><div class="avatar ${sizeClass}" ${avatarStyleAttrs(photoPath, color)}>${photoPath ? '' : escapeHtml(initialsText || '?')}</div>${dot}</span>`;
  }

  function renderAvatarInto(el, initialsText, color, photoPath) {
    if (photoPath) {
      el.style.backgroundImage = `url('${photoPath}')`;
      el.textContent = '';
    } else {
      el.style.backgroundImage = '';
      el.style.background = color || '#54606d';
      el.textContent = initialsText || '?';
    }
  }

  const REACTION_EMOJIS = ['👍', '❤️', '😂', '😮', '😢', '🙏'];

  async function api(url, options = {}) {
    let res;
    try {
      res = await fetch(url, { headers: options.body instanceof FormData ? {} : { 'Content-Type': 'application/json' }, ...options });
    } catch (err) {
      console.error('Error de red llamando a', url, err);
      return null;
    }
    if (res.status === 401) {
      window.location.href = 'login.php';
      return null;
    }
    try {
      return await res.json();
    } catch (err) {
      console.error('Respuesta no-JSON de', url, '(revisa error_log de PHP / migraciones SQL)', err);
      return null;
    }
  }

  // ---------- Conversation list ----------
  async function loadConversations() {
    const data = await api('api/get_conversations.php');
    if (!data) return;
    convListEl.innerHTML = '';
    if (!data.conversations.length) {
      convListEl.innerHTML = '<div class="conv-empty">No tienes chats todavía.<br>Pulsa ✏️ para empezar uno.</div>';
      return;
    }
    for (const conv of data.conversations) {
      const item = document.createElement('div');
      item.className = 'conv-item';
      item.innerHTML = `
        ${avatarHtml(conv.initials, conv.avatar_color, conv.avatar_photo, conv.online, 'avatar-md')}
        <div class="conv-texts">
          <div class="conv-name">${escapeHtml(conv.display_name)}${conv.type === 'group' ? ' 👥' : ''}</div>
          <div class="conv-preview">${conv.preview ? escapeHtml(conv.preview) : 'Sin mensajes todavía'}</div>
        </div>
      `;
      item.addEventListener('click', () => openConversation(conv.id, conv.type, conv.display_name, conv.initials, conv.avatar_color, conv.avatar_photo));
      convListEl.appendChild(item);
    }
  }

  // ---------- Chat window ----------
  let activeOtherProfile = null;

  function openConversation(id, type, name, initialsText, color, photoPath) {
    activeConversationId = id;
    activeConversationType = type;
    seenScreenshotEventIds = new Set();
    renderedMessageEls = new Map();
    lastRenderedDateKey = null;
    activeOtherProfile = null;
    activeBlockStatus = { i_blocked: false, blocked_by_other: false };
    replyingTo = null;
    pendingImageFile = null;
    document.getElementById('reply-preview').classList.add('hidden');
    document.getElementById('image-preview').classList.add('hidden');
    blockedBanner.classList.add('hidden');
    formSend.classList.remove('hidden');
    messagesEl.innerHTML = '';
    chatTitleEl.textContent = name;
    renderAvatarInto(document.getElementById('chat-avatar'), initialsText, color, photoPath);
    document.getElementById('chat-subtitle').textContent = '';
    screenshotBanner.classList.add('hidden');
    panelList.classList.add('hidden');
    panelChat.classList.remove('hidden');
    pollMessages();
    clearInterval(chatPollTimer);
    chatPollTimer = setInterval(pollMessages, 2500);
    inputMessage.focus();
  }

  function closeConversation() {
    activeConversationId = null;
    clearInterval(chatPollTimer);
    panelChat.classList.add('hidden');
    panelList.classList.remove('hidden');
    loadConversations();
  }

  async function pollMessages() {
    if (!activeConversationId) return;
    const data = await api(`api/get_messages.php?conversation_id=${activeConversationId}&since_id=0`);
    if (!data) return;

    if (data.other_profile) activeOtherProfile = data.other_profile;
    if (data.block_status) activeBlockStatus = data.block_status;

    applyBlockUi();

    // Subtítulo: prioridad "escribiendo..." > el que venga del servidor (en línea / últ. vez / descripción / participantes)
    if (data.typing_users && data.typing_users.length) {
      const label = data.typing_users.length === 1
        ? `${data.typing_users[0]} está escribiendo...`
        : `${data.typing_users.join(', ')} están escribiendo...`;
      document.getElementById('chat-subtitle').textContent = label;
    } else {
      document.getElementById('chat-subtitle').textContent = data.header_subtitle || '';
    }
    if (data.other_profile) {
      renderAvatarInto(document.getElementById('chat-avatar'), data.other_profile.initials, data.other_profile.avatar_color, data.other_profile.avatar_photo);
    }

    const atBottom = messagesEl.scrollTop + messagesEl.clientHeight >= messagesEl.scrollHeight - 40;
    let hasNew = false;
    for (const m of data.messages) {
      if (renderedMessageEls.has(m.id)) {
        updateMessageRow(renderedMessageEls.get(m.id), m);
      } else {
        appendMessage(m);
        hasNew = true;
      }
    }
    if (hasNew && atBottom) messagesEl.scrollTop = messagesEl.scrollHeight;

    for (const ev of data.screenshot_events) {
      if (!seenScreenshotEventIds.has(ev.id)) {
        seenScreenshotEventIds.add(ev.id);
        showScreenshotWarning(ev.username, ev.confidence);
      }
    }
  }

  function applyBlockUi() {
    if (activeConversationType !== 'direct') { blockedBanner.classList.add('hidden'); formSend.classList.remove('hidden'); return; }
    if (activeBlockStatus.i_blocked) {
      blockedBanner.textContent = '🚫 Has bloqueado a este usuario. Desbloquéalo desde su perfil para volver a escribirle.';
      blockedBanner.classList.remove('hidden');
      formSend.classList.add('hidden');
    } else if (activeBlockStatus.blocked_by_other) {
      blockedBanner.textContent = '🚫 No puedes enviar mensajes a este usuario.';
      blockedBanner.classList.remove('hidden');
      formSend.classList.add('hidden');
    } else {
      blockedBanner.classList.add('hidden');
      formSend.classList.remove('hidden');
    }
  }

  function renderReactionBar(reactions, messageId) {
    if (!reactions || !reactions.length) return '';
    const pills = reactions.map(r => `
      <span class="reaction-pill ${r.me ? 'mine' : ''}" data-emoji="${r.emoji}" data-message-id="${messageId}">
        ${r.emoji}<span class="count">${r.count}</span>
      </span>`).join('');
    return `<div class="reaction-bar">${pills}</div>`;
  }

  function bindReactionPillClicks(container) {
    container.querySelectorAll('.reaction-pill').forEach(pill => {
      pill.addEventListener('click', () => {
        toggleReaction(pill.dataset.messageId, pill.dataset.emoji);
      });
    });
  }

  function readTickHtml(m) {
    if (m.read_status === null || m.read_status === undefined) return '';
    const cls = m.read_status === 'read' ? 'read' : '';
    return `<span class="read-tick ${cls}">${m.read_status === 'read' ? '✓✓' : '✓'}</span>`;
  }

  function buildMessageRowHtml(m, mine) {
    let bubbleInner;
    if (m.is_deleted) {
      bubbleInner = `<div class="msg-deleted">🚫 Mensaje eliminado</div>`;
    } else {
      const replyHtml = m.reply_to ? `
        <div class="msg-reply-quote">
          <div class="quote-name">${escapeHtml(m.reply_to.sender_name)}</div>
          <div class="quote-body">${m.reply_to.is_deleted ? 'Mensaje eliminado' : escapeHtml(m.reply_to.body || '')}</div>
        </div>` : '';
      const contentHtml = m.message_type === 'image'
        ? `<img src="${m.image_path}" class="msg-image" alt="imagen" onclick="window.open('${m.image_path}','_blank')">`
        : `<div>${escapeHtml(m.body)}</div>`;
      bubbleInner = `
        ${!mine ? `<div class="msg-sender">${escapeHtml(m.sender_name)}</div>` : ''}
        ${replyHtml}
        ${contentHtml}
        <div class="msg-time">${formatTime(m.created_at)} ${mine ? readTickHtml(m) : ''}</div>
      `;
    }

    return `
      ${!mine ? avatarHtml(m.sender_initials, m.sender_avatar_color, m.sender_avatar_photo, false, 'avatar-sm') : ''}
      <div class="msg-wrap">
        <div class="msg-bubble msg ${mine ? 'msg-me' : 'msg-them'}" data-message-id="${m.id}">
          ${bubbleInner}
        </div>
        <div class="reaction-bar-slot">${renderReactionBar(m.reactions, m.id)}</div>
      </div>
      ${!m.is_deleted ? `<button type="button" class="msg-dots" data-message-id="${m.id}">⋯</button>` : ''}
    `;
  }

  function bindMessageRowEvents(row, m, mine) {
    const dotsBtn = row.querySelector('.msg-dots');
    if (dotsBtn) dotsBtn.addEventListener('click', () => openActionSheet(m, mine));
    bindReactionPillClicks(row);
  }

  function maybeInsertDateDivider(m) {
    const key = dateKeyOf(m.created_at);
    if (key !== lastRenderedDateKey) {
      const div = document.createElement('div');
      div.className = 'date-divider';
      div.textContent = formatDateLabel(key);
      messagesEl.appendChild(div);
      lastRenderedDateKey = key;
    }
  }

  function appendMessage(m) {
    maybeInsertDateDivider(m);
    const mine = m.sender_id === meId;
    const row = document.createElement('div');
    row.className = 'msg-row ' + (mine ? 'mine' : '');
    row.dataset.messageId = m.id;
    row.innerHTML = buildMessageRowHtml(m, mine);
    bindMessageRowEvents(row, m, mine);
    messagesEl.appendChild(row);
    renderedMessageEls.set(m.id, row);
  }

  function updateMessageRow(row, m) {
    const mine = m.sender_id === meId;
    row.innerHTML = buildMessageRowHtml(m, mine);
    bindMessageRowEvents(row, m, mine);
  }

  // ---------- Menú de acciones (···): reaccionar, responder, eliminar ----------
  const actionSheet = document.getElementById('msg-action-sheet');
  let actionSheetMessage = null;

  function openActionSheet(m, mine) {
    actionSheetMessage = m;
    const reactionsEl = document.getElementById('action-sheet-reactions');
    reactionsEl.innerHTML = REACTION_EMOJIS.map(e => `<button type="button" data-emoji="${e}">${e}</button>`).join('');
    reactionsEl.querySelectorAll('button').forEach(btn => {
      btn.addEventListener('click', () => {
        toggleReaction(m.id, btn.dataset.emoji);
        actionSheet.classList.add('hidden');
      });
    });
    document.getElementById('action-delete-everyone').classList.toggle('hidden', !mine);
    actionSheet.classList.remove('hidden');
  }

  document.getElementById('action-cancel').addEventListener('click', () => actionSheet.classList.add('hidden'));
  actionSheet.addEventListener('click', (e) => { if (e.target === actionSheet) actionSheet.classList.add('hidden'); });

  document.getElementById('action-reply').addEventListener('click', () => {
    if (!actionSheetMessage) return;
    startReply(actionSheetMessage);
    actionSheet.classList.add('hidden');
  });

  async function deleteMessage(scope) {
    if (!actionSheetMessage) return;
    const confirmText = scope === 'everyone'
      ? '¿Eliminar este mensaje para todos? Se mostrará como eliminado.'
      : '¿Eliminar este mensaje solo para ti?';
    if (!confirm(confirmText)) return;
    const res = await api('api/delete_message.php', {
      method: 'POST',
      body: JSON.stringify({ message_id: actionSheetMessage.id, scope }),
    });
    actionSheet.classList.add('hidden');
    if (res && res.ok) {
      if (scope === 'everyone') {
        const row = renderedMessageEls.get(actionSheetMessage.id);
        if (row) updateMessageRow(row, { ...actionSheetMessage, is_deleted: true, body: '', reactions: [] });
      } else {
        const row = renderedMessageEls.get(actionSheetMessage.id);
        if (row) { row.remove(); renderedMessageEls.delete(actionSheetMessage.id); }
      }
    }
    pollMessages();
  }

  document.getElementById('action-delete-me').addEventListener('click', () => deleteMessage('me'));
  document.getElementById('action-delete-everyone').addEventListener('click', () => deleteMessage('everyone'));

  async function toggleReaction(messageId, emoji) {
    await api('api/react_message.php', { method: 'POST', body: JSON.stringify({ message_id: messageId, emoji }) });
    pollMessages();
  }

  // ---------- Responder a un mensaje ----------
  let replyingTo = null;
  const replyPreview = document.getElementById('reply-preview');

  function startReply(m) {
    replyingTo = m;
    document.getElementById('reply-preview-name').textContent = m.sender_id === meId ? 'Tú' : m.sender_name;
    document.getElementById('reply-preview-body').textContent = m.is_deleted ? 'Mensaje eliminado' : (m.message_type === 'image' ? '📷 Foto' : m.body);
    replyPreview.classList.remove('hidden');
    inputMessage.focus();
  }

  document.getElementById('reply-preview-cancel').addEventListener('click', () => {
    replyingTo = null;
    replyPreview.classList.add('hidden');
  });

  function showScreenshotWarning(username, confidence) {
    const text = confidence === 'high'
      ? `⚠️ ${username} ha hecho una captura de pantalla`
      : `⚠️ ${username} podría haber hecho una captura (cambió de app)`;
    screenshotBanner.textContent = text;
    screenshotBanner.classList.remove('hidden');
    setTimeout(() => screenshotBanner.classList.add('hidden'), 6000);
  }

  // ---------- Envío de imagen ----------
  const imagePreview = document.getElementById('image-preview');
  inputImage.addEventListener('change', () => {
    const file = inputImage.files[0];
    if (!file) return;
    if (file.size > 5 * 1024 * 1024) { alert('La imagen pesa más de 5MB'); inputImage.value = ''; return; }
    pendingImageFile = file;
    imagePreview.classList.remove('hidden');
    imagePreview.querySelector('.preview-name').textContent = file.name;
    const reader = new FileReader();
    reader.onload = (e) => { imagePreview.querySelector('img').src = e.target.result; };
    reader.readAsDataURL(file);
  });
  document.getElementById('image-preview-cancel').addEventListener('click', () => {
    pendingImageFile = null;
    inputImage.value = '';
    imagePreview.classList.add('hidden');
  });

  formSend.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!activeConversationId) return;

    if (pendingImageFile) {
      const fd = new FormData();
      fd.append('conversation_id', activeConversationId);
      fd.append('image', pendingImageFile);
      if (replyingTo) fd.append('reply_to_id', replyingTo.id);
      const res = await api('api/send_image.php', { method: 'POST', body: fd });
      pendingImageFile = null;
      inputImage.value = '';
      imagePreview.classList.add('hidden');
      replyingTo = null;
      replyPreview.classList.add('hidden');
      if (res && res.ok) pollMessages();
      return;
    }

    const body = inputMessage.value.trim();
    if (!body) return;
    inputMessage.value = '';
    const payload = { conversation_id: activeConversationId, body };
    if (replyingTo) payload.reply_to_id = replyingTo.id;
    const res = await api('api/send_message.php', { method: 'POST', body: JSON.stringify(payload) });
    replyingTo = null;
    replyPreview.classList.add('hidden');
    if (res && res.ok) pollMessages();
  });

  // ---------- "Escribiendo..." ----------
  let typingCooldown = false;
  inputMessage.addEventListener('input', () => {
    if (!activeConversationId || typingCooldown) return;
    typingCooldown = true;
    api('api/typing.php', { method: 'POST', body: JSON.stringify({ conversation_id: activeConversationId }) });
    setTimeout(() => { typingCooldown = false; }, 2000);
  });

  document.getElementById('btn-back').addEventListener('click', closeConversation);
  document.getElementById('btn-logout').addEventListener('click', () => window.location.href = 'logout.php');

  // ---------- Detección de capturas ----------
  function reportScreenshot(confidence) {
    if (!activeConversationId) return;
    const payload = JSON.stringify({ conversation_id: activeConversationId, confidence });
    if (navigator.sendBeacon) {
      navigator.sendBeacon('api/screenshot_event.php', new Blob([payload], { type: 'application/json' }));
    } else {
      api('api/screenshot_event.php', { method: 'POST', body: payload });
    }
  }

  window.addEventListener('keyup', (e) => { if (e.key === 'PrintScreen') reportScreenshot('high'); });
  window.addEventListener('keydown', (e) => {
    if (e.metaKey && e.shiftKey && (e.key === '3' || e.key === '4' || e.key === '5')) reportScreenshot('high');
  });
  document.addEventListener('visibilitychange', () => { if (document.hidden) reportScreenshot('low'); });

  // ---------- Modal: nuevo chat ----------
  const modal = document.getElementById('modal-new-chat');
  document.getElementById('btn-new-chat').addEventListener('click', () => modal.classList.remove('hidden'));
  document.getElementById('modal-close').addEventListener('click', () => modal.classList.add('hidden'));

  document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      const tab = btn.dataset.tab;
      document.getElementById('tab-direct').classList.toggle('hidden', tab !== 'direct');
      document.getElementById('tab-group').classList.toggle('hidden', tab !== 'group');
    });
  });

  let searchTimer;
  document.getElementById('search-user').addEventListener('input', (e) => {
    clearTimeout(searchTimer);
    const q = e.target.value.trim();
    searchTimer = setTimeout(async () => {
      const resultsEl = document.getElementById('search-results');
      if (!q) { resultsEl.innerHTML = ''; return; }
      const data = await api(`api/search_users.php?q=${encodeURIComponent(q)}`);
      resultsEl.innerHTML = '';
      for (const u of data.users) {
        const item = document.createElement('div');
        item.className = 'search-result-item';
        item.innerHTML = `<span>${escapeHtml(u.show_name)}</span><button>Chatear</button>`;
        item.querySelector('button').addEventListener('click', async () => {
          const res = await api('api/create_conversation.php', { method: 'POST', body: JSON.stringify({ type: 'direct', user_id: u.id }) });
          if (res && res.conversation_id) {
            modal.classList.add('hidden');
            openConversation(res.conversation_id, 'direct', u.show_name, u.initials, u.avatar_color, u.avatar_photo);
          }
        });
        resultsEl.appendChild(item);
      }
    }, 300);
  });

  const selectedGroupUsers = new Map();
  function renderGroupSelected() {
    const el = document.getElementById('group-selected');
    el.innerHTML = '';
    for (const [id, name] of selectedGroupUsers) {
      const chip = document.createElement('span');
      chip.className = 'chip';
      chip.textContent = name + ' ✕';
      chip.addEventListener('click', () => { selectedGroupUsers.delete(id); renderGroupSelected(); });
      el.appendChild(chip);
    }
  }

  let searchGroupTimer;
  document.getElementById('search-user-group').addEventListener('input', (e) => {
    clearTimeout(searchGroupTimer);
    const q = e.target.value.trim();
    searchGroupTimer = setTimeout(async () => {
      const resultsEl = document.getElementById('search-results-group');
      if (!q) { resultsEl.innerHTML = ''; return; }
      const data = await api(`api/search_users.php?q=${encodeURIComponent(q)}`);
      resultsEl.innerHTML = '';
      for (const u of data.users) {
        const item = document.createElement('div');
        item.className = 'search-result-item';
        item.innerHTML = `<span>${escapeHtml(u.show_name)}</span><button>Añadir</button>`;
        item.querySelector('button').addEventListener('click', () => { selectedGroupUsers.set(u.id, u.show_name); renderGroupSelected(); });
        resultsEl.appendChild(item);
      }
    }, 300);
  });

  document.getElementById('btn-create-group').addEventListener('click', async () => {
    const name = document.getElementById('group-name').value.trim();
    if (!name) { alert('Ponle un nombre al grupo'); return; }
    if (selectedGroupUsers.size < 1) { alert('Añade al menos un usuario'); return; }
    const res = await api('api/create_conversation.php', { method: 'POST', body: JSON.stringify({ type: 'group', name, user_ids: [...selectedGroupUsers.keys()] }) });
    if (res && res.conversation_id) {
      modal.classList.add('hidden');
      selectedGroupUsers.clear();
      renderGroupSelected();
      openConversation(res.conversation_id, 'group', name, initialsFromName(name), '#6a5acd', null);
    }
  });

  // ---------- Mi perfil ----------
  const AVATAR_COLORS = ['#3ba7a0', '#d97757', '#6a5acd', '#c9506b', '#4a90d9', '#e0a83e', '#5cb85c', '#8e7cc3'];
  let myProfile = null;
  let selectedColor = AVATAR_COLORS[0];

  async function loadMyProfile() {
    try {
      const data = await api('api/get_profile.php');
      if (!data || !data.profile) throw new Error('Respuesta inválida de get_profile.php');
      myProfile = data.profile;
      selectedColor = myProfile.avatar_color || AVATAR_COLORS[0];
      renderAvatarInto(document.getElementById('my-avatar'), myProfile.initials, myProfile.avatar_color, myProfile.avatar_photo);
    } catch (err) {
      console.error('No se pudo cargar el perfil. ¿Ejecutaste las migraciones SQL?', err);
    }
  }

  function openMyProfileModal() {
    if (!myProfile) {
      alert('No se pudo cargar tu perfil. Revisa que hayas importado todas las migraciones SQL en tu base de datos.');
      return;
    }
    document.getElementById('profile-display-name').value = myProfile.display_name || '';
    document.getElementById('profile-status').value = myProfile.status || '';
    selectedColor = myProfile.avatar_color;
    renderAvatarInto(document.getElementById('profile-avatar-preview'), myProfile.initials, selectedColor, myProfile.avatar_photo);
    renderColorPicker();
    document.getElementById('modal-my-profile').classList.remove('hidden');
  }

  document.getElementById('my-avatar').addEventListener('click', openMyProfileModal);
  document.getElementById('btn-my-profile').addEventListener('click', openMyProfileModal);
  document.getElementById('profile-close').addEventListener('click', () => document.getElementById('modal-my-profile').classList.add('hidden'));

  function renderColorPicker() {
    const el = document.getElementById('color-picker');
    el.innerHTML = '';
    for (const color of AVATAR_COLORS) {
      const sw = document.createElement('div');
      sw.className = 'color-swatch' + (color === selectedColor ? ' selected' : '');
      sw.style.background = color;
      sw.addEventListener('click', () => {
        selectedColor = color;
        renderColorPicker();
        if (!myProfile.avatar_photo) renderAvatarInto(document.getElementById('profile-avatar-preview'), myProfile.initials, selectedColor, null);
      });
      el.appendChild(sw);
    }
  }

  document.getElementById('profile-display-name').addEventListener('input', (e) => {
    const val = e.target.value.trim() || myProfile.username;
    if (!myProfile.avatar_photo) renderAvatarInto(document.getElementById('profile-avatar-preview'), initialsFromName(val), selectedColor, null);
  });

  function initialsFromName(name) {
    name = name.trim();
    if (!name) return '?';
    const parts = name.split(/\s+/);
    if (parts.length >= 2) return (parts[0][0] + parts[1][0]).toUpperCase();
    return name.slice(0, 2).toUpperCase();
  }

  document.getElementById('btn-save-profile').addEventListener('click', async () => {
    const display_name = document.getElementById('profile-display-name').value.trim();
    const status = document.getElementById('profile-status').value.trim();
    const res = await api('api/update_profile.php', { method: 'POST', body: JSON.stringify({ display_name, status, avatar_color: selectedColor }) });
    if (res && res.ok) {
      document.getElementById('modal-my-profile').classList.add('hidden');
      await loadMyProfile();
      loadConversations();
    }
  });

  document.getElementById('input-avatar-photo').addEventListener('change', async (e) => {
    const file = e.target.files[0];
    if (!file) return;
    if (file.size > 3 * 1024 * 1024) { alert('La imagen pesa más de 3MB'); return; }
    const fd = new FormData();
    fd.append('photo', file);
    const res = await api('api/upload_avatar.php', { method: 'POST', body: fd });
    if (res && res.ok) {
      myProfile.avatar_photo = res.avatar_photo;
      renderAvatarInto(document.getElementById('profile-avatar-preview'), myProfile.initials, selectedColor, myProfile.avatar_photo);
      renderAvatarInto(document.getElementById('my-avatar'), myProfile.initials, myProfile.avatar_color, myProfile.avatar_photo);
      loadConversations();
    } else {
      alert('No se pudo subir la foto.');
    }
    e.target.value = '';
  });

  document.getElementById('btn-remove-photo').addEventListener('click', async () => {
    const res = await api('api/remove_avatar.php', { method: 'POST', body: JSON.stringify({}) });
    if (res && res.ok) {
      myProfile.avatar_photo = null;
      renderAvatarInto(document.getElementById('profile-avatar-preview'), myProfile.initials, selectedColor, null);
      renderAvatarInto(document.getElementById('my-avatar'), myProfile.initials, myProfile.avatar_color, null);
      loadConversations();
    }
  });

  // ---------- Perfil del contacto (chats 1 a 1) + bloqueo ----------
  document.getElementById('chat-header-info').addEventListener('click', () => {
    if (!activeOtherProfile) return; // no aplica en grupos
    renderAvatarInto(document.getElementById('contact-avatar'), activeOtherProfile.initials, activeOtherProfile.avatar_color, activeOtherProfile.avatar_photo);
    document.getElementById('contact-name').textContent = activeOtherProfile.display_name;
    document.getElementById('contact-username').textContent = '@' + activeOtherProfile.username;
    document.getElementById('contact-presence').textContent = activeOtherProfile.presence ? activeOtherProfile.presence.text : '';
    document.getElementById('contact-status').textContent = activeOtherProfile.status || 'Sin descripción';

    const blockBtn = document.getElementById('btn-toggle-block');
    blockBtn.textContent = activeBlockStatus.i_blocked ? '✅ Desbloquear usuario' : '🚫 Bloquear usuario';
    blockBtn.onclick = async () => {
      const action = activeBlockStatus.i_blocked ? 'unblock' : 'block';
      const res = await api('api/block_user.php', { method: 'POST', body: JSON.stringify({ user_id: activeOtherProfile.id, action }) });
      if (res && res.ok) {
        activeBlockStatus.i_blocked = action === 'block';
        blockBtn.textContent = activeBlockStatus.i_blocked ? '✅ Desbloquear usuario' : '🚫 Bloquear usuario';
        applyBlockUi();
      }
    };

    document.getElementById('modal-contact-profile').classList.remove('hidden');
  });
  document.getElementById('contact-profile-close').addEventListener('click', () => document.getElementById('modal-contact-profile').classList.add('hidden'));

  // ---------- Init ----------
  loadMyProfile();
  loadConversations();
  listPollTimer = setInterval(() => { if (!activeConversationId) loadConversations(); }, 5000);
})();

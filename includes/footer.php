</main>
<footer class="main-footer">
    <div class="footer-container layout-s1">

        <div class="footer-info">
            <p class="layout-s2">&copy; <?= date('Y') ?> <span class="brand-text">FunGameMC</span>. Todos los derechos reservados.</p>
            <p class="layout-s3">No estamos afiliados a Microsoft o Mojang AB</p>
            <p class="layout-s4">Web desarrollada por <a href="https://fungamemc.net/" title="FunGameMC | Inicio" class="layout-s5"><b>FunGameMC</b></a></p>
        </div>

        <div class="footer-legal" id="footer-legal-wrap">
            <button class="footer-legal-btn" id="footer-legal-toggle" onclick="toggleLegalMenu()" aria-expanded="false" aria-haspopup="true">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="layout-s6"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                Información Legal
                <svg class="footer-legal-chevron" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
            </button>

            <div class="footer-legal-menu" id="footer-legal-menu" role="menu">
                <a href="/legal/aviso-legal"      class="footer-legal-item" role="menuitem">
                    <span class="flm-icon">⚖️</span>
                    <span>Aviso Legal</span>
                </a>
                <a href="/legal/privacidad" class="footer-legal-item" role="menuitem">
                    <span class="flm-icon">🔒</span>
                    <span>Política de Privacidad</span>
                </a>
                <a href="/legal/cookies"    class="footer-legal-item" role="menuitem">
                    <span class="flm-icon">🍪</span>
                    <span>Política de Cookies</span>
                </a>
                <a href="/legal/condiciones-tienda"     class="footer-legal-item" role="menuitem">
                    <span class="flm-icon">🛒</span>
                    <span>Términos de la Tienda</span>
                </a>
                <a href="/legal/normas"     class="footer-legal-item" role="menuitem">
                    <span class="flm-icon">📋</span>
                    <span>Normas de la Comunidad</span>
                </a>
            </div>
        </div>

        <div class="footer-socials layout-s7">
            <a href="https://discord.gg/DvBBepy2hR" target="_blank" rel="noopener" title="Discord"
               class="layout-s8"
               onmouseover="this.style.borderColor='#5865F2';this.style.background='rgba(88,101,242,.15)'"
               onmouseout="this.style.borderColor='#2a2e38';this.style.background='#1e222a'">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="#5865F2"><path d="M20.317 4.37a19.791 19.791 0 0 0-4.885-1.515.074.074 0 0 0-.079.037c-.21.375-.444.864-.608 1.25a18.27 18.27 0 0 0-5.487 0 12.64 12.64 0 0 0-.617-1.25.077.077 0 0 0-.079-.037A19.736 19.736 0 0 0 3.677 4.37a.07.07 0 0 0-.032.027C.533 9.046-.32 13.58.099 18.057c.002.022.015.043.03.056a19.9 19.9 0 0 0 5.993 3.03.077.077 0 0 0 .084-.028 14.09 14.09 0 0 0 1.226-1.994.076.076 0 0 0-.041-.106 13.107 13.107 0 0 1-1.872-.892.077.077 0 0 1-.008-.128 10.2 10.2 0 0 0 .372-.292.074.074 0 0 1 .077-.01c3.928 1.793 8.18 1.793 12.062 0a.074.074 0 0 1 .078.01c.12.098.246.198.373.292a.077.077 0 0 1-.006.127 12.299 12.299 0 0 1-1.873.892.077.077 0 0 0-.041.107c.36.698.772 1.362 1.225 1.993a.076.076 0 0 0 .084.028 19.839 19.839 0 0 0 6.002-3.03.077.077 0 0 0 .032-.054c.5-5.177-.838-9.674-3.549-13.66a.061.061 0 0 0-.031-.03z"/></svg>
            </a>

            <a href="https://www.tiktok.com/@fungamemc" target="_blank" rel="noopener" title="TikTok"
               class="layout-s8"
               onmouseover="this.style.borderColor='#fff';this.style.background='rgba(255,255,255,.08)'"
               onmouseout="this.style.borderColor='#2a2e38';this.style.background='#1e222a'">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="#fff"><path d="M19.59 6.69a4.83 4.83 0 0 1-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 0 1-2.88 2.5 2.89 2.89 0 0 1-2.89-2.89 2.89 2.89 0 0 1 2.89-2.89c.28 0 .54.04.79.1V9.01a6.32 6.32 0 0 0-.79-.05 6.34 6.34 0 0 0-6.34 6.34 6.34 6.34 0 0 0 6.34 6.34 6.34 6.34 0 0 0 6.33-6.34V8.69a8.16 8.16 0 0 0 4.77 1.52V6.74a4.85 4.85 0 0 1-1-.05z"/></svg>
            </a>

            <a href="https://www.youtube.com/@fungamemc" target="_blank" rel="noopener" title="YouTube"
               class="layout-s8"
               onmouseover="this.style.borderColor='#FF0000';this.style.background='rgba(255,0,0,.15)'"
               onmouseout="this.style.borderColor='#2a2e38';this.style.background='#1e222a'">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="#FF0000"><path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg>
            </a>

            <a href="https://www.instagram.com/fungamemc" target="_blank" rel="noopener" title="Instagram"
               class="layout-s8"
               onmouseover="this.style.borderColor='#E1306C';this.style.background='rgba(225,48,108,.15)'"
               onmouseout="this.style.borderColor='#2a2e38';this.style.background='#1e222a'">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="url(#ig)"><defs><linearGradient id="ig" x1="0%" y1="100%" x2="100%" y2="0%"><stop offset="0%" stop-color="#F58529"/><stop offset="50%" stop-color="#E1306C"/><stop offset="100%" stop-color="#833AB4"/></linearGradient></defs><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 1 0 0 12.324 6.162 6.162 0 0 0 0-12.324zM12 16a4 4 0 1 1 0-8 4 4 0 0 1 0 8zm6.406-11.845a1.44 1.44 0 1 0 0 2.881 1.44 1.44 0 0 0 0-2.881z"/></svg>
            </a>
        </div>
    </div>
</footer>

<div class="chatbot-container" data-nosnippet>
    <div id="chatbot-window" class="chatbot-window hidden">
        <div class="chatbot-header">
            <div class="bot-info">
                <div class="bot-avatar">🤖</div>
                <div><h4>Soporte FunGameMC</h4><span class="bot-status">● En línea</span></div>
            </div>
            <button id="chatbot-close" class="chatbot-close">✖</button>
        </div>
        <div id="chatbot-messages" class="chatbot-messages">
            <div class="message bot-message">¡Hola, aventurero! Soy el asistente oficial de FunGameMC. ¿En qué puedo ayudarte hoy?</div>
        </div>
        <div class="chatbot-input-area">
            <input type="text" id="chatbot-input" placeholder="Escribe tu pregunta aquí...">
            <button id="chatbot-send" class="btn-send-chat">➤</button>
        </div>
    </div>
    <button id="chatbot-toggle" class="chatbot-toggle">💬</button>
</div>

<script src="/public/js/layout-legal.js?v=<?= @filemtime(__DIR__ . '/../public/js/layout-legal.js') ?: time() ?>" defer></script>

<script src="/public/js/layout-chatbot.js?v=<?= @filemtime(__DIR__ . '/../public/js/layout-chatbot.js') ?: time() ?>" defer></script>

<script src="/public/js/layout-scroll.js?v=<?= @filemtime(__DIR__ . '/../public/js/layout-scroll.js') ?: time() ?>" defer></script>
<script src="/public/js/reveal.js?v=<?= @filemtime(__DIR__ . '/../public/js/reveal.js') ?: time() ?>" defer></script>

<script src="/public/js/app.js" defer></script>
</body>
</html>

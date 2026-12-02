<?php
// ============================================
// CONFIGURACIÓN - EDITA ESTOS DATOS
// ============================================
define('DB_HOST', 'localhost');
define('DB_NAME', 'chat');
define('DB_USER', 'mc');
define('DB_PASS', 'M1c09CD5s4dcc0');

// Nombre de la app (se muestra en el título)
define('APP_NAME', 'FunGameMC Chat');
// ============================================

session_start();

date_default_timezone_set('Europe/Madrid'); // cámbialo si tu servidor está en otra zona horaria

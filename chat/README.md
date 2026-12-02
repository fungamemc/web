# Mini Chat — Instrucciones de instalación

## 1. Sube los archivos
Sube toda la carpeta `chatapp/` a tu servidor, por ejemplo a una subcarpeta de tu dominio:
`public_html/chat/` → quedará accesible en `tudominio.com/chat/`

## 2. Crea la base de datos
En phpMyAdmin (o consola MySQL):
1. Crea una base de datos nueva (o usa una existente), por ejemplo `chatapp`.
2. Importa el archivo `sql/schema.sql` en esa base de datos (pestaña "Importar").

## 3. Configura la conexión
Edita `config.php` y pon tus datos reales:

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'chatapp');
define('DB_USER', 'tu_usuario_mysql');
define('DB_PASS', 'tu_password_mysql');
```

## 4. Crea tu cuenta y hazte admin
1. Entra en `tudominio.com/chat/register.php` y crea tu cuenta normal.
2. En phpMyAdmin, ejecuta (cambiando `tu_usuario` por el nombre que usaste):

```sql
UPDATE users SET is_admin = 1 WHERE username = 'tu_usuario';
```

3. Ya puedes entrar al panel admin en `tudominio.com/chat/admin/login.php` con esa misma cuenta.

## 5. Requisitos del servidor
- PHP 7.4 o superior (con extensión PDO MySQL, viene activada por defecto en Apache normal).
- MySQL / MariaDB.
- No necesitas Node.js, WebSockets ni nada adicional: todo funciona con PHP + Apache normal.

## Novedades (v2): perfiles y reacciones
Si ya tenías la versión anterior instalada, importa además `sql/migration_v2_profiles_reactions.sql` en tu base de datos (solo esa, no vuelvas a importar `schema.sql`). Si instalas desde cero, `schema.sql` ya incluye todo.

- **Perfil**: botón 👤 arriba a la derecha (o tocando tu avatar) para poner nombre a mostrar, estado y color de avatar.
- **Perfil de contacto**: toca el nombre/avatar en la cabecera de un chat 1 a 1 para ver su mini perfil.

## Novedades (v3): responder, eliminar y menú de acciones
Importa también `sql/migration_v3_reply_delete.sql` si ya tenías instalada una versión anterior.

- Cada mensaje tiene un botón **⋯** al lado. Al tocarlo aparece un menú abajo con: reaccionar (fila de emojis), **responder** y, si es tuyo, **eliminar**.
- Al eliminar un mensaje, se sustituye por "🚫 Mensaje eliminado" para todos (como WhatsApp), y se conserva en la base de datos solo para que las respuestas a ese mensaje sigan teniendo sentido.
- Al responder, aparece una cita del mensaje original justo encima del nuevo mensaje.

## ⚠️ Si algo no funciona tras actualizar
1. **Asegúrate de haber importado TODOS los `.sql` de la carpeta `sql/`** correspondientes a tu instalación (mira las fechas: v2 y v3 si vienes de la versión original). Si una tabla o columna no existe, esa función falla en silencio o con error 500.
2. **Haz un refresco forzado del navegador** (Ctrl+Shift+R en Windows/Linux, Cmd+Shift+R en Mac) o borra caché — los navegadores guardan `app.js` y `style.css` en caché y si no cambia el nombre del archivo no siempre se actualizan solos. Ya añadimos `?v=3` a esos archivos para forzar la recarga, pero un refresco forzado la primera vez no está de más.
3. **Revisa la consola del navegador** (F12 → pestaña "Console"). Si ves errores en rojo mencionando `get_profile.php`, `get_messages.php`, etc., casi siempre es porque falta ejecutar alguna migración SQL.
4. Asegúrate de haber **subido TODOS los archivos** de nuevo (especialmente `assets/js/app.js`, `assets/css/style.css`, `index.php`, y toda la carpeta `api/`), no solo algunos.

## Novedades (v4): mejoras "profesionales"
Importa `sql/migration_v4_pro_features.sql` si ya tenías cualquier versión anterior instalada.

- **✓✓ Leído**: en tus propios mensajes verás ✓ (enviado) o ✓✓ azul (leído por todos los demás).
- **"Escribiendo..."**: aparece bajo el nombre del chat mientras el otro usuario escribe.
- **Separadores de fecha**: "Hoy", "Ayer" o la fecha, entre bloques de mensajes.
- **Enviar imágenes**: botón 📷 junto al campo de texto. Se guardan en `uploads/images/`.
- **En línea / última vez**: se muestra bajo el nombre del contacto (sustituye a la descripción cuando aplica; la descripción sigue visible en el mini perfil).
- **Eliminar mensaje "para mí" o "para todos"**: el menú ⋯ ahora ofrece ambas opciones.
- **Bloquear / desbloquear usuarios**: desde el mini perfil de un contacto. Un usuario bloqueado (en cualquier dirección) no puede escribir en ese chat.
- **Foto de perfil real**: en "Mi perfil" puedes subir una foto (se guarda en `uploads/avatars/`) o quitarla y volver a las iniciales.
- **Límite de intentos de login**: 5 fallos seguidos bloquean la cuenta 10 minutos.
- **Panel admin → "Usuarios y bloqueos"**: lista todas las cuentas (con botón para desbloquear el acceso si se bloquearon por intentos fallidos) y todos los bloqueos entre usuarios (con botón para eliminarlos), sin depender de que los propios usuarios los quiten.

### Importante sobre permisos de carpetas
Las carpetas `uploads/images/` y `uploads/avatars/` deben tener permisos de escritura para el usuario de Apache (normalmente `www-data`). Si tu hosting lo requiere, ejecuta:
```
chmod -R 755 uploads/
```
Si al subir una imagen te da error "No se pudo guardar la imagen", es casi siempre un problema de permisos en esas carpetas.

### Simplificación asumida
Para mantenerlo simple, el estado de "leído" es binario (enviado ✓ / leído ✓✓), sin un tercer estado de "entregado" independiente — es una simplificación razonable dado que no hay WebSockets ni notificaciones push.

## Cómo funciona
- **Cuentas**: registro libre en `register.php`, login en `login.php`.
- **Chats**: 1 a 1 y grupos, desde el botón ✏️ dentro de la app.
- **Actualización de mensajes**: la app consulta el servidor cada ~2.5 segundos (no es un chat "instantáneo" tipo WebSocket, pero para uso entre pocas personas se siente fluido).
- **Aviso de capturas**:
  - En **ordenador**: detecta la tecla `Impr Pant` y `Cmd+Shift+3/4/5` en Mac → aviso "ha hecho una captura" (fiable).
  - En **móvil**: detecta cuando el usuario cambia de app o minimiza el navegador → aviso "podría haber hecho una captura" (poco fiable, es una limitación técnica de los navegadores móviles, no hay forma de detectar capturas reales ahí).
- **Panel admin** (`admin/`): lista todas las conversaciones y permite descargar cualquiera como `.txt` con todos los mensajes.

## Notas de seguridad (nivel básico, como pediste)
- Las contraseñas se guardan con `password_hash` (no en texto plano).
- Las consultas SQL usan sentencias preparadas (protegido contra inyección SQL básica).
- Los mensajes se guardan en la base de datos sin cifrar — si alguien accede a tu MySQL, puede leerlos. Para tu caso de uso (sin conversaciones sensibles) esto es aceptable, pero si en el futuro quieres subir el nivel, se puede añadir cifrado.

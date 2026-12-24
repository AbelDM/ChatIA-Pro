=== ChatIA Pro ===
Contributors: abeldaza
Tags: chatbot, ai, rag, gemini, groq, wordpress search, legal repository, infant peru
Requires at least: 6.4
Tested up to: 6.7
Requires PHP: 8.1
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Asistente inteligente híbrido (RAG local en español + IA con capa gratuita) para repositorios documentales, normativa de infancia y contenido WordPress.

== Description ==

**ChatIA Pro** es un plugin profesional para WordPress diseñado inicialmente para **INFANT Perú** y adaptable a cualquier organización que necesite un asistente documental preciso, ligero y seguro en hosting compartido cPanel.

= Características principales =

* **Motor Híbrido Intercambiable:**
  * *Modo Local (Offline-First):* Motor BM25/TF-IDF en español implementado en PHP puro (normalización de tildes, stopwords, lematización ligera y refuerzo para citas normativas). Sin costos ni APIs obligatorias.
  * *Modo IA Híbrido con RAG:* Conexión nativa mediante `wp_remote_post()` a **Google Gemini API**, **Groq API** o cualquier endpoint **OpenAI-compatible**. Inyecta los fragmentos más relevantes de la base local bajo un *System Prompt* estricto anti-alucinación, con respaldo automático al modo local si falla la API externa.
* **Base de Conocimiento Documental:** CRUD completo con título, categoría/tipo, estado normativo (`Vigente`, `En trámite`, `Aprobado`, `Publicado`, `Archivado`), año, autor/entidad, cita bibliográfica/jurídica, URL y palabras clave. Incluye importador/exportador JSON y CSV y carga automática de datos semilla al activar.
* **Indexador Automático de WordPress (Auto-Sync):** Sincroniza en tiempo real `post`, `page` y `Custom Post Types` públicos seleccionados (`save_post`, `before_delete_post`), excluye borradores, contenido privado o con contraseña, incluye metabox *"Excluir de ChatIA Pro"* y reindexación manual por lotes vía AJAX.
* **Frontend Mobile-First (< 25 KB sin jQuery):** Botón flotante personalizable, burbuja configurable (*"¿Tienes alguna duda?"* con cierre `×`), ventana adaptable a pantalla completa (`100dvh`) en móviles `< 768px`, tarjetas de cita con badges de tipo/estado, chips de preguntas rápidas y shortcode `[chatiapro]`.
* **Seguridad y Privacidad:** API Keys cifradas (`sodium_crypto_secretbox` / OpenSSL AES-256), Rate Limiting por IP hasheada, campo honeypot anti-spam, validación de nonces, sentencias preparadas y analítica local anonimizada sin rastreadores externos.
* **Auto-actualización desde GitHub:** Integrado con `pre_set_site_transient_update_plugins` y `plugins_api`.

== Installation ==

1. Sube la carpeta `chatiapro` al directorio `/wp-content/plugins/` o instala el archivo `.zip` desde *Plugins > Añadir nuevo*.
2. Activa el plugin desde el menú *Plugins* de WordPress. Se crearán automáticamente las tablas SQL y los 12 documentos semilla iniciales.
3. Configura el widget, la burbuja flotante, el motor RAG/IA y el indexador web en el menú **ChatIA Pro** del escritorio.
4. Opcionalmente, inserta el asistente en cualquier página dedicada usando el shortcode `[chatiapro]` o `[chatiapro height="600px"]`.

== Changelog ==

= 1.1.0 =
* Personalización completa desde WordPress de textos, íconos (presets SVG o URL personalizada para botón y avatar), tipografía (familia de fuente, tamaño, grosor, color principal y secundario) y cajas (fondos, burbujas de usuario/asistente, bordes, radios, ancho, tamaño del botón y sombras).
* Nuevo enfoque y tono conversacional cercano (como charla entre dos personas) centrado en infancias y adolescencias del Perú y América Latina, aclarando que el asistente es informativo y no especialista en leyes.

= 1.0.2 =
* Corregido el error "Tu sesión de consulta expiró" para visitantes no logueados y páginas cacheadas eliminando la dependencia de `wp_nonce` en el endpoint público `/wp-json/ciap/v1/chat`.
* Añadida validación de cabeceras `Origin`/`Referer` del mismo dominio (`home_url()` / `site_url()`) junto con el campo honeypot anti-spam y el Rate Limiter por IP hasheada.
* Mantenidos intactos `wp_nonce` y `current_user_can('manage_options')` en todas las acciones administrativas y AJAX del panel.

= 1.0.1 =
* Actualizado el modelo por defecto de Google Gemini a `gemini-3.5-flash-lite` y añadida opción `gemini-3.8-flash`.
* Eliminados los modelos obsoletos `gemini-2.0-flash` y `gemini-2.5-flash` (con migración automática en instalaciones previas).
* Agregado campo editable de modelo personalizado con `<datalist>` sincronizado para ingresar cualquier ID de modelo desde WordPress sin editar código.
* Verificada la construcción del endpoint `https://generativelanguage.googleapis.com/v1beta/models/{modelo}:generateContent` con limpieza automática del prefijo `models/`.

= 1.0.0 =
* Lanzamiento inicial completo de ChatIA Pro (motor híbrido RAG + IA, base documental con seed INFANT Perú, auto-indexador WordPress, frontend mobile-first, panel de 5 pestañas y auto-actualizador GitHub).

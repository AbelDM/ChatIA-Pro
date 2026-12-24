# ChatIA Pro — Plugin WordPress

Asistente inteligente híbrido (**RAG local en español + IA con capa gratuita**) diseñado inicialmente para **INFANT Perú** y adaptable a cualquier organización que requiera resolver consultas sobre normativa nacional e internacional de infancia y adolescencia, proyectos de ley, dictámenes, investigaciones, tesis y contenido público de WordPress.

## Características principales

- **Motor Híbrido Intercambiable:**
  - **Modo Local (Offline-First):** Motor BM25/TF-IDF en español en PHP puro (normalización de tildes, stopwords, lematización ligera y refuerzo para números normativos). Sin costos ni APIs obligatorias.
  - **Modo IA Híbrido con RAG:** Conector nativo mediante `wp_remote_post()` hacia **Google Gemini API**, **Groq API** o cualquier endpoint **OpenAI-compatible**, con respaldo automático al modo local si falla la API externa.
- **Base de Conocimiento Documental:** CRUD completo en `{prefix}ciap_knowledge` con categoría/tipo, estado (`Vigente`, `En trámite`, `Aprobado`, `Publicado`, `Archivado`, `Derogado`), año, autor/entidad, cita bibliográfica/jurídica, URL, palabras clave, importador/exportador JSON y CSV, y datos semilla de INFANT Perú y normativa clave de infancia.
- **Indexador Automático de WordPress (Auto-Sync):** Sincroniza en tiempo real `post`, `page` y `Custom Post Types` públicos (`save_post`, `before_delete_post`), excluye borradores/privados/protegidos con contraseña, añade metabox *"Excluir de ChatIA Pro"* y reindexación manual por lotes vía AJAX.
- **Frontend Mobile-First (< 25 KB sin jQuery):** Botón flotante personalizable, burbuja `"¿Tienes alguna duda?"` editable y cerrable, panel adaptable a `100dvh` en móviles `< 768px`, tarjetas de citas con badges de tipo/estado, chips rápidos y shortcode `[chatiapro]`.
- **Seguridad OWASP y Privacidad:** API Keys cifradas (`sodium_crypto_secretbox` / OpenSSL AES-256), Rate Limiting por IP hasheada, campo honeypot anti-spam, nonces, sentencias preparadas y analítica local anonimizada.
- **Auto-actualizaciones desde GitHub:** Conectado a `https://raw.githubusercontent.com/AbelDM/wp-plugins-updates/main/chatiapro/info.json`.

## Instalación

1. Descarga el paquete `chatiapro-1.0.0.zip` desde el repositorio de actualizaciones o empaqueta el repositorio con carpeta raíz `chatiapro/`.
2. En WordPress, ve a **Plugins → Añadir nuevo → Subir plugin** y activa **ChatIA Pro**.
3. Configura el asistente en el menú **ChatIA Pro** del escritorio.
4. Opcionalmente, inserta el chat en cualquier página usando el shortcode `[chatiapro]` o `[chatiapro height="600px"]`.

## Requisitos

- WordPress 6.4+
- PHP 8.1+
- Sin dependencias de Composer ni SDKs externos (optimizado para hosting compartido cPanel).

## Autor

- **Abel Daza** — [WhatsApp +51 994447715](https://wa.me/51994447715)

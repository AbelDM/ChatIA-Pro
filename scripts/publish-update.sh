#!/usr/bin/env bash
# Empaqueta ChatIA Pro en chatiapro-<version>.zip listo para WordPress y actualiza info.json
# en una copia local de AbelDM/wp-plugins-updates.
#
# Uso:
#   ./scripts/publish-update.sh [ruta_a_wp_plugins_updates]

set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
UPDATES_REPO="${1:-${REPO_ROOT}/../wp-plugins-updates}"

VERSION="$(sed -n 's/^ \* Version:[[:space:]]*\(.*\)$/\1/p' "${REPO_ROOT}/chatiapro.php" | head -n1 | tr -d '\r')"
if [[ -z "${VERSION}" ]]; then
	echo "Error: no se pudo leer Version desde chatiapro.php" >&2
	exit 1
fi

ZIP_NAME="chatiapro-${VERSION}.zip"
TARGET_DIR="${UPDATES_REPO}/chatiapro"
TMP_STAGE="$(mktemp -d)"
trap 'rm -rf "${TMP_STAGE}"' EXIT

mkdir -p "${TMP_STAGE}/chatiapro" "${TARGET_DIR}"

# Copiar únicamente los archivos de producción del plugin.
cp "${REPO_ROOT}/chatiapro.php" "${TMP_STAGE}/chatiapro/"
cp "${REPO_ROOT}/uninstall.php" "${TMP_STAGE}/chatiapro/"
cp "${REPO_ROOT}/readme.txt" "${TMP_STAGE}/chatiapro/"
cp -R "${REPO_ROOT}/includes" "${TMP_STAGE}/chatiapro/"
cp -R "${REPO_ROOT}/assets" "${TMP_STAGE}/chatiapro/"
cp -R "${REPO_ROOT}/data" "${TMP_STAGE}/chatiapro/"

# Generar el archivo ZIP con carpeta raíz chatiapro/.
(
	cd "${TMP_STAGE}"
	python3 -c "
import os, zipfile
with zipfile.ZipFile('${TARGET_DIR}/${ZIP_NAME}', 'w', zipfile.ZIP_DEFLATED) as zf:
    for root, _, files in os.walk('chatiapro'):
        for f in sorted(files):
            full = os.path.join(root, f)
            zf.write(full, full)
"
)

NOW_UTC="$(date -u '+%Y-%m-%d %H:%M:%S')"
DOWNLOAD_URL="https://raw.githubusercontent.com/AbelDM/wp-plugins-updates/main/chatiapro/${ZIP_NAME}"

cat > "${TARGET_DIR}/info.json" <<EOF
{
  "name": "ChatIA Pro",
  "slug": "chatiapro",
  "version": "${VERSION}",
  "author": "<a href='https://wa.me/51994447715'>Abel Daza</a>",
  "homepage": "https://github.com/AbelDM/ChatIA-Pro",
  "download_url": "${DOWNLOAD_URL}",
  "requires": "6.4",
  "tested": "6.7",
  "requires_php": "8.1",
  "last_updated": "${NOW_UTC}",
  "sections": {
    "description": "<p>Asistente inteligente híbrido (RAG local en español + IA con capa gratuita) para consultas sobre INFANT Perú, instrumentos jurídicos de infancia y adolescencia, proyectos de ley, dictámenes, investigaciones, tesis y contenido público de WordPress.</p>",
    "changelog": "<h4>${VERSION}</h4><ul><li>Versión ${VERSION} de ChatIA Pro publicada para auto-actualización desde GitHub.</li></ul>"
  }
}
EOF

echo "Paquete generado: ${TARGET_DIR}/${ZIP_NAME}"
echo "Manifiesto actualizado: ${TARGET_DIR}/info.json"

if [[ "${2:-}" == "--release" ]] && command -v gh >/dev/null 2>&1; then
	TAG="v${VERSION}"
	echo "Creando GitHub Release ${TAG} en AbelDM/ChatIA-Pro..."
	gh release create "${TAG}" "${TARGET_DIR}/${ZIP_NAME}" \
		-R AbelDM/ChatIA-Pro \
		--title "ChatIA Pro ${TAG}" \
		--generate-notes
fi

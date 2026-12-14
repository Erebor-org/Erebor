#!/bin/sh
# Déplie les visuels du jeu servis par le site (la liste blanche de
# frontend/src/data/dofus-assets.json) dans un dossier : frontend/public/dofus
# en local, build/dofus en CI (les deux Dockerfiles le copient).
#
#   sh tools/dofus-assets/fetch.sh --zip "Dofus 3 visuels Erebor.zip"   # zip local
#   sh tools/dofus-assets/fetch.sh --out build/dofus                    # Release GitHub
#
# Sans --zip, le zip est téléchargé depuis la Release GitHub nommée dans
# dofus-assets.json (jeton dans GH_TOKEN ou GITHUB_TOKEN si le dépôt est privé).
# L'empreinte sha256 est toujours vérifiée. Le pack ne se modifie jamais à la
# main : on relance l'extraction (extract_dofus_assets.py) et on publie une
# nouvelle Release.
set -eu

ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../.." && pwd)
CONF="$ROOT/frontend/src/data/dofus-assets.json"
OUT="$ROOT/frontend/public/dofus"
ZIP=""
REPO="${GITHUB_REPOSITORY:-Erebor-org/Erebor}"

while [ $# -gt 0 ]; do
  case "$1" in
    --zip) ZIP="$2"; shift 2 ;;
    --out) OUT="$2"; shift 2 ;;
    --repo) REPO="$2"; shift 2 ;;
    *) echo "Option inconnue : $1" >&2; exit 2 ;;
  esac
done

# dofus-assets.json est écrit une clé par ligne : sed suffit, sans jq ni node.
field() { sed -n "s/^ *\"$1\": *\"\([^\"]*\)\".*/\1/p" "$CONF" | head -n 1; }
VERSION=$(field version)
RELEASE=$(field release)
ASSET=$(field asset)
SHA=$(field sha256)
INCLUDE=$(sed -n '/"include"/,/]/p' "$CONF" | sed -n 's/^ *"\([^":]*\)",\{0,1\} *$/\1/p')
[ -n "$VERSION" ] && [ -n "$SHA" ] && [ -n "$INCLUDE" ] || { echo "dofus-assets.json illisible" >&2; exit 1; }

command -v unzip >/dev/null || { echo "unzip est nécessaire" >&2; exit 1; }

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

if [ -z "$ZIP" ]; then
  TOKEN="${GH_TOKEN:-${GITHUB_TOKEN:-}}"
  API="https://api.github.com/repos/$REPO/releases/tags/$RELEASE"
  echo "Release $RELEASE ($REPO)"
  if [ -n "$TOKEN" ]; then
    curl -fsSL --retry 5 --retry-all-errors -H "Authorization: Bearer $TOKEN" "$API" -o "$TMP/release.json"
  else
    curl -fsSL --retry 5 --retry-all-errors "$API" -o "$TMP/release.json"
  fi
  # La réponse de l'API est indentée : dans chaque objet « asset », la ligne
  # "url" précède la ligne "name".
  URL=$(awk -v name="$ASSET" '
    /"url": *"https:\/\/api.github.com\/repos\/.*\/releases\/assets\/[0-9]+"/ { match($0, /https:[^"]+/); u = substr($0, RSTART, RLENGTH) }
    /"name": *"/ { if (index($0, "\"" name "\"")) { print u; exit } }
  ' "$TMP/release.json")
  if [ -z "$URL" ] && command -v python3 >/dev/null; then
    URL=$(python3 -I -c 'import json,sys; r=json.load(open(sys.argv[1])); print(next((a["url"] for a in r.get("assets", []) if a.get("name") == sys.argv[2]), ""))' "$TMP/release.json" "$ASSET")
  fi
  [ -n "$URL" ] || { echo "Fichier $ASSET introuvable dans la Release $RELEASE" >&2; exit 1; }
  ZIP="$TMP/$ASSET"
  if [ -n "$TOKEN" ]; then
    curl -fSL --retry 5 --retry-all-errors -H "Authorization: Bearer $TOKEN" -H "Accept: application/octet-stream" "$URL" -o "$ZIP"
  else
    curl -fSL --retry 5 --retry-all-errors -H "Accept: application/octet-stream" "$URL" -o "$ZIP"
  fi
fi

[ -f "$ZIP" ] || { echo "Zip introuvable : $ZIP" >&2; exit 1; }

if command -v sha256sum >/dev/null; then GOT=$(sha256sum "$ZIP" | cut -d' ' -f1); else GOT=$(shasum -a 256 "$ZIP" | cut -d' ' -f1); fi
[ "$GOT" = "$SHA" ] || { echo "Empreinte inattendue : $GOT (attendu $SHA). Mets à jour dofus-assets.json si le pack a changé." >&2; exit 1; }

# On vide le dossier sans le supprimer : le backend le monte (docker-compose, /dofus) ; un dossier
# recréé laisserait le conteneur sur l'ancien, vide, jusqu'à son redémarrage.
mkdir -p "$OUT"
find "$OUT" -mindepth 1 -delete
# shellcheck disable=SC2086
set -f
PATTERNS=""
for p in $INCLUDE; do PATTERNS="$PATTERNS $p*"; done
unzip -q "$ZIP" $PATTERNS -d "$OUT"
set +f
cp "$CONF" "$OUT/dofus-assets.json"
echo "$VERSION" > "$OUT/VERSION"
echo "Pack $VERSION déplié dans $OUT ($(find "$OUT" -type f | wc -l | tr -d ' ') fichiers, $(du -sh "$OUT" | cut -f1))"

#!/usr/bin/env bash
# Baut lokal das Plugin-ZIP und ein Git-Bundle des Repositorys.
#   dist/fines-finest-widerrufsbutton-<version>.zip   nur der Plugin-Ordner (wie das Release-ZIP)
#   dist/fines-finest-widerrufsbutton.bundle          ganzes Repository als Sicherung
# Aufruf aus dem Repository:  bash bin/build-zip.sh
# Gebaut wird der eingecheckte Stand (HEAD). Nicht eingecheckte Änderungen kommen nicht hinein.
set -euo pipefail

cd "$(dirname "$0")/.."
SLUG="fines-finest-widerrufsbutton"
VERSION=$(grep -m1 -E '^ \* Version:' "$SLUG/$SLUG.php" | awk '{print $3}')
if [ -z "$VERSION" ]; then
	echo "Version im Plugin-Kopf nicht gefunden." >&2
	exit 1
fi
if [ -n "$(git status --porcelain -- "$SLUG")" ]; then
	echo "Hinweis: Im Plugin-Ordner gibt es nicht eingecheckte Änderungen. Gebaut wird HEAD." >&2
fi

mkdir -p dist
ZIP="dist/$SLUG-$VERSION.zip"
rm -f "$ZIP" "dist/$SLUG.bundle"
git archive --format=zip --prefix="$SLUG/" -o "$ZIP" "HEAD:$SLUG"
git bundle create "dist/$SLUG.bundle" --all

echo "Gebaut:"
ls -l "$ZIP" "dist/$SLUG.bundle"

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
# Immer mit LF bauen, auch wenn Git unter Windows core.autocrlf=true hat.
git -c core.autocrlf=false -c core.eol=lf archive --format=zip --prefix="$SLUG/" -o "$ZIP" "HEAD:$SLUG"
git bundle create "dist/$SLUG.bundle" --all

# Prüfen: keine Textdatei im ZIP mit CRLF. Ohne unzip keine Prüfung, also kein ZIP.
if ! command -v unzip > /dev/null 2>&1; then
	echo "Abbruch: unzip fehlt, die Prüfung auf Windows-Zeilenenden ist nicht möglich." >&2
	rm -f "$ZIP"
	exit 1
fi
{
	CRLF=0
	while IFS= read -r f; do
		case "$f" in
			*/ | *.mo | *.png | *.jpg | *.gif | *.webp | *.ico | *.woff | *.woff2) continue ;;
		esac
		if unzip -p "$ZIP" "$f" | grep -q $'\r'; then
			echo "CRLF in $f" >&2
			CRLF=1
		fi
	done < <(unzip -Z1 "$ZIP")
	if [ "$CRLF" -ne 0 ]; then
		echo "Abbruch: Im ZIP stecken Windows-Zeilenenden." >&2
		rm -f "$ZIP"
		exit 1
	fi
	echo "ZIP ohne CRLF geprüft."
}

echo "Gebaut:"
ls -l "$ZIP" "dist/$SLUG.bundle"

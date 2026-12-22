#!/usr/bin/env bash
# Baut lokal das Plugin-ZIP und ein Git-Bundle des Repositorys.
#   dist/fines-finest-widerrufsbutton-<version>.zip   nur der Plugin-Ordner (wie das Release-ZIP)
#   dist/fines-finest-widerrufsbutton.bundle          ganzes Repository als Sicherung (nur lokal, nicht in CI)
# Mit --wporg zusätzlich die Fassung fürs WordPress-Verzeichnis:
#   dist/fines-finest-widerrufsbutton-<version>-wporg.zip
#   ohne eigenen Updater, ohne languages/, ohne Kopfzeilen „Domain Path“ und „Update URI“.
#   Deutsch kommt dort über translate.wordpress.org, Updates kommen aus dem Verzeichnis.
# Aufruf aus dem Repository:  bash bin/build-zip.sh [--wporg]
# Gebaut wird der eingecheckte Stand (HEAD). Nicht eingecheckte Änderungen kommen nicht hinein.
set -euo pipefail

cd "$(dirname "$0")/.."
SLUG="fines-finest-widerrufsbutton"
VERSION=$(grep -m1 -E '^ \* Version:' "$SLUG/$SLUG.php" | awk '{print $3}')
if [ -z "$VERSION" ]; then
	echo "Version im Plugin-Kopf nicht gefunden." >&2
	exit 1
fi
KONST=$(grep -m1 -E "define\( 'FFWB_VERSION'" "$SLUG/$SLUG.php" | sed -E "s/.*'([0-9.]+)'.*/\1/")
STABLE=$(grep -m1 -E '^Stable tag:' "$SLUG/readme.txt" | awk '{print $3}')
if [ "$VERSION" != "$KONST" ] || [ "$VERSION" != "$STABLE" ]; then
	echo "Abbruch: Versionen passen nicht zusammen (Kopf $VERSION, Konstante $KONST, readme $STABLE)." >&2
	exit 1
fi
if [ -n "$(git status --porcelain -- "$SLUG")" ]; then
	echo "Hinweis: Im Plugin-Ordner gibt es nicht eingecheckte Änderungen. Gebaut wird HEAD." >&2
fi

mkdir -p dist
ZIP="dist/$SLUG-$VERSION.zip"
WZIP="dist/$SLUG-$VERSION-wporg.zip"
rm -f "$ZIP" "$WZIP"
# Ohne unzip keine Prüfung auf Windows-Zeilenenden, also kein ZIP.
if ! command -v unzip > /dev/null 2>&1; then
	echo "Abbruch: unzip fehlt, die Prüfung auf Windows-Zeilenenden ist nicht möglich." >&2
	exit 1
fi

# Packt einen Git-Baum als ZIP. Immer mit LF, auch wenn Git unter Windows core.autocrlf=true hat.
packen() {
	git -c core.autocrlf=false -c core.eol=lf archive --format=zip --prefix="$SLUG/" -o "$2" "$1"
}

# Prüfen: keine Textdatei im ZIP mit CRLF.
crlf_pruefen() {
	local ZIP="$1" CRLF=0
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
	echo "Ohne CRLF geprüft: $ZIP"
}

packen "HEAD:$SLUG" "$ZIP"
crlf_pruefen "$ZIP"

if [ "${1:-}" = "--wporg" ]; then
	# Eigener Index: Der Arbeitsordner und der Index des Repositorys bleiben unberührt.
	export GIT_INDEX_FILE="$PWD/dist/.wporg-index"
	rm -f "$GIT_INDEX_FILE"
	git read-tree "HEAD:$SLUG"
	git rm -rq --cached languages includes/class-ffwb-updater.php
	KOPF=$(git show "HEAD:$SLUG/$SLUG.php" | sed -E '/^[ *]*(Domain Path|Update URI):/d' | git hash-object -w --stdin)
	LIES=$(git show "HEAD:$SLUG/readme.txt" | sed -E '/^Updates come from the public GitHub repository/,+1d; s/, updates via GitHub\././; s/ update packages accepted only from this plugin.s GitHub releases,//' | git hash-object -w --stdin)
	git update-index --cacheinfo "100644,$KOPF,$SLUG.php" --cacheinfo "100644,$LIES,readme.txt"
	BAUM=$(git write-tree)
	rm -f "$GIT_INDEX_FILE"
	unset GIT_INDEX_FILE
	packen "$BAUM" "$WZIP"
	crlf_pruefen "$WZIP"
	if unzip -Z1 "$WZIP" | grep -qE 'languages/|updater' || unzip -p "$WZIP" "$SLUG/$SLUG.php" | grep -qE 'Update URI|Domain Path' || unzip -p "$WZIP" "$SLUG/readme.txt" | grep -qi 'github'; then
		echo "Abbruch: In der Verzeichnis-Fassung steckt noch etwas, das dort nicht hineingehört." >&2
		rm -f "$WZIP"
		exit 1
	fi
fi

if [ -z "${CI:-}" ]; then
	rm -f "dist/$SLUG.bundle"
	git bundle create "dist/$SLUG.bundle" --all
fi

echo "Gebaut:"
ls -l dist/"$SLUG"*

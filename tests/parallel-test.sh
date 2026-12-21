#!/bin/bash
# S5 und Nachprüfung 1: Die Bremse zählt auch bei gleichzeitigen Anfragen richtig.
# Startet acht Prozesse gleichzeitig, jeder zählt 25-mal denselben Zähler hoch.
# Erwartet: Endstand genau 200. Jeder Aufruf bekam einen eigenen Stand (1 bis 200, jeder einmal).
#
# Aufruf: bash tests/parallel-test.sh "<wp-Befehl>"   zum Beispiel  bash tests/parallel-test.sh "bash /pfad/wp.sh"
# Der Zähler wird am Ende gelöscht.

WP=${1:-wp}
DIR=$(cd "$(dirname "$0")" && pwd)
N=8
TMP=$(mktemp -d)

for i in $(seq 1 $N); do
	$WP eval-file "$DIR/parallel-zaehlen.php" > "$TMP/p$i.txt" 2>/dev/null &
done
wait

IST=$($WP eval-file "$DIR/parallel-zaehlen.php" ergebnis 2>/dev/null | tail -1)
SOLL=$((N * 25))
cat "$TMP"/p*.txt | tr -d '\r' | grep -E '^[0-9]+$' | sort -n > "$TMP/alle.txt"
ALLE=$(wc -l < "$TMP/alle.txt" | tr -d ' ')
STAENDE=$(uniq "$TMP/alle.txt" | wc -l | tr -d ' ')
ERSTER=$(head -1 "$TMP/alle.txt")
LETZTER=$(tail -1 "$TMP/alle.txt")
rm -rf "${TMP:?}"

OK=0
FEHL=0
if [ "$IST" = "$SOLL" ]; then
	OK=$((OK + 1))
else
	echo "FEHLER: Zähler $IST statt $SOLL"
	FEHL=$((FEHL + 1))
fi
if [ "$ALLE" = "$SOLL" ] && [ "$STAENDE" = "$SOLL" ] && [ "$ERSTER" = "1" ] && [ "$LETZTER" = "$SOLL" ]; then
	OK=$((OK + 1))
else
	echo "FEHLER: $STAENDE verschiedene eigene Stände bei $ALLE Aufrufen, von $ERSTER bis $LETZTER"
	FEHL=$((FEHL + 1))
fi
echo "Paralleltest: $OK bestanden, $FEHL fehlgeschlagen (Zähler $IST von $SOLL, $STAENDE verschiedene eigene Stände)."
[ "$FEHL" -eq 0 ]

#!/bin/bash
# S5: Die Bremse zählt auch bei gleichzeitigen Anfragen richtig.
# Startet acht Prozesse gleichzeitig, jeder zählt 25-mal denselben Zähler hoch. Erwartet: genau 200.
#
# Aufruf: bash tests/parallel-test.sh "<wp-Befehl>"   zum Beispiel  bash tests/parallel-test.sh "bash /pfad/wp.sh"
# Der Zähler wird am Ende gelöscht.

WP=${1:-wp}
DIR=$(cd "$(dirname "$0")" && pwd)
N=8

for i in $(seq 1 $N); do
	$WP eval-file "$DIR/parallel-zaehlen.php" > /dev/null 2>&1 &
done
wait

IST=$($WP eval-file "$DIR/parallel-zaehlen.php" ergebnis 2>/dev/null | tail -1)
SOLL=$((N * 25))
if [ "$IST" = "$SOLL" ]; then
	echo "Paralleltest: 1 bestanden, 0 fehlgeschlagen (Zähler $IST von $SOLL)."
else
	echo "FEHLER: Zähler $IST statt $SOLL"
	echo "Paralleltest: 0 bestanden, 1 fehlgeschlagen."
	exit 1
fi

# Changelog

## 1.10.1

- Die Verbindungsdaten (Verschlüsselung, Access Code, API Key, Public Key, Private Key) stehen nicht mehr im Reiter „Einstellungen“, sondern im Reiter „Status“, nur zur Ansicht. Bisher hat eine Einstellungsseite, die vor dem Verbinden geöffnet und danach gespeichert wurde, die alten (meist leeren) Werte zurückgeschrieben und damit die neue Verbindung beendet.
- Beim Verbinden trägt Komfortkasse die Verbindungsdaten weiter selbst ein. Beim Update bleiben sie erhalten.

## 1.10.0

- Verbinden per Button: Im Reiter „Status“ startet „Mit Komfortkasse verbinden“ (nach dem Verbinden „Neu verbinden“) die Verbindung. Der Shop erzeugt dafür ein Einmal-Token, das 60 Minuten gilt; Sie melden sich bei Komfortkasse an und bestätigen. Ein Konto bei Komfortkasse allein reicht nicht mehr, um einen Shop zu verbinden.
- Neue Verbindungsdaten nimmt das Plugin nur mit gültigem Token an. Ohne Token gilt nur der bereits gespeicherte Zugriffscode.
- Der Shop muss per https erreichbar sein.
- Fehlermeldungen beim Verbinden enthalten keine gespeicherten Werte mehr, Antworten kommen als Text (text/plain).
- Ein neuer Zugriffscode wirkt sofort (der Plugin-Cache des Shops wird geleert).

## 1.9.7

- Benachrichtigung über neue Bestellungen nur noch über HTTPS.
- Aktion „test“ verlangt den Zugriffscode, Vergleich mit hash_equals.
- Robustere Verarbeitung von Parametern und unbekannten Bestellnummern, Anpassungen für PHP 8.2.
- Bestellungen: Übertragen werden nur noch Bestellungen der letzten zwölf Monate, Währungen als ISO-Code (z. B. EUR).
- Uhrzeit des Zahlungseingangs: Die Minuten werden richtig gespeichert.

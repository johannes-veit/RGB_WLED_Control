# JVWLEDLightControl – RGB_WLED_Control

## v0.1.2 / Build 3 – ausschließlich lesende Diagnose
Eigenständige IP-Symcon-9.0-Bibliothek. Kein WLED-Schreibpfad, keine Timer, kein Polling, keine dauerhafte Netzwerkverbindung, keine Änderungen an JVGaragentor oder JVAmpel. Zwei String-Variablen: Status und Diagnose. Die Kachel dient aktuell zur Inbetriebnahme, nicht zur Lichtsteuerung.

### Inbetriebnahme
1. Modulverwaltung: Repository https://github.com/johannes-veit/RGB_WLED_Control hinzufügen.
2. Instanz „JV WLED Garagenbeleuchtung“ anlegen. Tor- und Ampelinstanz bei eindeutiger Zuordnung automatisch, sonst manuell auswählen.
3. Tor geschlossen lassen. Konfiguration übernehmen. Lokale Werte und IDs werden automatisch gelesen. Bei Signal 0 und bestätigter Endlage ZU „Einrichtung prüfen / WLED-Istzustände lesen“ ausführen. Diagnose aus Symcon kopieren. Keine Änderung der UDP-Einstellungen erforderlich.
4. Eine Torfahrt ist für die Ersteinrichtung nicht notwendig. Spätere Fahrtests erfolgen separat. Erwartet: Endlage ZU true, AUF false, beide Fahrtrichtungen false, AUF-/ZU-Relais false, STOP-Relais true, beide Onlinewerte true. Die tatsächlich vorhandenen IDs werden aus der Instanzkonfiguration gelesen.
5. Die Diagnose ist eine Momentaufnahme, keine garantierte Schreibfreigabe. Nicht für Produktivbeleuchtung freigegeben.

### Zielarchitektur
Version 1.0: gemeinsame oder individuelle RGB+CCT-Bedienung (beide Zonen, EIN/AUS und Hauptschalter, Erhalt der letzten Party-Einstellungen), eigene HTML-SDK-Kachel im Stil von JVGaragentor, keine zusätzliche Hardware. Gemeinsame Bedienung als logische Kopplung in Symcon; dauerhafte UDP-Isolation erst nach ausdrücklicher Inbetriebnahmeentscheidung. JVAmpel besitzt die alleinige Zuständigkeit für Ampelszenen und Wiederherstellung. Keine Änderung an Presets, Watchdog, Firmware, Boot-Einstellungen oder Torsteuerung.

### Freigabeblocker
Referenz JVAmpel 1.2.23 Build 29. Der vorhandene Ampelstatus ist Text, kein stabiler Freigabevertrag. Gemeinsame Semaphore ist nicht priorisiert, HTTP-Timeout bedeutet nicht, dass der Server einen Befehl verworfen hat. Ein externer Torstart kann vor der Rückmeldung stattfinden. Bei zwei WLAN-Controllern gibt es keine atomare Transaktion. Daher keine absolute Prioritätsgarantie; Schreibbetrieb erst nach Integrationstests, Hardwaretests und ausdrücklicher Freigabe. Wenn absolute Nichtbeeinflussung verlangt wird, bleibt nur getrennte Hardware oder geräteinterne Priorität. Kein automatisches Replay oder Rollback.

### Tests
`php tests/guard.php` prüft die reine Diagnosepolitik; `php -l JVWLEDLightControl/module.php` prüft die PHP-Syntax. Die reale Symcon-SDK-Integration und WLED-Antworten müssen vor Ort bestätigt werden. Keine Hardwaretests durchgeführt.

### Einmalige Farbübernahme im individuellen Betrieb (Anforderung v1.0)
- Reiter LED vorne: „Lichtfarbe von LED hinten übernehmen“; Reiter LED hinten: „Lichtfarbe von LED vorne übernehmen“.
- Kopiert einmalig den aktuellen bestätigten manuellen Farbzustand (RGB bzw. Weißlicht einschließlich CCT) der anderen Zone. Keine Änderung von Helligkeit, EIN/AUS, logischem Sync-Modus oder UDP-Konfiguration; bei ausgeschalteter Zielzone bleibt sie aus.
- Quelle und Ziel anhand frischer, gültiger Istzustände bestimmen; keine Ampelfarben oder zwischengespeicherten Ampelzustände übernehmen. Bei identischer Farbe keinen Schreibbefehl senden. Höchstens ein manueller Schreibbefehl an die Zielzone, nur über die zentrale Vorrangprüfung; während Ampelphase/Wiederherstellung oder unklarer Freigabe gesperrt. Kein Replay, kein automatisches Nachsynchronisieren.
- Abnahmetests: beide Kopierrichtungen, RGB und CCT, Ziel AUS, unterschiedliche Helligkeit, identische Farben, Torstart zwischen Lesen und Schreiben, fehlende Gerätebestätigung. Noch nicht in der ausschließlich lesenden Diagnoseversion implementiert.

# JVWLEDLightControl – RGB_WLED_Control

## v0.2.4 / Build 8 – kontrollierter Schreibtest
Eigenständige IP-Symcon-9.0-Bibliothek. Schreibtest standardmäßig AUS. Keine Timer, kein Polling, keine dauerhafte Netzwerkverbindung, keine Änderungen an JVGaragentor oder JVAmpel. Zwei String-Variablen: Status und Diagnose. Keine produktive Freigabe.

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
- Abnahmetests: beide Kopierrichtungen, RGB und CCT, Ziel AUS, unterschiedliche Helligkeit, identische Farben, Torstart zwischen Lesen und Schreiben, fehlende Gerätebestätigung. Im kontrollierten Schreibtest implementiert. Hardwaretests ausstehend.

### Schreibtest v0.2.0
Die tatsächliche Diagnose bestätigte beide Controller bereits isoliert. Keine UDP-Schreibbefehle. Logischer Sync-Modus ohne Netzverkehr; nächste gemeinsame Bedienaktion setzt beide Zonen. RGB/CCT, Helligkeit, Hauptschalter, individuelle Schalter und einmalige Farbübernahme implementiert. Erst mit ausdrücklich gesetztem Test-Schalter und aktuellem Istzustand möglich. GET /json/si parallel, danach maximal ein POST je Ziel an /json/si mit v:true, unter vorhandener nicht priorisierter Ampel-Semaphore. Eine unbestätigte Antwort sperrt weitere Schreibzugriffe persistent. Quittierung nur bei deaktiviertem Schreibtest und erneuter Diagnose. Keine automatischen Schreibbefehle bei Neustart, Torfahrt oder Wiederherstellung. Bei geänderten Istwerten wird die erste Aktion verworfen und die Anzeige aktualisiert. Während Ampelphasen zeigt die Kachel nur letzte manuelle Messwerte, keine Live-Ampelfarben. Achtung: Bereits abgesendete HTTP-Pakete und physisch noch nicht gemeldeter Torstart bleiben Restrisiken. Keine produktive Nutzung vor Hardwaretest; keine Garantie einer verzögerungsfreien Ampel. Die reale Symcon-Kachel und Schreibantworten müssen vor Ort verifiziert werden.

### Visualisierung v0.2.1
Kompakte Kachel ohne doppelte Überschrift oder dauerhafte Statuszeilen. Schiebeschalter für logische Synchronisierung, kompakte EIN/AUS- und Diagnose-Symbole, maximal verfügbarer Farbkreis ohne feste 220-px-Obergrenze. Höhe aus sichtbarem Viewport/Hostbereich, Querformat mit seitlichen Reglern. Ampelsperre und Fehler weiterhin sichtbar; keine Änderung an PHP, Schreibfreigabe oder WLED-Konfiguration. Layout in echter Symcon-App erneut prüfen.

### Visualisierung v0.2.2
Korrigiert den Android-Screenshot: intrinsische Kachelhöhe statt zirkulärer Begrenzung auf die eigene SDK-Framehöhe, Farbkreis nach verfügbarer Breite und äußerer Viewport-Höhe. Kein Abschneiden durch overflow:hidden oder container-type:size. Bei fest gespeicherter, zu kleiner äußerer Symcon-Kachel muss deren Rasterhöhe einmalig in der Visualisierung angepasst werden. PHP und Ampelvorrang unverändert.

### Visualisierung v0.2.3
Smartphone: größere Touchflächen, kleinere seitliche Innenabstände, maximaler Farbkreisdurchmesser und gemessene intrinsische Höhe. Browser-CI auf Ubuntu 24.04 festgelegt, da der bisherige Ubuntu-26.04-Runner von Playwright 1.58.2 nicht unterstützt wird. Keine PHP- oder Ampeländerung.

### Visualisierung v0.2.4
Beim Öffnen der Kachel und beim erneuten Sichtbarwerden nach App-Wechsel werden beide Geräte einmal parallel gelesen. Ist die Ampel aktiv, erfolgt die Abfrage erst nach bestätigter Freigabe, solange die Kachel sichtbar ist. Kein zyklisches WLED-Polling. Der Aktualisierungsbutton entfällt in der Kachel, bleibt als Installationsdiagnose im Instanzformular. Bedienung bleibt bis zur frischen Abfrage gesperrt. Fehlgeschlagene Abfragen deaktivieren die Schreibfreigabe. Kein WLED-Schreibbefehl aus der automatischen Abfrage. Die reale Symcon-SDK-Anbindung ist vor Ort zu bestätigen.

## v0.2.10 / Build 14 – Kompatibilität JVGaragentor 1.2.26

Die geprüfte Kombination 1.2.26 / Build 32 ist zusätzlich freigegeben. Der Garagentor-Commit 33120ef8 ändert nur den LCN-C1-Kurzbefehl des Schiebetors; die Ampel-Schnittstelle bleibt unverändert. Bestehende Instanzeinstellungen, Schreibfreigabe, Ampelvorrang, Endlagenprüfung und Fehlerverriegelung bleiben unverändert. Unbekannte Versions-/Build-Kombinationen bleiben gesperrt. Kein Fahr- oder Lichtbefehl beim Update. Regressionstests für die neue Kombination und sämtliche lokalen Sperrbedingungen ergänzt.

# Design: Referenz-Entwurf

Hier liegt der **Referenz-Entwurf** des übernommenen Design-Systems **Daylight**:
Beispielseiten, Spezimen und Renderings, erzeugt aus einem gemeinsamen Markup. Er zeigt
den Zielzustand – die App ist noch nicht überall so weit.

| Was | Wo |
|---|---|
| Verbindliche Regeln (Farben, Typografie, Aktionen, Datum …) | [`docs/design/daylight.md`](../docs/design/daylight.md) |
| Umsetzung in der App | `assets/styles/themes/_daylight.scss` (Theme `daylight`) |
| Entwurf, Entscheidungen, Review | [`daylight/README.md`](daylight/README.md), [`daylight/REVIEW.md`](daylight/REVIEW.md) |

Gibt es einen Widerspruch zwischen Entwurf und Regeln, gelten die Regeln; der Entwurf
wird nachgezogen.

## Aufbau

```
design/
  _tools/
    build.py     Generator: gemeinsames Markup → daylight/pages/*.html + Spezimen
    data.py      Demo-Daten (Stichzeitpunkt So 27 Sep 2026, abends)
    base.css     gemeinsame Struktur + A11y-Grundlagen (wird kopiert)
    menu.js      Navigations-Disclosure
    shots.mjs    Renderings via Playwright-Container
    contrast.py  WCAG-Kontraste für die Spezimen-Tabelle
    icons/       Lucide-Icons (dieselbe Bibliothek wie in der App)
  daylight/
    system.json  Palette, Texte, Prinzipien
    css/system.css
    README.md  REVIEW.md
```

Im Repo liegen nur die Quellen. Erzeugt und von Git ignoriert werden
`daylight/index.html` (Spezimen), `daylight/pages/`, `daylight/css/base.css`,
`daylight/css/specimen-swatches.css`,
`daylight/fonts/` (Kopie von `assets/fonts/`), `daylight/js/` und `daylight/shots/`.

Erzeugen:

```bash
python3 design/_tools/build.py
```

```bash
docker compose exec -T playwright node design/_tools/shots.mjs
```

Danach `design/daylight/index.html` im Browser öffnen; Renderings liegen unter
`design/daylight/shots/{mobile,desktop}/` (iPhone 14 @2x und 1280 px).

## Markup-Vorschläge: Stand in der App

Die Beispielseiten nutzen ein verbessertes Markup. Diese Punkte gelten für alle Themes;
das Theme allein kann sie nicht herstellen.

| # | Vorschlag | Stand |
|---|---|---|
| 1 | Login als Button im Kopf, mobil immer sichtbar; eingeloggt Posteingang + Avatar | erledigt (Daylight) |
| 2 | Fünf Hauptpunkte; „Home“ ist das Logo, „PM“ im Kontobereich; CMS-Seiten im Footer | offen |
| 3 | Footer mit Liga-Links, Theme-Auswahl, „Signed in as … · Log out“ | offen |
| 4 | Brotkrumen statt „← Back to …“, Aktionen im Seitenkopf | erledigt |
| 5 | Teams-Rangliste mit Rangspalte, Rang-Abzeichen, mobil als echte Tabelle | offen |
| 6 | „Online now“ oben auf der Spielerseite (Website und Game-Server) | teilweise (nur Website) |
| 7 | Match-Seite: Ergebnis als Satz, Scoreboard, Aufstellungen mit Wertungsänderung | offen |
| 8 | Match-Formular: Fieldsets, Typ als Auswahlkarten, Teamfarbe als Radio-Gruppe, Spieler per Picker (Mitglieder des Teams zuerst), Fehlerzusammenfassung | offen |
| 9 | Nachrichten: Ungelesen in Worten, Empfänger als Chips, Thread | teilweise |
| 13 | Formular „New message“ / „Reply“: ein Feld „To“ für Spieler und Teams (Vorschläge gruppiert), Einstieg „Send message“ auf Spieler- und Teamseite | erledigt (Picker, Einstiege, Antwort mit Original; Karten-Layout der App bleibt) |
| 10 | Startseite aus CMS-Blöcken mit Widgets | offen (fester Hero ist drin) |
| 11 | Seitenkopf mit `<h1>` und Einleitung auf jeder Liste (Teams, Matches, Players) | offen – heute fehlt dort das `<h1>` |
| 12 | Ein Datumsformat (Tag zuerst) über einen gemeinsamen Twig-Filter | erledigt (`time_tag()`, Anzeige in der Zeitzone des Betrachters, UTC±n) |

## Herkunft

Daylight wurde aus mehreren Vorschlägen gewählt. Übernommen aus den übrigen
Entwürfen: Tab-Leiste bis 1024 px, „Menu“ als fünfter Tab, Rang-Bilder unter
`assets/images/ranks/`.

Schriften: SIL Open Font License 1.1 (Lizenztexte in `assets/fonts/`), Icons: ISC (Lucide).

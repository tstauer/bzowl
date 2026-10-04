# Daylight

> Klartext bei Tageslicht – Navigation in Daumenreichweite.

Spezimen `index.html`, Beispielseiten `pages/` und Renderings `shots/` werden erzeugt
(siehe [`../README.md`](../README.md)). Review der Renderings: [`REVIEW.md`](REVIEW.md)

## Idee

Der freundlichste und barriereärmste Vorschlag. Grundlage ist **Atkinson Hyperlegible
Next**, die das Braille Institute für Menschen mit Sehschwäche entworfen hat (eindeutige
I/l/1, 0/O). Farbe kommt als **Komplementärpaar mit fester Bedeutung**: Ultramarin
orientiert (Kopf, Navigation, Links, Info), Mandarine handelt (Primär-Buttons, Login,
Sieger, „New“). Auf dem Handy liegt die Navigation als **Tab-Leiste unten**.

## Regeln

Die verbindlichen Regeln (Farben und ihre Bedeutung, Aktionen, Symbole, Typografie,
Datum, Mobile, Rang-Bilder) stehen in
[`docs/design/daylight.md`](../../docs/design/daylight.md). Dieses README hält fest,
wie es dazu kam.

## Risiken

- Radius und weiße Flächen liegen nah am generischen App-Look; die Regeln „Karten nur
  für Dinge“ und „Tönungen nur für Status“ müssen eingehalten werden.
- Grün/Rot für Wertungsänderungen ist hier zusätzlich zu Pfeil und Vorzeichen gesetzt
  (nie allein) – bewusst anders als in den anderen Vorschlägen.
- Die Tab-Leiste kostet 61 px Höhe; bei sehr kleinen Geräten muss geprüft werden, ob
  sie beim Scrollen ausgeblendet werden soll.

## Umsetzung als Theme `daylight`

Umgesetzt in `assets/styles/themes/_daylight.scss` mit optionalen Layout-Hooks
(Logo, Kopf-Aktionen, Nav-Icons, primäre Einträge; beschrieben in
`docs/patterns/add-scss-theme.md`). Noch nicht in der App: Ergebnis als Satz,
Formular-Verbesserungen, Footer-Gruppen. („Online now“, die Pagination der
Spielerliste und die Rang-Bilder sind inzwischen drin.)

Die Rang-Bilder ersetzen die früheren Buchstaben-Abzeichen (A–D, N). Es sind die
Bilder der Liga, als SVG neu gezeichnet (`assets/images/ranks/*.svg`, aus dem Vorschlag
`design/proposals/daylight-data-2`), und sie stehen neben der Zahl. Die PNG-Vorlagen
bleiben daneben liegen.

## Entscheidungen aus dem Review (2026-09-27)

Zum [Review](REVIEW.md):

| Punkt | Entscheidung |
|---|---|
| News-Duplikate, Meta-Satz im Hero, „8 players“ vs. 6 Chips, „Create a team“ für Ausgeloggte, „· 30 min“-Umbruch | Behoben (Entwurf). |
| Hero-Text | Fest: „Welcome to …“ + ein Satz zur Liga. In der App kommt er aus Übersetzungen (`home.hero.*`); pflegbar per CMS erst mit CMS-Blöcken. |
| Deko-Kreise | Bleiben vorerst (Brand-Farben als „Augen der Eule“), rein dekorativ und nie hinter Text. |
| Aktiv-Zustand | Überall Mandarine. Die Regel lautet präzise: **Ultramarin orientiert, Mandarine heißt „du / hier / handeln“.** |
| Negativer Score (−7) | Team-Scores sind in BZFlag nie negativ (Spieler-Scores schon). Entwurfsdaten korrigiert; in der App validiert das Formular jetzt `>= 0`, die Fixtures erzeugen keine negativen Scores mehr. |
| Referee als Spieler | Gewollt – ein Referee darf im selben Match spielen. |
| Referee löscht Matches? | Nein. Referees legen an und bearbeiten; Löschen dürfen Admins (`MATCH_DELETE`). Entwurf: `match-referee` nur mit Edit, `match-admin` mit Edit + Delete. |
| Avatar-Töne | Neutral (Himmel-Ton, blaue Initiale). Später: das hochgeladene Avatar-Bild des Spielers, falls vorhanden. |
| Pagination Spielerliste | Im Entwurf ergänzt; die echte `/users`-Liste hat sie inzwischen auch (`templates/components/pagination.html.twig`). |
| News-Seite zu leer | Liste nutzt die volle Breite, Lesetext bleibt auf 65 Zeichen begrenzt. |
| „Match #20“ in der Brotkrumennavigation | Bleibt: die ID ist die stabile, in der Liga übliche Referenz. |
| Datum „09/26/2026“ im Eingabefeld | Kein Fehler: `datetime-local` formatiert der Browser in seiner Sprache. |
| Tab-Leiste über „13.13“ (Fokus-Shot) | Kein Fehler: Ausschnitt des Bildschirms; Inhalt läuft unter der Leiste durch, das Seitenende bleibt erreichbar. |

## Entscheidungen zu Aktionen (2026-09-27)

Geprüft an fünf Varianten der Match-Seite aus Sicht eines Referees.

| Punkt | Entscheidung |
|---|---|
| Widerspruch „Mandarine für Aktionen“ vs. „Primär-Button“ | Präzisiert: Mandarine ist die **eine Hauptaktion** einer Ansicht. |
| Bearbeiten | Auf Detailseiten die Hauptaktion: **Mandarine, ohne Stift-Symbol**. Rot verworfen – Rot heißt Löschen. |
| Symbole | Sparsam. Von Reply, New message und Add a team entfernt; Papierkorb (Löschen) und Log in bleiben. |
| Zurück zur Übersicht | Brotkrumen im ganzen System; „← Back to …“-Buttons entfallen. |
| Löschen | Bleibt **rot gefüllt** mit Papierkorb – auch als Einstieg auf Detailseiten. Eine leisere, rot umrandete Variante wurde verworfen. |
| Umsetzung in der App | Brotkrumen und Aktionen im Seitenkopf auf Match-, Team-, Spieler-, News- und Nachrichtenseite (`templates/components/breadcrumb.html.twig`, `delete_button.html.twig`). |

## Nachprüfung: Shots, Review und App (2026-09-27)

Shots neu gerendert. Im Entwurf behoben:

| Punkt | Änderung |
|---|---|
| Zeitlinie | Stichzeitpunkt So 27 Sep 2026, abends (`_tools/data.py`). Die Nachricht „Match on Saturday?“ ist jetzt vom Freitag, die News „Season 12“ vom 27 Sep statt aus der Zukunft. |
| Datumsformat | Überall mit dem Tag zuerst („26 Sep“, „Sat, 26 Sep 2026, 20:35 UTC“), siehe Regeln. |
| Zähler | „On this website“ und „On game servers“ sind neutral (`.count--neutral`), Mandarine nur für Ungelesenes. |
| Spezimen | Ultramarin ohne „aktive Navigation“, Mono ohne „Uhrzeiten“, Symbol- und Aktionsregel präzisiert. |
| Delete in der Nachricht | Mit Abstand zu den Antwort-Buttons. |
| Layout | Die Match-Headline bricht nicht mehr am Bindestrich („Leffler-/Stark“). Die Pagination zeigt mobil Previous · aktuelle Seite · Next in einer Zeile. Activity mobil in Mono. |

In der App nachgezogen (`assets/styles/themes/_daylight.scss`):

- Grundschrift 17 px (ab `md` 18 px) bei 1,6 Zeilenhöhe, Kleingedrucktes mindestens 14 px;
  Kopfnavigation bleibt bei festen 16 px, damit sie ab `lg` in eine Zeile passt.
- Tabellen ohne Streifen.
- Lesetext (`.user-content`) auf 65 Zeichen begrenzt; News-Listen haben wieder
  Aufzählungszeichen.
- „Winner“ als Mandarine-Badge, Rating-Deltas mit Pfeil, Vorzeichen und Farbe.
- „Online now“: Zähler neutral, bei 0 ausgeblendet.

Noch offen:

- Kopfband für Admins (sieben Einträge) bricht bei 1024 px in zwei Zeilen um –
  bestand schon vorher.
- Copy: „Login“ statt „Log in“; „Home“ in der Navigation (im Entwurf ist das Logo Home).

## Spieler-Auswahl und Nachrichtenformular (2026-09-30)

| Punkt | Entscheidung |
|---|---|
| Ein Widget für Spieler | Empfänger einer Nachricht und Teilnehmer eines Matches wählt man mit demselben Picker (Chips + Suche). Technik: symfony/ux-autocomplete (Tom Select); der Entwurf nutzt dessen Klassennamen. |
| Spieler und Teams | Ein Feld „To“ für beide (2026-09-30 revidiert; zuerst zwei Felder wie in Legacy). Mit einem Feld ist die Pflichtangabe eine normale Regel am Feld statt „beide optional, aber eins muss“. Vorschläge in zwei Gruppen, „Players“ vor „Teams“. Das Match-Formular nutzt dasselbe Widget nur für Spieler. |
| Suche | Ab dem ersten Zeichen; exakt, dann Anfang, dann „enthält“. |
| Liste im Fluss | Die Vorschläge schieben das Formular nach unten, statt es zu überdecken – auf dem Handy liegt so nichts unter der Tab-Leiste. |
| Match | Checkbox-Listen ersetzt; „Members of {Team}“ zuerst, andere Spieler per Suche. |
| Neue Nachricht, Antwort | Neue Seiten `message-compose` und `message-reply`. Die Antwort zeigt das Original eingeklappt („Replying to …“) über dem Formular. |
| Vorschau | Kein Vorschau-Schritt wie in Legacy: die gesendete Nachricht ist sofort sichtbar. |
| Mockup-Daten | `tankgirl` gehört jetzt auch in der Spielerliste zu Treutel-Olson (passt zu `TEAM_MEMBERS`). |

## Pflichtfelder (2026-09-30)

| Punkt | Entscheidung |
|---|---|
| Kennzeichnung | Daylight bleibt bei seiner Konvention: Pflicht ist der Normalfall und bleibt unmarkiert (im Markup `required` bzw. `aria-required`), optionale Felder sagen „optional“ hinter dem Label. Keine Sternchen. Als Regel in `docs/design/daylight.md` aufgenommen. |
| Entwurf nachgezogen | „Team color“ im Match-Formular ist optional (wie in der App) und jetzt so beschriftet; alle Pflichtfelder in Match- und Nachrichtenformular tragen `required`. Spezimen zeigt ein optionales Feld. |
| Vorschläge | Jeder Vorschlag kennzeichnet Pflichtfelder in seiner eigenen Sprache, immer mit dem Wort „required“: Overprint mit einem purpurnen Kontrollkreis („ein Posten auf deiner Route“), Playbill in der roten Zweitfarbe, Stickerbook mit einem Sunshine-Etikett (nur beschrieben, Formular-Mockup steht noch aus). |

## Wertung ohne offizielles Match (2026-10-04)

| Punkt | Entscheidung |
|---|---|
| Anzeige | Kein eigener Zustand „nicht bewertet“: Ein Team ohne offizielles Match zeigt den Startwert 1200 mit dem Rang-Bild 1200, wie jede andere Wertung. |
| Grund | Der Code soll möglichst einfach bleiben: ein Weg im Template (`templates/components/rating.html.twig` bekommt nur `score`), kein zusätzliches Flag im View-Modell, weniger Testaufwand. |
| Verworfen | Gestrichelter leerer Kreis mit „not rated yet“ für Screenreader und die Zahl in Klammern, „(1200)“. Beides war kurz umgesetzt und ist wieder entfernt. |
| Nachgezogen | `docs/design/daylight.md` (Abschnitt „Rank images“), Entwurf `design/daylight` (Teamliste, Legende, Spezimen) und Vorschlag `design/proposals/daylight-data-2`. |

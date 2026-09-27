# Review: Daylight-Screenshots

Bewertet: alle 19 Shots unter [`shots/`](shots/) (9 Desktop, 10 Mobile) am 2026-09-27.

**Kurzfazit:** Kein „AI slop“ – ein diszipliniertes Design-System-Mockup mit echter
Struktur. Es gibt jedoch eine Handvoll KI-/Mockup-Blemishes (v. a. Content-Duplikate
und kleine Selbstverstöße gegen die eigenen Regeln), die vor einer Präsentation zu
fixen sind. Substanz ist da, Content-Pflege fehlt an einzelnen Stellen.

---

## 1. „AI slop“-Einschätzung

Slop wäre: Gradienten-Matsch, Glassmorphism, acht Akzentfarben, generische Charts,
Lorem ipsum, inkonsistente Radien. Davon ist hier nichts zu sehen.

### Was gegen Slop spricht

- **Die Zahlen stimmen.** 1246 + 14 = 1260 ✓, 1258 − 14 = 1244 ✓. Sechs Teams
  gleichauf bei 1200 werden korrekt als `=6` geführt, danach folgt Rang 12
  (Wettkampf-Ranking) ✓. Teamnamen und Ergebnisse sind seitenübergreifend konsistent
  (Home → Match #20 → Tabelle).
- **Fixtures statt Fantasiedaten:** „Treutel-Olson“, „Wilkinson, Swift and Fadel“ sind
  Faker-Namen aus den echten Projekt-Fixtures – realistisch, nicht dekorativ generiert.
- **Dokumentiertes System:** Das [Spezimen](shots/desktop/specimen.png) enthält eine
  gemessene WCAG-Kontrast-Tabelle, Farb-Tokens mit Hex-Werten, Fehler- und
  Fokus-Zustände. Das ist Sorgfalt, nicht Slop.
- **Regeln werden (meist) eingehalten:** „Blau orientiert, Orange handelt“ zieht sich
  durch – Login, Primär-Buttons, Winner-Badge, „New“-Labels in Mandarine, alles andere
  Ultramarin.

### Was trotzdem nach KI/Mockup riecht (die Tells)

1. **Duplikate auf der News-Seite** ([desktop/news.png](shots/desktop/news.png)):
   „Season 12 starts on 3 October“ und „New server: Practice“ erscheinen jeweils
   **zweimal identisch**. Klassisches Füllmaterial-Versehen – der stärkste
   Slop-Verdacht im Set.
2. **Deko-Formen im Hero** ([desktop/home.png](shots/desktop/home.png)): orangener
   Kreis + blaue Halbkugel sind die einzigen bedeutungslosen Elemente im sonst
   semantisch strengen System – genau die geometrischen Blobs, die KI gern in
   Hero-Sections streut.
3. **Meta-Copy:** „Everything below this line is maintained by the league council.“
   beschreibt die CMS-Architektur, statt dem Nutzer zu helfen.
4. **Staccato-Headline:** „Find a team. Fix a date. Play the match.“ – funktioniert,
   ist aber das KI-Copywriting-Muster schlechthin.
5. **Score −7** bei „Abbott, Dach and Marquardt 2 : −7 Halvorson-Gulgowski“ –
   negativer Match-Endstand ist fachlich fragwürdig (oder ein mutiger Edge-Case-Test
   ohne Erklärung).
6. **Kleinere Inkonsistenzen:** Home zeigt „8 players online“, aber nur 6 Chips ohne
   „+2 more“; im Match-Formular taucht „referee“ als wählbarer Spieler auf.

---

## 2. UX-Bewertung

### Stärken

- **Fehlerbehandlung vorbildlich** ([desktop/match-create.png](shots/desktop/match-create.png)):
  Fehlerzusammenfassung oben („1 problem needs your attention“ mit Ankerlink) plus
  Inline-Fehler, der Feld *und* Lösung nennt. Dazu die Warnung „Changing the type …
  recalculates all later ratings“ – domänenrelevant, nicht generisch.
- **Status nie nur über Farbe:** „Winner“/„Defeated“ als Worte, Rating-Deltas mit
  Pfeil + Vorzeichen + Farbe (redundant kodiert, WCAG 1.4.1-konform), Rang-Badges als
  Buchstabe *in* Form.
- **Match-Detail** ([desktop/match.png](shots/desktop/match.png)): gespiegeltes
  Winner/Loser-Layout mit großem Score, Audit-Zeile „Last edited by referee“,
  Metadaten-Grid – sehr gut scanbar.
- **Mobile:** Tab-Leiste unten mit Icon + Label, sichtbarer Fokus-Ring
  ([mobile/focus.png](shots/mobile/focus.png)), 48-px-Ziele. Ein eigener Shot nur für
  den Fokus-Zustand zeugt von A11y-Bewusstsein.
- **Edge Cases durchdacht:** lange Teamnamen (Truncation „Wilkinson, S…“), Teams ohne
  Zeile („—“), „Show deactivated teams“, „What do the badges mean?“-Erklärer.

### Schwächen

1. **Keine Pagination** auf [desktop/players.png](shots/desktop/players.png):
   „112 registered players“, aber nur 16 Zeilen, dann der Footer.
2. **„Create a team“ für Ausgeloggte** ([desktop/teams.png](shots/desktop/teams.png)):
   Primär-Button sichtbar, obwohl oben „Log in“ steht – ausblenden oder als
   „Log in to create a team“ umleiten.
3. **Aktiv-Zustand inkonsistent über Breakpoints:** Desktop markiert den aktiven
   Nav-Punkt **orange**, Mobile mit **blauem** Balken. Nach der eigenen Regel
   („Orange handelt, Blau orientiert“) wäre „Du bist hier“ Orientierung → beide Male
   blau. Desktop verstößt gegen das eigene System.
4. **News-Seite zu leer:** Karten auf ~65 % Breite, rechts und unten tot. Eine volle
   Listenfläche (eigene Regel: „Listen sind eine Fläche mit Zeilen“) wäre ehrlicher.
5. **Avatar-Pastelltöne** (Rosa, Flieder, Mint, Gelb) brechen die Regel „Tönungen nur
   für Status“ – praktisch hilfreich, aber ein unkommentierter Selbstverstoß.
6. Kleinigkeiten: Breadcrumb „Match #20“ (interne ID statt sprechender Name); mobil
   bricht „· 30 min“ mit führendem Punkt in die eigene Zeile; Datums-Input rendert
   US-Format „09/26/2026“, während sonst überall „26 Sep 2026“ steht; in
   [mobile/focus.png](shots/mobile/focus.png) schiebt sich die Tab-Leiste über den
   Wert „13.13“ (Bottom-Padding prüfen).

---

## 3. UI-Bewertung

- **Typografie ist die größte Stärke.** Atkinson Hyperlegible + Mono-Ziffern nur für
  vergleichbare Zahlen ist eine kluge, dem Publikum (ältere BZFlag-Spieler)
  angemessene Entscheidung. Klarer Scale, mutige Display-Größen.
- **Farbe:** Das Komplementärpaar Ultramarin/Mandarine ist kräftig, aber durch die
  feste Semantik diszipliniert statt laut. Kontraste wirken überall sauber (dunkler
  Text auf Orange, nicht weiß).
- **Flächen:** weiße Karten auf Lavendel-Grau, Border statt Schatten, mittlerer
  Radius – sauber, aber (wie das [README](README.md) selbst einräumt) „nah am
  generischen App-Look“. Eulen-Logo und Mono-Scores sind die einzigen
  Identitäts-Anker. Soll das System mehr Persönlichkeit bekommen, müsste genau hier
  nachgelegt werden – ohne die Strenge zu opfern.

---

## 4. Checkliste: Fixes

### P1 – Content/Mockup-Blemishes (vor jeder Präsentation)

- [x] News-Duplikate entfernen (je eine Karte „Season 12“ / „New server: Practice“)
- [x] Hero-Meta-Satz streichen („Everything below this line …“)
- [x] Deko-Formen im Hero hinterfragen (streichen oder mit Bedeutung aufladen)
- [x] Score −7 erklären (Edge-Case) oder korrigieren
- [x] „referee“ aus der Spieler-Auswahl im Match-Formular entfernen (oder als Feature begründen)
- [x] Online-Chips auf Home: Anzahl und „8 players“-Count angleichen („+2 more“ oder alle zeigen)

### P2 – UX-Lücken und Regelverstöße

- [x] Pagination auf der Players-Seite ergänzen (112 Spieler, 16 Zeilen)
- [x] „Create a team“ für anonyme Nutzer klären (ausblenden oder Login-Umleitung)
- [x] Aktiv-Indikator Desktop auf Blau vereinheitlichen (oder Regel im README anpassen)
- [x] News-Seite: volle Breite oder Listenfläche statt halb leerer Karten
- [x] Avatar-Töne im README als bewusste Ausnahme deklarieren
- [x] Tab-Leisten-Overlap auf Mobile prüfen (Wert „13.13“ in mobile/focus.png verdeckt)

### P3 – Feinschliff

- [x] Breadcrumb „Match #20“ durch sprechenden Namen ersetzen (oder ID bewusst lassen)
- [x] Zeilenumbruch „· 30 min“ auf Mobile (führender Punkt) bereinigen
- [x] Datums-Input-Locale mit Anzeigeformat abstimmen („09/26/2026“ vs. „26 Sep 2026“)
- [ ] Identitäts-Anker ausbauen (Eule, Mono-Scores), ohne die Farb-/Tönungs-Regeln zu brechen

Stand 2026-09-27: erledigt oder begründet entschieden, siehe
[README → Entscheidungen aus dem Review](README.md#entscheidungen-aus-dem-review-2026-09-27).

---

## 5. Checkliste: Review-Nachvollzug

- [ ] [desktop/home.png](shots/desktop/home.png) – Hero, Widgets, „How the league works“
- [ ] [desktop/news.png](shots/desktop/news.png) – Duplikate, leere Fläche
- [ ] [desktop/teams.png](shots/desktop/teams.png) – Tabelle, Badges, `=6`-Ränge, „Create a team“
- [ ] [desktop/players.png](shots/desktop/players.png) – Online-Sektion, fehlende Pagination
- [ ] [desktop/match.png](shots/desktop/match.png) – Scoreboard, Rating-Deltas, Audit-Zeile
- [ ] [desktop/match-create.png](shots/desktop/match-create.png) – Fehlerzusammenfassung, Radio-Karten
- [ ] [desktop/messages.png](shots/desktop/messages.png) – Inbox, „New“-Labels
- [ ] [desktop/message.png](shots/desktop/message.png) – Empfänger-Chips, Thread-Kontext
- [ ] [desktop/specimen.png](shots/desktop/specimen.png) – Tokens, Kontrast-Tabelle, Komponenten
- [ ] [mobile/home.png](shots/mobile/home.png) – Hero-Umbruch, Widget-Stapelung
- [ ] [mobile/match.png](shots/mobile/match.png) – Scoreboard gestapelt, „· 30 min“-Umbruch
- [ ] [mobile/match-create.png](shots/mobile/match-create.png) – Formular-Abschnitte gestapelt
- [ ] [mobile/focus.png](shots/mobile/focus.png) – Fokus-Ring, Tab-Leisten-Overlap
- [ ] [mobile/messages.png](shots/mobile/messages.png), [mobile/message.png](shots/mobile/message.png),
      [mobile/news.png](shots/mobile/news.png), [mobile/players.png](shots/mobile/players.png),
      [mobile/teams.png](shots/mobile/teams.png), [mobile/specimen.png](shots/mobile/specimen.png) –
      keine weiteren Auffälligkeiten

# Never Code Alone Website

The public website nevercodealone.de, run on Sulu CMS. This glossary fixes the language of its content model.

## Language

**Hero**:
The lead section of a page: headline, three **Trust-Punkte**, the **Einsatz-Zeile**, the **Warum-wir-Zeile** and two **Hero-Buttons**, next to the excerpt image. Its place in the content block list is free, and while it is shown it owns the page's only H1 — every other block headline on the page is an H2. A page has at most one Hero.
_Avoid_: header, banner, slider (the heroslider is a different element on product pages)

**Hero-Button**:
One of the two links of a **Hero**: the primary (Beratung route) and the secondary (Workshop route). Their texts are per-page fields.
_Avoid_: CTA, call to action

**Quellseite**:
The page a **Hero-Button** was clicked on. It is the event name of the hero tracking in Matomo.
_Avoid_: origin page, source page, landing page

**Zielseite**:
The page a **Hero-Button** links to.
_Avoid_: target page

**Complete**:
The state of a **Hero** with every field filled and every selected reference published. Only a complete Hero is shown. Editors say "filled"; this is the canonical word.
_Avoid_: filled, valid, ready

**Trust-Punkt**:
A short credibility badge shown in the **Hero**. It is maintained once globally as a snippet and only selected per page; exactly three appear.
_Avoid_: trust element, badge, feature

**Einsatz-Zeile**:
The sentence in the **Hero** describing what the service is used for. Its "Einsatz:" label is rendered, not stored.
_Avoid_: use case line, summary

**Warum-wir-Zeile**:
The sentence in the **Hero** explaining why Never Code Alone is the right partner. Its "Warum wir:" label is rendered, not stored.
_Avoid_: why line, USP

**Fallback**:
What a page shows when its **Hero** is incomplete: the excerpt image at full width. No partial Hero is ever shown.
_Avoid_: default view, old state

**Icon**:
The symbol of a **Trust-Punkt**, chosen by its Material Symbols name.
_Avoid_: icon key, glyph

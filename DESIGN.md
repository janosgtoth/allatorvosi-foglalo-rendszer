---
name: Minta Állatorvosi Rendelő
description: Foglaló és várótermi behívó egyetlen rendelőnek, a magyar sorszámos jegycsonk világában.
colors:
  turquoise: "#12bac0"
  teal: "#007e84"
  teal-ink: "#006a6f"
  ink: "#1e2124"
  paper: "#f3f6f5"
  ground: "#dde6e5"
  line: "#c9d3d2"
  mute: "#5b6466"
  urgent: "#ea1e30"
  urgent-ink: "#c8102e"
  amber-ink: "#8a5a00"
  # A vizit háttere a naptárban és a napi listában (statusFill): függő, várható, a rendelőben.
  amber-tint: "#fbedc6"
  teal-tint: "#e0f0f0"
  turquoise-tint: "#bfeced"
  sheet: "#ffffff"
typography:
  code-display:
    fontFamily: "Atkinson Hyperlegible Mono, ui-monospace, monospace"
    fontSize: "min(36cqh, 32cqw)"
    fontWeight: 800
    lineHeight: 1
  code-stub:
    fontFamily: "Atkinson Hyperlegible Mono, ui-monospace, monospace"
    fontSize: "2.25rem"
    fontWeight: 800
    lineHeight: 1
  headline:
    fontFamily: "Atkinson Hyperlegible Next, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.375rem"
    fontWeight: 800
    lineHeight: 1.25
  title:
    fontFamily: "Atkinson Hyperlegible Next, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.25rem"
    fontWeight: 800
    lineHeight: 1.4
  body:
    fontFamily: "Atkinson Hyperlegible Next, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.5
  label:
    fontFamily: "Atkinson Hyperlegible Next, ui-sans-serif, system-ui, sans-serif"
    fontSize: "15px"
    fontWeight: 600
    lineHeight: 1.4
  pill:
    fontFamily: "Atkinson Hyperlegible Next, ui-sans-serif, system-ui, sans-serif"
    fontSize: "13px"
    fontWeight: 600
    lineHeight: 1
  time:
    fontFamily: "Atkinson Hyperlegible Mono, ui-monospace, monospace"
    fontSize: "15px"
    fontWeight: 500
    lineHeight: 1.4
rounded:
  sm: "4px"
  md: "6px"
  lg: "8px"
  full: "9999px"
spacing:
  hair: "6px"
  control-gap: "12px"
  gutter: "20px"
  section: "20px"
  page-y: "24px"
  gutter-wide: "32px"
components:
  button-primary:
    backgroundColor: "{colors.teal}"
    textColor: "{colors.sheet}"
    typography: "{typography.label}"
    rounded: "{rounded.lg}"
    padding: "0 20px"
    height: "48px"
  button-primary-hover:
    backgroundColor: "{colors.teal-ink}"
  button-ink:
    backgroundColor: "{colors.ink}"
    textColor: "{colors.sheet}"
    rounded: "{rounded.lg}"
    padding: "16px 32px"
    height: "80px"
  button-outline:
    backgroundColor: "{colors.sheet}"
    textColor: "{colors.ink}"
    rounded: "{rounded.lg}"
    padding: "0 20px"
    height: "48px"
  button-outline-hover:
    backgroundColor: "{colors.ground}"
  button-destructive:
    backgroundColor: "{colors.urgent-ink}"
    textColor: "{colors.sheet}"
    rounded: "{rounded.lg}"
    padding: "0 20px"
    height: "48px"
  button-on-bar:
    backgroundColor: "{colors.teal}"
    textColor: "{colors.sheet}"
    rounded: "{rounded.lg}"
    padding: "0 14px"
    height: "48px"
  input:
    backgroundColor: "{colors.sheet}"
    textColor: "{colors.ink}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "4px 12px"
    height: "48px"
  ticket-stub:
    backgroundColor: "{colors.paper}"
    textColor: "{colors.ink}"
    typography: "{typography.code-stub}"
    rounded: "{rounded.lg}"
    padding: "14px 20px"
  pill:
    textColor: "{colors.ink}"
    typography: "{typography.pill}"
    rounded: "{rounded.full}"
    padding: "4px 10px"
    height: "28px"
  pill-pending:
    textColor: "{colors.amber-ink}"
  pill-confirmed:
    textColor: "{colors.teal-ink}"
  pill-waiting:
    backgroundColor: "{colors.ink}"
    textColor: "{colors.sheet}"
  pill-called:
    backgroundColor: "{colors.teal}"
    textColor: "{colors.sheet}"
  choice-link:
    backgroundColor: "{colors.sheet}"
    textColor: "{colors.ink}"
    typography: "{typography.headline}"
    rounded: "{rounded.lg}"
    padding: "16px 20px"
    height: "96px"
  choice-link-hover:
    backgroundColor: "{colors.paper}"
  tab-selected:
    backgroundColor: "{colors.ink}"
    textColor: "{colors.sheet}"
    typography: "{typography.label}"
    padding: "0 20px"
    height: "48px"
  staff-bar:
    backgroundColor: "{colors.teal}"
    textColor: "{colors.sheet}"
    typography: "{typography.title}"
    padding: "8px 20px"
    height: "64px"
  public-header:
    backgroundColor: "{colors.turquoise}"
    textColor: "{colors.ink}"
    padding: "12px 20px"
    height: "64px"
  bar-chip:
    backgroundColor: "{colors.sheet}"
    textColor: "{colors.teal}"
    rounded: "{rounded.full}"
    padding: "0 16px"
    height: "48px"
  urgent-notice:
    backgroundColor: "{colors.urgent}"
    textColor: "{colors.sheet}"
    padding: "16px 24px"
---

# Design System: Minta Állatorvosi Rendelő

<!-- impeccable:design-map -->
Name: Minta Állatorvosi Rendelő
Colors: primary: turquoise #12bac0; secondary: urgent #ea1e30; neutral: ink #1e2124; primary: teal #007e84; primary: teal-ink #006a6f; secondary: urgent-ink #c8102e; secondary: amber-ink #8a5a00 (+5 more in the sidecar)
Fonts: Atkinson Hyperlegible Mono (code-display, code-stub, time); Atkinson Hyperlegible Next (headline, title, body, label, pill)
Type sizes: code-display min(36cqh, 32cqw), code-stub 2.25rem, headline 1.375rem, title 1.25rem, body 1rem, label 15px, pill 13px, time 15px
Spacing: hair 6px, control-gap 12px, gutter 20px, section 20px, page-y 24px, gutter-wide 32px
Radius: sm 4px, md 6px, lg 8px, full 9999px
North Star: "A behívójegy"
Rules:
- The Ink On Turquoise Rule. A márkatürkiz mezőn kizárólag tinta szöveg és tinta vezérlő áll; fehér szöveg türkizen soha.
- The Red Means Urgent Rule. A piros csak sürgősséget, hibát vagy romboló műveletet jelent; más hangsúlyra nem használható.
- The Text Carries Meaning Rule. Az állapotot mindig a magyar felirat hordozza; a szín csak megerősít.
- The Fixed Cell Rule. Minden behívókód a `CallCode` fix celláiban jelenik meg, Mono 800-zal; a kód hossza és ritmusa minden felületen azonos.
- The One Family Rule. Egy betűcsalád, két változat: Next a szöveghez, Mono a kódhoz és időhöz.
- The Border Not Shadow Rule. Ami kiemelkedik, kerettel emelkedik ki: a jegycsonk, a belépőgomb, a fülsor és a körvonalas gomb 2 px tintakeretet kap, árnyékot soha.
Don't:
- Don't használj árnyékot felületek emelésére; a rendszer lapos.
- Don't használd a pirosat (#ea1e30, #c8102e) sürgősségen, hibán és romboló műveleten kívül.
- Don't tegyél fehér szöveget a márkatürkiz mezőre.
- Don't használd a hajszálvonalat (#c9d3d2) vezérlő keretének; az 1 px-es vezérlőkeret halvány (#5b6466).
- Don't építs fehér SaaS-kártyarácsot, oldalsáv-menüt vagy lekerekített pasztell gombokat.
- Don't tegyél nagybetűs, ritkított feliratot a csonk mezőnevén és a kijelző címén kívül; cím fölé felülcímet ne.
- Don't vezess be harmadik betűtípust vagy sötét módot.
Do:
- Do a behívókódot mindig a jegycsonkban és a `CallCode` fix celláiban mutasd, Mono 800-zal.
- Do a márkatürkiz (#12bac0) mezőn csak tinta (#1e2124) szöveget használj.
- (+5 more)
Components (18): Jegycsonk (Signature Component), Gombok, Várakozási idő, Mezők, Navigáció, Belépőblokk (ChoiceLink), Táblázat, Sürgős sáv, Kijelző, Jegycsonk, Elsődleges gomb, Tintagomb, Körvonalas gomb, Romboló gomb, Állapotcímke, Mező, Személyzeti sáv, Belépőblokk
Full: .impeccable/design-full.md (read a section when you need its detail)

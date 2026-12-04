/**
 * TERRA SCOPE — pitch de 5 minutes (5 diapositives, français).
 * Structured deck: theme colours, three layouts with title placeholders, sections, speaker notes,
 * then a post-pass that adds discreet fade transitions and automatic fade-in builds.
 * Every product image is a real capture of the running application; satellite views are NASA Blue Marble.
 * Usage: node build.cjs  →  TERRA-SCOPE-pitch-5-minutes.pptx
 */
const path = require("path");
const fs = require("fs");
const pptxgen = require("pptxgenjs");
const JSZip = require("jszip");
const { applyTheme } = require("./tools/apply_theme.js");

const OUT = path.join(__dirname, "TERRA-SCOPE-pitch-5-minutes.pptx");
const img = (f) => path.join(__dirname, "assets", f);

const THEME = {
  name: "TERRA SCOPE",
  headFontFace: "Calibri Light",
  bodyFontFace: "Calibri",
  colors: {
    dk1: "0B2A1F", // ink
    lt1: "FFFFFF",
    dk2: "052D20", // forest
    lt2: "F6F4EA", // ivory
    accent1: "3B9E62", // emerald
    accent2: "91C94C", // leaf
    accent3: "D6B05A", // gold
    accent4: "061410", // midnight
    accent5: "5E7268", // muted green-grey (captions)
    accent6: "EEF3EC", // pale green tint (cards)
    hlink: "3B9E62",
    folHlink: "2C7A4B",
  },
};

const pres = new pptxgen();
pres.layout = "LAYOUT_16x9"; // 10 × 5.625 in
pres.title = "TERRA SCOPE — pitch NASA Space Apps Challenge 2026";
pres.author = "Équipe TERRA SCOPE";
pres.company = "TERRA SCOPE";
pres.theme = { headFontFace: THEME.headFontFace, bodyFontFace: THEME.bodyFontFace };
const C = pres.SchemeColor;

// ------------------------------------------------------------------ layouts
const FOOTER = { x: 0.6, y: 5.27, w: 6, h: 0.22, fontSize: 10, color: C.accent5, margin: 0 };

pres.defineSlideMaster({
  title: "TS Ouverture (sombre)",
  background: { color: C.accent4 },
  objects: [
    {
      placeholder: {
        options: { name: "title", type: "title", x: 0.6, y: 1.72, w: 5.6, h: 0.95, fontSize: 50, color: C.background2, valign: "middle", align: "left", margin: 0, charSpacing: 4 },
        text: "",
      },
    },
  ],
});

pres.defineSlideMaster({
  title: "TS Contenu (clair)",
  background: { color: C.background1 },
  objects: [
    {
      placeholder: {
        options: { name: "title", type: "title", x: 0.6, y: 0.32, w: 8.8, h: 0.98, fontSize: 30, color: C.text2, valign: "top", align: "left", margin: 0 },
        text: "",
      },
    },
    { text: { text: "TERRA SCOPE · NASA Space Apps Challenge 2026", options: FOOTER } },
  ],
  slideNumber: { x: 9.0, y: 5.27, w: 0.4, h: 0.22, fontSize: 10, color: C.accent5, align: "right", margin: 0 },
});

pres.defineSlideMaster({
  title: "TS Conclusion (sombre)",
  background: { color: C.accent4 },
  objects: [
    {
      placeholder: {
        options: { name: "title", type: "title", x: 5.35, y: 1.02, w: 4.1, h: 1.0, fontSize: 30, color: C.background2, valign: "top", align: "left", margin: 0 },
        text: "",
      },
    },
  ],
});

// Helpers ----------------------------------------------------------------
const shadow = () => ({ type: "outer", color: "052D20", blur: 10, offset: 3, angle: 90, opacity: 0.18 });
function pill(slide, name, text, x, y, w, h, fill, color, opts = {}) {
  slide.addText(text, {
    objectName: name,
    shape: pres.shapes.ROUNDED_RECTANGLE,
    rectRadius: h / 2,
    x, y, w, h,
    fill: { color: fill },
    line: opts.line ? { color: opts.line, width: 1 } : { type: "none" },
    color,
    fontSize: opts.fontSize ?? 12,
    bold: opts.bold ?? true,
    align: "center",
    valign: "middle",
    margin: 0,
    charSpacing: opts.charSpacing ?? 0,
    isTextBox: true,
  });
}

/** Lucide icon (the application's icon set) centred in a filled circle: the deck's visual motif. */
function iconCircle(slide, name, icon, x, y, d, fill) {
  slide.addShape(pres.shapes.OVAL, { objectName: `${name} cercle`, x, y, w: d, h: d, fill: { color: fill }, line: { type: "none" } });
  const k = d * 0.56;
  slide.addImage({ path: v2(`icon-${icon}.png`), x: x + (d - k) / 2, y: y + (d - k) / 2, w: k, h: k, objectName: `${name} icône`, altText: "" });
}
const v2 = (f) => path.join(__dirname, "assets", "v2", f);

// ====================================================================== 1 · La vision
pres.addSection({ title: "Vision" });
{
  const s = pres.addSlide({ masterName: "TS Ouverture (sombre)", sectionTitle: "Vision" });
  s.addImage({ path: img("globe-morocco-intro.jpg"), x: 0, y: 0, w: 10, h: 5.625, objectName: "Maroc vu de l'espace", altText: "La Terre et le Maroc en imagerie NASA Blue Marble, avec les 22 villes de référence de TERRA SCOPE" });
  s.addImage({ path: img("overlay-left.png"), x: 0, y: 0, w: 10, h: 5.625, objectName: "Voile de lisibilité", altText: "" });
  s.addImage({ path: img("terrascope-emblem.png"), x: 0.6, y: 0.62, w: 0.92, h: 0.92, rounding: true, objectName: "a1-1 Emblème", altText: "Emblème officiel TERRA SCOPE" });
  s.addText(
    [
      { text: "TERRA ", options: { color: C.background2 } },
      { text: "SCOPE", options: { color: C.accent2, bold: true } },
    ],
    { placeholder: "title", objectName: "a1-2 Titre" },
  );
  s.addText("Observer la Terre. Comprendre ses données. Mieux décider.", {
    objectName: "a1-3 Slogan", x: 0.6, y: 2.75, w: 5.0, h: 0.85, fontSize: 21, color: C.background2, fontFace: "Calibri Light", margin: 0, valign: "top", isTextBox: true,
  });
  s.addText("Plateforme d'aide à la décision agricole", {
    objectName: "a1-4 Positionnement", x: 0.6, y: 3.72, w: 5.0, h: 0.35, fontSize: 15, color: C.accent2, margin: 0, isTextBox: true,
  });
  s.addText("NASA SPACE APPS CHALLENGE 2026", {
    objectName: "a1-5 Événement", x: 0.6, y: 4.5, w: 5.0, h: 0.3, fontSize: 12, color: C.accent3, bold: true, charSpacing: 3, margin: 0, isTextBox: true,
  });
  s.addText("Image : NASA Blue Marble · limites : geoBoundaries", {
    objectName: "Crédit image", x: 0.6, y: 5.2, w: 5, h: 0.22, fontSize: 10, color: C.accent5, margin: 0, isTextBox: true,
  });
  s.addNotes(
    "[≈ 30 s — Intervenant 1]\n" +
      "Bonjour. Voici le Maroc, vu par les satellites de la NASA. Les points dorés sont les 22 villes que TERRA SCOPE analyse déjà.\n" +
      "TERRA SCOPE, c'est une plateforme d'aide à la décision agricole : elle transforme des données environnementales et satellitaires en informations que l'on peut vraiment utiliser.\n" +
      "Notre idée tient en une phrase : observer la Terre, comprendre ses données, mieux décider.",
  );
}

// ====================================================================== 2 · Le problème
pres.addSection({ title: "Problème" });
{
  const s = pres.addSlide({ masterName: "TS Contenu (clair)", sectionTitle: "Problème" });
  s.addText("Le problème : décider sans avoir toutes les informations", { placeholder: "title" });

  const cards = [
    { img: "card-climate.png", icon: "climat", cap: "Climat variable, sols contraignants", src: "Écarts de température · Meknès, NASA POWER 1981–2025" },
    { img: "card-satellite.png", icon: "donnees-brutes", cap: "Des données difficiles à interpréter", src: "Image satellite brute · NASA Blue Marble" },
    { img: "card-terrain.png", icon: "terrain", cap: "Un terrain à examiner avant d'investir", src: "Terrain près de Marrakech · fond OpenStreetMap" },
  ];
  cards.forEach((c, i) => {
    const x = 0.6 + i * 3.0;
    const y = 1.5;
    const n = `a2-${i + 1}`;
    s.addShape(pres.shapes.ROUNDED_RECTANGLE, { objectName: `${n} Carte`, x, y, w: 2.8, h: 2.82, rectRadius: 0.14, fill: { color: C.accent6 }, line: { type: "none" } });
    s.addImage({ path: v2(c.img), x: x + 0.14, y: y + 0.14, w: 2.52, h: 1.62, objectName: `${n} Visuel`, altText: c.src });
    iconCircle(s, `${n} Pictogramme`, c.icon, x + 0.14, y + 1.9, 0.44, C.accent1);
    s.addText(c.cap, {
      objectName: `${n} Légende`, x: x + 0.68, y: y + 1.88, w: 2.0, h: 0.5, fontSize: 14, bold: true, color: C.text2, valign: "middle", margin: 0, isTextBox: true,
    });
    s.addText(c.src, {
      objectName: `${n} Source`, x: x + 0.14, y: y + 2.42, w: 2.52, h: 0.3, fontSize: 10, color: C.accent5, margin: 0, isTextBox: true,
    });
  });

  s.addText(
    [
      { text: "Les données existent. ", options: { color: C.background2 } },
      { text: "Le défi, c'est de les rendre compréhensibles et utiles.", options: { color: C.accent3, bold: true } },
    ],
    {
      objectName: "a2-4 Message", shape: pres.shapes.ROUNDED_RECTANGLE, rectRadius: 0.12, x: 0.6, y: 4.5, w: 8.8, h: 0.62, fill: { color: C.text2 }, line: { type: "none" }, fontSize: 17, valign: "middle", align: "left", margin: 14, isTextBox: true,
    },
  );
  s.addNotes(
    "[≈ 50 s — Intervenant 1]\n" +
      "Aujourd'hui, on décide souvent sans avoir toutes les informations.\n" +
      "D'abord, l'agriculteur fait face à un climat qui varie et à un sol qu'il connaît mal. Ce graphique vient de notre application : à Meknès, les dernières années sont nettement plus chaudes que la normale.\n" +
      "Ensuite, les données existent — satellites, modèles climatiques, cartes de sol — mais elles restent brutes et difficiles à interpréter.\n" +
      "Enfin, celui qui veut investir dans un terrain ne sait pas toujours quoi examiner.\n" +
      "Les données existent. Le défi, c'est de les rendre compréhensibles et utiles.\n" +
      "→ Transition : « Pour qui faisons-nous cela ? [Intervenant 2] va vous présenter nos deux profils. »",
  );
}

// ====================================================================== 3 · Pour qui ?
pres.addSection({ title: "Pour qui" });
{
  const s = pres.addSlide({ masterName: "TS Contenu (clair)", sectionTitle: "Pour qui" });
  s.addText("Deux profils, un même besoin : mieux décider", { placeholder: "title" });

  // Youssef — priority, larger, dark card
  s.addShape(pres.shapes.ROUNDED_RECTANGLE, { objectName: "a3-1 Carte Youssef", x: 0.6, y: 1.5, w: 5.35, h: 3.5, rectRadius: 0.16, fill: { color: C.text2 }, line: { type: "none" }, shadow: shadow() });
  s.addImage({ path: v2("portrait-youssef.png"), x: 0.85, y: 1.75, w: 2.55, h: 3.0, objectName: "a3-1 Portrait Youssef", altText: "Photo d'illustration du persona Youssef" });
  pill(s, "a3-1 Badge priorité", "PRIORITÉ", 3.68, 1.95, 1.15, 0.32, C.accent3, C.text2, { fontSize: 11, charSpacing: 2 });
  iconCircle(s, "a3-1 Pictogramme", "agriculture", 5.25, 1.8, 0.48, C.accent1);
  s.addText("Youssef", { objectName: "a3-1 Nom Youssef", x: 3.68, y: 2.42, w: 2.1, h: 0.52, fontSize: 30, color: C.background2, fontFace: "Calibri Light", margin: 0, isTextBox: true });
  s.addText("Agriculteur", { objectName: "a3-1 Rôle Youssef", x: 3.68, y: 2.98, w: 2.1, h: 0.32, fontSize: 15, color: C.accent2, bold: true, margin: 0, isTextBox: true });
  s.addText("Choisir ses cultures, anticiper le climat, connaître ses terres.", {
    objectName: "a3-1 Besoin Youssef", x: 3.68, y: 3.45, w: 2.1, h: 1.25, fontSize: 16, color: C.background2, valign: "top", margin: 0, isTextBox: true,
  });

  // Amine — secondary, lighter card
  s.addShape(pres.shapes.ROUNDED_RECTANGLE, { objectName: "a3-2 Carte Amine", x: 6.15, y: 1.5, w: 3.25, h: 3.5, rectRadius: 0.16, fill: { color: C.accent6 }, line: { type: "none" } });
  s.addImage({ path: v2("portrait-amine.png"), x: 6.4, y: 1.75, w: 1.45, h: 1.71, objectName: "a3-2 Portrait Amine", altText: "Photo d'illustration du persona Amine" });
  pill(s, "a3-2 Badge complémentaire", "COMPLÉMENTAIRE", 7.98, 1.82, 1.3, 0.3, C.background1, C.accent5, { fontSize: 10, line: C.accent5, charSpacing: 0 });
  s.addText("Amine", { objectName: "a3-2 Nom Amine", x: 6.4, y: 3.6, w: 2.8, h: 0.42, fontSize: 24, color: C.text2, fontFace: "Calibri Light", margin: 0, isTextBox: true });
  s.addText("Entrepreneur", { objectName: "a3-2 Rôle Amine", x: 6.4, y: 4.02, w: 2.8, h: 0.28, fontSize: 14, color: C.accent1, bold: true, margin: 0, isTextBox: true });
  s.addText("Examiner un terrain avant d'investir.", {
    objectName: "a3-2 Besoin Amine", x: 6.4, y: 4.34, w: 2.85, h: 0.55, fontSize: 15, color: C.text1, valign: "top", margin: 0, isTextBox: true,
  });

  s.addText("Personas illustratifs, issus de notre étude de marché", { objectName: "Mention personas", x: 0.6, y: 5.05, w: 6, h: 0.2, fontSize: 10, color: C.accent5, margin: 0, isTextBox: true });
  s.addNotes(
    "[≈ 50 s — Intervenant 2]\n" +
      "TERRA SCOPE s'adresse d'abord aux agriculteurs. Voici Youssef — un persona construit pendant notre étude de marché. Il veut choisir les bonnes cultures, anticiper les contraintes du climat et mieux connaître ses terres.\n" +
      "C'est notre priorité : la grande majorité de l'application est pensée pour lui.\n" +
      "En complément, nous pensons à Amine, entrepreneur. Avant un investissement agricole ou immobilier, il veut examiner les caractéristiques environnementales d'un terrain.\n" +
      "Deux profils différents, mais un même besoin : mieux décider.\n" +
      "→ Transition : « Alors, comment TERRA SCOPE les aide-t-il ? »",
  );
}

// ====================================================================== 4 · Notre solution
pres.addSection({ title: "Solution" });
{
  const s = pres.addSlide({ masterName: "TS Contenu (clair)", sectionTitle: "Solution" });
  s.addText("De la donnée satellitaire à la décision", { placeholder: "title" });

  // Flow: data → analysis → information, each step with its icon
  const steps = [
    { n: "a4-1", label: "Données environnementales", icon: "satellite", x: 0.6, w: 3.0, fill: C.accent6, color: C.text2, iconFill: C.accent1, line: C.accent1 },
    { n: "a4-2", label: "Analyse TERRA SCOPE", icon: "analyse", x: 4.06, w: 2.38, fill: C.text2, color: C.background2, iconFill: C.accent1 },
    { n: "a4-3", label: "Informations utiles", icon: "informations", x: 6.9, w: 2.5, fill: C.accent1, color: C.background1, iconFill: C.text2 },
  ];
  steps.forEach((st, i) => {
    s.addShape(pres.shapes.ROUNDED_RECTANGLE, { objectName: `${st.n} Étape`, x: st.x, y: 1.2, w: st.w, h: 0.52, rectRadius: 0.26, fill: { color: st.fill }, line: st.line ? { color: st.line, width: 1 } : { type: "none" } });
    iconCircle(s, `${st.n} Étape`, st.icon, st.x + 0.08, 1.28, 0.36, st.iconFill);
    s.addText(st.label, { objectName: `${st.n} Étape texte`, x: st.x + 0.52, y: 1.2, w: st.w - 0.56, h: 0.52, fontSize: 13, bold: true, color: st.color, valign: "middle", margin: 0, isTextBox: true });
    if (i < 2) s.addShape(pres.shapes.RIGHT_ARROW, { objectName: `${steps[i + 1].n} Flèche`, x: st.x + st.w + 0.08, y: 1.34, w: 0.3, h: 0.24, fill: { color: C.accent3 }, line: { type: "none" } });
  });

  // Agriculture first: the rotation planner as the hero, the three other capabilities beside it
  s.addImage({ path: v2("frame-planner.png"), x: 0.6, y: 1.98, w: 5.3, h: 2.85, objectName: "a4-4 Capture planificateur", altText: "Capture réelle : trois rotations proposées à Meknès", shadow: shadow() });
  pill(s, "a4-4 Libellé planificateur", "01   Planification agricole", 0.82, 4.4, 2.45, 0.32, C.text2, C.background2, { fontSize: 12 });

  const tiles = [
    { img: "frame-trends.png", label: "Analyse climatique", alt: "Capture réelle : carte des tendances climatiques de 22 villes" },
    { img: "frame-explorer.png", label: "Exploration géographique", alt: "Capture réelle : carte interactive, région Fès-Meknès" },
    { img: "frame-diagnostic.png", label: "Diagnostic environnemental", alt: "Capture réelle : diagnostic d'un terrain près de Marrakech (altitude, pente, sol)" },
  ];
  tiles.forEach((t, i) => {
    const y = 1.98 + i * 0.98;
    const n = `a4-${5 + i}`;
    s.addImage({ path: v2(t.img), x: 6.15, y, w: 1.48, h: 0.84, objectName: `${n} Capture`, altText: t.alt });
    s.addText(String(i + 2).padStart(2, "0"), { objectName: `${n} Numéro`, x: 7.78, y: y + 0.04, w: 1.6, h: 0.24, fontSize: 12, bold: true, color: C.accent1, charSpacing: 2, margin: 0, isTextBox: true });
    s.addText(t.label, { objectName: `${n} Capacité`, x: 7.78, y: y + 0.28, w: 1.65, h: 0.52, fontSize: 14, bold: true, color: C.text2, valign: "top", margin: 0, isTextBox: true });
  });

  s.addText("Captures réelles · NASA POWER, MODIS, SoilGrids, SRTM · sans garantie de rendement ni de constructibilité", {
    objectName: "Sources et limites", x: 0.6, y: 4.93, w: 6.75, h: 0.24, fontSize: 10, color: C.accent5, margin: 0, isTextBox: true,
  });
  pill(s, "a4-8 Repère démo", "▶  Démonstration · 40 s", 7.55, 4.9, 1.85, 0.3, C.accent3, C.text2, { fontSize: 11 });
  s.addNotes(
    "[≈ 1 min 20 — Intervenant 2]\n" +
      "Le principe est simple : des données environnementales — le climat NASA POWER, la végétation MODIS, les sols SoilGrids, le relief SRTM — entrent dans TERRA SCOPE, qui les analyse et les transforme en informations utiles.\n" +
      "Quatre capacités, toutes visibles ici en captures réelles :\n" +
      "1. La planification agricole : TERRA SCOPE compare les rotations possibles sur trois saisons et propose les trois meilleures, avec leurs raisons et leurs limites.\n" +
      "2. L'analyse climatique : comment le climat de votre zone a évolué depuis 1981, ville par ville.\n" +
      "3. L'exploration géographique : une carte interactive du Maroc, région par région, avec les cultures connues.\n" +
      "4. Le diagnostic environnemental : de premières informations pour examiner un terrain — relief, sol, ce qui est mesuré et ce qui ne l'est pas.\n" +
      "Important : ce sont des aides à la décision, jamais des garanties de rendement ou de constructibilité.\n" +
      "→ Transition : « Le plus simple, c'est de vous le montrer. [Intervenant 3] ? »\n\n" +
      "[DÉMONSTRATION ≈ 40 s — Intervenant 3]\n" +
      "Onglet 1 déjà ouvert : http://localhost:8080/explore — cliquer la région Fès-Meknès, choisir le profil Agriculteur (≈ 15 s).\n" +
      "Onglet 2 déjà ouvert : http://localhost:8080/planifier?city=13&last=durum_wheat&before=chickpea&plan=1 — montrer les 3 rotations proposées à Meknès et une explication (≈ 20 s).\n" +
      "Revenir au diaporama (Alt+Tab) et passer à la conclusion.",
  );
}

// ====================================================================== 5 · Impact et conclusion
pres.addSection({ title: "Conclusion" });
{
  const s = pres.addSlide({ masterName: "TS Conclusion (sombre)", sectionTitle: "Conclusion" });
  s.addImage({ path: img("globe-morocco-closing.jpg"), x: 0, y: 0, w: 10, h: 5.625, objectName: "Afrique du Nord vue de l'espace", altText: "Le Maroc et l'Afrique du Nord en imagerie NASA Blue Marble" });
  s.addImage({ path: img("overlay-right.png"), x: 0, y: 0, w: 10, h: 5.625, objectName: "Voile de lisibilité", altText: "" });
  s.addText("Mieux comprendre la Terre pour mieux agir", { placeholder: "title", objectName: "a5-0 Titre" });

  const benefits = [
    { text: "Information environnementale accessible", icon: "accessible" },
    { text: "Décisions agricoles mieux éclairées", icon: "agriculture" },
    { text: "Territoire mieux compris", icon: "territoire" },
  ];
  benefits.forEach((b, i) => {
    const y = 2.14 + i * 0.6;
    iconCircle(s, `a5-${i + 1} Pictogramme`, b.icon, 5.35, y + 0.06, 0.38, C.accent1);
    s.addText(b.text, { objectName: `a5-${i + 1} Bénéfice`, x: 5.87, y, w: 3.58, h: 0.5, fontSize: 16, color: C.background2, valign: "middle", margin: 0, isTextBox: true });
  });

  s.addText(
    "« Avec TERRA SCOPE, nous ne cherchons pas simplement à afficher des données. Nous voulons leur donner du sens pour ceux qui travaillent la terre. »",
    { objectName: "a5-4 Citation", x: 5.35, y: 3.98, w: 4.1, h: 1.08, fontSize: 15, italic: true, color: C.accent3, valign: "top", margin: 0, isTextBox: true },
  );
  s.addImage({ path: img("terrascope-emblem.png"), x: 5.35, y: 0.38, w: 0.52, h: 0.52, rounding: true, objectName: "a5-0 Emblème", altText: "Emblème officiel TERRA SCOPE" });
  s.addText(
    [
      { text: "TERRA ", options: { color: C.background2 } },
      { text: "SCOPE", options: { color: C.accent2, bold: true, breakLine: true } },
      { text: "NASA Space Apps Challenge 2026", options: { color: C.accent3, fontSize: 10, charSpacing: 1 } },
    ],
    { objectName: "a5-0 Signature", x: 6.0, y: 0.36, w: 3.4, h: 0.56, fontSize: 17, fontFace: "Calibri Light", valign: "middle", margin: 0, isTextBox: true },
  );
  s.addNotes(
    "[≈ 50 s — Intervenant 3]\n" +
      "Ce que TERRA SCOPE apporte : une information environnementale enfin accessible, des décisions agricoles mieux éclairées, et une meilleure compréhension des caractéristiques d'un territoire.\n" +
      "Tout cela repose sur des données ouvertes et sur des méthodes scientifiques reconnues, avec une règle simple : dire clairement ce que l'on sait, et ce que l'on ne sait pas.\n" +
      "Pour conclure : avec TERRA SCOPE, nous ne cherchons pas simplement à afficher des données. Nous voulons leur donner du sens pour ceux qui travaillent la terre.\n" +
      "Merci pour votre attention. (Pause, puis inviter les questions.)",
  );
}

// ------------------------------------------------------------------ write, theme, transitions and builds
(async () => {
  await pres.writeFile({ fileName: OUT });
  await applyTheme(OUT, THEME);

  const zip = await JSZip.loadAsync(fs.readFileSync(OUT));
  const slideFiles = Object.keys(zip.files).filter((f) => /^ppt\/slides\/slide\d+\.xml$/.test(f));
  for (const f of slideFiles) {
    let xml = await zip.file(f).async("string");
    const n = Number(f.match(/slide(\d+)\.xml/)[1]);
    // Animated shapes: objectName "a<slide>-<step> …" → fade in automatically, step by step.
    const shapes = [];
    const re = /<p:(nvSpPr|nvPicPr)>\s*<p:cNvPr id="(\d+)" name="(a\d+-(\d+)[^"]*)"/g;
    let m;
    while ((m = re.exec(xml))) shapes.push({ kind: m[1], id: m[2], step: Number(m[4]) });
    const steps = [...new Set(shapes.map((s) => s.step))].sort((a, b) => a - b);
    let ctn = 4;
    const effects = [];
    steps.forEach((step, si) => {
      for (const sh of shapes.filter((s) => s.step === step)) {
        const id1 = ++ctn;
        const id2 = ++ctn;
        const id3 = ++ctn;
        effects.push(
          `<p:par><p:cTn id="${id1}" presetID="10" presetClass="entr" presetSubtype="0" fill="hold"${sh.kind === "nvSpPr" ? ' grpId="0"' : ""} nodeType="withEffect">` +
            `<p:stCondLst><p:cond delay="${250 + si * 350}"/></p:stCondLst><p:childTnLst>` +
            `<p:set><p:cBhvr><p:cTn id="${id2}" dur="1" fill="hold"><p:stCondLst><p:cond delay="0"/></p:stCondLst></p:cTn><p:tgtEl><p:spTgt spid="${sh.id}"/></p:tgtEl><p:attrNameLst><p:attrName>style.visibility</p:attrName></p:attrNameLst></p:cBhvr><p:to><p:strVal val="visible"/></p:to></p:set>` +
            `<p:animEffect transition="in" filter="fade"><p:cBhvr><p:cTn id="${id3}" dur="600"/><p:tgtEl><p:spTgt spid="${sh.id}"/></p:tgtEl></p:cBhvr></p:animEffect>` +
            `</p:childTnLst></p:cTn></p:par>`,
        );
      }
    });
    const transition = '<p:transition spd="slow"><p:fade/></p:transition>';
    let timing = "";
    if (effects.length) {
      const bld = shapes.filter((s) => s.kind === "nvSpPr").map((s) => `<p:bldP spid="${s.id}" grpId="0"/>`).join("");
      timing =
        '<p:timing><p:tnLst><p:par><p:cTn id="1" dur="indefinite" restart="never" nodeType="tmRoot"><p:childTnLst>' +
        '<p:seq concurrent="1" nextAc="seek"><p:cTn id="2" dur="indefinite" nodeType="mainSeq"><p:childTnLst>' +
        '<p:par><p:cTn id="3" fill="hold"><p:stCondLst><p:cond delay="indefinite"/><p:cond evt="onBegin" delay="0"><p:tn val="2"/></p:cond></p:stCondLst><p:childTnLst>' +
        `<p:par><p:cTn id="4" fill="hold"><p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>${effects.join("")}</p:childTnLst></p:cTn></p:par>` +
        "</p:childTnLst></p:cTn></p:par>" +
        '</p:childTnLst></p:cTn><p:prevCondLst><p:cond evt="onPrev" delay="0"><p:tgtEl><p:sldTgt/></p:tgtEl></p:cond></p:prevCondLst><p:nextCondLst><p:cond evt="onNext" delay="0"><p:tgtEl><p:sldTgt/></p:tgtEl></p:cond></p:nextCondLst></p:seq>' +
        "</p:childTnLst></p:cTn></p:par></p:tnLst>" +
        (bld ? `<p:bldLst>${bld}</p:bldLst>` : "") +
        "</p:timing>";
    }
    if (!xml.includes("</p:clrMapOvr>")) throw new Error(`no clrMapOvr in ${f}`);
    xml = xml.replace("</p:clrMapOvr>", `</p:clrMapOvr>${transition}${timing}`);
    zip.file(f, xml);
    console.log(`slide ${n}: ${shapes.length} animated shapes in ${steps.length} steps`);
  }
  // Drop bare folder entries only (zip.remove would delete their contents); they break cloud co-editing.
  for (const name of Object.keys(zip.files)) if (zip.files[name]?.dir) delete zip.files[name];
  fs.writeFileSync(OUT, await zip.generateAsync({ type: "nodebuffer", compression: "DEFLATE" }));
  console.log("written", OUT);
})();

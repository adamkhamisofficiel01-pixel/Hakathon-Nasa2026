/**
 * Entrepreneur pathways (agricultural and real-estate investment): interface texts.
 * French is the reference; other languages must provide the same keys (enforced by the Messages type).
 * Analysis wording of the agricultural land check comes from the API (lc_* labels).
 */
export const investFr = {
  eyebrow: "Profil entrepreneur",
  title: "Investissez avec une meilleure connaissance du terrain.",
  intro:
    "Explorez les caractéristiques environnementales d'un terrain avant de prendre une décision d'investissement.",
  forPlace: (city: string) => `Zone de référence : ${city}`,
  dataNote: "Données ouvertes NASA et ISRIC · premier tri, pas une expertise",
  agri: {
    tag: "Parcours 1",
    title: "Investissement agricole",
    text: "Évaluez le potentiel agricole et les contraintes environnementales d'un terrain.",
    points: [
      "Aptitude agricole FAO, de S1 à N",
      "Sol, relief, climat et besoin en eau",
      "Limites et vérifications avant l'achat",
    ],
    cta: "Évaluer le potentiel agricole",
  },
  realEstate: {
    tag: "Parcours 2",
    title: "Investissement immobilier",
    text: "Explorez les caractéristiques du terrain et les vérifications nécessaires avant un projet de construction.",
    points: [
      "Altitude et pente mesurées (NASA SRTM)",
      "Sol et végétation observés",
      "Ce qui n'est pas évalué et doit être vérifié",
    ],
    cta: "Lancer le diagnostic immobilier",
  },
  crumbs: { home: "Accueil", explore: "Explorer", entrepreneur: "Entrepreneur" },
  crumbsLabel: "Fil d'Ariane",
  switchLabel: "Parcours d'investissement",
  projectsTitle: "Concepts de projets",
  // Agricultural land check: plain-language reading aids (the classes themselves come from the API)
  glanceTitle: "L'essentiel",
  glanceArea: "Surface",
  glanceClass: "Aptitude agricole",
  glanceLimiting: "Facteur le plus limitant",
  glanceConfidence: "Confiance des données",
  glanceSlope: "Pente",
  glanceDrought: "Saisons sèches récentes",
  legendTitle: "Comprendre les classes d'aptitude (FAO, 1976)",
  classes: {
    S1: "Aucune limitation notable pour cet usage.",
    S2: "Limitations modérées : des pratiques ou des apports adaptés sont nécessaires.",
    S3: "Limitations fortes : l'usage reste possible, mais difficile ou coûteux.",
    N: "Limitations rédhibitoires dans les conditions actuelles.",
  },
  sectionsNav: "Sections du rapport",
  stepOf: (n: number, total: number) => `Étape ${n} sur ${total}`,
};

export type InvestMessages = typeof investFr;

/** Real-estate environmental screening (GET /api/v1/site-screening). */
export const screeningFr = {
  title: "Diagnostic immobilier",
  desc: "Un premier tri environnemental d'un terrain avant un projet de construction : relief, sol, végétation et ce qu'il reste à vérifier.",
  certify:
    "TERRA SCOPE ne certifie jamais qu'un terrain est sûr ou constructible. Ce diagnostic aide à préparer les études professionnelles obligatoires.",
  stepPlace: "Où est le terrain ?",
  stepPlaceHelp:
    "Choisissez la ville la plus proche, ou touchez la carte à l'emplacement du terrain.",
  stepLand: "Le terrain",
  area: "Surface approximative (hectares)",
  run: "Lancer le diagnostic",
  running: "Analyse du terrain…",
  reportTitle: "Diagnostic environnemental du terrain",
  newSite: "Autre terrain",
  print: "Imprimer / PDF",
  share: "Partager",
  copied: "Lien copié",
  toAgri: "Voir le potentiel agricole de ce terrain",
  sections: {
    location: "Localisation",
    topography: "Relief",
    flood: "Exposition aux inondations",
    soil: "Sol (0–30 cm)",
    vegetation: "Végétation et occupation du sol",
    environment: "Considérations environnementales",
    checklist: "Avant d'acheter",
    sources: "Sources et méthode",
  },
  location: {
    coordinates: "Coordonnées",
    region: "Région",
    area: "Surface indiquée",
    nearest: "Ville de référence la plus proche",
    footprint: "Cercle de même surface que le terrain indiqué, pour situer l'ordre de grandeur.",
    cell: "Les données climatiques décrivent une maille NASA POWER d'environ 50 km (rectangle).",
    sample: "Point d'échantillonnage du sol et du relief",
    site: "Terrain",
  },
  topography: {
    elevation: "Altitude",
    slope: "Pente",
    slopeHelp: "Pente calculée sur 9 points espacés de 30 m (méthode de Horn).",
  },
  flood: {
    status: "Non évalué",
    why: "Aucune carte d'aléa inondation fiable à l'échelle de la parcelle n'est disponible dans TERRA SCOPE pour le Maroc. La pluie seule ne permet pas de dire si un terrain est inondable ou non.",
    observation: (median: string, mm: number, max: string) =>
      `Observation, pas un aléa : en médiane ${median} jour(s) par an avec au moins ${mm} mm de pluie, au plus ${max} (NASA POWER, maille d'environ 50 km).`,
    action:
      "Consultez les cartes officielles d'aléa (Agence du Bassin Hydraulique, commune) et vérifiez sur place la proximité d'un oued ou d'un talweg.",
  },
  soil: {
    notGeotech:
      "Propriétés environnementales modélisées par ISRIC SoilGrids (250 m). Ce ne sont pas des mesures géotechniques : elles ne disent rien de la portance du sol ni des fondations.",
    texture: "Texture",
    fractions: "Argile / sable / limon",
    ph: "pH (eau)",
    soc: "Carbone organique",
    k: "Érodabilité (facteur K)",
    missing:
      "Pas de données de sol pour ce point (SoilGrids n'a pas répondu ou zone non couverte).",
  },
  vegetation: {
    disclaimer:
      "La végétation passée renseigne sur l'usage du terrain ; elle ne dit rien de sa constructibilité.",
    missing:
      "Aucun historique de végétation n'est encore téléchargé pour ce lieu (environ 20 minutes de téléchargement par lieu).",
  },
  environment: {
    observed: "Observé",
    concerns: "À investiguer",
    notAssessed: "Non évalué",
    observedHelp: "Valeurs mesurées ou modélisées pour ce lieu.",
    concernsHelp: "Points soulevés par les données, à vérifier par des professionnels.",
    notAssessedHelp: "Aucune donnée fiable dans TERRA SCOPE.",
    noConcerns: "Aucun point particulier dans les données disponibles. Ce n'est pas une garantie.",
  },
  obs: {
    terrain: (elevation: string, slope: string) => `Altitude ${elevation} m, pente ${slope} %`,
    soil: (texture: string) => `Sol de surface : ${texture}`,
    heavyRain: (median: string, mm: number) =>
      `${median} jour(s) par an avec au moins ${mm} mm de pluie (médiane)`,
    vegetation: (clear: number, n: number) =>
      `Saison de croissance nette ${clear} saison(s) sur ${n} (NDVI)`,
    temperature: (slope: string) => `Température : ${slope} °C par décennie depuis 1981`,
    fire: (yearsNear: number, years: number) =>
      `Feux détectés à moins de 2 km : ${yearsNear} année(s) sur ${years}`,
  },
  concern: {
    heavy_rain:
      "Pluies intenses fréquentes : prévoir l'étude du drainage et vérifier les cartes officielles d'inondation.",
    erosion:
      "Indicateur d'érosion des sols nus élevé ou modéré : à prendre en compte pour les terrassements et la gestion des eaux pendant le chantier.",
    clay_soil:
      "Sol de surface argileux (modèle) : l'étude géotechnique doit vérifier le comportement du sol (retrait-gonflement).",
    farmland:
      "Le terrain semble cultivé ou végétalisé la plupart des saisons : vérifiez son statut agricole et le zonage.",
    fire: "Feux détectés à proximité certaines années : vérifiez leur origine (brûlage agricole, incendie).",
  },
  levelPrefix: "Niveau",
  na: {
    flood_hazard: "Aléa inondation : pas de carte fiable à l'échelle de la parcelle.",
    seismic:
      "Aléa sismique : à vérifier avec un bureau d'études (règlement parasismique RPS 2000).",
    geotechnical: "Portance et nature du sous-sol.",
    zoning: "Urbanisme et zonage (plan d'aménagement).",
    title: "Titre foncier et situation juridique.",
    utilities: "Raccordements à l'eau, à l'électricité et à l'assainissement.",
    access: "Accès routier et servitudes.",
    groundwater: "Nappe phréatique.",
    contamination: "Pollution éventuelle du sol.",
    terrain: "Relief : données indisponibles pour ce point.",
    soil: "Sol : données indisponibles pour ce point.",
    vegetation: "Végétation : historique non téléchargé pour ce lieu.",
    fire: "Feux : aucune archive NASA FIRMS importée.",
    heavy_rain: "Fortes pluies : série quotidienne trop courte.",
  },
  checklist: {
    geotech: "Étude géotechnique par un laboratoire agréé (sol, portance, fondations).",
    flood: "Cartes officielles d'aléa inondation (Agence du Bassin Hydraulique, commune).",
    zoning: "Plan d'aménagement et zonage auprès de la commune et de l'Agence urbaine.",
    title: "Vérification du titre foncier auprès de l'ANCFCC.",
    access: "Accès routier et servitudes de passage.",
    utilities: "Raccordements à l'eau, à l'électricité et à l'assainissement.",
    permit: "Conditions d'obtention du permis de construire.",
    authority: "Consultation des autorités locales (commune, province ou préfecture).",
  },
  sources: {
    indicator: "Indicateur",
    source: "Source",
    nature: "Nature",
    resolution: "Résolution",
    names: {
      terrain: "Altitude et pente",
      soil: "Sol de surface",
      heavy_rain: "Fortes pluies",
      temperature: "Température",
      vegetation: "Végétation (NDVI)",
      fire: "Feux actifs",
      erosion: "Indicateur d'érosion",
    },
    natures: { measured: "Mesuré", modeled: "Modélisé", derived: "Calculé" },
  },
};

export type ScreeningMessages = typeof screeningFr;

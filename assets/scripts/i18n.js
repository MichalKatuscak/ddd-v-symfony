// ──────────────────────────────────────────────────────────────────────────
// Texty generované v prohlížeči podle <html lang>. Šablony mají překlady
// v translations/messages.*.yaml; sem patří jen řetězce, které skládá JS.
// ──────────────────────────────────────────────────────────────────────────

const MESSAGES = {
  cs: {
    'search.hint': 'Začněte psát – prohledá kapitoly, sekce i glosář.',
    'search.none': 'Nic nenalezeno. Zkuste jiné slovo.',
    'theme.toLight': 'Přepnout na světlý motiv',
    'theme.toDark': 'Přepnout na tmavý motiv',
    'code.copied': 'zkopírováno ✓',
    'diagram.modal': 'Diagram – celá obrazovka',
    'diagram.close': 'Zavřít',
    'diagram.toolbar': 'Ovládání diagramu',
    'diagram.zoomIn': 'Přiblížit',
    'diagram.zoomOut': 'Oddálit',
    'diagram.fit': 'Přizpůsobit',
    'resume.chapter': 'Kapitola ',
    'resume.started': 'Rozečteno',
  },
  en: {
    'search.hint': 'Start typing – searches chapters, sections, and the glossary.',
    'search.none': 'Nothing found. Try another word.',
    'theme.toLight': 'Switch to light theme',
    'theme.toDark': 'Switch to dark theme',
    'code.copied': 'copied ✓',
    'diagram.modal': 'Diagram – full screen',
    'diagram.close': 'Close',
    'diagram.toolbar': 'Diagram controls',
    'diagram.zoomIn': 'Zoom in',
    'diagram.zoomOut': 'Zoom out',
    'diagram.fit': 'Fit to view',
    'resume.chapter': 'Chapter ',
    'resume.started': 'In progress',
  },
};

export const lang = document.documentElement.lang === 'en' ? 'en' : 'cs';

export function t(key) {
  return MESSAGES[lang][key] ?? MESSAGES.cs[key] ?? key;
}

/** Počet sekcí s tvarem podle jazyka (čeština skloňuje 1 / 2–4 / 5+). */
export function sectionCount(n) {
  if (lang === 'en') return n + (n === 1 ? ' section' : ' sections');
  return n + ' ' + (n >= 1 && n <= 4 ? 'sekce' : 'sekcí');
}

/** Počet pojmů v glosáři: „3 pojmy z 120“ / „3 terms of 120“. */
export function termCount(n, total) {
  const of = n < total ? (lang === 'en' ? ' of ' : ' z ') + total : '';
  if (lang === 'en') return n + (n === 1 ? ' term' : ' terms') + of;
  return n + ' ' + (n === 1 ? 'pojem' : (n >= 2 && n <= 4 ? 'pojmy' : 'pojmů')) + of;
}

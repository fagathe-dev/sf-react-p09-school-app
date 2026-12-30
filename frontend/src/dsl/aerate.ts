/**
 * Mise en page aérée d'un texte de cours (sans modifier le contenu) : paragraphes, listes à puces,
 * étapes numérotées et décomptes passés à la ligne, paragraphes trop longs découpés.
 *
 * Le découpage ne se fait qu'au « niveau texte » : jamais à l'intérieur d'une balise {{…}} ni d'une formule $…$.
 */
export type ProseBlock =
  { kind: 'p'; text: string } | { kind: 'list'; ordered: boolean; intro?: string; items: string[] };

/** Au-delà, un paragraphe est découpé en plusieurs (par groupes de phrases). */
export const LONG_PARAGRAPH = 320;
/** Taille visée d'un paragraphe issu d'un découpage. */
const TARGET_PARAGRAPH = 200;
/** Un décompte « a ; b ; c ; d » n'est mis en liste que s'il est assez long. */
const LONG_ENUMERATION = 160;

const LIST_LINE = /^\s*(?:[-*•]|(\d{1,2})[.)])\s+(.*)$/;
/** Abréviations après lesquelles un point ne termine pas la phrase. */
const ABBREVIATIONS = new Set([
  'art',
  'm',
  'mme',
  'n°',
  'cf',
  'ex',
  'etc',
  'p',
  'al',
  'env',
  'av',
  'apr',
  'hors',
  'max',
  'min',
  'éd',
]);

/** Positions protégées : à l'intérieur d'une balise {{…}} ou d'une formule $…$ / $$…$$. */
export const protectedMask = (text: string): boolean[] => {
  const mask = new Array<boolean>(text.length).fill(false);
  let depth = 0;
  let math = false;
  for (let i = 0; i < text.length; i++) {
    // Dans une formule, seules comptent les accolades LaTeX… et le $ fermant
    if (math) {
      mask[i] = true;
      if (text[i] === '$' && text[i - 1] !== '\\') {
        if (text[i + 1] === '$') mask[++i] = true;
        math = false;
      }
      continue;
    }
    if (text.startsWith('{{', i)) {
      depth++;
      mask[i] = mask[i + 1] = true;
      i++;
      continue;
    }
    if (depth > 0 && text.startsWith('}}', i)) {
      depth--;
      mask[i] = mask[i + 1] = true;
      i++;
      continue;
    }
    if (text[i] === '$' && text[i - 1] !== '\\') {
      const double = text[i + 1] === '$';
      mask[i] = true;
      if (double) mask[++i] = true;
      math = true;
      continue;
    }
    mask[i] = depth > 0;
  }
  return mask;
};

/** Un fragment ne laisse ni balise {{…}} ni formule $…$ ouverte (garde-fou du découpage). */
export const isClosed = (text: string): boolean => {
  let depth = 0;
  let math = false;
  for (let i = 0; i < text.length; i++) {
    if (math) {
      if (text[i] === '$' && text[i - 1] !== '\\') {
        if (text[i + 1] === '$') i++;
        math = false;
      }
    } else if (text.startsWith('{{', i)) {
      depth++;
      i++;
    } else if (depth > 0 && text.startsWith('}}', i)) {
      depth--;
      i++;
    } else if (text[i] === '$' && text[i - 1] !== '\\') {
      if (text[i + 1] === '$') i++;
      math = true;
    }
  }
  return depth === 0 && !math;
};

/** Correspondances d'une expression régulière (globale) hors zones protégées. */
export const topLevelMatches = (text: string, pattern: RegExp, mask = protectedMask(text)): RegExpExecArray[] => {
  const matches: RegExpExecArray[] = [];
  const re = new RegExp(pattern.source, pattern.flags.includes('g') ? pattern.flags : `${pattern.flags}g`);
  let m: RegExpExecArray | null;
  while ((m = re.exec(text)) !== null) {
    if (!mask[m.index] && !mask[m.index + m[0].length - 1]) matches.push(m);
    if (m[0].length === 0) re.lastIndex++;
  }
  return matches;
};

/** « …, puis » / « … ; » / « … et » en fin d'étape : liaison inutile une fois l'étape mise en liste. */
const cleanItem = (item: string): string =>
  item
    .trim()
    .replace(/(?:\s*[;,])?\s+(?:puis|et|then)$/i, '')
    .replace(/\s*[;,]$/, '')
    .trim();

/**
 * Étapes numérotées en ligne : « (1) … (2) … » ou « 1) … 2) … », numérotation continue depuis 1,
 * au moins deux étapes. Renvoie l'introduction (texte avant l'étape 1) et les étapes.
 */
const splitNumbered = (text: string): { intro: string; items: string[] } | null => {
  const mask = protectedMask(text);
  for (const pattern of [/\((\d{1,2})\)\s/g, /(?:^|(?<=[\s:;.!?]))(\d{1,2})\)\s/g]) {
    const matches = topLevelMatches(text, pattern, mask);
    const steps: RegExpExecArray[] = [];
    for (const m of matches) {
      if (Number(m[1]) === steps.length + 1) steps.push(m);
    }
    if (steps.length < 2) continue;
    const intro = text.slice(0, steps[0]!.index).trim();
    const items = steps.map((m, i) => cleanItem(text.slice(m.index + m[0].length, steps[i + 1]?.index ?? text.length)));
    if (items.every((item) => item.length > 0)) return { intro, items };
  }
  return null;
};

/** Décompte « Intro : a ; b ; c ; d » (au moins 3 points-virgules) → introduction + éléments. */
const splitEnumeration = (text: string): { intro: string; items: string[] } | null => {
  if (text.length < LONG_ENUMERATION) return null;
  const mask = protectedMask(text);
  const separators = topLevelMatches(text, /\s;\s/g, mask);
  if (separators.length < 3) return null;
  const parts: string[] = [];
  let start = 0;
  for (const sep of separators) {
    parts.push(text.slice(start, sep.index));
    start = sep.index + sep[0].length;
  }
  parts.push(text.slice(start));
  let intro = '';
  const first = parts[0] ?? '';
  const colon = topLevelMatches(first, /\s:\s/g)[0];
  if (colon && colon.index < 80) {
    intro = `${first.slice(0, colon.index).trim()} :`;
    parts[0] = first.slice(colon.index + colon[0].length);
  }
  const items = parts.map(cleanItem).filter(Boolean);
  return items.length >= 3 ? { intro, items } : null;
};

/** Découpe d'un long paragraphe en groupes de phrases (~200 caractères). */
export const splitSentences = (text: string): string[] => {
  const mask = protectedMask(text);
  const ends = topLevelMatches(text, /[.!?…]\s+(?=[A-ZÀ-ÖØ-Þ«(“])/g, mask).filter((m) => {
    const before = text.slice(0, m.index);
    const word = /([\p{L}°]+)$/u.exec(before)?.[1]?.toLowerCase() ?? '';
    return !ABBREVIATIONS.has(word) && !(word.length === 1 && /\p{Lu}/u.test(before.slice(-1)));
  });
  const sentences: string[] = [];
  let start = 0;
  for (const end of ends) {
    sentences.push(text.slice(start, end.index + 1).trim());
    start = end.index + end[0].length;
  }
  sentences.push(text.slice(start).trim());

  const paragraphs: string[] = [];
  let current = '';
  for (const sentence of sentences.filter(Boolean)) {
    if (current && current.length + sentence.length > TARGET_PARAGRAPH && current.length >= TARGET_PARAGRAPH / 2) {
      paragraphs.push(current);
      current = sentence;
    } else {
      current = current ? `${current} ${sentence}` : sentence;
    }
  }
  if (current) paragraphs.push(current);
  return paragraphs;
};

/** Un paragraphe (sans ligne de liste) → blocs aérés. */
const paragraphBlocks = (text: string): ProseBlock[] => {
  const numbered = splitNumbered(text);
  if (numbered) {
    return [{ kind: 'list', ordered: true, intro: numbered.intro || undefined, items: numbered.items }];
  }
  const enumeration = splitEnumeration(text);
  if (enumeration) {
    return [{ kind: 'list', ordered: false, intro: enumeration.intro || undefined, items: enumeration.items }];
  }
  if (text.length > LONG_PARAGRAPH) {
    return splitSentences(text).map((p) => ({ kind: 'p', text: p }));
  }
  return [{ kind: 'p', text }];
};

/** Découpe aux séparateurs situés hors balise et hors formule (une formule $$…$$ sur plusieurs lignes reste entière). */
const splitTopLevel = (text: string, separator: RegExp): string[] => {
  const parts: string[] = [];
  let start = 0;
  for (const m of topLevelMatches(text, separator)) {
    parts.push(text.slice(start, m.index));
    start = m.index + m[0].length;
  }
  parts.push(text.slice(start));
  return parts;
};

/** Texte de cours → blocs (paragraphes et listes). Un texte court et simple donne un seul paragraphe. */
export const aerate = (input: string): ProseBlock[] => {
  const blocks: ProseBlock[] = [];
  for (const chunk of splitTopLevel(input.replace(/\r\n?/g, '\n'), /\n{2,}/g)) {
    const lines = splitTopLevel(chunk, /\n/g);
    let paragraph: string[] = [];
    let list: { ordered: boolean; items: string[]; raw: string[] } | null = null;

    // Chaque ligne simple est un paragraphe à part entière (aéré à son tour)
    const flushParagraph = () => {
      for (const text of paragraph.map((line) => line.trim()).filter(Boolean)) blocks.push(...paragraphBlocks(text));
      paragraph = [];
    };
    const flushList = () => {
      // Une seule ligne « 1. … » n'est pas une liste : elle reste un paragraphe, numéro compris
      if (list && list.ordered && list.items.length === 1) {
        blocks.push(...paragraphBlocks((list.raw[0] ?? '').trim()));
      } else if (list && list.items.length > 0) {
        // Une ligne d'introduction juste avant la liste (« Écriture : ») lui est rattachée
        const previous = blocks[blocks.length - 1];
        const intro = previous?.kind === 'p' && previous.text.trim().endsWith(':') ? previous.text : undefined;
        if (intro) blocks.pop();
        blocks.push({ kind: 'list', ordered: list.ordered, intro, items: list.items });
      }
      list = null;
    };

    for (const line of lines) {
      const item = LIST_LINE.exec(line);
      if (item) {
        flushParagraph();
        const ordered = item[1] !== undefined;
        if (list && list.ordered !== ordered) flushList();
        list ??= { ordered, items: [], raw: [] };
        list.items.push((item[2] ?? '').trim());
        list.raw.push(line);
      } else if (line.trim() === '') {
        continue;
      } else {
        flushList();
        paragraph.push(line);
      }
    }
    flushList();
    flushParagraph();
  }
  return blocks;
};

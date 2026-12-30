import type { PcgAccount, PcgDeprecated } from '@/types/api';

/** Minuscules, sans accents, espaces réduits. */
export const normalize = (value: string): string =>
  value
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/\s+/g, ' ')
    .trim();

// ── Page PCG : recherche et filtre par classe ──

/**
 * Recherche PCG par numéro (préfixe), intitulé ou mot-clé métier (« camionnette », « loyer »…).
 * Les numéros exacts et les préfixes passent devant, puis les intitulés, puis les mots-clés, puis les conseils.
 */
export const searchPcg = (accounts: PcgAccount[], query: string, limit = 50): PcgAccount[] => {
  const q = normalize(query);
  if (!q) return accounts.filter((a) => a.level <= 2).slice(0, limit);
  const isCode = /^\d+$/.test(q);
  const scored: Array<{ account: PcgAccount; score: number }> = [];
  for (const account of accounts) {
    let score = 0;
    if (isCode) {
      if (account.code === q) score = 100;
      else if (account.code.startsWith(q)) score = 80 - account.code.length;
    } else {
      const label = normalize(account.label);
      if (label.startsWith(q)) score = 60;
      else if (label.includes(q)) score = 50;
      else if (account.keywords.some((k) => normalize(k).includes(q))) score = 40;
      else if (account.tip && normalize(account.tip).includes(q)) score = 10;
    }
    if (score > 0) scored.push({ account, score });
  }
  return scored
    .sort((a, b) => b.score - a.score || a.account.code.localeCompare(b.account.code))
    .slice(0, limit)
    .map((s) => s.account);
};

/**
 * Filtre du PCG : classe (1 à 8, ou toutes) combinée à la recherche. Classe choisie sans recherche : tous les
 * comptes de la classe, dans l'ordre du plan ; sans classe ni recherche : les comptes à 2 chiffres.
 */
export const filterPcg = (accounts: PcgAccount[], classNumber: number | null, query: string): PcgAccount[] => {
  const pool = classNumber === null ? accounts : accounts.filter((a) => a.classNumber === classNumber);
  if (!normalize(query)) {
    return classNumber === null ? pool.filter((a) => a.level <= 2) : [...pool].sort((a, b) => a.code.localeCompare(b.code));
  }
  return searchPcg(pool, query, 200);
};

// ── Autocomplétion du N° de compte (bordereau) ──

export const AUTOCOMPLETE_LIMIT = 20;

export interface AccountSuggestion {
  account: PcgAccount;
  /** champ ayant déclenché la correspondance */
  matchedOn: 'code' | 'label' | 'keyword';
  /** mot-clé correspondant (affiché en complément) */
  keyword?: string;
}

export interface AutocompleteResult {
  suggestions: AccountSuggestion[];
  /** anciens comptes supprimés par l'ANC 2022-06 correspondant à la saisie (« 675 » → 657 / 6671) */
  deprecated: PcgDeprecated[];
}

/**
 * Recherche instantanée dans le PCG 2025, insensible aux accents et à la casse :
 * 1. préfixe de numéro (prioritaire ; à préfixe égal, le compte le plus court d'abord) ;
 * 2. intitulé commençant par la saisie, puis un mot de l'intitulé, puis l'intitulé la contenant ;
 * 3. mot-clé métier (« camionnette », « loyer »…).
 */
export const searchAccounts = (accounts: PcgAccount[], deprecated: PcgDeprecated[], query: string, limit = AUTOCOMPLETE_LIMIT): AutocompleteResult => {
  const q = normalize(query);
  if (!q) return { suggestions: [], deprecated: [] };

  const digits = q.replace(/\s/g, '');
  const isCode = /^\d+$/.test(digits);
  const scored: Array<AccountSuggestion & { score: number }> = [];

  for (const account of accounts) {
    if (isCode) {
      if (account.code.startsWith(digits)) scored.push({ account, matchedOn: 'code', score: 1000 - account.code.length * 10 });
      continue;
    }
    const label = normalize(account.label);
    if (label.startsWith(q)) {
      scored.push({ account, matchedOn: 'label', score: 600 });
    } else if (label.split(/[\s'’(),/-]+/).some((word) => word.startsWith(q))) {
      scored.push({ account, matchedOn: 'label', score: 500 });
    } else if (label.includes(q)) {
      scored.push({ account, matchedOn: 'label', score: 400 });
    } else {
      const keyword = account.keywords.find((k) => normalize(k).includes(q));
      if (keyword) scored.push({ account, matchedOn: 'keyword', keyword, score: 300 });
    }
  }

  const suggestions = scored
    .sort((a, b) => b.score - a.score || a.account.code.length - b.account.code.length || a.account.code.localeCompare(b.account.code))
    .slice(0, limit)
    .map(({ account, matchedOn, keyword }): AccountSuggestion => ({ account, matchedOn, keyword }));

  const deprecatedMatches = isCode ? deprecated.filter((d) => d.oldCode === digits || (digits.length >= 3 && d.oldCode.startsWith(digits))) : [];

  return { suggestions, deprecated: deprecatedMatches };
};

/**
 * Découpe un texte en segments surlignés là où il contient la saisie (insensible aux accents et à la casse),
 * sans modifier le texte affiché.
 */
export const highlight = (text: string, query: string): Array<{ text: string; match: boolean }> => {
  const q = normalize(query);
  if (!q) return [{ text, match: false }];
  // Repli caractère par caractère : les index du texte replié correspondent à ceux du texte d'origine
  const chars = [...text];
  const folded = chars
    .map(
      (c) =>
        c
          .normalize('NFD')
          .replace(/[̀-ͯ]/g, '')
          .toLowerCase()
          .charAt(0) || c,
    )
    .join('');
  const segments: Array<{ text: string; match: boolean }> = [];
  let cursor = 0;
  let index = folded.indexOf(q);
  while (index !== -1) {
    if (index > cursor) segments.push({ text: chars.slice(cursor, index).join(''), match: false });
    segments.push({ text: chars.slice(index, index + q.length).join(''), match: true });
    cursor = index + q.length;
    index = folded.indexOf(q, cursor);
  }
  if (cursor < chars.length) segments.push({ text: chars.slice(cursor).join(''), match: false });
  return segments;
};

/**
 * Coloration syntaxique minimale et sûre : découpe en jetons (mots-clés, chaînes, commentaires, nombres),
 * rendus ensuite en <span> React — jamais d'HTML injecté. Le code n'est jamais exécuté.
 */
export type TokenKind = 'kw' | 'str' | 'com' | 'num' | 'fn' | 'txt';
export interface Token {
  kind: TokenKind;
  text: string;
}

const words = (list: string) => new Set(list.split(/\s+/).filter(Boolean).map((w) => w.toLowerCase()));

const KEYWORDS: Record<string, Set<string>> = {
  sql: words(
    'select from where and or not in is null as join inner left right full outer cross on group by having order asc desc limit offset distinct union all insert into values update set delete create table view index primary key foreign references alter drop with case when then else end exists between like count sum avg min max coalesce over partition row_number rank dense_rank cast true false using if replace ignore duplicate',
  ),
  python: words(
    'import from as def return if elif else for while in not and or is none true false class with try except finally raise lambda yield pass break continue global print len range',
  ),
  dax: words(
    'var return calculate filter all allexcept sum sumx average averagex count countrows distinctcount divide if switch related relatedtable values selectedvalue sameperiodlastyear totalytd dateadd calendar true false blank',
  ),
  vba: words(
    'sub end function dim as set if then else elseif for each next to step do loop while wend with option explicit private public const call exit select case new nothing true false and or not byval byref integer long string double boolean worksheet range',
  ),
  bash: words('if then else fi for in do done while case esac function return export local set echo cd mkdir cp mv rm exit'),
  gherkin: words('fonctionnalité scénario contexte étant donné quand alors et mais exemples feature scenario background given when then and but examples plan du'),
  excel: words(
    'si somme moyenne nb nbval recherchev rechercheh recherchex index equiv sierreur et ou non arrondi somme.si nb.si moyenne.si somme.si.ens nb.si.ens aujourdhui date annee mois jour texte concat joindre.texte filtre trier unique let lambda if sum average count counta vlookup hlookup xlookup match iferror and or not round sumif countif averageif sumifs countifs today year month day text concat textjoin filter sort unique',
  ),
  powerquery: words('let in each if then else true false null and or not try otherwise type as meta section shared'),
  yaml: words('true false null yes no on off'),
  json: words('true false null'),
  toml: words('true false'),
  hcl: words('resource data variable output locals module provider terraform required_providers backend true false null for in if'),
  dockerfile: words('from as run cmd copy add workdir env arg expose entrypoint user volume label healthcheck shell onbuild stopsignal'),
};

const COMMENT: Record<string, RegExp> = {
  sql: /^--.*/,
  python: /^#.*/,
  bash: /^#.*/,
  gherkin: /^#.*/,
  dax: /^\/\/.*/,
  vba: /^'.*/,
  excel: /^\/\/.*/,
  powerquery: /^\/\/.*/,
  yaml: /^#.*/,
  toml: /^#.*/,
  hcl: /^(#|\/\/).*/,
  dockerfile: /^#.*/,
};

const STRING = /^("(?:[^"\\\n]|\\.)*"|'(?:[^'\\\n]|\\.)*')/;
const NUMBER = /^\d+(?:[.,]\d+)?\b/;
const WORD = /^[\p{L}_][\p{L}\p{N}_]*/u;

export const tokenizeLine = (line: string, language: string): Token[] => {
  const lang = language.toLowerCase();
  const keywords = KEYWORDS[lang];
  const comment = COMMENT[lang];
  const tokens: Token[] = [];
  let rest = line;
  const push = (kind: TokenKind, text: string) => {
    const last = tokens[tokens.length - 1];
    if (kind === 'txt' && last?.kind === 'txt') last.text += text;
    else tokens.push({ kind, text });
  };

  while (rest.length > 0) {
    const com = comment?.exec(rest);
    if (com) {
      push('com', com[0]);
      break;
    }
    // En VBA, l'apostrophe ouvre un commentaire : pas de chaîne entre apostrophes
    const str = lang === 'vba' ? /^"(?:[^"\n]|"")*"/.exec(rest) : STRING.exec(rest);
    if (str) {
      push('str', str[0]);
      rest = rest.slice(str[0].length);
      continue;
    }
    const num = NUMBER.exec(rest);
    if (num) {
      push('num', num[0]);
      rest = rest.slice(num[0].length);
      continue;
    }
    const word = WORD.exec(rest);
    if (word) {
      const text = word[0];
      const isCall = rest.slice(text.length).trimStart().startsWith('(');
      push(keywords?.has(text.toLowerCase()) ? 'kw' : isCall && keywords ? 'fn' : 'txt', text);
      rest = rest.slice(text.length);
      continue;
    }
    push('txt', rest[0] ?? '');
    rest = rest.slice(1);
  }
  return tokens;
};

export const LANGUAGE_LABELS: Record<string, string> = {
  sql: 'SQL',
  python: 'Python',
  dax: 'DAX',
  vba: 'VBA',
  gherkin: 'Gherkin',
  bash: 'Bash',
  excel: 'Formule Excel',
  powerquery: 'Power Query (M)',
  yaml: 'YAML',
  json: 'JSON',
  toml: 'TOML',
  hcl: 'Terraform (HCL)',
  dockerfile: 'Dockerfile',
};

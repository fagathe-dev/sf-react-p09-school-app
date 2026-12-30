/**
 * Mini-DSL des contenus : {{terme:slug|libellé}} (feuille ; {{pcg:…}} et {{taux:…}} restent reconnus pour rester
 * identiques au parseur PHP, mais l'import les refuse désormais),
 * {{hl:…}}, {{secret:…}} (conteneurs imbricables), **gras**, *italique*, ***gras italique***, $…$ / $$…$$ (maths),
 * retours à la ligne. Le code en ligne `…` est recopié tel quel (ni gras, ni balise, ni formule à l'intérieur).
 *
 * Même algorithme que api/src/Service/Content/Dsl/DslParser.php : les deux parseurs sont testés sur les
 * mêmes cas (api/tests/Fixtures/dsl-fixtures.json). Un `}}` à l'intérieur d'une formule ne ferme jamais une balise.
 */
export type DslNode =
  | { type: 'text'; value: string }
  | { type: 'math'; tex: string; display: boolean }
  | { type: 'br' }
  | { type: 'bold' | 'italic' | 'hl' | 'secret'; children: DslNode[] }
  | { type: 'terme'; slug: string; label: string | null }
  | { type: 'pcg'; code: string; label: string | null }
  | { type: 'taux'; key: string };

type FrameType = 'root' | 'hl' | 'secret' | 'bold' | 'italic';
type Frame = { type: FrameType; children: DslNode[] };

const OPEN = /^\{\{(terme|pcg|taux|hl|secret):/;
const LEAVES = new Set(['terme', 'pcg', 'taux']);
const EMPHASIS_MARKER: Partial<Record<FrameType, string>> = { bold: '**', italic: '*' };

/**
 * Règles de bord de l'italique (CommonMark simplifié), pour laisser littéraux `SELECT *`, `COUNT(*)` ou `2*3` :
 * un marqueur ouvre s'il n'est pas précédé d'une lettre / d'un chiffre et s'il est suivi d'un mot ;
 * il ferme s'il est collé au texte qui précède et n'est pas suivi d'une lettre / d'un chiffre.
 */
const WORD = /[\p{L}\p{N}]/u;
const OPENER = /[\p{L}\p{N}«"'([]/u;
const canOpen = (s: string, i: number, n: number): boolean => !WORD.test(s[i - 1] ?? '') && OPENER.test(s[i + n] ?? '');
const canClose = (s: string, i: number, n: number): boolean => {
  const prev = s[i - 1] ?? '';
  return prev !== '' && prev !== '*' && !/\s/u.test(prev) && !WORD.test(s[i + n] ?? '');
};

/** Formule $$…$$ (bloc) ou $…$ (en ligne, règle pandoc) commençant en i, sinon null. */
const readMath = (s: string, i: number): { tex: string; display: boolean; next: number } | null => {
  if (s[i] !== '$') return null;
  if (s[i + 1] === '$') {
    const k = s.indexOf('$$', i + 2);
    return k > i + 2 ? { tex: s.slice(i + 2, k), display: true, next: k + 2 } : null;
  }
  const first = s[i + 1];
  if (first === undefined || /\s/.test(first)) return null;
  for (let j = i + 1; j < s.length; j++) {
    if (s[j] === '\\') {
      j++;
      continue;
    }
    if (s[j] === '$') {
      return /\s/.test(s[j - 1] ?? '') || /\d/.test(s[j + 1] ?? '')
        ? null
        : { tex: s.slice(i + 1, j), display: false, next: j + 1 };
    }
  }
  return null;
};

export const parseDsl = (input: string): DslNode[] => {
  const stack: Frame[] = [{ type: 'root', children: [] }];
  let buf = '';
  const top = (): Frame => stack[stack.length - 1] as Frame;
  const flush = () => {
    if (buf) {
      top().children.push({ type: 'text', value: buf });
      buf = '';
    }
  };
  const close = () => {
    const frame = stack.pop() as Frame;
    top().children.push({ type: frame.type as 'bold' | 'italic' | 'hl' | 'secret', children: frame.children });
  };
  const unwrap = (frame: Frame, marker: string) => {
    top().children.push({ type: 'text', value: marker }, ...frame.children);
  };

  for (let i = 0; i < input.length;) {
    if (input[i] === '`') {
      const end = input.indexOf('`', i + 1);
      if (end > i + 1 && !input.slice(i + 1, end).includes('\n')) {
        buf += input.slice(i, end + 1);
        i = end + 1;
        continue;
      }
    }

    const math = readMath(input, i);
    if (math) {
      flush();
      top().children.push({ type: 'math', tex: math.tex, display: math.display });
      i = math.next;
      continue;
    }

    const open = input.startsWith('{{', i) ? OPEN.exec(input.slice(i, i + 10)) : null;
    if (open) {
      const tag = open[1] as string;
      i += open[0].length;
      flush();
      if (LEAVES.has(tag)) {
        const stop = input.indexOf('}}', i);
        if (stop < 0) {
          buf += `{{${tag}:`;
          continue;
        }
        const [arg = '', ...rest] = input.slice(i, stop).split('|');
        const label = rest.length ? rest.join('|') : null;
        if (tag === 'terme') top().children.push({ type: 'terme', slug: arg.trim(), label });
        else if (tag === 'pcg') top().children.push({ type: 'pcg', code: arg.trim(), label });
        else top().children.push({ type: 'taux', key: arg.trim() });
        i = stop + 2;
      } else {
        stack.push({ type: tag as 'hl' | 'secret', children: [] });
      }
      continue;
    }

    if (input.startsWith('}}', i) && stack.some((f) => f.type === 'hl' || f.type === 'secret')) {
      flush();
      while (EMPHASIS_MARKER[top().type]) {
        const frame = stack.pop() as Frame;
        unwrap(frame, EMPHASIS_MARKER[frame.type] as string);
      }
      close();
      i += 2;
      continue;
    }

    if (input.startsWith('***', i)) {
      const pair = [top().type, stack[stack.length - 2]?.type].sort().join('+');
      if (pair === 'bold+italic' && canClose(input, i, 3)) {
        flush();
        close();
        close();
        i += 3;
        continue;
      }
      if (canOpen(input, i, 3)) {
        flush();
        stack.push({ type: 'bold', children: [] }, { type: 'italic', children: [] });
        i += 3;
        continue;
      }
    }

    if (input.startsWith('**', i)) {
      flush();
      if (top().type === 'bold') close();
      else stack.push({ type: 'bold', children: [] });
      i += 2;
      continue;
    }

    if (input[i] === '*') {
      if (top().type === 'italic' && canClose(input, i, 1)) {
        flush();
        close();
        i++;
        continue;
      }
      if (canOpen(input, i, 1)) {
        flush();
        stack.push({ type: 'italic', children: [] });
        i++;
        continue;
      }
    }

    if (input[i] === '\n') {
      flush();
      top().children.push({ type: 'br' });
      i++;
      continue;
    }

    buf += input[i];
    i++;
  }
  flush();
  while (stack.length > 1) {
    const frame = stack.pop() as Frame;
    unwrap(frame, EMPHASIS_MARKER[frame.type] ?? `{{${frame.type}:`);
  }
  return (stack[0] as Frame).children;
};

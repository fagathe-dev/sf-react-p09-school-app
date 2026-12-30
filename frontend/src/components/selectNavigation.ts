import { searchKey } from '@/utils/format';

/** Ce que la navigation au clavier d'une liste d'options a besoin de connaître. */
export interface NavigableOption {
  label: string;
  disabled?: boolean;
}

/**
 * Indice atteint en avançant de `count` options activables dans la direction `step`, sans boucler.
 * Renvoie `from` s'il n'y a rien dans cette direction. `from` peut valoir -1 ou `options.length`
 * pour partir d'un bord : `stepIndex(o, -1, 1)` = première option activable, `stepIndex(o, o.length, -1)` = dernière.
 */
export const stepIndex = (options: readonly NavigableOption[], from: number, step: 1 | -1, count = 1): number => {
  let index = from;
  let moved = 0;
  for (let i = from + step; i >= 0 && i < options.length && moved < count; i += step) {
    if (!options[i]?.disabled) {
      index = i;
      moved++;
    }
  }
  return index;
};

/**
 * Recherche « à la frappe » : première option activable dont le libellé commence par `query`
 * (casse, accents et marqueurs DSL ignorés), en partant de `from` et en bouclant.
 * Une même lettre répétée (« sss ») passe d'une option à la suivante qui commence par cette lettre.
 * Renvoie -1 si rien ne correspond.
 */
export const typeaheadIndex = (options: readonly NavigableOption[], query: string, from: number): number => {
  const n = options.length;
  if (n === 0 || query === '') return -1;
  const first = query.charAt(0);
  const repeated = [...query].every((c) => c === first);
  const key = searchKey(repeated ? first : query);
  if (key === '') return -1;
  const start = repeated ? from + 1 : Math.max(from, 0);
  for (let k = 0; k < n; k++) {
    const i = (((start + k) % n) + n) % n;
    const option = options[i];
    if (option && !option.disabled && searchKey(option.label).startsWith(key)) return i;
  }
  return -1;
};

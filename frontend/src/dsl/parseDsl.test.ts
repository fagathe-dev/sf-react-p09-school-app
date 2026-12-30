import fixtures from '../../../api/tests/Fixtures/dsl-fixtures.json';
import { describe, expect, it } from 'vitest';
import { aerate } from './aerate';
import { parseDsl } from './parseDsl';

/** Cas partagés avec api/tests/Unit/DslParserTest.php : les deux parseurs doivent produire le même arbre. */
describe('parseDsl', () => {
  it.each(fixtures.map((c) => [c.name, c.input, c.expected] as const))('%s', (_name, input, expected) => {
    expect(parseDsl(input)).toEqual(expected);
  });

  it('ne casse pas sur une chaîne vide', () => {
    expect(parseDsl('')).toEqual([]);
  });

  it('lit les balises du contenu Data & Digital', () => {
    expect(parseDsl('Le {{terme:predicat|prédicat}} filtre : {{secret:WHERE avant GROUP BY}}')).toEqual([
      { type: 'text', value: 'Le ' },
      { type: 'terme', slug: 'predicat', label: 'prédicat' },
      { type: 'text', value: ' filtre : ' },
      { type: 'secret', children: [{ type: 'text', value: 'WHERE avant GROUP BY' }] },
    ]);
  });
});

describe('aerate', () => {
  it('transforme les lignes « - » en liste', () => {
    expect(aerate('Étapes :\n- extraire\n- charger')).toEqual([{ kind: 'list', ordered: false, intro: 'Étapes :', items: ['extraire', 'charger'] }]);
  });
});

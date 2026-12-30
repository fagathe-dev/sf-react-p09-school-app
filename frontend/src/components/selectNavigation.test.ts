import { describe, expect, it } from 'vitest';
import { stepIndex, typeaheadIndex } from './selectNavigation';

const options = [
  { label: 'Tous les parcours' },
  { label: 'Business Analyst' },
  { label: 'Data Analyst', disabled: true },
  { label: 'Data Engineer' },
  { label: 'Chef de projet' },
  { label: 'Démarche `SQL`' },
];

describe('stepIndex', () => {
  it('avance et recule en sautant les options désactivées', () => {
    expect(stepIndex(options, 1, 1)).toBe(3);
    expect(stepIndex(options, 3, -1)).toBe(1);
  });

  it('ne boucle pas : reste sur place au bord', () => {
    expect(stepIndex(options, 5, 1)).toBe(5);
    expect(stepIndex(options, 0, -1)).toBe(0);
  });

  it('trouve la première et la dernière option depuis les bords', () => {
    expect(stepIndex(options, -1, 1)).toBe(0);
    expect(stepIndex(options, options.length, -1)).toBe(5);
  });

  it('avance par page sans dépasser la fin', () => {
    expect(stepIndex(options, 0, 1, 10)).toBe(5);
    expect(stepIndex(options, 0, 1, 2)).toBe(3);
  });
});

describe('typeaheadIndex', () => {
  it('trouve une option par son début, sans tenir compte de la casse ni des accents', () => {
    expect(typeaheadIndex(options, 'busi', 0)).toBe(1);
    expect(typeaheadIndex(options, 'demar', 0)).toBe(5);
  });

  it('ignore les options désactivées', () => {
    expect(typeaheadIndex(options, 'data', 0)).toBe(3);
  });

  it('fait défiler les options qui commencent par une même lettre répétée', () => {
    expect(typeaheadIndex(options, 'd', 3)).toBe(5);
    expect(typeaheadIndex(options, 'dd', 5)).toBe(3);
  });

  it('renvoie -1 quand rien ne correspond', () => {
    expect(typeaheadIndex(options, 'zzz', 0)).toBe(-1);
    expect(typeaheadIndex([], 'a', 0)).toBe(-1);
  });
});

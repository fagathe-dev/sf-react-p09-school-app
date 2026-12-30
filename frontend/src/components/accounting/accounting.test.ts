import { describe, expect, it } from 'vitest';
import { buildExport, parseExport } from '@/pages/atelier/atelierExport';
import type { PcgAccount } from '@/types/api';
import { createSheet, formatAmountInput, formatCents, lineTotals, sanitizeAmountInput, sheetTotals, toCents, toTAccounts } from './amounts';
import { computeBalanceSoldes, FINANCIAL_TEMPLATES } from './financialTemplates';
import { filterPcg, highlight, searchAccounts } from './pcgSearch';
import type { BordereauLine } from './types';

const line = (account: string, amount: string, side: BordereauLine['side']): BordereauLine => ({ id: `${account}-${side}`, account, label: '', isLabelCustomized: false, amount, side });

const account = (code: string, label: string, keywords: string[] = []): PcgAccount => ({
  code,
  parentCode: code.length > 2 ? code.slice(0, -1) : null,
  level: code.length,
  label,
  classNumber: Number(code[0]),
  statement: '',
  category: '',
  normalBalance: '',
  isMandatory: code.length <= 3,
  keywords,
  relatedCodes: [],
  tip: null,
});

const PCG = [account('60', 'Achats'), account('607', 'Achats de marchandises'), account('613', 'Locations', ['loyer']), account('512', 'Banques'), account('5121', 'Banque A')];

describe('montants en centimes', () => {
  it('lit les saisies françaises et refuse le texte', () => {
    expect(toCents('1 234,56 €')).toBe(123456);
    expect(toCents('36000.4')).toBe(3600040);
    expect(toCents('abc')).toBeNull();
    expect(toCents('')).toBeNull();
  });

  it('formate à 2 décimales avec des espaces ordinaires', () => {
    expect(formatCents(123456)).toBe('1 234,56 €');
    expect(formatAmountInput('1234,5')).toBe('1 234,50');
    expect(sanitizeAmountInput('-12.345a')).toBe('12,34');
  });
});

describe('bordereau', () => {
  it('contrôle la partie double en ignorant les lignes vides', () => {
    const totals = lineTotals([line('607', '1 000,00', 'debit'), line('44566', '200', 'debit'), line('401', '1 200', 'credit'), line('', '', 'debit')]);
    expect(totals).toMatchObject({ debit: 120000, credit: 120000, gap: 0, balanced: true, hasLines: true });
  });

  it("n'équilibre la feuille que si chaque écriture l'est", () => {
    const sheet = createSheet(1);
    sheet.entries[0]!.lines = [line('512', '100', 'debit')];
    sheet.entries.push({ ...createSheet(1).entries[0]!, lines: [line('701', '100', 'credit')] });
    const totals = sheetTotals(sheet);
    expect(totals.balanced).toBe(true);
    expect(totals.allEntriesBalanced).toBe(false);
  });

  it('projette les écritures en comptes en T triés par numéro', () => {
    const sheet = createSheet(1);
    sheet.entries[0]!.piece = 'FA-1';
    sheet.entries[0]!.lines = [line('607', '100', 'debit'), line('401', '100', 'credit')];
    const accounts = toTAccounts(sheet, (code) => (code === '607' ? 'Achats de marchandises' : undefined));
    expect(accounts.map((a) => a.account)).toEqual(['401', '607']);
    expect(accounts[1]).toMatchObject({ label: 'Achats de marchandises', balance: 10000, debits: [{ cents: 10000, ref: 'FA-1' }] });
  });
});

describe('grilles financières', () => {
  it('calcule les soldes de la balance et contrôle les totaux', () => {
    const template = FINANCIAL_TEMPLATES.balance;
    const state = template.initialState();
    const [a, b] = state.rows;
    state.values = { [a!.key]: { account: '512', md: '1 500', mc: '500' }, [b!.key]: { account: '101', mc: '1 000' } };
    const computed = computeBalanceSoldes(state);
    expect(computed.values[a!.key]).toMatchObject({ sd: '1 000,00', sc: '' });
    expect(computed.values[b!.key]).toMatchObject({ sd: '', sc: '1 000,00' });
    expect(template.checks(computed).every((check) => check.ok)).toBe(true);
  });
});

describe('PCG', () => {
  it('suggère par préfixe de numéro, compte le plus court en premier', () => {
    expect(searchAccounts(PCG, [], '51').suggestions.map((s) => s.account.code)).toEqual(['512', '5121']);
  });

  it('trouve par mot-clé métier et signale les comptes supprimés', () => {
    expect(searchAccounts(PCG, [], 'loyer').suggestions[0]).toMatchObject({ matchedOn: 'keyword', keyword: 'loyer' });
    const deprecated = [{ oldCode: '675', oldLabel: 'Valeurs comptables des éléments d’actif cédés', newCodes: ['657'], note: null }];
    expect(searchAccounts(PCG, deprecated, '675').deprecated).toHaveLength(1);
  });

  it('filtre par classe dans l’ordre du plan', () => {
    expect(filterPcg(PCG, 5, '').map((a) => a.code)).toEqual(['512', '5121']);
    expect(filterPcg(PCG, null, '').map((a) => a.code)).toEqual(['60']);
  });

  it('surligne sans tenir compte des accents', () => {
    expect(highlight('Achats éléments', 'elem')).toEqual([
      { text: 'Achats ', match: false },
      { text: 'élém', match: true },
      { text: 'ents', match: false },
    ]);
  });
});

describe("export de l'Atelier", () => {
  it('relit un export valide et refuse un fichier étranger', () => {
    const sheet = createSheet(2);
    const parsed = parseExport(JSON.stringify(buildExport('bordereau', sheet)));
    expect(parsed?.template).toBe('bordereau');
    expect(parseExport(JSON.stringify({ app: 'autre', template: 'bordereau', data: sheet }))).toBeNull();
    expect(parseExport('pas du json')).toBeNull();
  });
});

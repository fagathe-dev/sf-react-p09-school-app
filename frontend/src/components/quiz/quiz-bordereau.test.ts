import { describe, expect, it } from 'vitest';
import { hasFilledLine, initialBordereauSheet, lineStatusesFrom, sheetFromResponse, toBordereauResponse } from './bordereau';
import { choiceBadge, choiceListClass } from './choices';
import type { QuestionPayload } from '@/types/api';

describe('pastilles des choix', () => {
  it('garde les clés courtes et réduit vrai/faux à V/F', () => {
    expect(choiceBadge('a')).toBe('a');
    expect(choiceBadge('vrai')).toBe('V');
    expect(choiceBadge('Faux')).toBe('F');
    expect(choiceBadge('option')).toBe('O');
    expect(choiceListClass('vrai_faux')).toBe('choice-list is-binary');
    expect(choiceListClass('qcm')).toBe('choice-list');
  });
});

describe('bordereau de quiz', () => {
  const payload = { journals: ['AC', 'VE'], journal_required: true, initial_rows: 3, piece: { kind: 'facture_vente', date: '2026-03-04' } } as unknown as QuestionPayload;

  it('part du squelette servi (lignes initiales, date de la pièce) et attend une ligne remplie', () => {
    const sheet = initialBordereauSheet(payload);
    expect(sheet.entries).toHaveLength(1);
    expect(sheet.entries[0]!.lines).toHaveLength(3);
    expect(sheet.entries[0]!.date).toBe('2026-03-04');
    expect(hasFilledLine(sheet)).toBe(false);

    const entry = sheet.entries[0]!;
    entry.journal = 'VE';
    entry.lines[1] = { ...entry.lines[1]!, account: '411', side: 'debit', amount: '3 600,00' };
    expect(hasFilledLine(sheet)).toBe(true);

    // Lignes envoyées telles quelles (lignes vides comprises) : le serveur renvoie les statuts par index saisi
    const response = toBordereauResponse(sheet);
    expect(response.journal).toBe('VE');
    expect(response.date).toBe('2026-03-04');
    expect(response.entries?.[0]?.lines).toHaveLength(3);

    // Aller-retour : la réponse stockée redonne la même feuille (corrigé)
    const restored = sheetFromResponse(response);
    expect(restored.entries[0]?.journal).toBe('VE');
    expect(restored.entries[0]?.lines[1]).toMatchObject({ account: '411', side: 'debit', amount: '3 600,00' });
  });

  it('associe les statuts du correcteur aux lignes saisies', () => {
    const sheet = sheetFromResponse({ journal: 'VE', entries: [{ lines: [{ account: '411', side: 'debit', amount: '3600' }, { account: '706', side: 'credit', amount: '3600' }] }] });
    const statuses = lineStatusesFrom(sheet, {
      is_balanced: true,
      entries: [],
      lines: [
        { entry: 0, line: 0, status: 'correct' },
        { entry: 0, line: 1, status: 'wrong_account' },
      ],
      missing_lines: 1,
      deprecated_accounts: [],
    });
    const ids = sheet.entries[0]!.lines.map((line) => line.id);
    expect(statuses[ids[0]!]).toBe('correct');
    expect(statuses[ids[1]!]).toBe('wrong_account');
  });
});

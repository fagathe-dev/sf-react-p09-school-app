import { createLine, createSheet, isEmptyLine, localId } from '@/components/accounting/amounts';
import type { BordereauSheet, JournalCode, LineStatus } from '@/components/accounting/types';
import type { BordereauResultDetails, QuestionPayload, QuestionResponse } from '@/types/api';

/** Bordereau vierge d'une question : lignes initiales prévues par la question, date de la pièce pré-remplie. */
export const initialBordereauSheet = (payload: QuestionPayload): BordereauSheet => {
  const sheet = createSheet(Math.max(1, payload.initial_rows ?? 2));
  const date = payload.date_hint ?? payload.piece?.date ?? '';
  return { ...sheet, entries: sheet.entries.map((entry) => ({ ...entry, date })) };
};

/** Réponse envoyée : la feuille telle quelle ; journal et date de la 1re écriture recopiés à la racine. */
export const toBordereauResponse = (sheet: BordereauSheet): QuestionResponse => ({
  title: sheet.title,
  journal: sheet.entries[0]?.journal ?? '',
  date: sheet.entries[0]?.date ?? '',
  entries: sheet.entries,
});

/** Au moins une ligne avec un compte ou un montant : la réponse peut être envoyée. */
export const hasFilledLine = (sheet: BordereauSheet): boolean => sheet.entries.some((entry) => entry.lines.some((line) => !isEmptyLine(line)));

const JOURNALS: readonly string[] = ['AC', 'VE', 'BQ', 'CA', 'OD', 'AN'];

/** Feuille relue depuis une réponse enregistrée (corrigé) : index d'écriture et de ligne conservés. */
export const sheetFromResponse = (response: QuestionResponse | null): BordereauSheet => ({
  title: response?.title ?? '',
  entries: (response?.entries ?? []).map((entry) => ({
    id: entry.id ?? localId('e'),
    journal: JOURNALS.includes(entry.journal ?? '') ? (entry.journal as JournalCode) : '',
    date: entry.date ?? '',
    piece: entry.piece ?? '',
    lines: (entry.lines ?? []).map((line) => ({
      ...createLine(),
      ...(line.id ? { id: line.id } : {}),
      account: String(line.account ?? ''),
      label: line.label ?? '',
      isLabelCustomized: true,
      amount: String(line.amount ?? ''),
      side: line.side === 'credit' ? 'credit' : 'debit',
    })),
  })),
});

/** Statuts renvoyés par le serveur (index d'écriture et de ligne tels que soumis) → statut par identifiant de ligne. */
export const lineStatusesFrom = (sheet: BordereauSheet, details: BordereauResultDetails | undefined): Record<string, LineStatus> => {
  const statuses: Record<string, LineStatus> = {};
  for (const item of details?.lines ?? []) {
    const line = sheet.entries[item.entry]?.lines[item.line];
    if (line) statuses[line.id] = item.status;
  }
  return statuses;
};

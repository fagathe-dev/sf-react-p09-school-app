import type { JournalCode, LineStatus } from './types';

export const JOURNAL_LABELS: Record<JournalCode, string> = {
  AC: 'AC — Achats',
  VE: 'VE — Ventes',
  BQ: 'BQ — Banque',
  CA: 'CA — Caisse',
  OD: 'OD — Opérations diverses',
  AN: 'AN — À-nouveaux',
};

export const LINE_STATUS_LABELS: Record<LineStatus, string> = {
  correct: 'Correcte',
  wrong_side: 'Mauvais sens',
  wrong_amount: 'Montant erroné',
  wrong_account: 'Compte erroné',
  extra_line: 'Ligne en trop',
};

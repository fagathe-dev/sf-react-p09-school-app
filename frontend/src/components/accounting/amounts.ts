import type { BordereauEntry, BordereauLine, BordereauSheet } from './types';

// ── Montants en centimes entiers : aucun calcul en virgule flottante sur les euros ──

/** « 1 234,56 € », « 1234.56 », 1234.56 → 123456 ; null si la saisie n'est pas un nombre. */
export const toCents = (value: string | number | null | undefined): number | null => {
  if (value === null || value === undefined) return null;
  if (typeof value === 'number') return Number.isFinite(value) ? Math.round(value * 100) : null;
  const cleaned = value.replace(/[\s\u00a0\u202f€]/g, '').replace(',', '.');
  if (cleaned === '' || cleaned === '.' || cleaned === '-' || !/^-?\d*\.?\d*$/.test(cleaned)) return null;
  const parsed = Number(cleaned);
  return Number.isFinite(parsed) ? Math.round(parsed * 100) : null;
};

const fr2 = new Intl.NumberFormat('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** 123456 → « 1 234,56 € » (espaces ordinaires, lisibles à l'impression). */
export const formatCents = (cents: number, withUnit = true): string =>
  `${fr2.format(cents / 100).replace(/[\u202f\u00a0]/g, ' ')}${withUnit ? ' €' : ''}`;

/** Formatage d'un montant saisi à la sortie du champ : « 1234,5 » → « 1 234,50 ». */
export const formatAmountInput = (value: string): string => {
  const cents = toCents(value);
  return cents === null ? '' : fr2.format(Math.abs(cents) / 100).replace(/[\u202f\u00a0]/g, ' ');
};

/** Saisie filtrée en direct : chiffres, une virgule (le point est converti), espaces ; jamais de signe moins. */
export const sanitizeAmountInput = (value: string): string => {
  const normalized = value.replace(/\./g, ',').replace(/[^\d,\s]/g, '');
  const [integer = '', ...decimals] = normalized.split(',');
  return decimals.length > 0 ? `${integer},${decimals.join('').replace(/\s/g, '').slice(0, 2)}` : integer;
};

// ── Bordereau ──

/** Une ligne est vide si elle n'a ni compte ni montant : elle est ignorée des contrôles. */
export const isEmptyLine = (line: Pick<BordereauLine, 'account' | 'amount'>): boolean => line.account.trim() === '' && (toCents(line.amount) ?? 0) === 0;

export interface Totals {
  debit: number;
  credit: number;
  /** débit − crédit, en centimes */
  gap: number;
  balanced: boolean;
  /** au moins une ligne non vide */
  hasLines: boolean;
}

export const lineTotals = (lines: BordereauLine[]): Totals => {
  let debit = 0;
  let credit = 0;
  let hasLines = false;
  for (const line of lines) {
    if (isEmptyLine(line)) continue;
    hasLines = true;
    const cents = Math.abs(toCents(line.amount) ?? 0);
    if (line.side === 'debit') debit += cents;
    else credit += cents;
  }
  return { debit, credit, gap: debit - credit, balanced: debit === credit, hasLines };
};

export const entryTotals = (entry: BordereauEntry): Totals => lineTotals(entry.lines);

/** Total général de la feuille : équilibré seulement si chaque écriture l'est. */
export const sheetTotals = (sheet: BordereauSheet): Totals & { allEntriesBalanced: boolean } => {
  const totals = lineTotals(sheet.entries.flatMap((entry) => entry.lines));
  return { ...totals, allEntriesBalanced: sheet.entries.every((entry) => entryTotals(entry).balanced) };
};

export interface TAccount {
  account: string;
  label: string;
  debits: Array<{ cents: number; ref: string }>;
  credits: Array<{ cents: number; ref: string }>;
  totalDebit: number;
  totalCredit: number;
  /** solde débiteur (> 0) ou créditeur (< 0) */
  balance: number;
}

/** Projection en comptes en T (grand livre) des écritures saisies, par numéro de compte croissant. */
export const toTAccounts = (sheet: BordereauSheet, labelOf: (code: string) => string | undefined): TAccount[] => {
  const accounts = new Map<string, TAccount>();
  sheet.entries.forEach((entry, entryIndex) => {
    const ref = entry.piece.trim() || `Écriture ${entryIndex + 1}`;
    for (const line of entry.lines) {
      const code = line.account.trim();
      const cents = Math.abs(toCents(line.amount) ?? 0);
      if (!code || cents === 0) continue;
      const account = accounts.get(code) ?? { account: code, label: labelOf(code) ?? line.label, debits: [], credits: [], totalDebit: 0, totalCredit: 0, balance: 0 };
      if (line.side === 'debit') {
        account.debits.push({ cents, ref });
        account.totalDebit += cents;
      } else {
        account.credits.push({ cents, ref });
        account.totalCredit += cents;
      }
      account.balance = account.totalDebit - account.totalCredit;
      accounts.set(code, account);
    }
  });
  return [...accounts.values()].sort((a, b) => a.account.localeCompare(b.account));
};

let sequence = 0;
/** Identifiant local (clés React, focus) : jamais envoyé au serveur. */
export const localId = (prefix: string): string => `${prefix}-${Date.now().toString(36)}-${(sequence++).toString(36)}`;

export const createLine = (): BordereauLine => ({ id: localId('l'), account: '', label: '', isLabelCustomized: false, amount: '', side: 'debit' });

export const createEntry = (rows = 2): BordereauEntry => ({
  id: localId('e'),
  journal: '',
  date: '',
  piece: '',
  lines: Array.from({ length: Math.max(1, rows) }, createLine),
});

export const createSheet = (rows = 2): BordereauSheet => ({ title: '', entries: [createEntry(rows)] });

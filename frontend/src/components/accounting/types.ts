import type { BordereauLineStatus } from '@/types/api';

/**
 * Modèle des composants de saisie comptable (Atelier libre ; réutilisables par le moteur de quiz).
 * Montants saisis sous forme de texte (saisie libre « 1 234,56 »), convertis en centimes entiers pour tout calcul.
 */

/** sandbox : Atelier libre (aides, sauvegarde locale, impression) ; exercise : question de quiz (sans aide). */
export type WorkMode = 'sandbox' | 'exercise';

export type Side = 'debit' | 'credit';

export const JOURNAL_CODES = ['AC', 'VE', 'BQ', 'CA', 'OD', 'AN'] as const;
export type JournalCode = (typeof JOURNAL_CODES)[number];

export interface BordereauLine {
  id: string;
  /** Numéro de compte saisi (chiffres) */
  account: string;
  /** Libellé : intitulé PCG par défaut, librement modifiable */
  label: string;
  /** true dès que l'utilisateur a modifié le libellé : il n'est plus remplacé au changement de compte */
  isLabelCustomized: boolean;
  /** Montant saisi (texte libre, virgule ou point), toujours positif */
  amount: string;
  /** Débit par défaut */
  side: Side;
}

/** Une écriture (pièce) : en-tête et lignes, contrôlée en partie double. */
export interface BordereauEntry {
  id: string;
  journal: JournalCode | '';
  date: string;
  piece: string;
  lines: BordereauLine[];
}

/** Feuille de bordereau : une ou plusieurs écritures. */
export interface BordereauSheet {
  title: string;
  entries: BordereauEntry[];
}

/** Statut d'une ligne après correction (quiz), tel que renvoyé par l'API. */
export type LineStatus = BordereauLineStatus;

// --- Grilles financières ---

export type FinancialTemplateId = 'balance' | 'sig_caf' | 'bilan_fonctionnel_bfr' | 'tableau_amortissement';

export interface FinancialGridColumn {
  key: string;
  label: string;
  kind: 'text' | 'amount' | 'rate';
}

/**
 * Ligne d'un gabarit : `input` (montant à saisir), `subtotal` / `total` (montant à saisir, mis en valeur),
 * `section` (intertitre sans saisie).
 */
export interface FinancialGridRow {
  key: string;
  label: string;
  kind: 'input' | 'subtotal' | 'total' | 'section';
  /** Formule de rappel (affichée sur demande, jamais en mode examen) */
  formula?: string;
  /** Signe dans une cascade (+ / −), purement indicatif */
  sign?: '+' | '-';
}

/** Saisie d'une grille : valeurs par ligne puis par colonne, lignes ajoutées par l'utilisateur, variante. */
export interface GridState {
  values: Record<string, Record<string, string>>;
  /** Lignes libres (balance, tableaux d'amortissement) */
  rows: Array<{ key: string; label: string }>;
  /** Variante du gabarit (ex. amortissement dégressif, emprunt in fine) */
  variant: string;
}

export interface GridCheck {
  label: string;
  ok: boolean;
  detail: string;
}

export interface FinancialGridTemplate {
  id: FinancialTemplateId;
  title: string;
  shortTitle: string;
  description: string;
  /** Impression conseillée */
  orientation: 'portrait' | 'landscape';
  variants?: Array<{ value: string; label: string; columns: FinancialGridColumn[]; hint?: string }>;
  columns: FinancialGridColumn[];
  /** Lignes fixes ; absentes pour les gabarits à lignes libres */
  rows?: FinancialGridRow[];
  /** Nombre de lignes libres au départ et sur le modèle vierge imprimé */
  freeRows?: { initial: number; blank: number; labelPlaceholder: string };
  initialState: () => GridState;
  checks: (state: GridState) => GridCheck[];
}

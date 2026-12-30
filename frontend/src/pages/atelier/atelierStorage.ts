import { createSheet } from '@/components/accounting/amounts';
import { FINANCIAL_TEMPLATES } from '@/components/accounting/financialTemplates';
import type { BordereauSheet, FinancialTemplateId, GridState } from '@/components/accounting/types';
import { appStorage } from '@/http/storage';
import { isGridState, isSheet, type AtelierTemplate } from './atelierExport';

/** Brouillons locaux, un par gabarit (jamais envoyés au serveur). */
export const storageKey = (template: AtelierTemplate): string => `data_school_atelier_${template}`;
export const EXAM_MODE_KEY = 'data_school_atelier_exam_mode';

export const initialSheet = (): BordereauSheet => createSheet(3);
export const initialGrid = (template: FinancialTemplateId): GridState => FINANCIAL_TEMPLATES[template].initialState();

const read = (key: string): unknown => {
  try {
    return appStorage.get(key);
  } catch {
    return null;
  }
};

/** Brouillon sauvegardé du bordereau, ou feuille vide si absent / illisible. */
export const loadSheet = (): BordereauSheet => {
  const stored = read(storageKey('bordereau'));
  return isSheet(stored) ? stored : initialSheet();
};

export const loadGrid = (template: FinancialTemplateId): GridState => {
  const stored = read(storageKey(template));
  return isGridState(stored) ? stored : initialGrid(template);
};

export const loadAllGrids = (): Record<FinancialTemplateId, GridState> => ({
  balance: loadGrid('balance'),
  sig_caf: loadGrid('sig_caf'),
  bilan_fonctionnel_bfr: loadGrid('bilan_fonctionnel_bfr'),
  tableau_amortissement: loadGrid('tableau_amortissement'),
});

export const loadExamMode = (): boolean => read(EXAM_MODE_KEY) === true;

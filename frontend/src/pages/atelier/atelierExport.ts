import type { BordereauSheet, FinancialTemplateId, GridState } from '@/components/accounting/types';

/** Gabarits de l'Atelier : le bordereau puis les 4 grilles financières. */
export type AtelierTemplate = 'bordereau' | FinancialTemplateId;

export const ATELIER_TEMPLATES: AtelierTemplate[] = ['bordereau', 'balance', 'sig_caf', 'bilan_fonctionnel_bfr', 'tableau_amortissement'];

const EXPORT_APP = 'data-school-atelier';

const isObject = (value: unknown): value is Record<string, unknown> => typeof value === 'object' && value !== null && !Array.isArray(value);

export const isSheet = (value: unknown): value is BordereauSheet =>
  isObject(value) &&
  typeof value.title === 'string' &&
  Array.isArray(value.entries) &&
  value.entries.length > 0 &&
  value.entries.every(
    (entry) =>
      isObject(entry) &&
      typeof entry.id === 'string' &&
      Array.isArray(entry.lines) &&
      entry.lines.every((line) => isObject(line) && typeof line.id === 'string' && typeof line.account === 'string' && typeof line.amount === 'string'),
  );

export const isGridState = (value: unknown): value is GridState => isObject(value) && isObject(value.values) && Array.isArray(value.rows) && typeof value.variant === 'string';

/** Fichier d'export : identifiable, versionné, rattaché à un gabarit. */
export interface AtelierExport {
  app: typeof EXPORT_APP;
  version: 1;
  template: AtelierTemplate;
  exportedAt: string;
  data: BordereauSheet | GridState;
}

export const buildExport = (template: AtelierTemplate, data: BordereauSheet | GridState): AtelierExport => ({
  app: EXPORT_APP,
  version: 1,
  template,
  exportedAt: new Date().toISOString(),
  data,
});

/** Lecture d'un fichier exporté ; null si le contenu n'est pas un export valide de l'Atelier. */
export const parseExport = (text: string): AtelierExport | null => {
  try {
    const parsed: unknown = JSON.parse(text);
    if (!isObject(parsed) || parsed.app !== EXPORT_APP || !ATELIER_TEMPLATES.includes(parsed.template as AtelierTemplate)) return null;
    const template = parsed.template as AtelierTemplate;
    const valid = template === 'bordereau' ? isSheet(parsed.data) : isGridState(parsed.data);
    return valid ? (parsed as unknown as AtelierExport) : null;
  } catch {
    return null;
  }
};

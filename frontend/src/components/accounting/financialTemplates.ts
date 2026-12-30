import { formatCents, localId, toCents } from './amounts';
import type {
  FinancialGridColumn,
  FinancialGridRow,
  FinancialGridTemplate,
  FinancialTemplateId,
  GridCheck,
  GridState,
} from './types';

const AMOUNT = (key: string, label: string): FinancialGridColumn => ({ key, label, kind: 'amount' });

/** Valeur d'une cellule en centimes (0 si vide). */
export const cellCents = (state: GridState, row: string, column: string): number =>
  toCents(state.values[row]?.[column] ?? '') ?? 0;

const filled = (state: GridState, row: string, column: string): boolean =>
  (state.values[row]?.[column] ?? '').trim() !== '';

const equality = (label: string, left: number, right: number, leftLabel: string, rightLabel: string): GridCheck => ({
  label,
  ok: left === right,
  detail:
    left === right
      ? `${leftLabel} = ${rightLabel} = ${formatCents(left)}`
      : `Écart : ${formatCents(Math.abs(left - right))} (${leftLabel} ${formatCents(left)} / ${rightLabel} ${formatCents(right)})`,
});

const freeRows = (count: number): GridState['rows'] =>
  Array.from({ length: count }, () => ({ key: localId('r'), label: '' }));

// --- Balance (6 colonnes) ---

const BALANCE_COLUMNS: FinancialGridColumn[] = [
  { key: 'account', label: 'Compte', kind: 'text' },
  AMOUNT('md', 'Mouvements D'),
  AMOUNT('mc', 'Mouvements C'),
  AMOUNT('sd', 'Solde D'),
  AMOUNT('sc', 'Solde C'),
];

/** Soldes calculés depuis les mouvements (option « Calculer les soldes », désactivée en Mode Examen blanc). */
export const computeBalanceSoldes = (state: GridState): GridState => {
  const values = { ...state.values };
  for (const row of state.rows) {
    const md = cellCents(state, row.key, 'md');
    const mc = cellCents(state, row.key, 'mc');
    if (!filled(state, row.key, 'md') && !filled(state, row.key, 'mc')) continue;
    const solde = md - mc;
    values[row.key] = {
      ...values[row.key],
      sd: solde > 0 ? formatCents(solde, false) : '',
      sc: solde < 0 ? formatCents(-solde, false) : '',
    };
  }
  return { ...state, values };
};

const balance: FinancialGridTemplate = {
  id: 'balance',
  title: 'Balance comptable (6 colonnes)',
  shortTitle: 'Balance',
  description: 'Compte, intitulé, mouvements et soldes : contrôle ΣMD = ΣMC et ΣSD = ΣSC.',
  orientation: 'landscape',
  columns: BALANCE_COLUMNS,
  freeRows: { initial: 8, blank: 24, labelPlaceholder: 'Intitulé du compte' },
  initialState: () => ({ values: {}, rows: freeRows(8), variant: 'default' }),
  checks: (state) => {
    const sum = (column: string) => state.rows.reduce((total, row) => total + cellCents(state, row.key, column), 0);
    const doubleSolde = state.rows.filter(
      (row) => cellCents(state, row.key, 'sd') !== 0 && cellCents(state, row.key, 'sc') !== 0
    );
    return [
      equality('Total des mouvements', sum('md'), sum('mc'), 'ΣMD', 'ΣMC'),
      equality('Total des soldes', sum('sd'), sum('sc'), 'ΣSD', 'ΣSC'),
      {
        label: 'Un seul solde par compte',
        ok: doubleSolde.length === 0,
        detail:
          doubleSolde.length === 0
            ? 'Aucun compte à la fois débiteur et créditeur.'
            : `Solde débiteur ET créditeur sur : ${doubleSolde.map((row) => state.values[row.key]?.account || row.label || '?').join(', ')}`,
      },
    ];
  },
};

// --- SIG & CAF ---

const SIG_ROWS: FinancialGridRow[] = [
  { key: 'sec_marge', label: 'Marge commerciale', kind: 'section' },
  { key: 'ventes_march', label: 'Ventes de marchandises', kind: 'input', sign: '+' },
  {
    key: 'cout_achat',
    label: 'Coût d’achat des marchandises vendues (achats ± variation de stock)',
    kind: 'input',
    sign: '-',
  },
  {
    key: 'marge',
    label: 'Marge commerciale',
    kind: 'subtotal',
    formula: 'Ventes de marchandises − Coût d’achat des marchandises vendues',
  },
  { key: 'sec_prod', label: 'Production de l’exercice', kind: 'section' },
  { key: 'prod_vendue', label: 'Production vendue', kind: 'input', sign: '+' },
  { key: 'prod_stockee', label: 'Production stockée (ou déstockage)', kind: 'input', sign: '+' },
  { key: 'prod_immo', label: 'Production immobilisée', kind: 'input', sign: '+' },
  {
    key: 'production',
    label: 'Production de l’exercice',
    kind: 'subtotal',
    formula: 'Production vendue + stockée + immobilisée',
  },
  { key: 'sec_va', label: 'Valeur ajoutée', kind: 'section' },
  { key: 'conso_tiers', label: 'Consommations en provenance des tiers', kind: 'input', sign: '-' },
  {
    key: 'va',
    label: 'Valeur ajoutée (VA)',
    kind: 'subtotal',
    formula: 'Marge commerciale + Production − Consommations en provenance des tiers',
  },
  { key: 'sec_ebe', label: 'Excédent brut d’exploitation', kind: 'section' },
  { key: 'subv_expl', label: 'Subventions d’exploitation', kind: 'input', sign: '+' },
  { key: 'impots', label: 'Impôts, taxes et versements assimilés', kind: 'input', sign: '-' },
  { key: 'personnel', label: 'Charges de personnel', kind: 'input', sign: '-' },
  {
    key: 'ebe',
    label: 'Excédent brut d’exploitation (EBE)',
    kind: 'subtotal',
    formula: 'VA + Subventions d’exploitation − Impôts et taxes − Charges de personnel',
  },
  { key: 'sec_re', label: 'Résultat d’exploitation', kind: 'section' },
  {
    key: 'reprises',
    label: 'Reprises sur amortissements, dépréciations, provisions et transferts de charges',
    kind: 'input',
    sign: '+',
  },
  { key: 'autres_prod', label: 'Autres produits de gestion courante', kind: 'input', sign: '+' },
  { key: 'dotations', label: 'Dotations aux amortissements, dépréciations et provisions', kind: 'input', sign: '-' },
  { key: 'autres_ch', label: 'Autres charges de gestion courante', kind: 'input', sign: '-' },
  {
    key: 're',
    label: 'Résultat d’exploitation (RE)',
    kind: 'subtotal',
    formula: 'EBE + Reprises + Autres produits − Dotations − Autres charges',
  },
  { key: 'sec_rcai', label: 'Résultat courant avant impôts', kind: 'section' },
  { key: 'prod_fin', label: 'Produits financiers', kind: 'input', sign: '+' },
  { key: 'ch_fin', label: 'Charges financières', kind: 'input', sign: '-' },
  {
    key: 'rcai',
    label: 'Résultat courant avant impôts (RCAI)',
    kind: 'subtotal',
    formula:
      'RE ± quotes-parts de résultat sur opérations faites en commun + Produits financiers − Charges financières',
  },
  { key: 'sec_rn', label: 'Résultat de l’exercice', kind: 'section' },
  { key: 'prod_exc', label: 'Produits exceptionnels', kind: 'input', sign: '+' },
  { key: 'ch_exc', label: 'Charges exceptionnelles', kind: 'input', sign: '-' },
  {
    key: 'rex',
    label: 'Résultat exceptionnel',
    kind: 'subtotal',
    formula: 'Produits exceptionnels − Charges exceptionnelles',
  },
  { key: 'participation', label: 'Participation des salariés', kind: 'input', sign: '-' },
  { key: 'is', label: 'Impôt sur les bénéfices', kind: 'input', sign: '-' },
  {
    key: 'rn',
    label: 'Résultat net de l’exercice (RN)',
    kind: 'total',
    formula: 'RCAI + Résultat exceptionnel − Participation − Impôt sur les bénéfices',
  },
  { key: 'sec_caf', label: 'Capacité d’autofinancement (méthode additive)', kind: 'section' },
  { key: 'caf_rn', label: 'Résultat net de l’exercice', kind: 'input', sign: '+' },
  {
    key: 'caf_dot',
    label: 'Dotations aux amortissements, dépréciations et provisions (exploitation, financières, exceptionnelles)',
    kind: 'input',
    sign: '+',
  },
  { key: 'caf_vnc', label: 'Valeur comptable des éléments d’actif cédés', kind: 'input', sign: '+' },
  { key: 'caf_rep', label: 'Reprises sur amortissements, dépréciations et provisions', kind: 'input', sign: '-' },
  { key: 'caf_pc', label: 'Produits des cessions d’éléments d’actif', kind: 'input', sign: '-' },
  { key: 'caf_qp', label: 'Quote-part des subventions d’investissement virée au résultat', kind: 'input', sign: '-' },
  {
    key: 'caf_add',
    label: 'CAF (méthode additive)',
    kind: 'total',
    formula:
      'RN + Dotations + VNC des actifs cédés − Reprises − Produits de cession − Quote-part de subventions virée au résultat',
  },
  {
    key: 'sec_caf_sous',
    label: 'Capacité d’autofinancement (méthode soustractive, à partir de l’EBE)',
    kind: 'section',
  },
  { key: 'cafs_ebe', label: 'Excédent brut d’exploitation', kind: 'input', sign: '+' },
  {
    key: 'cafs_autres',
    label: 'Autres produits encaissables − autres charges décaissables (exploitation, financier, exceptionnel)',
    kind: 'input',
    sign: '+',
  },
  { key: 'cafs_part_is', label: 'Participation des salariés et impôt sur les bénéfices', kind: 'input', sign: '-' },
  {
    key: 'caf_sous',
    label: 'CAF (méthode soustractive)',
    kind: 'total',
    formula: 'EBE + produits encaissables − charges décaissables − participation − IS',
  },
];

const sigCaf: FinancialGridTemplate = {
  id: 'sig_caf',
  title: 'Soldes intermédiaires de gestion & CAF',
  shortTitle: 'SIG & CAF',
  description: 'Cascade marge commerciale → résultat net, puis CAF additive et soustractive.',
  orientation: 'portrait',
  columns: [AMOUNT('n', 'Exercice N')],
  rows: SIG_ROWS,
  initialState: () => ({ values: {}, rows: [], variant: 'default' }),
  checks: (state) => {
    const add = filled(state, 'caf_add', 'n');
    const sous = filled(state, 'caf_sous', 'n');
    return add && sous
      ? [
          equality(
            'Les deux méthodes donnent la même CAF',
            cellCents(state, 'caf_add', 'n'),
            cellCents(state, 'caf_sous', 'n'),
            'additive',
            'soustractive'
          ),
        ]
      : [];
  },
};

// --- Bilan fonctionnel & BFR ---

const BFR_ROWS: FinancialGridRow[] = [
  { key: 'sec_emplois', label: 'Emplois (actif en valeurs brutes)', kind: 'section' },
  { key: 'emplois_stables', label: 'Emplois stables (actif immobilisé brut)', kind: 'input' },
  {
    key: 'acp_expl',
    label: 'Actif circulant d’exploitation brut (stocks, créances clients, autres créances d’exploitation)',
    kind: 'input',
  },
  { key: 'acp_hexpl', label: 'Actif circulant hors exploitation brut', kind: 'input' },
  { key: 'treso_active', label: 'Trésorerie active (disponibilités, VMP)', kind: 'input' },
  {
    key: 'total_emplois',
    label: 'Total des emplois',
    kind: 'total',
    formula: 'Emplois stables + Actif circulant d’exploitation + hors exploitation + Trésorerie active',
  },
  { key: 'sec_ressources', label: 'Ressources', kind: 'section' },
  {
    key: 'ressources_stables',
    label:
      'Ressources stables (capitaux propres + amortissements et dépréciations + provisions + dettes financières hors CBC)',
    kind: 'input',
  },
  {
    key: 'pc_expl',
    label: 'Passif circulant d’exploitation (fournisseurs, dettes fiscales et sociales d’exploitation)',
    kind: 'input',
  },
  {
    key: 'pc_hexpl',
    label: 'Passif circulant hors exploitation (dettes sur immobilisations, IS, ICNE…)',
    kind: 'input',
  },
  {
    key: 'treso_passive',
    label: 'Trésorerie passive (concours bancaires courants, soldes créditeurs de banque)',
    kind: 'input',
  },
  {
    key: 'total_ressources',
    label: 'Total des ressources',
    kind: 'total',
    formula: 'Ressources stables + Passif circulant d’exploitation + hors exploitation + Trésorerie passive',
  },
  { key: 'sec_synthese', label: 'Synthèse de l’équilibre financier', kind: 'section' },
  {
    key: 'frng',
    label: 'Fonds de roulement net global (FRNG)',
    kind: 'subtotal',
    formula: 'Ressources stables − Emplois stables',
  },
  {
    key: 'bfre',
    label: 'BFR d’exploitation (BFRE)',
    kind: 'subtotal',
    formula: 'Actif circulant d’exploitation − Passif circulant d’exploitation',
  },
  {
    key: 'bfrhe',
    label: 'BFR hors exploitation (BFRHE)',
    kind: 'subtotal',
    formula: 'Actif circulant hors exploitation − Passif circulant hors exploitation',
  },
  { key: 'bfr', label: 'BFR total', kind: 'subtotal', formula: 'BFRE + BFRHE' },
  {
    key: 'tn',
    label: 'Trésorerie nette (TN)',
    kind: 'total',
    formula: 'FRNG − BFR = Trésorerie active − Trésorerie passive',
  },
];

const bilanFonctionnel: FinancialGridTemplate = {
  id: 'bilan_fonctionnel_bfr',
  title: 'Bilan fonctionnel & BFR',
  shortTitle: 'Bilan fonctionnel',
  description: 'Emplois / ressources en valeurs brutes, puis FRNG, BFRE, BFRHE, BFR et trésorerie nette.',
  orientation: 'portrait',
  columns: [AMOUNT('n', 'Montant')],
  rows: BFR_ROWS,
  initialState: () => ({ values: {}, rows: [], variant: 'default' }),
  checks: (state) => {
    const v = (key: string) => cellCents(state, key, 'n');
    const checks: GridCheck[] = [];
    if (filled(state, 'total_emplois', 'n') || filled(state, 'total_ressources', 'n')) {
      checks.push(equality('Actif brut = Passif', v('total_emplois'), v('total_ressources'), 'Emplois', 'Ressources'));
    }
    if (filled(state, 'frng', 'n') && filled(state, 'bfr', 'n') && filled(state, 'tn', 'n')) {
      checks.push(equality('FRNG − BFR = TN', v('frng') - v('bfr'), v('tn'), 'FRNG − BFR', 'TN'));
    }
    return checks;
  },
};

// --- Tableaux d'amortissement ---

const PERIOD: FinancialGridColumn = { key: 'period', label: 'Année', kind: 'text' };

const AMORTISSEMENT_VARIANTS: NonNullable<FinancialGridTemplate['variants']> = [
  {
    value: 'immo_lineaire',
    label: 'Immobilisation — linéaire',
    hint: 'Dotation = Base × taux (prorata temporis la 1re année) ; VNC = Base − cumul des amortissements.',
    columns: [
      PERIOD,
      AMOUNT('base', 'Base amortissable'),
      { key: 'taux', label: 'Taux', kind: 'rate' },
      AMOUNT('dotation', 'Dotation'),
      AMOUNT('cumul', 'Cumul'),
      AMOUNT('vnc', 'VNC fin'),
    ],
  },
  {
    value: 'immo_degressif',
    label: 'Immobilisation — dégressif',
    hint: 'Taux dégressif = taux linéaire × coefficient (1,25 / 1,75 / 2,25) ; bascule en linéaire quand le taux linéaire sur la durée restante devient supérieur.',
    columns: [
      PERIOD,
      AMOUNT('vnc_debut', 'VNC début'),
      { key: 'taux', label: 'Taux retenu', kind: 'rate' },
      AMOUNT('dotation', 'Dotation'),
      AMOUNT('cumul', 'Cumul'),
      AMOUNT('vnc', 'VNC fin'),
    ],
  },
  {
    value: 'emprunt_annuites',
    label: 'Emprunt — annuités constantes',
    hint: 'a = C × i / (1 − (1 + i)^−n) ; intérêts = capital début × i ; amortissement = a − intérêts.',
    columns: [
      PERIOD,
      AMOUNT('capital_debut', 'Capital début'),
      AMOUNT('interets', 'Intérêts'),
      AMOUNT('amortissement', 'Amortissement'),
      AMOUNT('annuite', 'Annuité'),
      AMOUNT('capital_fin', 'Capital fin'),
    ],
  },
  {
    value: 'emprunt_amort_constants',
    label: 'Emprunt — amortissements constants',
    hint: 'Amortissement = C / n ; intérêts = capital début × i ; annuité dégressive.',
    columns: [
      PERIOD,
      AMOUNT('capital_debut', 'Capital début'),
      AMOUNT('interets', 'Intérêts'),
      AMOUNT('amortissement', 'Amortissement'),
      AMOUNT('annuite', 'Annuité'),
      AMOUNT('capital_fin', 'Capital fin'),
    ],
  },
  {
    value: 'emprunt_in_fine',
    label: 'Emprunt — in fine',
    hint: 'Intérêts = C × i chaque année ; capital remboursé en totalité à la dernière échéance.',
    columns: [
      PERIOD,
      AMOUNT('capital_debut', 'Capital début'),
      AMOUNT('interets', 'Intérêts'),
      AMOUNT('amortissement', 'Amortissement'),
      AMOUNT('annuite', 'Annuité'),
      AMOUNT('capital_fin', 'Capital fin'),
    ],
  },
];

const tableauAmortissement: FinancialGridTemplate = {
  id: 'tableau_amortissement',
  title: 'Tableau d’amortissement',
  shortTitle: 'Amortissements',
  description:
    'Immobilisation (linéaire / dégressif) ou emprunt indivis (annuités constantes, amortissements constants, in fine).',
  orientation: 'portrait',
  variants: AMORTISSEMENT_VARIANTS,
  columns: AMORTISSEMENT_VARIANTS[0]!.columns,
  freeRows: { initial: 5, blank: 12, labelPlaceholder: '' },
  initialState: () => ({ values: {}, rows: freeRows(5), variant: 'immo_lineaire' }),
  checks: (state) => {
    const isLoan = state.variant.startsWith('emprunt');
    const sum = (column: string) => state.rows.reduce((total, row) => total + cellCents(state, row.key, column), 0);
    const first = state.rows[0];
    const last = [...state.rows]
      .reverse()
      .find((row) => Object.values(state.values[row.key] ?? {}).some((value) => value.trim() !== ''));
    if (!first || !last) return [];
    if (isLoan) {
      return [
        equality(
          'Σ amortissements = capital emprunté',
          sum('amortissement'),
          cellCents(state, first.key, 'capital_debut'),
          'Σ amortissements',
          'capital'
        ),
        {
          label: 'Capital restant dû final nul',
          ok: cellCents(state, last.key, 'capital_fin') === 0,
          detail: `Capital fin de la dernière ligne : ${formatCents(cellCents(state, last.key, 'capital_fin'))}`,
        },
      ];
    }
    const base = cellCents(state, first.key, state.variant === 'immo_degressif' ? 'vnc_debut' : 'base');
    return [
      equality(
        'Cumul final = Σ dotations',
        cellCents(state, last.key, 'cumul'),
        sum('dotation'),
        'cumul',
        'Σ dotations'
      ),
      equality(
        'Cumul + VNC = base',
        cellCents(state, last.key, 'cumul') + cellCents(state, last.key, 'vnc'),
        base,
        'cumul + VNC',
        'base'
      ),
    ];
  },
};

export const FINANCIAL_TEMPLATES: Record<FinancialTemplateId, FinancialGridTemplate> = {
  balance,
  sig_caf: sigCaf,
  bilan_fonctionnel_bfr: bilanFonctionnel,
  tableau_amortissement: tableauAmortissement,
};

/** Colonnes effectives (variante d'amortissement). */
export const columnsOf = (template: FinancialGridTemplate, state: GridState): FinancialGridColumn[] =>
  template.variants?.find((variant) => variant.value === state.variant)?.columns ?? template.columns;

export const addFreeRow = (state: GridState): GridState => ({
  ...state,
  rows: [...state.rows, { key: localId('r'), label: '' }],
});

import { Badge, Button, IconButton, Input } from 'core-react/ui';
import { useState } from 'react';
import { Icon } from '@/components/Icon';
import { ICON_NAMES } from '@/components/iconNames';
import { SwitchField } from '@/components/SwitchField';
import { AmountInput } from './AmountInput';
import { addFreeRow, columnsOf, computeBalanceSoldes } from './financialTemplates';
import type { FinancialGridColumn, FinancialGridTemplate, GridState, WorkMode } from './types';

/** Statut d'une cellule après correction (quiz). */
export type GridCellStatus = 'correct' | 'wrong' | 'cascade_error';

const STATUS_STATE = { correct: 'ok', wrong: 'error', cascade_error: 'warning' } as const;

interface Props {
  template: FinancialGridTemplate;
  state: GridState;
  onChange: (state: GridState) => void;
  mode?: WorkMode;
  /** Mode Examen blanc : ni formules d'aide ni calcul automatique des soldes */
  examMode?: boolean;
  locked?: boolean;
  /** Statut de chaque cellule après correction, clé « ligne.colonne » */
  cellStatuses?: Record<string, GridCellStatus>;
  /** Infobulle d'une cellule corrigée (valeur attendue, formule, erreur répercutée…) */
  cellHints?: Record<string, string>;
}

/**
 * Grille financière libre (balance, SIG & CAF, bilan fonctionnel & BFR, tableaux d'amortissement) :
 * saisie des montants, contrôles d'équilibre en temps réel, formules de rappel masquables.
 * En Mode Examen blanc : ni formule d'aide, ni calcul automatique ; les contrôles d'équilibre restent affichés.
 */
export const FinancialGrid = ({ template, state, onChange, mode = 'sandbox', examMode = false, locked = false, cellStatuses, cellHints }: Props) => {
  const [showFormulas, setShowFormulas] = useState(false);
  const sandbox = mode === 'sandbox';
  const helpers = sandbox && !examMode;
  const formulas = helpers && showFormulas;
  const columns = columnsOf(template, state);
  const free = template.freeRows;
  const [firstColumn, ...otherColumns] = columns;
  const hasFormulas = template.rows?.some((r) => r.formula) ?? false;

  const setCell = (row: string, column: string, value: string) => onChange({ ...state, values: { ...state.values, [row]: { ...state.values[row], [column]: value } } });

  const renderCell = (rowKey: string, column: FinancialGridColumn, label: string) => {
    const key = `${rowKey}.${column.key}`;
    const status = cellStatuses?.[key];
    const value = state.values[rowKey]?.[column.key] ?? '';
    const ariaLabel = `${label || rowKey} — ${column.label}`;
    return (
      <td key={column.key} className={column.kind === 'text' ? undefined : 'cell-amount'} title={cellHints?.[key]}>
        {column.kind === 'text' ? (
          <Input aria-label={ariaLabel} value={value} disabled={locked} onChange={(e) => setCell(rowKey, column.key, e.target.value)} />
        ) : (
          <AmountInput
            aria-label={ariaLabel}
            placeholder={column.kind === 'rate' ? '%' : '0,00'}
            value={value}
            disabled={locked}
            state={status ? STATUS_STATE[status] : undefined}
            onChange={(next) => setCell(rowKey, column.key, next)}
          />
        )}
        {status && status !== 'correct' && cellHints?.[key] && <span className="grid-formula">{cellHints[key]}</span>}
      </td>
    );
  };

  const variant = template.variants?.find((v) => v.value === state.variant);
  const checks = sandbox ? template.checks(state) : [];

  return (
    <div className="stack stack-sm">
      {sandbox && (template.variants || hasFormulas || template.id === 'balance') && (
        <div className="row no-print">
          {template.variants && (
            <div className="nav-pills" role="radiogroup" aria-label="Type de tableau">
              {template.variants.map((v) => (
                <button
                  key={v.value}
                  type="button"
                  role="radio"
                  aria-checked={v.value === state.variant}
                  className={`nav-pill${v.value === state.variant ? ' active' : ''}`}
                  disabled={locked}
                  onClick={() => v.value !== state.variant && onChange({ ...state, variant: v.value, values: {} })}
                >
                  {v.label}
                </button>
              ))}
            </div>
          )}
          {hasFormulas && (
            <SwitchField
              label="Afficher les formules d'aide"
              checked={formulas}
              disabled={examMode}
              title={examMode ? 'Indisponible en Mode Examen blanc' : undefined}
              onChange={setShowFormulas}
            />
          )}
          {template.id === 'balance' && (
            <Button $size="sm" $variant="outline" disabled={!helpers || locked} title={examMode ? 'Indisponible en Mode Examen blanc' : undefined} onClick={() => onChange(computeBalanceSoldes(state))}>
              <Icon name="checkAll" size={16} /> Calculer les soldes
            </Button>
          )}
        </div>
      )}
      {helpers && variant?.hint && <p className="text-small text-muted mb-0 no-print">{variant.hint}</p>}

      <div className="table-wrap financial-grid-wrap">
        <table className={`financial-grid${columns.length > 3 ? ' is-wide' : ''}`}>
          <thead>
            <tr>
              {template.rows ? (
                <th scope="col">Poste</th>
              ) : (
                <>
                  <th scope="col">{firstColumn?.label}</th>
                  {free?.labelPlaceholder && <th scope="col">Intitulé</th>}
                </>
              )}
              {(template.rows ? columns : otherColumns).map((column) => (
                <th key={column.key} scope="col" className={column.kind === 'text' ? undefined : 'cell-amount'}>
                  {column.label}
                </th>
              ))}
              {!template.rows && !locked && <th className="no-print" aria-label="Actions" />}
            </tr>
          </thead>
          <tbody>
            {template.rows
              ? template.rows.map((row) =>
                  row.kind === 'section' ? (
                    <tr key={row.key} className="grid-section">
                      <td colSpan={columns.length + 1}>{row.label}</td>
                    </tr>
                  ) : (
                    <tr key={row.key} className={`grid-row is-${row.kind}`}>
                      <th scope="row">
                        {formulas && row.sign ? `${row.sign === '-' ? '−' : '+'} ` : ''}
                        {row.label}
                        {formulas && row.formula && <span className="grid-formula">= {row.formula}</span>}
                      </th>
                      {columns.map((column) => renderCell(row.key, column, row.label))}
                    </tr>
                  ),
                )
              : state.rows.map((row, index) => (
                  <tr key={row.key} className="grid-row is-input">
                    {firstColumn && renderCell(row.key, firstColumn, `Ligne ${index + 1}`)}
                    {free?.labelPlaceholder && (
                      <td>
                        <Input
                          aria-label={`${free.labelPlaceholder}, ligne ${index + 1}`}
                          placeholder={free.labelPlaceholder}
                          value={row.label}
                          disabled={locked}
                          onChange={(e) => onChange({ ...state, rows: state.rows.map((r) => (r.key === row.key ? { ...r, label: e.target.value } : r)) })}
                        />
                      </td>
                    )}
                    {otherColumns.map((column) => renderCell(row.key, column, `Ligne ${index + 1}`))}
                    {!locked && (
                      <td className="no-print cell-action">
                        <IconButton
                          name={ICON_NAMES.delete}
                          size="sm"
                          aria-label={`Supprimer la ligne ${index + 1}`}
                          disabled={state.rows.length <= 1}
                          onClick={() => onChange({ ...state, rows: state.rows.filter((r) => r.key !== row.key) })}
                        />
                      </td>
                    )}
                  </tr>
                ))}
          </tbody>
        </table>
      </div>

      {!template.rows && !locked && (
        <div className="no-print">
          <Button $variant="outline" $size="sm" onClick={() => onChange(addFreeRow(state))}>
            <Icon name="rowPlus" size={16} /> Ajouter une ligne
          </Button>
        </div>
      )}

      {checks.length > 0 && (
        <ul className="grid-checks" aria-label="Contrôles" data-print-block>
          {checks.map((check) => (
            <li key={check.label} className="row">
              <Badge $variant={check.ok ? 'success' : 'danger'} $pill>
                <Icon name={check.ok ? 'check' : 'alert'} size={14} /> {check.label}
              </Badge>
              <span className="text-small text-muted">{check.detail}</span>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
};

import { columnsOf } from './financialTemplates';
import type { FinancialGridTemplate, GridState } from './types';

/** Nombre de lignes du bordereau vierge (A4 portrait, lignes de 9 mm). */
const BLANK_BORDEREAU_ROWS = 26;

/** Bordereau vierge, comme dans les manuels : 26 lignes de 9 mm, colonnes Débit et Crédit distinctes. */
export const BlankBordereau = () => (
  <div className="paper-sheet" data-testid="blank-bordereau">
    <h1>Bordereau d'écritures comptables</h1>
    <div className="paper-header">
      {['Séance', 'Journal', 'Date', 'N° de pièce'].map((label) => (
        <div key={label}>
          {label}
          <span />
        </div>
      ))}
    </div>
    <table className="paper-bordereau">
      <thead>
        <tr>
          <th>N° de compte</th>
          <th>Libellé</th>
          <th>Débit</th>
          <th>Crédit</th>
        </tr>
      </thead>
      <tbody>
        {Array.from({ length: BLANK_BORDEREAU_ROWS }, (_, i) => (
          <tr key={i}>
            <td />
            <td />
            <td />
            <td />
          </tr>
        ))}
      </tbody>
      <tfoot>
        <tr>
          <th colSpan={2}>Totaux</th>
          <td />
          <td />
        </tr>
      </tfoot>
    </table>
  </div>
);

/** Grille vierge : lignes pré-libellées (SIG, BFR) ou lignes libres (balance, amortissements), montants vides. */
export const BlankGrid = ({ template, state }: { template: FinancialGridTemplate; state: GridState }) => {
  const columns = columnsOf(template, state);
  const variant = template.variants?.find((v) => v.value === state.variant);
  const blankRows = template.freeRows?.blank ?? 0;
  const [first, ...others] = columns;
  const withLabel = Boolean(template.freeRows?.labelPlaceholder);

  return (
    <div className="paper-sheet" data-testid="blank-grid">
      <h1>
        {template.title}
        {variant ? ` — ${variant.label}` : ''}
      </h1>
      <table>
        <thead>
          <tr>
            {template.rows ? (
              <th className="paper-label is-wide">Poste</th>
            ) : (
              <>
                <th>{first?.label}</th>
                {withLabel && <th className="paper-label">Intitulé</th>}
              </>
            )}
            {(template.rows ? columns : others).map((column) => (
              <th key={column.key}>{column.label}</th>
            ))}
          </tr>
        </thead>
        <tbody>
          {template.rows
            ? template.rows.map((row) =>
                row.kind === 'section' ? (
                  <tr key={row.key} className="is-section">
                    <td colSpan={columns.length + 1}>{row.label}</td>
                  </tr>
                ) : (
                  <tr key={row.key} className={row.kind === 'input' ? undefined : 'is-strong'}>
                    <td>{row.label}</td>
                    {columns.map((column) => (
                      <td key={column.key} />
                    ))}
                  </tr>
                ),
              )
            : Array.from({ length: blankRows }, (_, i) => (
                <tr key={i}>
                  {Array.from({ length: columns.length + (withLabel ? 1 : 0) }, (__, j) => (
                    <td key={j} />
                  ))}
                </tr>
              ))}
        </tbody>
        {template.id === 'balance' && (
          <tfoot>
            <tr>
              <th colSpan={2}>Totaux</th>
              {others.map((column) => (
                <td key={column.key} />
              ))}
            </tr>
          </tfoot>
        )}
      </table>
    </div>
  );
};

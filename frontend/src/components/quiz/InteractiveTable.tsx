import { Input, Table, Tbody, Td, Th, Thead, TRow } from 'core-react/ui';
import { CustomSelect, type SelectOption } from '@/components/CustomSelect';
import { Icon } from '@/components/Icon';
import { RichText } from '@/components/RichText';
import type { CellStatus, QuestionPayload, TableCell, TableCells } from '@/types/api';

type Correction = Record<string, Record<string, string | number | null>>;

interface Props {
  payload: QuestionPayload;
  /** Saisie en cours (mode réponse) ou réponse envoyée (mode corrigé). */
  cells: TableCells;
  onChange?: (cells: TableCells) => void;
  disabled?: boolean;
  /** Corrigé : statut de chaque cellule (toujours connu après correction) et valeurs attendues (si révélées). */
  statuses?: Record<string, Record<string, CellStatus>>;
  correction?: Correction;
}

const isInput = (cell: TableCell | undefined): cell is Extract<TableCell, { input: true }> => !!cell && 'input' in cell;

const formatNumber = (value: string | number | null | undefined): string => {
  if (value === null || value === undefined || value === '') return '';
  return typeof value === 'number' ? value.toLocaleString('fr-FR', { maximumFractionDigits: 4 }) : value;
};

const STATUS_LABEL: Record<CellStatus, string> = { correct: 'Juste', wrong: 'Faux', empty: 'Non rempli' };

/**
 * Tableau interactif (questions comptables) : valeurs données en lecture, cellules à saisir (montant libre ou
 * étiquette à choisir). Aucune valeur attendue n'est connue du client avant la correction ; en mode corrigé, chaque
 * cellule affiche la saisie, son statut et, si le corrigé est révélé, la valeur attendue.
 */
export const InteractiveTable = ({ payload, cells, onChange, disabled, statuses, correction }: Props) => {
  const columns = payload.columns ?? [];
  const rows = payload.rows ?? [];
  const review = statuses !== undefined;

  const update = (row: string, col: string, value: string) => onChange?.({ ...cells, [row]: { ...cells[row], [col]: value } });

  return (
    <div className="table-wrap">
      <Table $dense className="data-table interactive-table">
        {payload.title && (
          <caption>
            <RichText text={payload.title} />
          </caption>
        )}
        <Thead>
          <TRow>
            {columns.map((c) => (
              <Th key={c.key} scope="col">
                <RichText text={c.label} />
              </Th>
            ))}
          </TRow>
        </Thead>
        <Tbody>
          {rows.map((row) => (
            <TRow key={row.key}>
              {columns.map((col, index) => {
                const cell = row.cells[col.key];
                const label = `${row.label || row.key} — ${col.label}`;
                if (!isInput(cell)) {
                  const value = cell?.value ?? (index === 0 ? row.label : '');
                  const Cell = index === 0 ? Th : Td;
                  return (
                    <Cell key={col.key} scope={index === 0 ? 'row' : undefined} className={typeof value === 'number' ? 'cell-number' : undefined}>
                      {typeof value === 'number' ? formatNumber(value) : <RichText text={String(value ?? '')} />}
                    </Cell>
                  );
                }

                const entered = cells[row.key]?.[col.key] ?? '';
                if (review) {
                  const status = statuses?.[row.key]?.[col.key] ?? 'empty';
                  const expected = correction?.[row.key]?.[col.key];
                  return (
                    <Td key={col.key} className={`cell-input is-${status}`}>
                      <span className="row row-between">
                        <span className="text-mono">{entered || '—'}</span>
                        <span className={`cell-status is-${status}`} title={STATUS_LABEL[status]}>
                          <Icon name={status === 'correct' ? 'check' : status === 'wrong' ? 'close' : 'info'} size={14} title={STATUS_LABEL[status]} />
                        </span>
                      </span>
                      {status !== 'correct' && expected !== undefined && expected !== null && (
                        <span className="cell-expected text-small">Attendu : {formatNumber(expected)}</span>
                      )}
                    </Td>
                  );
                }

                if (cell.kind === 'choice') {
                  const options: SelectOption[] = [{ value: '', label: 'Choisir…' }, ...(cell.options ?? []).map((o) => ({ value: o, label: o }))];
                  return (
                    <Td key={col.key} className="cell-input">
                      <CustomSelect aria-label={label} value={entered} options={options} onChange={(v) => update(row.key, col.key, v)} size="sm" disabled={disabled} />
                    </Td>
                  );
                }
                return (
                  <Td key={col.key} className="cell-input">
                    <Input
                      aria-label={label}
                      className="text-mono"
                      inputMode="decimal"
                      autoComplete="off"
                      value={entered}
                      disabled={disabled}
                      onChange={(e) => update(row.key, col.key, e.target.value)}
                    />
                  </Td>
                );
              })}
            </TRow>
          ))}
        </Tbody>
      </Table>
    </div>
  );
};

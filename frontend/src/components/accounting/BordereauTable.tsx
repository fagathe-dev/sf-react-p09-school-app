import { Badge, Button, Card, IconButton, Input } from 'core-react/ui';
import { useEffect, useId, useRef } from 'react';
import { CustomSelect, type SelectOption } from '@/components/CustomSelect';
import { Icon } from '@/components/Icon';
import { ICON_NAMES } from '@/components/iconNames';
import { useReferentielStore } from '@/stores/referentiel.store';
import { AccountAutocomplete } from './AccountAutocomplete';
import { AmountInput } from './AmountInput';
import { createEntry, createLine, entryTotals, formatCents, sheetTotals, type Totals } from './amounts';
import { JOURNAL_LABELS, LINE_STATUS_LABELS } from './labels';
import { SideToggle } from './SideToggle';
import { JOURNAL_CODES, type BordereauEntry, type BordereauLine, type BordereauSheet, type JournalCode, type LineStatus, type WorkMode } from './types';

const STATUS_TONE: Record<LineStatus, 'success' | 'danger' | 'warning'> = {
  correct: 'success',
  wrong_side: 'danger',
  wrong_amount: 'danger',
  wrong_account: 'danger',
  extra_line: 'warning',
};

const journalOptions = (codes: readonly JournalCode[]): SelectOption<JournalCode | ''>[] => [
  { value: '', label: 'Journal…' },
  ...codes.map((code) => ({ value: code, label: JOURNAL_LABELS[code] ?? code })),
];

const TotalsLine = ({ totals, label }: { totals: Totals; label?: string }) => (
  <div className="bordereau-totals" data-testid="totals">
    {label && <span className="fw-semibold">{label}</span>}
    <span>
      Total Débit <strong>{formatCents(totals.debit)}</strong>
    </span>
    <span>
      Total Crédit <strong>{formatCents(totals.credit)}</strong>
    </span>
    {totals.hasLines && (
      <Badge $variant={totals.balanced ? 'success' : 'danger'} $pill>
        <Icon name={totals.balanced ? 'check' : 'alert'} size={14} /> {totals.balanced ? 'Équilibré' : `Écart : ${formatCents(Math.abs(totals.gap))}`}
      </Badge>
    )}
  </div>
);

interface Props {
  sheet: BordereauSheet;
  onChange: (sheet: BordereauSheet) => void;
  mode?: WorkMode;
  /** Journaux proposés (tous par défaut ; une question peut en restreindre la liste) */
  journals?: readonly JournalCode[];
  /** Suggestions PCG (désactivées en Mode Examen blanc) */
  suggestionsEnabled?: boolean;
  /** Champs verrouillés (après soumission d'un exercice) */
  locked?: boolean;
  /** Ajout de nouvelles écritures sur la feuille */
  allowMultipleEntries?: boolean;
  /** En-tête d'écriture (journal, date, pièce) */
  showEntryHeader?: boolean;
  /** Statut de chaque ligne après correction, par identifiant de ligne */
  lineStatuses?: Record<string, LineStatus>;
  maxLinesPerEntry?: number;
}

/**
 * Bordereau d'écritures à 4 colonnes : N° de compte (autocomplétion PCG), Libellé (pré-rempli, modifiable),
 * Montant, Débit / Crédit (Débit par défaut). Équilibre contrôlé en centimes par écriture et au total.
 * Entrée sur la dernière ligne ajoute une ligne et place le curseur sur son N° de compte.
 */
export const BordereauTable = ({
  sheet,
  onChange,
  mode = 'sandbox',
  journals = JOURNAL_CODES,
  suggestionsEnabled = true,
  locked = false,
  allowMultipleEntries = true,
  showEntryHeader = true,
  lineStatuses,
  maxLinesPerEntry = 30,
}: Props) => {
  const uid = useId();
  const pcgByCode = useReferentielStore((s) => s.pcgByCode);
  const accountInputs = useRef(new Map<string, HTMLInputElement>());
  const pendingFocus = useRef<string | null>(null);

  // Focus sur le N° de compte de la ligne qui vient d'être créée (après le rendu)
  useEffect(() => {
    const id = pendingFocus.current;
    if (id && accountInputs.current.has(id)) {
      accountInputs.current.get(id)?.focus();
      pendingFocus.current = null;
    }
  });

  const updateEntry = (entryId: string, patch: (entry: BordereauEntry) => BordereauEntry) =>
    onChange({ ...sheet, entries: sheet.entries.map((entry) => (entry.id === entryId ? patch(entry) : entry)) });

  const updateLine = (entryId: string, lineId: string, patch: (line: BordereauLine) => BordereauLine) =>
    updateEntry(entryId, (entry) => ({ ...entry, lines: entry.lines.map((line) => (line.id === lineId ? patch(line) : line)) }));

  const addLine = (entryId: string) => {
    const line = createLine();
    pendingFocus.current = line.id;
    updateEntry(entryId, (entry) => ({ ...entry, lines: [...entry.lines, line] }));
  };

  /** Changement de compte : le libellé suit l'intitulé PCG tant que l'utilisateur ne l'a pas personnalisé. */
  const changeAccount = (line: BordereauLine, account: string): BordereauLine => {
    const official = pcgByCode[account.trim()]?.label ?? '';
    return { ...line, account, label: line.isLabelCustomized ? line.label : official };
  };

  const changeLabel = (line: BordereauLine, label: string): BordereauLine => {
    const official = pcgByCode[line.account.trim()]?.label ?? '';
    return { ...line, label, isLabelCustomized: label !== official };
  };

  const total = sheetTotals(sheet);
  const options = journalOptions(journals.filter((code) => code in JOURNAL_LABELS));

  return (
    <div className="stack" data-mode={mode}>
      {sheet.entries.map((entry, entryIndex) => {
        const totals = entryTotals(entry);
        const journalLabelId = `${uid}-journal-${entry.id}`;
        return (
          <Card key={entry.id} className="card bordereau-entry" data-print-block>
            <Card.Body className="stack stack-sm">
              {showEntryHeader && (
                <div className="bordereau-header">
                  <div className="field">
                    <span id={journalLabelId} className="field-label">
                      Journal{sheet.entries.length > 1 ? ` — écriture ${entryIndex + 1}` : ''}
                    </span>
                    <CustomSelect
                      aria-labelledby={journalLabelId}
                      value={entry.journal}
                      options={options}
                      disabled={locked}
                      onChange={(journal) => updateEntry(entry.id, (e) => ({ ...e, journal }))}
                    />
                  </div>
                  <label className="field">
                    <span className="field-label">Date</span>
                    <Input type="date" value={entry.date} disabled={locked} onChange={(e) => updateEntry(entry.id, (current) => ({ ...current, date: e.target.value }))} />
                  </label>
                  <label className="field">
                    <span className="field-label">N° de pièce</span>
                    <Input value={entry.piece} placeholder="FA-0001" disabled={locked} onChange={(e) => updateEntry(entry.id, (current) => ({ ...current, piece: e.target.value }))} />
                  </label>
                  {sheet.entries.length > 1 && !locked && (
                    <IconButton
                      name={ICON_NAMES.delete}
                      aria-label={`Supprimer l'écriture ${entryIndex + 1}`}
                      className="no-print"
                      onClick={() => onChange({ ...sheet, entries: sheet.entries.filter((e) => e.id !== entry.id) })}
                    />
                  )}
                </div>
              )}

              <div className="bordereau-columns" aria-hidden="true">
                <span>N° de compte</span>
                <span>Libellé</span>
                <span className="text-end">Montant</span>
                <span>Débit / Crédit</span>
                <span />
              </div>

              {entry.lines.map((line, lineIndex) => {
                const isLast = lineIndex === entry.lines.length - 1;
                const official = pcgByCode[line.account.trim()]?.label;
                const status = lineStatuses?.[line.id];
                const n = lineIndex + 1;
                return (
                  <div
                    key={line.id}
                    className={`bordereau-line${status ? ` is-${STATUS_TONE[status]}` : ''}`}
                    data-testid="bordereau-line"
                    onKeyDown={(e) => {
                      // Entrée en fin de dernière ligne : nouvelle ligne, focus sur son N° de compte
                      const target = e.target as HTMLElement;
                      if (e.key !== 'Enter' || e.defaultPrevented || !isLast || locked || target.tagName === 'BUTTON') return;
                      if (entry.lines.length >= maxLinesPerEntry) return;
                      e.preventDefault();
                      addLine(entry.id);
                    }}
                  >
                    <div className="line-account">
                      <AccountAutocomplete
                        inputRef={(node) => {
                          if (node) accountInputs.current.set(line.id, node);
                          else accountInputs.current.delete(line.id);
                        }}
                        aria-label={`N° de compte, ligne ${n}`}
                        value={line.account}
                        suggestionsEnabled={suggestionsEnabled && !locked}
                        disabled={locked}
                        onChange={(account) => updateLine(entry.id, line.id, (current) => changeAccount(current, account))}
                      />
                    </div>
                    <div className="line-label">
                      <Input
                        aria-label={`Libellé, ligne ${n}`}
                        placeholder="Libellé"
                        value={line.label}
                        disabled={locked}
                        onChange={(e) => updateLine(entry.id, line.id, (current) => changeLabel(current, e.target.value))}
                      />
                      {line.isLabelCustomized && official && !locked && (
                        <IconButton
                          name={ICON_NAMES.refresh}
                          size="sm"
                          className="no-print"
                          aria-label={`Rétablir le libellé PCG, ligne ${n}`}
                          onClick={() => updateLine(entry.id, line.id, (current) => ({ ...current, label: official, isLabelCustomized: false }))}
                        />
                      )}
                    </div>
                    <div className="line-amount">
                      <AmountInput
                        aria-label={`Montant, ligne ${n}`}
                        placeholder="0,00"
                        value={line.amount}
                        disabled={locked}
                        onChange={(amount) => updateLine(entry.id, line.id, (current) => ({ ...current, amount }))}
                      />
                    </div>
                    <div className="line-side">
                      <SideToggle
                        aria-label={`Sens, ligne ${n}`}
                        value={line.side}
                        disabled={locked}
                        onChange={(side) => updateLine(entry.id, line.id, (current) => ({ ...current, side }))}
                      />
                    </div>
                    <div className="line-remove">
                      {status ? (
                        <Badge $variant={STATUS_TONE[status]} title={LINE_STATUS_LABELS[status]}>
                          <Icon name={status === 'correct' ? 'check' : 'close'} size={14} title={LINE_STATUS_LABELS[status]} />
                        </Badge>
                      ) : locked ? null : (
                        <IconButton
                          name={ICON_NAMES.delete}
                          className="no-print"
                          aria-label={`Supprimer la ligne ${n}`}
                          disabled={entry.lines.length <= 1}
                          onClick={() => updateEntry(entry.id, (current) => ({ ...current, lines: current.lines.filter((l) => l.id !== line.id) }))}
                        />
                      )}
                    </div>
                  </div>
                );
              })}

              <div className="row row-between">
                {!locked ? (
                  <Button $variant="outline" $size="sm" className="no-print" disabled={entry.lines.length >= maxLinesPerEntry} onClick={() => addLine(entry.id)}>
                    <Icon name="plus" size={16} /> Ajouter une ligne
                  </Button>
                ) : (
                  <span />
                )}
                <TotalsLine totals={totals} label={sheet.entries.length > 1 ? `Écriture ${entryIndex + 1}` : undefined} />
              </div>
            </Card.Body>
          </Card>
        );
      })}

      {(allowMultipleEntries || sheet.entries.length > 1) && (
        <div className="row row-between">
          {allowMultipleEntries && !locked ? (
            <Button $variant="secondary" $size="sm" className="no-print" onClick={() => onChange({ ...sheet, entries: [...sheet.entries, createEntry(2)] })}>
              <Icon name="entryPlus" size={16} /> Ajouter une écriture
            </Button>
          ) : (
            <span />
          )}
          {sheet.entries.length > 1 && <TotalsLine totals={{ ...total, balanced: total.allEntriesBalanced && total.balanced }} label="Total général" />}
        </div>
      )}
    </div>
  );
};

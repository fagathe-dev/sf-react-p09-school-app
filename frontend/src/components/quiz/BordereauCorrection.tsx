import { Badge, Table, Tbody, Td, Th, Thead, TRow } from 'core-react/ui';
import { formatCents } from '@/components/accounting/amounts';
import { LINE_STATUS_LABELS } from '@/components/accounting/labels';
import type { LineStatus } from '@/components/accounting/types';
import { Icon } from '@/components/Icon';
import { Alert } from '@/components/ui';
import type { BordereauCorrection as Correction, BordereauResultDetails } from '@/types/api';

const STATUS_VARIANT: Record<LineStatus, 'success' | 'danger' | 'warning'> = {
  correct: 'success',
  wrong_side: 'danger',
  wrong_amount: 'danger',
  wrong_account: 'danger',
  extra_line: 'warning',
};

interface Props {
  details: BordereauResultDetails;
  diagnostics: { code?: string; message?: string }[];
  /** Corrigé : seulement quand la politique d'affichage l'autorise. */
  correction?: Correction;
}

/**
 * Correction d'un bordereau : bilan des lignes (les lignes saisies sont colorées dans le bordereau verrouillé),
 * diagnostics (équilibre, journal, comptes supprimés…), puis bordereau attendu et « rayon X » si le corrigé est servi.
 */
export const BordereauCorrection = ({ details, diagnostics, correction }: Props) => {
  const counts = (details.lines ?? []).reduce<Partial<Record<LineStatus, number>>>((acc, line) => ({ ...acc, [line.status]: (acc[line.status] ?? 0) + 1 }), {});
  const messages = diagnostics.filter((d) => d.message && d.code !== 'DEPRECATED_ACCOUNT');
  const deprecated = details.deprecated_accounts ?? [];
  const entries = correction?.entries ?? [];

  return (
    <div className="stack stack-sm" data-testid="bordereau-correction">
      <div className="row" aria-label="Bilan des lignes">
        {(Object.keys(STATUS_VARIANT) as LineStatus[])
          .filter((status) => counts[status])
          .map((status) => (
            <Badge key={status} $variant={STATUS_VARIANT[status]} $pill>
              <Icon name={status === 'correct' ? 'check' : 'close'} size={12} /> {LINE_STATUS_LABELS[status]} × {counts[status]}
            </Badge>
          ))}
        {(details.missing_lines ?? 0) > 0 && (
          <Badge $variant="warning" $pill>
            Ligne(s) manquante(s) × {details.missing_lines}
          </Badge>
        )}
        {details.is_balanced === false && (
          <Badge $variant="danger" $pill>
            <Icon name="alert" size={12} /> Écriture déséquilibrée
          </Badge>
        )}
      </div>

      {deprecated.length > 0 && (
        <Alert variant="warning" title="PCG 2025 — règlement ANC n° 2022-06">
          {deprecated.map((d) => `Le compte ${d.code} a été supprimé : utilisez désormais le ${d.replacements.join(' ou le ')}.`).join(' ')}
        </Alert>
      )}
      {messages.length > 0 && (
        <ul className="diagnostic-list">
          {messages.map((d, i) => (
            <li key={`${d.code ?? ''}-${i}`}>{d.message}</li>
          ))}
        </ul>
      )}

      {entries.length > 0 && (
        <div className="stack stack-xs">
          <span className="fw-semibold">
            <Icon name="checkCircle" size={16} /> Bordereau attendu
            {correction?.journal ? (
              <>
                {' '}
                · journal <span className="text-mono">{correction.journal}</span>
              </>
            ) : null}
            {correction?.date ? ` · ${new Date(`${correction.date}T00:00:00`).toLocaleDateString('fr-FR')}` : ''}
          </span>
          {entries.map((entry, index) => (
            <div key={index} className="table-wrap">
              <Table $dense className="data-table expected-bordereau">
                {entry.label && <caption>{entry.label}</caption>}
                <Thead>
                  <TRow>
                    <Th scope="col">N° de compte</Th>
                    <Th scope="col">Libellé</Th>
                    <Th scope="col" $align="right">
                      Débit
                    </Th>
                    <Th scope="col" $align="right">
                      Crédit
                    </Th>
                  </TRow>
                </Thead>
                <Tbody>
                  {entry.lines.map((line, i) => (
                    <TRow key={i} className={line.side === 'credit' ? 'is-credit' : undefined}>
                      <Td>
                        <strong className="text-mono">{line.account}</strong>
                        {line.alternatives.length > 0 && <span className="text-xs text-muted"> (ou {line.alternatives.join(', ')})</span>}
                      </Td>
                      <Td>{line.label}</Td>
                      <Td $align="right" className="cell-number">
                        {line.side === 'debit' ? formatCents(Math.round(line.amount * 100), false) : ''}
                      </Td>
                      <Td $align="right" className="cell-number">
                        {line.side === 'credit' ? formatCents(Math.round(line.amount * 100), false) : ''}
                      </Td>
                    </TRow>
                  ))}
                </Tbody>
              </Table>
            </div>
          ))}
        </div>
      )}

      {(correction?.rayonX?.impact_resultat || correction?.rayonX?.impact_tresorerie) && (
        <dl className="rayon-x">
          {correction.rayonX.impact_resultat && (
            <>
              <dt>Impact sur le résultat</dt>
              <dd>{correction.rayonX.impact_resultat}</dd>
            </>
          )}
          {correction.rayonX.impact_tresorerie && (
            <>
              <dt>Impact sur la trésorerie</dt>
              <dd>{correction.rayonX.impact_tresorerie}</dd>
            </>
          )}
        </dl>
      )}
    </div>
  );
};

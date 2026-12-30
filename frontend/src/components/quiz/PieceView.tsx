import { Badge } from 'core-react/ui';
import { formatCents } from '@/components/accounting/amounts';
import { Icon } from '@/components/Icon';
import type { PieceJustificative } from '@/types/api';

const PIECE_LABELS: Record<string, string> = {
  facture_achat: "Facture d'achat",
  facture_vente: 'Facture de vente',
  avoir: 'Avoir',
  avis_virement: 'Avis de virement',
  releve_bancaire: 'Relevé bancaire',
  bulletin_paie: 'Bulletin de paie',
  ticket: 'Ticket',
  contrat: 'Contrat',
  autre: 'Pièce justificative',
};

const TOTAL_LABELS: Record<string, string> = { ht: 'Total HT', tva: 'TVA', ttc: 'Net à payer TTC' };

const amount = (value: number) => formatCents(Math.round(value * 100));

/** Pièce justificative d'un bordereau (facture, relevé…) : émetteur, destinataire, lignes, totaux. */
export const PieceView = ({ piece }: { piece: PieceJustificative }) => (
  <aside className="piece" aria-label="Pièce justificative">
    <div className="row">
      <Icon name="fileText" size={18} />
      <strong>{PIECE_LABELS[piece.kind] ?? 'Pièce justificative'}</strong>
      {piece.reference && (
        <Badge $variant="neutral" className="text-mono">
          {piece.reference}
        </Badge>
      )}
      {piece.date && <Badge $variant="neutral">{new Date(`${piece.date}T00:00:00`).toLocaleDateString('fr-FR')}</Badge>}
    </div>
    {(piece.issuer || piece.recipient) && (
      <p className="text-small text-muted mb-0">
        {piece.issuer}
        {piece.recipient ? ` → ${piece.recipient}` : ''}
      </p>
    )}
    {piece.description && <p className="mb-0">{piece.description}</p>}
    {piece.lines && piece.lines.length > 0 && (
      <ul className="piece-lines">
        {piece.lines.map((line, i) => (
          <li key={i}>
            <span>{line.label}</span>
            <strong className="text-mono">{amount(line.amount)}</strong>
          </li>
        ))}
      </ul>
    )}
    {piece.totals && (
      <div className="piece-totals">
        {Object.entries(piece.totals).map(([key, value]) => (
          <span key={key}>
            {TOTAL_LABELS[key] ?? key.toUpperCase()} <strong className="text-mono">{amount(value)}</strong>
          </span>
        ))}
      </div>
    )}
    {piece.notes && <p className="text-small text-muted mb-0">{piece.notes}</p>}
  </aside>
);

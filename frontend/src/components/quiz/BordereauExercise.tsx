import { useEffect } from 'react';
import { BordereauTable } from '@/components/accounting/BordereauTable';
import type { BordereauSheet, JournalCode, LineStatus } from '@/components/accounting/types';
import { useReferentielStore } from '@/stores/referentiel.store';
import type { QuestionPayload } from '@/types/api';
import { PieceView } from './PieceView';

interface Props {
  payload: QuestionPayload;
  sheet: BordereauSheet;
  onChange?: (sheet: BordereauSheet) => void;
  disabled?: boolean;
  /** Corrigé : feuille verrouillée, lignes colorées selon leur statut. */
  lineStatuses?: Record<string, LineStatus>;
}

/**
 * Question `bordereau` : pièce justificative puis le bordereau de l'Atelier en mode exercice (ni sauvegarde locale
 * ni impression). Suggestions PCG selon `allow_autocomplete`, écritures multiples selon `multi_entry`, journaux
 * proposés par la question. La touche Entrée ajoute une ligne sans jamais envoyer la réponse.
 */
export const BordereauExercise = ({ payload, sheet, onChange, disabled, lineStatuses }: Props) => {
  const loadPcg = useReferentielStore((s) => s.load);
  const locked = lineStatuses !== undefined;
  const suggestions = payload.allow_autocomplete !== false;

  useEffect(() => {
    void loadPcg();
  }, [loadPcg]);

  return (
    <div
      className="stack stack-sm"
      onKeyDown={(e) => {
        // Entrée dans un champ du bordereau : jamais d'envoi implicite du formulaire de la question
        if (e.key === 'Enter' && (e.target as HTMLElement).tagName === 'INPUT') e.preventDefault();
      }}
    >
      {payload.piece && <PieceView piece={payload.piece} />}
      <BordereauTable
        sheet={sheet}
        onChange={(next) => onChange?.(next)}
        mode="exercise"
        journals={payload.journals as JournalCode[] | undefined}
        suggestionsEnabled={suggestions}
        allowMultipleEntries={Boolean(payload.multi_entry)}
        showEntryHeader={payload.journal_required !== false || Boolean(payload.date_required)}
        locked={locked || disabled}
        lineStatuses={lineStatuses}
      />
    </div>
  );
};

import { useMemo, useState, type ReactNode } from 'react';
import { Button, Checkbox, Radio } from 'core-react/ui';
import { Alert } from '@/components/ui';
import { getErrorMessage } from '@/http/apiError';
import { savePriorLearning } from '@/services/profile.api';
import type { PriorDiploma, PriorLearningView } from '@/types/api';

interface Props {
  initial: PriorLearningView;
  onSaved: (view: PriorLearningView) => void | Promise<void>;
  submitLabel: string;
  /** Actions supplémentaires à gauche du bouton (ex. « Passer cette étape »). */
  extraActions?: ReactNode;
}

/**
 * Acquis de l'apprenant : diplôme comptable déjà obtenu (le diplôme est alors lisible en révision et compté
 * comme fait) et UE dispensées, pré-cochées selon le diplôme et ajustables. Un module acquis reste ouvert à la
 * relecture, sans entrer dans la progression ni dans le planning.
 */
export const PriorLearningForm = ({ initial, onSaved, submitLabel, extraActions }: Props) => {
  const [diploma, setDiploma] = useState<PriorDiploma>(initial.priorDiploma);
  const [units, setUnits] = useState<Set<string>>(() => new Set(initial.exemptedUnits));
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const current = initial.diplomas.find((d) => d.value === diploma);
  const acquired = useMemo(() => new Set(current?.acquiredTracks ?? []), [current]);

  // UE proposées : celles des diplômes non acquis, groupées par diplôme
  const groups = useMemo(() => {
    const byTrack = new Map<string, { title: string; units: PriorLearningView['units'] }>();
    for (const unit of initial.units) {
      if (acquired.has(unit.track)) continue;
      const group = byTrack.get(unit.track) ?? { title: unit.trackTitle, units: [] };
      group.units.push(unit);
      byTrack.set(unit.track, group);
    }
    return [...byTrack.entries()];
  }, [initial.units, acquired]);

  const chooseDiploma = (value: PriorDiploma) => {
    setDiploma(value);
    // Les dispenses officielles du diplôme choisi sont pré-cochées (ajustables ensuite)
    setUnits(new Set(initial.diplomas.find((d) => d.value === value)?.exemptedUnits ?? []));
  };

  const toggle = (slug: string) =>
    setUnits((prev) => {
      const next = new Set(prev);
      if (next.has(slug)) next.delete(slug);
      else next.add(slug);
      return next;
    });

  const submit = async () => {
    setSaving(true);
    setError(null);
    try {
      const visible = new Set(groups.flatMap(([, g]) => g.units.map((u) => u.slug)));
      await onSaved(await savePriorLearning(diploma, [...units].filter((slug) => visible.has(slug))));
    } catch (err) {
      setError(getErrorMessage(err, 'Acquis non enregistrés.'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="stack">
      {error && <Alert variant="danger">{error}</Alert>}
      <fieldset className="form-fieldset">
        <legend className="form-label">Diplôme comptable déjà obtenu</legend>
        <div className="stack stack-sm">
          {initial.diplomas.map((d) => (
            <label key={d.value} className={`track-choice${diploma === d.value ? ' is-active' : ''}`}>
              <Radio name="priorDiploma" value={d.value} checked={diploma === d.value} onChange={() => chooseDiploma(d.value)} />
              <span>
                <strong>{d.label}</strong>
                <span className="form-hint d-block">{d.description}</span>
              </span>
            </label>
          ))}
        </div>
      </fieldset>

      {acquired.size > 0 && (
        <Alert variant="info">
          Les diplômes acquis restent ouverts en lecture libre : vous pouvez relire tous leurs cours et fiches sans être bloqué, sans qu'ils entrent dans votre
          progression ni dans votre planning.
        </Alert>
      )}

      {groups.map(([track, group]) => (
        <fieldset key={track} className="form-fieldset">
          <legend className="form-label">UE dont vous êtes dispensé — {group.title}</legend>
          <div className="grid grid-2">
            {group.units.map((u) => (
              <label key={u.slug} className={`track-choice${units.has(u.slug) ? ' is-active' : ''}`}>
                <Checkbox checked={units.has(u.slug)} onChange={() => toggle(u.slug)} />
                <span>
                  <strong className="text-mono">{u.code}</strong> {u.title}
                </span>
              </label>
            ))}
          </div>
        </fieldset>
      ))}

      <div className="row row-end">
        {extraActions}
        <Button $loading={saving} disabled={saving} onClick={() => void submit()}>
          {submitLabel}
        </Button>
      </div>
    </div>
  );
};

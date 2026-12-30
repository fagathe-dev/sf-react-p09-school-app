import { useState } from 'react';
import { EmptyState } from 'core-react/ui';
import { CustomSelect, type SelectOption } from '@/components/CustomSelect';
import { ICON_NAMES, trackIcon } from '@/components/iconNames';
import { MementoCard } from '@/components/MementoDrawer';
import { PageError, PageHeader, Spinner } from '@/components/ui';
import { useAsync } from '@/hooks/useAsync';
import { fetchMementos } from '@/services/referentiel.api';
import { useTracksStore } from '@/stores/tracks.store';

/** Mémentos & antisèches (SQL, Pandas, DAX, VBA, Scrum, BPMN, statistiques) filtrables par étiquette et parcours. */
export const MementosPage = () => {
  const tracks = useTracksStore((s) => s.tracks);
  const [track, setTrack] = useState('');
  const [tag, setTag] = useState<string | null>(null);
  const all = useAsync(() => fetchMementos(), []);
  const boards = useAsync(() => fetchMementos({ tag, track: track || null }), [tag, track]);

  const tags = [...new Set((all.data ?? []).flatMap((b) => b.tags))].sort((a, b) => a.localeCompare(b, 'fr'));
  const trackOptions: SelectOption[] = [{ value: '', label: 'Tous les parcours', icon: 'layers' }, ...tracks.map((t) => ({ value: t.slug, label: t.title, icon: trackIcon(t.icon) }))];

  return (
    <>
      <PageHeader eyebrow="Ressources" title="Mémentos & antisèches" lead="Syntaxes, formules et check-lists à garder sous la main : copiez les extraits dans vos propres outils." />

      <div className="row row-between mb-2">
        <div className="nav-pills" role="group" aria-label="Filtrer par étiquette">
          <button type="button" className={`nav-pill${tag === null ? ' active' : ''}`} aria-pressed={tag === null} onClick={() => setTag(null)}>
            Toutes les étiquettes
          </button>
          {tags.map((t) => (
            <button key={t} type="button" className={`nav-pill${tag === t ? ' active' : ''}`} aria-pressed={tag === t} onClick={() => setTag(t === tag ? null : t)}>
              {t}
            </button>
          ))}
        </div>
        <div className="row">
          <span id="mementos-track-label" className="text-small text-muted">
            Parcours
          </span>
          <CustomSelect aria-labelledby="mementos-track-label" value={track} options={trackOptions} onChange={setTrack} inline align="end" />
        </div>
      </div>

      {boards.loading && !boards.data && <Spinner label="Chargement des mémentos…" />}
      {boards.error && <PageError message={boards.error} onRetry={boards.reload} />}
      {boards.data && boards.data.length === 0 && <EmptyState icon={ICON_NAMES.memo} title="Aucun mémento pour ces filtres." />}
      {/* Cartes horizontales empilées sur toute la largeur ; les blocs d'une planche se répartissent en colonnes. */}
      <div className="card-list">
        {boards.data?.map((b) => (
          <MementoCard key={b.slug} board={b} />
        ))}
      </div>
    </>
  );
};

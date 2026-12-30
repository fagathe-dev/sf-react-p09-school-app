import { useDebouncedValue } from 'core-react';
import { Badge, Card, EmptyState, Input } from 'core-react/ui';
import { useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { Icon } from '@/components/Icon';
import { ICON_NAMES } from '@/components/iconNames';
import { RichText } from '@/components/RichText';
import { PageError, PageHeader, Spinner } from '@/components/ui';
import { useGlossaryStore } from '@/stores/glossary.store';
import { useTracksStore } from '@/stores/tracks.store';
import { plainText, searchKey } from '@/utils/format';

/**
 * Glossaire Data & Digital : définition simple, définition technique, exemple et confusion fréquente.
 * Filtres : parcours (modules qu'il suit) ; recherche plein texte locale.
 */
export const GlossaryPage = () => {
  const { terms, status, load } = useGlossaryStore();
  const tracks = useTracksStore((s) => s.tracks);
  const loadTracks = useTracksStore((s) => s.load);
  const [track, setTrack] = useState<string | null>(null);
  const [query, setQuery] = useState('');
  const debounced = useDebouncedValue(query, 200);

  useEffect(() => {
    void load();
    void loadTracks();
  }, [load, loadTracks]);

  const sorted = useMemo(() => [...terms].sort((a, b) => plainText(a.term).localeCompare(plainText(b.term), 'fr')), [terms]);

  const filtered = useMemo(() => {
    const q = searchKey(debounced.trim());
    return sorted.filter(
      (t) =>
        (!track || (t.module?.tracks.includes(track) ?? false)) &&
        (!q || searchKey(`${t.term} ${t.englishTerm ?? ''} ${t.simpleDefinition}`).includes(q)),
    );
  }, [sorted, track, debounced]);

  if (status === 'loading' || status === 'idle') return <Spinner label="Chargement du glossaire…" />;
  if (status === 'error') return <PageError message="Glossaire indisponible." />;

  const filteredOut = filtered.length !== terms.length;

  return (
    <>
      <PageHeader eyebrow="Ressources" title="Glossaire" lead={`${terms.length} termes : data, gestion de projet, comptabilité, fiscalité, droit, finance…`} />

      <div className="stack mb-2">
        <label className="search-box">
          <Icon name="search" size={16} />
          <span className="visually-hidden">Rechercher un terme</span>
          <Input type="search" placeholder="Rechercher un terme, un anglicisme…" value={query} onChange={(e) => setQuery(e.target.value)} />
        </label>

        {tracks.length > 0 && (
          <div className="nav-pills" role="group" aria-label="Filtrer par parcours">
            <button type="button" className={`nav-pill${track === null ? ' active' : ''}`} aria-pressed={track === null} onClick={() => setTrack(null)}>
              Tous les parcours
            </button>
            {tracks.map((t) => (
              <button
                key={t.slug}
                type="button"
                className={`nav-pill${track === t.slug ? ' active' : ''}`}
                aria-pressed={track === t.slug}
                onClick={() => setTrack(t.slug === track ? null : t.slug)}
              >
                {t.title}
              </button>
            ))}
          </div>
        )}

        {filteredOut && (
          <span className="text-small text-muted" aria-live="polite">
            {filtered.length} terme{filtered.length > 1 ? 's' : ''} affiché{filtered.length > 1 ? 's' : ''}
          </span>
        )}
      </div>

      {filtered.length === 0 && <EmptyState icon={ICON_NAMES.glossary} title="Aucun terme ne correspond." description="Élargissez le parcours ou modifiez la recherche." />}
      {/* Cartes horizontales empilées sur toute la largeur : le terme à gauche, les définitions à droite. */}
      <div className="card-list">
        {filtered.map((t) => (
          <Card as="article" key={t.slug} id={t.slug} className="card glossary-entry">
            <Card.Body className="glossary-entry-body">
              <div className="glossary-entry-head">
                <h2 className="glossary-term mb-0">
                  <RichText text={t.term} />
                </h2>
                {t.englishTerm && <span className="glossary-en">{plainText(t.englishTerm)}</span>}
                {t.module && (
                  <Link to={`/modules/${t.module.slug}`} className="glossary-module" title={plainText(t.module.title)}>
                    <Badge $variant="primary" className="text-mono">
                      {t.module.code}
                    </Badge>
                  </Link>
                )}
              </div>
              <div className="stack stack-sm">
                <RichText as="div" text={t.simpleDefinition} />
                {t.technicalDefinition && (
                  <div className="text-small">
                    <strong>Définition technique : </strong>
                    <RichText text={t.technicalDefinition} />
                  </div>
                )}
                {t.example && (
                  <div className="text-small text-muted">
                    <strong>Exemple : </strong>
                    <RichText text={t.example} />
                  </div>
                )}
                {t.confusionNote && (
                  <div className="callout callout-warning text-small">
                    <RichText text={t.confusionNote} />
                  </div>
                )}
              </div>
            </Card.Body>
          </Card>
        ))}
      </div>
    </>
  );
};

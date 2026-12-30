import { useDebouncedValue } from 'core-react';
import { useEffect, useState, type ReactNode } from 'react';
import { Badge, Button, Card, EmptyState, Input } from 'core-react/ui';
import { Link, useSearchParams } from 'react-router-dom';
import { Icon } from '@/components/Icon';
import { ICON_NAMES } from '@/components/iconNames';
import { RichText } from '@/components/RichText';
import { PageError, PageHeader, Spinner } from '@/components/ui';
import { getErrorMessage } from '@/http/apiError';
import { searchCatalog } from '@/services/referentiel.api';
import { useDrawerStore } from '@/stores/drawer.store';
import type { SearchResults } from '@/types/api';
import { plainText } from '@/utils/format';

/** Groupe de résultats : carte horizontale pleine largeur, résultats répartis en colonnes. */
const ResultGroup = ({ title, count, children }: { title: string; count: number; children: ReactNode }) => (
  <Card as="section" className="card search-group">
    <Card.Header>
      <Card.Title as="h2">{title}</Card.Title>
      <Badge $variant="neutral" $pill>
        {count}
      </Badge>
    </Card.Header>
    <Card.Body className="search-items">{children}</Card.Body>
  </Card>
);

/** Recherche plein texte (MATCH … AGAINST côté API) : parcours, modules, chapitres, glossaire, mémentos. */
export const SearchPage = () => {
  const [params, setParams] = useSearchParams();
  const [query, setQuery] = useState(params.get('q') ?? '');
  const debounced = useDebouncedValue(query.trim(), 300);
  // Réponse rattachée à la requête qu'elle sert : chargement et résultats périmés s'en déduisent.
  const [answer, setAnswer] = useState<{ q: string; data: SearchResults | null; error: string | null } | null>(null);
  const openTerm = useDrawerStore((s) => s.openTerm);
  const openMementos = useDrawerStore((s) => s.openMementos);

  useEffect(() => {
    setParams(debounced ? { q: debounced } : {}, { replace: true });
    if (debounced.length < 2) return;
    let active = true;
    searchCatalog(debounced)
      .then((data) => active && setAnswer({ q: debounced, data, error: null }))
      .catch((err: unknown) => active && setAnswer({ q: debounced, data: null, error: getErrorMessage(err, 'Recherche indisponible.') }));
    return () => {
      active = false;
    };
  }, [debounced, setParams]);

  const searching = debounced.length >= 2;
  const current = searching && answer?.q === debounced ? answer : null;
  const loading = searching && !current;
  const results = current?.data ?? null;
  const error = current?.error ?? null;
  const r = results?.results;
  const total = r ? r.tracks.length + r.modules.length + r.courses.length + r.glossary.length + r.mementos.length : 0;

  return (
    <>
      <PageHeader eyebrow="Ressources" title="Recherche" />
      <label className="search-box mb-2 d-block">
        <Icon name="search" size={16} />
        <span className="visually-hidden">Rechercher</span>
        <Input type="search" autoFocus placeholder="Jointure, KPI, Scrum, DAX, BPMN…" value={query} onChange={(e) => setQuery(e.target.value)} />
      </label>

      {loading && <Spinner />}
      {error && <PageError message={error} />}
      {!loading && r && total === 0 && <EmptyState icon={ICON_NAMES.search} title={`Aucun résultat pour « ${results?.query ?? ''} ».`} />}

      {/* Cartes horizontales empilées sur toute la largeur, une par type de résultat. */}
      {r && total > 0 && (
        <div className="card-list">
          {r.courses.length > 0 && (
            <ResultGroup title="Chapitres" count={r.courses.length}>
              {r.courses.map((c) => (
                <Link key={c.slug} to={`/cours/${c.slug}`} className="search-item">
                  <span className="text-mono text-small">{c.code}</span> <RichText text={c.title} />
                </Link>
              ))}
            </ResultGroup>
          )}
          {r.modules.length > 0 && (
            <ResultGroup title="Modules" count={r.modules.length}>
              {r.modules.map((m) => (
                <Link key={m.slug} to={`/modules/${m.slug}`} className="search-item">
                  <span className="text-mono text-small">{m.code}</span> <RichText text={m.title} /> <span className="text-muted text-small">· {m.domain}</span>
                </Link>
              ))}
            </ResultGroup>
          )}
          {r.glossary.length > 0 && (
            <ResultGroup title="Glossaire" count={r.glossary.length}>
              {r.glossary.map((g) => (
                <div key={g.slug} className="search-item">
                  <button type="button" className="term-link" onClick={() => openTerm(g.slug)}>
                    {plainText(g.term)}
                  </button>
                  <div className="text-small text-muted">
                    <RichText text={g.simpleDefinition} />
                  </div>
                </div>
              ))}
            </ResultGroup>
          )}
          {r.mementos.length > 0 && (
            <ResultGroup title="Mémentos" count={r.mementos.length}>
              {r.mementos.map((m) => (
                <Button key={m.slug} $variant="ghost" className="search-item" onClick={() => openMementos({ tag: m.tags[0] ?? null })}>
                  <Icon name="memo" size={14} /> <RichText text={m.title} />
                </Button>
              ))}
            </ResultGroup>
          )}
          {r.tracks.length > 0 && (
            <ResultGroup title="Parcours" count={r.tracks.length}>
              {r.tracks.map((t) => (
                <Link key={t.slug} to={`/parcours/${t.slug}`} className="search-item">
                  {t.title} <span className="text-muted text-small">· {t.level}</span>
                </Link>
              ))}
            </ResultGroup>
          )}
        </div>
      )}
    </>
  );
};

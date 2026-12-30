import { Badge, Button, Card } from 'core-react/ui';
import { Link, useParams } from 'react-router-dom';
import { ChapterList } from '@/components/ChapterList';
import { Icon } from '@/components/Icon';
import { RichText } from '@/components/RichText';
import { PageError, PageHeader, ProgressBar, Spinner } from '@/components/ui';
import { useAsync } from '@/hooks/useAsync';
import { fetchModule } from '@/services/learning.api';
import { useDrawerStore } from '@/stores/drawer.store';
import { useTracksStore } from '@/stores/tracks.store';

export const ModulePage = () => {
  const { slug = '' } = useParams();
  const version = useTracksStore((s) => s.version);
  const openMementos = useDrawerStore((s) => s.openMementos);
  const { data: mod, error, loading, reload } = useAsync(() => fetchModule(slug), [slug, version]);

  if (loading && !mod) return <Spinner label="Chargement du module…" />;
  if (error || !mod) return <PageError message={error ?? 'Module introuvable.'} onRetry={reload} />;

  return (
    <>
      <PageHeader
        crumbs={
          <>
            <Link to="/parcours">Parcours</Link>
            {mod.tracks?.[0] && (
              <>
                <span className="breadcrumb-sep">/</span>
                <Link to={`/parcours/${mod.tracks[0].slug}`}>{mod.tracks[0].title}</Link>
              </>
            )}
            <span className="breadcrumb-sep">/</span>
            <span>{mod.code}</span>
          </>
        }
        eyebrow={`${mod.code} · ${mod.domain} · ${mod.level}`}
        title={<RichText text={mod.title} />}
        actions={
          <>
            <Button $variant="outline" onClick={() => openMementos({ module: mod.slug })}>
              <Icon name="memo" size={16} /> Mémentos du module
            </Button>
            {mod.next && (
              <Button href={`/cours/${mod.next.slug}`} $variant="tertiary">
                <Icon name="play" size={16} /> Continuer
              </Button>
            )}
          </>
        }
      />

      <div className="grid grid-2 mb-2">
        <Card className="card">
          <Card.Body className="stack stack-sm">
            <RichText as="div" text={mod.description} />
            {mod.tracks && mod.tracks.length > 0 && (
              <div className="row text-small">
                <span className="text-muted">Parcours :</span>
                {mod.tracks.map((t) => (
                  <Link key={t.slug} to={`/parcours/${t.slug}`} className="badge-link">
                    <Badge $variant="primary" $pill>
                      {t.title}
                    </Badge>
                  </Link>
                ))}
              </div>
            )}
          </Card.Body>
        </Card>
        <Card className="card">
          <Card.Body className="stack stack-sm">
            <ProgressBar value={mod.validatedCount} max={mod.courseCount} label="Chapitres validés" tone="success" />
            {mod.tools.length > 0 && (
              <div className="tool-list">
                {mod.tools.map((tool) => (
                  <span key={tool} className="tool-chip">
                    <Icon name="tool" size={12} /> {tool}
                  </span>
                ))}
              </div>
            )}
            {mod.tags.length > 0 && (
              <div className="row">
                {mod.tags.map((tag) => (
                  <button key={tag} type="button" className="badge-link" onClick={() => openMementos({ tag })} title={`Mémentos « ${tag} »`}>
                    <Badge $variant="neutral" $pill>
                      {tag}
                    </Badge>
                  </button>
                ))}
              </div>
            )}
          </Card.Body>
        </Card>
      </div>

      <Card as="section" className="card">
        <Card.Header className="card-header-wrap">
          <Card.Title as="h2">Chapitres</Card.Title>
          <span className="text-small text-muted">Chaque chapitre se débloque quand le précédent est validé (75 % au quiz d'audit).</span>
        </Card.Header>
        <ChapterList chapters={mod.courses} />
      </Card>
    </>
  );
};

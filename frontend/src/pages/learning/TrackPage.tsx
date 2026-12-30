import { Badge, Button, Card, EmptyState } from 'core-react/ui';
import { Link, useParams } from 'react-router-dom';
import { ChapterList } from '@/components/ChapterList';
import { RichText } from '@/components/RichText';
import { Icon } from '@/components/Icon';
import { ICON_NAMES, trackIcon } from '@/components/iconNames';
import { Alert, PageError, PageHeader, ProgressBar, Spinner } from '@/components/ui';
import { useAsync } from '@/hooks/useAsync';
import { fetchTrack } from '@/services/learning.api';
import { useDrawerStore } from '@/stores/drawer.store';
import { TRACK_CODES, useTracksStore } from '@/stores/tracks.store';

/** Détail d'un parcours : modules dans l'ordre, chapitres et verrous séquentiels. */
export const TrackPage = () => {
  const { slug = '' } = useParams();
  const version = useTracksStore((s) => s.version);
  const openMementos = useDrawerStore((s) => s.openMementos);
  const { data: track, error, loading, reload } = useAsync(() => fetchTrack(slug), [slug, version]);

  if (loading && !track) return <Spinner label="Chargement du parcours…" />;
  if (error || !track) return <PageError message={error ?? 'Parcours introuvable.'} onRetry={reload} />;

  return (
    <>
      <PageHeader
        crumbs={
          <>
            <Link to="/parcours">Parcours</Link>
            <span className="breadcrumb-sep">/</span>
            <span>{track.title}</span>
          </>
        }
        eyebrow={
          <span className="row">
            <Icon name={trackIcon(track.icon)} size={16} /> <span className="text-mono">{TRACK_CODES[track.slug] ?? '—'}</span> · {track.level}
          </span>
        }
        title={track.title}
        lead={track.description}
        actions={
          <>
            <Button $variant="outline" onClick={() => openMementos({ track: track.slug })}>
              <Icon name="memo" size={16} /> Mémentos du parcours
            </Button>
            {track.next && (
              <Button href={`/cours/${track.next.slug}`} $variant="tertiary">
                <Icon name="play" size={16} /> Prochain chapitre
              </Button>
            )}
          </>
        }
      />

      {track.isLocked && track.prerequisite && (
        <Alert variant="warning" title="Parcours verrouillé">
          Ce diplôme s'ouvre une fois « <Link to={`/parcours/${track.prerequisite.slug}`}>{track.prerequisite.title}</Link> » terminé, ou déclaré acquis dans{' '}
          <Link to="/profil#acquis">vos acquis</Link>.
        </Alert>
      )}
      {track.isAcquired ? (
        <Alert variant="success" title="Diplôme acquis">
          Tous les cours et fiches restent ouverts en relecture, sans quiz obligatoire ni planning.
        </Alert>
      ) : (
        <Card className="card mb-2">
          <Card.Body>
            <ProgressBar
              value={track.stats.validatedCourses}
              max={track.stats.totalCourses}
              label={`Chapitres validés sur le parcours${track.stats.exemptModules > 0 ? ` · ${track.stats.exemptModules} module(s) dispensé(s)` : ''}`}
              tone="success"
            />
          </Card.Body>
        </Card>
      )}

      <div className="stack">
        {track.modules.map((m) => (
          <Card as="section" key={m.slug} className={`card module-card${m.isValidated ? ' is-validated' : ''}${m.isOptional ? ' is-optional' : ''}`}>
            <Card.Body>
              <div className="module-head">
                <span className="module-position">{m.position}</span>
                <div className="flex-1 stack stack-sm">
                  <div className="row row-between">
                    <h2 className="mb-0">
                      <Link to={`/modules/${m.slug}`}><RichText text={m.title} /></Link>
                    </h2>
                    <span className="row">
                      {m.isOptional && <Badge $variant="info">Optionnel</Badge>}
                      {m.isValidated && <Badge $variant="success">Validé</Badge>}
                      {m.isExempt && !m.isValidated && <Badge $variant="success">{track.isAcquired ? 'Acquis' : 'Dispensé'}</Badge>}
                      {!m.isAvailable && <Badge $variant="neutral">Verrouillé</Badge>}
                    </span>
                  </div>
                  <span className="text-small text-muted">
                    <span className="text-mono">{m.code}</span> · {m.unit ? m.unit.title : m.domain}
                    {m.estimatedHours ? ` · ${m.estimatedHours} h` : ''}
                  </span>
                  <ProgressBar value={m.validatedCount} max={m.courseCount} />
                </div>
              </div>
            </Card.Body>
            <ChapterList chapters={m.courses} />
          </Card>
        ))}
        {track.modules.length === 0 && <EmptyState icon={ICON_NAMES.layers} title="Aucun module publié pour ce parcours pour l'instant." />}
      </div>
    </>
  );
};

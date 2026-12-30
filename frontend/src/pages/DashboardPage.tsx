import { Badge, Button, Card, EmptyState, StatCard } from 'core-react/ui';
import { Link } from 'react-router-dom';
import { RichText } from '@/components/RichText';
import { Icon } from '@/components/Icon';
import { ICON_NAMES, trackIcon } from '@/components/iconNames';
import { PageError, PageHeader, ProgressBar, Spinner } from '@/components/ui';
import { useAsync } from '@/hooks/useAsync';
import { fetchTrack } from '@/services/learning.api';
import { fetchPlanning } from '@/services/profile.api';
import { useAuthStore } from '@/stores/auth.store';
import { TRACK_CODES, useTracksStore } from '@/stores/tracks.store';
import { formatDate, plainText } from '@/utils/format';
import { KIND_CLASS } from './planning/calendar';

const isoDay = (d: Date) => d.toISOString().slice(0, 10);

/** Tableau de bord : parcours actif, progression par module, prochain chapitre et prochaines sessions. */
export const DashboardPage = () => {
  const user = useAuthStore((s) => s.user);
  const { activeTrack, version, tracks, status } = useTracksStore();
  const track = useAsync(() => (activeTrack ? fetchTrack(activeTrack) : Promise.resolve(null)), [activeTrack, version]);
  const planning = useAsync(() => {
    const from = new Date();
    const to = new Date(Date.now() + 7 * 86_400_000);
    return fetchPlanning(isoDay(from), isoDay(to));
  }, [version]);

  const firstName = user?.displayName.split(' ')[0] ?? '';
  const upcoming = (planning.data?.sessions ?? []).filter((s) => s.status === 'planned' && new Date(s.endsAt) > new Date()).slice(0, 4);
  const enrolled = tracks.filter((t) => t.isEnrolled);

  return (
    <>
      <PageHeader eyebrow="Tableau de bord" title={`Bonjour ${firstName}`} lead="Votre parcours, chapitre après chapitre." />

      {status === 'ready' && !activeTrack && (
        <EmptyState
          icon={ICON_NAMES.route}
          title="Vous ne suivez encore aucun parcours."
          action={
            <Button href="/parcours" $size="lg">
              Choisir un parcours
            </Button>
          }
        />
      )}

      {activeTrack && track.loading && <Spinner label="Chargement du parcours…" />}
      {track.error && <PageError message={track.error} onRetry={track.reload} />}

      {track.data && (
        <div className="stack stack-lg">
          <div className="grid">
            <Card className="card card-dark">
              <Card.Body className="stack stack-sm">
                <span className="row">
                  <Icon name={trackIcon(track.data.icon)} size={20} />
                  <Badge $variant="neutral" className="text-mono">
                    {TRACK_CODES[track.data.slug] ?? '—'}
                  </Badge>
                  <span className="text-small">{track.data.level}</span>
                </span>
                <h2 className="mb-0">{track.data.title}</h2>
                <ProgressBar value={track.data.stats.validatedCourses} max={track.data.stats.totalCourses} label="Chapitres validés" tone="success" />
              </Card.Body>
            </Card>
            <StatCard
              label="Modules validés"
              value={`${track.data.stats.validatedModules}/${track.data.stats.mandatoryModules}`}
              icon={ICON_NAMES.layers}
              trend={track.data.stats.optionalModules > 0 ? `+${track.data.stats.optionalModules} optionnel${track.data.stats.optionalModules > 1 ? 's' : ''}` : undefined}
              trendVariant="info"
            />
            <Card className="card card-accent">
              <Card.Body className="stack stack-sm">
                <span className="stat-label">Prochain chapitre</span>
                {track.data.next ? (
                  <>
                    <strong><RichText text={track.data.next.title} /></strong>
                    <span className="text-small text-muted">
                      <span className="text-mono">{track.data.next.code}</span> · <RichText text={track.data.next.moduleTitle} />
                    </span>
                    <Button href={`/cours/${track.data.next.slug}`} $variant="tertiary">
                      <Icon name="play" size={14} /> Reprendre
                    </Button>
                  </>
                ) : (
                  <span className="text-success fw-semibold">
                    <Icon name="checkCircle" size={16} /> Parcours terminé, bravo !
                  </span>
                )}
              </Card.Body>
            </Card>
          </div>

          <div className="grid grid-2">
            <Card as="section" className="card">
              <Card.Header>
                <Card.Title as="h2">Progression par module</Card.Title>
                <Link to={`/parcours/${track.data.slug}`} className="text-small">
                  Voir le parcours
                </Link>
              </Card.Header>
              <Card.Body className="stack">
                {track.data.modules.map((m) => (
                  <Link key={m.slug} to={`/modules/${m.slug}`} className="d-block">
                    <ProgressBar value={m.validatedCount} max={m.courseCount} label={`${m.code} — ${plainText(m.title)}${m.isOptional ? ' (optionnel)' : ''}`} />
                  </Link>
                ))}
                {track.data.modules.length === 0 && <p className="text-muted mb-0">Aucun module publié pour ce parcours.</p>}
              </Card.Body>
            </Card>

            <Card as="section" className="card">
              <Card.Header>
                <Card.Title as="h2">Prochaines sessions</Card.Title>
                <Link to="/planning" className="text-small">
                  Planning
                </Link>
              </Card.Header>
              <Card.Body className="stack stack-sm">
                {planning.loading && <Spinner />}
                {!planning.loading && upcoming.length === 0 && (
                  <p className="text-muted mb-0">Aucune session planifiée cette semaine : renseignez vos disponibilités dans votre profil.</p>
                )}
                {upcoming.map((s) => (
                  <Link key={s.id} to={`/cours/${s.course.slug}${s.kind === 'study' ? '' : '?tab=quiz'}`} className={`session ${KIND_CLASS[s.kind]}`}>
                    <span className="session-time">{formatDate(s.startsAt, { weekday: 'short', hour: '2-digit', minute: '2-digit' })}</span>
                    <span className="flex-1">
                      <strong className="d-block"><RichText text={s.course.title} /></strong>
                      <span className="text-small text-muted">{s.kindLabel}</span>
                    </span>
                  </Link>
                ))}
              </Card.Body>
            </Card>
          </div>

          {enrolled.length > 1 && (
            <p className="text-small text-muted">
              Vous suivez {enrolled.length} parcours : utilisez le sélecteur en haut de page pour changer de parcours actif.
            </p>
          )}
        </div>
      )}
    </>
  );
};

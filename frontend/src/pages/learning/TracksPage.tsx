import { useState } from 'react';
import { Badge, Button, Card } from 'core-react/ui';
import { Icon } from '@/components/Icon';
import { trackIcon } from '@/components/iconNames';
import { Alert, PageError, PageHeader, ProgressBar, Spinner } from '@/components/ui';
import { getErrorMessage } from '@/http/apiError';
import { TRACK_CODES, useTracksStore } from '@/stores/tracks.store';
import type { TrackCategory, TrackSummary } from '@/types/api';

/** Catalogue des parcours : métiers Data & Digital et diplômes comptables (BTS CG, DCG, DSCG). */
export const TracksPage = () => {
  const { tracks, activeTrack, status, error, load, switchTo } = useTracksStore();
  const [switchError, setSwitchError] = useState<string | null>(null);
  const [pending, setPending] = useState<string | null>(null);

  const activate = async (slug: string) => {
    setPending(slug);
    setSwitchError(null);
    try {
      await switchTo(slug);
    } catch (err) {
      setSwitchError(getErrorMessage(err, 'Parcours non changé.'));
    } finally {
      setPending(null);
    }
  };

  if (status === 'loading' && tracks.length === 0) return <Spinner label="Chargement des parcours…" />;
  if (status === 'error') return <PageError message={error ?? 'Parcours indisponibles.'} onRetry={() => void load(true)} />;

  return (
    <>
      <PageHeader eyebrow="Parcours" title="Parcours Data & Finance" lead="Suivez jusqu'à deux parcours en parallèle ; les modules communs ne sont validés qu'une fois." />
      {switchError && (
        <Alert variant="warning" onClose={() => setSwitchError(null)}>
          {switchError}
        </Alert>
      )}
      {!tracks.some((t) => t.isEnrolled) && (
        <Alert variant="info">Vous ne suivez encore aucun parcours : choisissez-en un (deux au maximum) pour lancer votre planning.</Alert>
      )}
      {CATEGORIES.map(({ value, title }) => {
        const group = tracks.filter((t) => t.category === value);
        if (group.length === 0) return null;
        return (
          <section key={value} className="mt-2">
            <h2 className="section-title">{title}</h2>
            <div className="grid grid-wide">
              {group.map((t) => (
                <TrackCard key={t.slug} track={t} isActive={t.slug === activeTrack} pending={pending} onActivate={(slug) => void activate(slug)} />
              ))}
            </div>
          </section>
        );
      })}
    </>
  );
};

const CATEGORIES: { value: TrackCategory; title: string }[] = [
  { value: 'data', title: 'Métiers de la data' },
  { value: 'compta', title: 'Comptabilité et finance' },
];

const TrackCard = ({ track: t, isActive, pending, onActivate }: { track: TrackSummary; isActive: boolean; pending: string | null; onActivate: (slug: string) => void }) => (
  <Card as="article" className={`card track-card${isActive ? ' is-active' : ''}${t.isLocked ? ' is-locked' : ''}`}>
    <Card.Body className="stack">
      <div className="row row-between">
        <span className="track-icon">
          <Icon name={trackIcon(t.icon)} size={22} />
        </span>
        <span className="row">
          <Badge $variant="neutral" className="text-mono">
            {TRACK_CODES[t.slug] ?? '—'}
          </Badge>
          {t.isAcquired && (
            <Badge $variant="success" $pill>
              Acquis
            </Badge>
          )}
          {t.isLocked && (
            <Badge $variant="neutral" $pill>
              <Icon name="lock" size={12} /> Verrouillé
            </Badge>
          )}
          {isActive ? (
            <Badge $variant="success" $pill>
              Actif
            </Badge>
          ) : (
            t.isEnrolled && (
              <Badge $variant="primary" $pill>
                Inscrit
              </Badge>
            )
          )}
        </span>
      </div>
      <div>
        <h2>{t.title}</h2>
        <p className="text-small text-muted mb-0">{t.description}</p>
      </div>
      <div className="tool-list">
        {t.tools.map((tool) => (
          <span key={tool} className="tool-chip">
            {tool}
          </span>
        ))}
      </div>
      {t.isAcquired ? (
        <p className="text-small text-muted mb-0">Diplôme acquis : tous les cours restent ouverts en relecture.</p>
      ) : (
        <ProgressBar
          value={t.stats.validatedCourses}
          max={t.stats.totalCourses}
          label={`${t.moduleCount} module(s) · ${t.level}${t.stats.exemptModules > 0 ? ` · ${t.stats.exemptModules} dispensé(s)` : ''}`}
        />
      )}
      {t.isLocked && t.prerequisite && <p className="text-small text-muted mb-0">S'ouvre une fois « {t.prerequisite.title} » terminé ou déclaré acquis dans votre profil.</p>}
    </Card.Body>
    <Card.Footer className="row row-between">
      <Button href={`/parcours/${t.slug}`} $variant="outline">
        {t.isAcquired ? 'Relire les cours' : 'Voir les modules'}
      </Button>
      {!isActive && !t.isLocked && !t.isAcquired && (
        <Button $loading={pending === t.slug} disabled={pending !== null} onClick={() => onActivate(t.slug)}>
          {t.isEnrolled ? 'Rendre actif' : 'Suivre ce parcours'}
        </Button>
      )}
    </Card.Footer>
  </Card>
);

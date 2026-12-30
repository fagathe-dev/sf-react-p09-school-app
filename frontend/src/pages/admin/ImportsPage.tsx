import { Badge, type BadgeVariant, Card, EmptyState } from 'core-react/ui';
import { ICON_NAMES } from '@/components/iconNames';
import { Collapse, PageError, PageHeader, Spinner } from '@/components/ui';
import { useAsync } from '@/hooks/useAsync';
import { fetchImportRuns } from '@/services/referentiel.api';
import type { ImportRun } from '@/types/api';
import { formatDate } from '@/utils/format';

const STATUS_BADGE: Record<string, BadgeVariant> = { success: 'success', failed: 'danger', partial: 'warning', running: 'primary' };

const statsSummary = (stats: ImportRun['stats']) =>
  Object.entries(stats)
    .map(([entity, counts]) => `${entity} ${Object.entries(counts).map(([k, v]) => `${k}:${v}`).join('/')}`)
    .join(' · ');

const IssueList = ({ issues }: { issues: ImportRun['errors'] }) => (
  <ul className="stack stack-sm mb-0">
    {issues.map((issue, i) => (
      <li key={i} className="text-small">
        <Badge $variant="neutral" className="text-mono">
          {issue.code}
        </Badge>{' '}
        {issue.message}
        {(issue.file || issue.slug) && <div className="text-xs text-mono text-muted">{[issue.file, issue.slug].filter(Boolean).join(' · ')}</div>}
      </li>
    ))}
  </ul>
);

/**
 * Historique des imports de contenu (commande `php bin/console app:content:sync`). L'import lui-même se lance en
 * ligne de commande : le LMS n'exécute rien.
 */
export const ImportsPage = () => {
  const { data, error, loading, reload } = useAsync(fetchImportRuns, []);

  if (loading && !data) return <Spinner label="Chargement de l'historique…" />;
  if (error || !data) return <PageError message={error ?? 'Historique indisponible.'} onRetry={reload} />;

  return (
    <>
      <PageHeader eyebrow="Administration" title="Imports de contenu" lead={<>Contenu synchronisé depuis le dossier <span className="inline-code">data/</span> par <span className="inline-code">app:content:sync</span>.</>} />
      {data.length === 0 && <EmptyState icon={ICON_NAMES.upload} title="Aucun import enregistré." />}
      <div className="stack">
        {data.map((run) => (
          <Card as="article" key={run.id} className="card">
            <Card.Header className="card-header-wrap">
              <Card.Title as="h2" className="text-mono">{formatDate(run.startedAt, { dateStyle: 'short', timeStyle: 'medium' })}</Card.Title>
              <span className="row">
                <Badge $variant="neutral" $pill>
                  {run.mode}
                </Badge>
                <Badge $variant={STATUS_BADGE[run.status] ?? 'neutral'} $pill>
                  {run.status}
                </Badge>
              </span>
            </Card.Header>
            <Card.Body className="stack stack-sm">
              <span className="text-small text-muted">
                Déclenché par {run.triggeredBy} · {run.errorCount} erreur(s) · {run.warningCount} avertissement(s)
              </span>
              <p className="text-mono text-small mb-0">{statsSummary(run.stats) || 'Aucune écriture.'}</p>
              {run.errors.length > 0 && (
                <Collapse title={`Erreurs (${run.errors.length})`} icon="alert">
                  <IssueList issues={run.errors} />
                </Collapse>
              )}
              {run.warnings.length > 0 && (
                <Collapse title={`Avertissements (${run.warnings.length})`} icon="info">
                  <IssueList issues={run.warnings} />
                </Collapse>
              )}
            </Card.Body>
          </Card>
        ))}
      </div>
    </>
  );
};

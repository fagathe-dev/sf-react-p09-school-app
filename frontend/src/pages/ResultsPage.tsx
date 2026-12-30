import { Badge, Card, EmptyState, StatCard, Table, Tbody, Td, Th, Thead, TRow } from 'core-react/ui';
import { Link } from 'react-router-dom';
import { ICON_NAMES } from '@/components/iconNames';
import { PageError, PageHeader, Spinner } from '@/components/ui';
import { useAsync } from '@/hooks/useAsync';
import { fetchResults } from '@/services/quiz.api';
import { RichText } from '@/components/RichText';
import { formatDate, formatPercent } from '@/utils/format';

/** Historique des quiz terminés, toutes tentatives confondues. */
export const ResultsPage = () => {
  const { data, error, loading, reload } = useAsync(fetchResults, []);

  if (loading && !data) return <Spinner label="Chargement des résultats…" />;
  if (error || !data) return <PageError message={error ?? 'Résultats indisponibles.'} onRetry={reload} />;

  const validations = data.filter((r) => r.mode === 'validation');
  const passed = validations.filter((r) => r.passed).length;
  const average = validations.length > 0 ? validations.reduce((sum, r) => sum + r.scorePercent, 0) / validations.length : null;

  return (
    <>
      <PageHeader eyebrow="Résultats" title="Mes résultats" lead="Quiz d'audit et entraînements terminés." />

      <div className="grid mb-2">
        <StatCard label="Tentatives d'audit" value={validations.length} icon={ICON_NAMES.target} />
        <StatCard label="Chapitres validés au quiz" value={passed} icon={ICON_NAMES.checkCircle} />
        <StatCard label="Score moyen (audit)" value={formatPercent(average)} icon={ICON_NAMES.chart} />
      </div>

      {data.length === 0 ? (
        <EmptyState icon={ICON_NAMES.target} title="Aucun quiz terminé pour l'instant." />
      ) : (
        <Card className="card">
          <div className="table-wrap table-wrap-flush">
            <Table $hoverable className="data-table">
              <Thead>
                <TRow>
                  <Th scope="col">Date</Th>
                  <Th scope="col">Chapitre</Th>
                  <Th scope="col">Module</Th>
                  <Th scope="col">Mode</Th>
                  <Th scope="col" $align="right">
                    Score
                  </Th>
                  <Th scope="col">Résultat</Th>
                </TRow>
              </Thead>
              <Tbody>
                {data.map((r) => (
                  <TRow key={r.id}>
                    <Td className="text-mono">{formatDate(r.completedAt, { dateStyle: 'short', timeStyle: 'short' })}</Td>
                    <Td>
                      <Link to={`/quiz/${r.id}`}>
                        <RichText text={r.course.title} />
                      </Link>
                      <div className="text-xs text-muted text-mono">{r.course.code}</div>
                    </Td>
                    <Td>
                      <RichText text={r.module.title} />
                    </Td>
                    <Td>{r.mode === 'validation' ? `Audit #${r.attemptNumber ?? '—'}` : 'Entraînement'}</Td>
                    <Td $align="right" className="cell-number">
                      {formatPercent(r.scorePercent)}
                    </Td>
                    <Td>
                      <Badge $variant={r.passed ? 'success' : 'danger'} $pill>
                        {r.passed ? 'Réussi' : 'Échoué'}
                      </Badge>
                    </Td>
                  </TRow>
                ))}
              </Tbody>
            </Table>
          </div>
        </Card>
      )}
    </>
  );
};

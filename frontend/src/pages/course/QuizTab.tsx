import { useState } from 'react';
import { Badge, Button, Card, EmptyState, StatCard, Table, Tbody, Td, Th, Thead, TRow } from 'core-react/ui';
import { Link, useNavigate } from 'react-router-dom';
import { ICON_NAMES } from '@/components/iconNames';
import { RichText } from '@/components/RichText';
import { Icon } from '@/components/Icon';
import { Alert } from '@/components/ui';
import { ApiError, getErrorMessage } from '@/http/apiError';
import { startAttempt } from '@/services/quiz.api';
import type { AttemptMode, CourseDetail } from '@/types/api';
import { formatDate, formatPercent } from '@/utils/format';

/**
 * Quiz d'audit : 75 % pour valider, 3 essais par cycle, carence de 24 h après 3 échecs puis relecture
 * approfondie. Aucune réponse n'est envoyée au navigateur avant la soumission.
 */
export const QuizTab = ({ course }: { course: CourseDetail }) => {
  const navigate = useNavigate();
  const [starting, setStarting] = useState<AttemptMode | null>(null);
  const [error, setError] = useState<{ message: string; attemptId?: string } | null>(null);
  const { quiz, progress } = course;

  if (!quiz) return <EmptyState icon={ICON_NAMES.target} title="Ce chapitre n'a pas de quiz d'audit." />;

  const validated = progress.access === 'validated';
  const cooldown = progress.access === 'cooldown';
  const deepReview = progress.access === 'deep_review_required' && !progress.deepReviewDone;
  const attemptsLeft = Math.max(0, quiz.maxAttempts - progress.attemptsInCycle);

  const start = async (mode: AttemptMode) => {
    setStarting(mode);
    setError(null);
    try {
      const attempt = await startAttempt(quiz.slug, mode);
      navigate(`/quiz/${attempt.id}`);
    } catch (err) {
      const attemptId = err instanceof ApiError && typeof err.extra.attemptId === 'string' ? err.extra.attemptId : undefined;
      setError({ message: getErrorMessage(err, 'Impossible de démarrer le quiz.'), attemptId });
      setStarting(null);
    }
  };

  return (
    <div className="stack">
      <Card as="section" className="card">
        <Card.Header>
          <Card.Title as="h2">
            <RichText text={quiz.title} />
          </Card.Title>
          {validated && (
            <Badge $variant="success" $pill>
              Chapitre validé
            </Badge>
          )}
        </Card.Header>
        <Card.Body className="stack">
          <div className="grid">
            <StatCard label="Questions" value={quiz.questionCount} icon={ICON_NAMES.glossary} />
            <StatCard label="Seuil de validation" value={`${quiz.passThresholdPercent} %`} icon={ICON_NAMES.target} />
            <StatCard label={`Essais restants (cycle ${progress.cycle})`} value={validated ? '—' : `${attemptsLeft}/${quiz.maxAttempts}`} icon={ICON_NAMES.refresh} />
            <StatCard label="Meilleur score" value={formatPercent(progress.bestScorePercent)} icon={ICON_NAMES.chart} />
          </div>
          <p className="text-small text-muted mb-0">
            Chaque question est chronométrée et doit être validée avant de passer à la suivante. Les corrections détaillées s'affichent à la fin de la
            tentative. Après {quiz.maxAttempts} échecs, une pause de {quiz.lockoutHours} h puis une relecture complète du cours et de la fiche sont exigées.
          </p>

          {cooldown && progress.cooldownUntil && (
            <Alert variant="warning">Pause de {quiz.lockoutHours} h en cours : nouvelle tentative possible le {formatDate(progress.cooldownUntil, { dateStyle: 'full', timeStyle: 'short' })}. Profitez-en pour relire le cours et la fiche de synthèse.</Alert>
          )}
          {deepReview && (
            <Alert variant="warning">
              Relecture approfondie requise : marquez le cours ({progress.courseReadAt ? 'fait' : 'à faire'}) puis la fiche de synthèse ({progress.synthesisReviewedAt ? 'fait' : 'à faire'}) comme relus pour ouvrir un nouveau cycle de {quiz.maxAttempts} essais.
            </Alert>
          )}
          {error && (
            <Alert variant="danger" onClose={() => setError(null)}>
              {error.message}
              {error.attemptId && (
                <>
                  {' '}
                  <Link to={`/quiz/${error.attemptId}`}>Reprendre la tentative en cours</Link>
                </>
              )}
            </Alert>
          )}

          <div className="row">
            {course.inProgressAttemptId ? (
              <Button href={`/quiz/${course.inProgressAttemptId}`} $size="lg">
                <Icon name="play" size={16} /> Reprendre la tentative en cours
              </Button>
            ) : (
              !validated && (
                <Button $size="lg" $loading={starting === 'validation'} disabled={starting !== null || cooldown || deepReview || attemptsLeft === 0} onClick={() => void start('validation')}>
                  <Icon name="target" size={16} /> Lancer le quiz d'audit
                </Button>
              )
            )}
            {validated && !course.inProgressAttemptId && (
              <Button $variant="outline" $size="lg" $loading={starting === 'practice'} disabled={starting !== null} onClick={() => void start('practice')}>
                <Icon name="refresh" size={16} /> Entraînement libre
              </Button>
            )}
          </div>
        </Card.Body>
      </Card>

      {course.attempts.length > 0 && (
        <Card as="section" className="card">
          <Card.Header>
            <Card.Title>Historique des tentatives</Card.Title>
          </Card.Header>
          <div className="table-wrap table-wrap-flush">
            <Table $dense $hoverable className="data-table is-numeric">
              <Thead>
                <TRow>
                  <Th scope="col">Essai</Th>
                  <Th scope="col">Mode</Th>
                  <Th scope="col">Terminé le</Th>
                  <Th scope="col" $align="right">
                    Score
                  </Th>
                  <Th scope="col">Résultat</Th>
                </TRow>
              </Thead>
              <Tbody>
                {course.attempts.map((a) => (
                  <TRow key={a.id}>
                    <Td>#{a.attemptNumber}</Td>
                    <Td>{a.mode === 'validation' ? 'Audit' : 'Entraînement'}</Td>
                    <Td>{formatDate(a.completedAt, { dateStyle: 'short', timeStyle: 'short' })}</Td>
                    <Td $align="right" className="cell-number">
                      {formatPercent(a.scorePercent)}
                    </Td>
                    <Td>
                      {a.completedAt ? (
                        <Link to={`/quiz/${a.id}`} className="badge-link">
                          <Badge $variant={a.passed ? 'success' : 'danger'} $pill>
                            {a.passed ? 'Réussi' : 'Échoué'}
                          </Badge>
                        </Link>
                      ) : (
                        <Badge $variant="primary" $pill>
                          En cours
                        </Badge>
                      )}
                    </Td>
                  </TRow>
                ))}
              </Tbody>
            </Table>
          </div>
        </Card>
      )}
    </div>
  );};

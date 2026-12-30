import { Badge, Button, Card } from 'core-react/ui';
import { CodeBlock } from '@/components/code/CodeBlock';
import { Icon } from '@/components/Icon';
import { lineStatusesFrom, sheetFromResponse } from '@/components/quiz/bordereau';
import { BordereauCorrection } from '@/components/quiz/BordereauCorrection';
import { BordereauExercise } from '@/components/quiz/BordereauExercise';
import { choiceBadge, choiceListClass } from '@/components/quiz/choices';
import { InteractiveTable } from '@/components/quiz/InteractiveTable';
import { RichText } from '@/components/RichText';
import { Alert } from '@/components/ui';
import { Callout } from '@/pages/course/CourseContent';
import type { AttemptResult, ResultQuestion } from '@/types/api';
import { formatDate, formatPercent } from '@/utils/format';

const responseLabel = (q: ResultQuestion): string => {
  if (!q.response) return q.isTimeout ? 'Temps écoulé, aucune réponse' : 'Aucune réponse';
  if (q.response.key !== undefined) {
    const choice = q.payload.choices?.find((c) => c.key === q.response?.key);
    return choice ? `${choice.key}. ${choice.label}` : q.response.key;
  }
  return `${q.response.value ?? ''}${q.payload.unit ? ` ${q.payload.unit}` : ''}`;
};

/** Bordereau corrigé : la feuille envoyée, verrouillée, lignes colorées ; bilan, diagnostics et corrigé si révélé. */
const BordereauResult = ({ q, revealed }: { q: ResultQuestion; revealed: boolean }) => {
  const sheet = sheetFromResponse(q.response);
  const details = Array.isArray(q.details) ? {} : (q.details ?? {});
  return (
    <>
      {sheet.entries.length > 0 ? (
        <BordereauExercise payload={q.payload} sheet={sheet} lineStatuses={lineStatusesFrom(sheet, details)} />
      ) : (
        <p className="mb-0 text-muted">{q.isTimeout ? 'Temps écoulé, aucune réponse' : 'Aucune réponse'}</p>
      )}
      <BordereauCorrection details={details} diagnostics={q.diagnostics} correction={revealed ? q.correction : undefined} />
    </>
  );
};

const ResultQuestionCard = ({ q, revealed }: { q: ResultQuestion; revealed: boolean }) => (
  <Card as="article" className={`card result-question ${q.isCorrect ? 'is-correct' : 'is-wrong'}`}>
    <Card.Body className="stack stack-sm">
      <div className="row row-between">
        <span className="text-small text-muted">
          <span className="text-mono">Q{q.position}</span> · {q.typeLabel}
          {q.notionTested ? ` · ${q.notionTested}` : ''}
        </span>
        <Badge $variant={q.isCorrect ? 'success' : 'danger'} $pill>
          <Icon name={q.isCorrect ? 'check' : 'close'} size={12} /> {q.isCorrect ? 'Correct' : q.isTimeout ? 'Temps écoulé' : 'Incorrect'}
        </Badge>
      </div>
      <RichText as="div" text={q.prompt} />
      {q.payload.code_snippet && <CodeBlock language={q.payload.code_snippet.language} code={q.payload.code_snippet.code} compact />}

      {q.type === 'bordereau' ? (
        <BordereauResult q={q} revealed={revealed} />
      ) : q.type === 'tableau_interactif' ? (
        // Statut de chaque cellule toujours affiché ; valeurs attendues seulement si le corrigé est révélé
        <InteractiveTable
          payload={q.payload}
          cells={q.response?.cells ?? {}}
          statuses={(!Array.isArray(q.details) && q.details?.cells) || {}}
          correction={revealed ? q.correction?.cells : undefined}
        />
      ) : revealed && q.payload.choices ? (
        <div className={choiceListClass(q.type)}>
          {q.payload.choices.map((c) => {
            const isAnswer = c.key === q.correction?.answerKey;
            const isPicked = c.key === q.response?.key;
            const state = isAnswer ? ' is-correct' : isPicked ? ' is-wrong' : '';
            return (
              <div key={c.key} className={`choice${state}`}>
                <span className="choice-key" aria-hidden="true">
                  {choiceBadge(c.key)}
                </span>
                <span className="flex-1">
                  <RichText text={c.label} />
                </span>
                {isPicked && (
                  <Badge $variant="neutral" $pill>
                    Votre réponse
                  </Badge>
                )}
              </div>
            );
          })}
        </div>
      ) : (
        <p className="mb-0">
          <span className="text-muted">Votre réponse : </span>
          <span className="text-mono">{responseLabel(q)}</span>
        </p>
      )}

      {revealed && q.correction?.expected !== undefined && q.correction.expected !== null && (
        <p className="mb-0">
          <span className="text-muted">Valeur attendue : </span>
          <span className="text-mono fw-semibold">
            {q.correction.expected}
            {q.correction.unit ? ` ${q.correction.unit}` : ''}
          </span>
          {q.correction.tolerance ? <span className="text-small text-muted"> (tolérance ± {q.correction.tolerance})</span> : null}
        </p>
      )}
      {q.type !== 'bordereau' && q.diagnostics.map((d, i) => d.message && <Alert key={i} variant="warning">{d.message}</Alert>)}
      {revealed && q.explanation && (
        <Callout tone="success" icon="bulb" title="Explication">
          <RichText as="div" text={q.explanation} />
        </Callout>
      )}
      {revealed && !q.isCorrect && q.distractorExplanation && (
        <Callout tone="warning" icon="alert" title="Pourquoi ce piège">
          <RichText as="div" text={q.distractorExplanation} />
        </Callout>
      )}
    </Card.Body>
  </Card>
);

/** Résultat d'une tentative : score, conséquences sur la progression et corrections détaillées. */
export const ResultView = ({ result, onRetryPractice }: { result: AttemptResult; onRetryPractice?: () => void }) => {
  const progress = result.progress;
  return (
    <div className="stack">
      <div className={`result-hero${result.passed ? ' is-passed' : ''}`}>
        <span className="result-score">{formatPercent(result.scorePercent)}</span>
        <div className="flex-1">
          <h2>{result.passed ? 'Chapitre validé' : result.mode === 'practice' ? 'Entraînement terminé' : 'Seuil non atteint'}</h2>
          <span className="text-small">
            <RichText text={result.course.title} /> · <span className="text-mono">{result.scorePoints}/{result.maxPoints} pts</span> · seuil {result.passThresholdPercent} %
            {result.isTest ? ' · tentative de recette (non enregistrée)' : ''}
          </span>
        </div>
      </div>

      {result.mode === 'validation' && !result.passed && progress && (
        <Alert variant={progress.cooldownUntil ? 'warning' : 'info'}>
          {progress.cooldownUntil
            ? `Troisième échec du cycle : pause jusqu'au ${formatDate(progress.cooldownUntil, { dateStyle: 'full', timeStyle: 'short' })}, puis relecture complète du cours et de la fiche de synthèse.`
            : `Essai ${progress.attemptsInCycle}/${result.maxAttempts} du cycle ${progress.cycle}. Relisez les corrections avant de retenter.`}
        </Alert>
      )}

      <div className="row">
        <Button href={`/cours/${result.course.slug}?tab=quiz`} $variant="outline">
          <Icon name="arrowLeft" size={16} /> Retour au chapitre
        </Button>
        {result.passed && result.mode === 'validation' && (
          <Button href={`/cours/${result.course.slug}?tab=memento`} $variant="ghost">
            <Icon name="memo" size={16} /> Revoir le mémento
          </Button>
        )}
        {onRetryPractice && result.mode === 'practice' && (
          <Button onClick={onRetryPractice}>
            <Icon name="refresh" size={16} /> Nouvel entraînement
          </Button>
        )}
      </div>

      <h2 className="mt-2">Corrections</h2>
      {!result.revealed && <p className="text-muted">Les corrections détaillées ne sont pas disponibles pour cette tentative.</p>}
      {result.questions.map((q) => (
        <ResultQuestionCard key={q.slug} q={q} revealed={result.revealed} />
      ))}
    </div>
  );
};

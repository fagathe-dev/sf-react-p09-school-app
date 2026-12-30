import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { Button, Card, HelperText, Input, InputGroup, Label } from 'core-react/ui';
import { CodeBlock } from '@/components/code/CodeBlock';
import { Icon } from '@/components/Icon';
import { RichText } from '@/components/RichText';
import { Alert, PageError, ProgressBar, Spinner } from '@/components/ui';
import { getErrorCode, getErrorMessage } from '@/http/apiError';
import { fetchAttempt, fetchCurrentQuestion, finishAttempt, isResult, startAttempt, submitAnswer } from '@/services/quiz.api';
import type { BordereauSheet } from '@/components/accounting/types';
import { hasFilledLine, initialBordereauSheet, toBordereauResponse } from '@/components/quiz/bordereau';
import { BordereauExercise } from '@/components/quiz/BordereauExercise';
import { choiceBadge, choiceListClass } from '@/components/quiz/choices';
import { InteractiveTable } from '@/components/quiz/InteractiveTable';
import { tableProgress } from '@/components/quiz/tableProgress';
import type { AttemptResult, AttemptSummary, PlayableQuestion, QuestionResponse, TableCells } from '@/types/api';
import { ResultView } from './ResultView';

/** Compte à rebours d'une question, calé sur le temps restant annoncé par le serveur (qui reste seul juge). */
const QuestionTimer = ({ question, onExpire }: { question: PlayableQuestion; onExpire: () => void }) => {
  const [remaining, setRemaining] = useState(question.remainingSeconds);
  const expireRef = useRef(onExpire);
  useEffect(() => {
    expireRef.current = onExpire;
  });

  useEffect(() => {
    const deadline = Date.now() + question.remainingSeconds * 1000;
    let fired = false;
    const tick = () => {
      const left = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
      setRemaining(left);
      if (left === 0 && !fired) {
        fired = true;
        expireRef.current();
      }
    };
    tick();
    const id = window.setInterval(tick, 250);
    return () => window.clearInterval(id);
  }, [question.slug, question.remainingSeconds]);

  const minutes = Math.floor(remaining / 60);
  const seconds = String(remaining % 60).padStart(2, '0');
  const warning = remaining <= 10;

  return (
    <div className={`quiz-timer${warning ? ' is-warning' : ''}`} role="timer" aria-live={warning ? 'assertive' : 'off'}>
      <div className="row row-between">
        <span className="timer-label text-small">
          <Icon name="clock" size={14} /> Temps restant
        </span>
        <span className="timer-value">
          {minutes}:{seconds}
        </span>
      </div>
      <ProgressBar value={remaining} max={question.timeoutSeconds} tone={warning ? 'danger' : undefined} />
    </div>
  );
};

/** Une instance par tentative : changer d'URL (nouvel entraînement) repart d'un état vierge. */
export const QuizRunnerPage = () => {
  const { attemptId = '' } = useParams();
  return <QuizRunner key={attemptId} attemptId={attemptId} />;
};

const QuizRunner = ({ attemptId }: { attemptId: string }) => {
  const navigate = useNavigate();
  const [attempt, setAttempt] = useState<AttemptSummary | null>(null);
  const [question, setQuestion] = useState<PlayableQuestion | null>(null);
  const [result, setResult] = useState<AttemptResult | null>(null);
  const [fatal, setFatal] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [selected, setSelected] = useState<string | null>(null);
  const [value, setValue] = useState('');
  const [cells, setCells] = useState<TableCells>({});
  // Bordereau : null tant que rien n'est saisi (feuille vierge construite depuis la question)
  const [sheet, setSheet] = useState<BordereauSheet | null>(null);
  const [sending, setSending] = useState(false);
  const sendingRef = useRef(false);

  const finish = useCallback(async () => {
    const current = await fetchAttempt(attemptId);
    setResult(isResult(current) ? current : await finishAttempt(attemptId));
    setQuestion(null);
  }, [attemptId]);

  const loadCurrent = useCallback(async () => {
    const res = await fetchCurrentQuestion(attemptId);
    setAttempt(res.attempt);
    if (res.done || !res.question) {
      await finish();
      return;
    }
    setQuestion(res.question);
    setSelected(null);
    setValue('');
    setCells({});
    setSheet(null);
  }, [attemptId, finish]);

  useEffect(() => {
    let active = true;
    fetchAttempt(attemptId)
      .then(async (a) => {
        if (!active) return;
        if (isResult(a)) setResult(a);
        else await loadCurrent();
      })
      .catch((err: unknown) => active && setFatal(getErrorMessage(err, 'Tentative introuvable.')));
    return () => {
      active = false;
    };
  }, [attemptId, loadCurrent]);

  const send = useCallback(
    async (response: QuestionResponse, fromTimer = false) => {
      if (!question || sendingRef.current) return;
      sendingRef.current = true;
      setSending(true);
      setNotice(fromTimer ? 'Temps écoulé : la question est passée.' : null);
      try {
        const ack = await submitAnswer(attemptId, question.slug, response);
        if (ack.timeout && !fromTimer) setNotice('Réponse arrivée après la limite de temps : elle n\'est pas comptée.');
        if (ack.done) await finish();
        else await loadCurrent();
      } catch (err) {
        const code = getErrorCode(err);
        if (code === 'question_not_current') {
          setNotice(getErrorMessage(err, 'Question déjà passée.'));
          await loadCurrent().catch(() => undefined);
        } else if (code === 'attempt_finished') {
          await finish().catch(() => undefined);
        } else {
          setNotice(getErrorMessage(err, 'Réponse non enregistrée.'));
        }
      } finally {
        sendingRef.current = false;
        setSending(false);
      }
    },
    [attemptId, question, finish, loadCurrent],
  );

  const bordereau = question?.type === 'bordereau' ? (sheet ?? initialBordereauSheet(question.payload)) : null;

  const currentResponse = (): QuestionResponse => {
    if (bordereau) return toBordereauResponse(bordereau);
    if (question?.type === 'tableau_interactif') return { cells };
    return question?.type === 'calcul' ? { value: value.trim() } : selected ? { key: selected } : {};
  };

  const submit = (e: FormEvent) => {
    e.preventDefault();
    void send(currentResponse());
  };

  const practiceAgain = async () => {
    if (!result) return;
    try {
      const next = await startAttempt(result.quiz.slug, 'practice');
      navigate(`/quiz/${next.id}`);
    } catch (err) {
      setNotice(getErrorMessage(err, 'Impossible de relancer un entraînement.'));
    }
  };

  if (fatal) return <PageError message={fatal} />;
  if (result) {
    return (
      <div className="quiz-shell">
        {notice && <Alert variant="info">{notice}</Alert>}
        <ResultView result={result} onRetryPractice={() => void practiceAgain()} />
      </div>
    );
  }
  if (!attempt || !question) return <Spinner label="Préparation de la question…" />;

  // Tableau : envoi possible dès une cellule remplie (les cellules vides comptent fausses)
  const table = question.type === 'tableau_interactif' ? tableProgress(question.payload, cells) : null;
  const canSend = bordereau ? hasFilledLine(bordereau) : table ? table.filled > 0 : question.type === 'calcul' ? value.trim() !== '' : selected !== null;

  return (
    <div className="quiz-shell stack">
      <div className="row row-between">
        <div>
          <span className="page-eyebrow">
            {attempt.mode === 'validation' ? `Quiz d'audit · essai ${attempt.attemptNumber ?? '—'}/${attempt.maxAttempts}` : 'Entraînement libre'}
            {attempt.isTest ? ' · recette' : ''}
          </span>
          <h1 className="mb-0"><RichText text={attempt.course.title} /></h1>
        </div>
        <Button href={`/cours/${attempt.course.slug}?tab=quiz`} $variant="ghost" $size="sm">
          <Icon name="arrowLeft" size={16} /> Chapitre
        </Button>
      </div>

      <ProgressBar value={question.position - 1} max={question.total} label={`Question ${question.position} sur ${question.total}`} />
      <QuestionTimer question={question} onExpire={() => void send(currentResponse(), true)} />
      {notice && (
        <Alert variant="info" onClose={() => setNotice(null)}>
          {notice}
        </Alert>
      )}

      <Card as="form" className="card" onSubmit={submit}>
        <Card.Body className="stack">
          <span className="text-small text-muted">
            {question.typeLabel} · {question.difficulty} · <span className="text-mono">{question.points} pt{question.points > 1 ? 's' : ''}</span>
          </span>
          <RichText as="div" text={question.prompt} />
          {question.payload.code_snippet && <CodeBlock language={question.payload.code_snippet.language} code={question.payload.code_snippet.code} />}

          {bordereau ? (
            <BordereauExercise payload={question.payload} sheet={bordereau} onChange={setSheet} disabled={sending} />
          ) : table ? (
            <div className="stack stack-xs">
              <InteractiveTable payload={question.payload} cells={cells} onChange={setCells} disabled={sending} />
              <HelperText>
                {table.filled}/{table.total} cellule(s) remplie(s) · montants : virgule ou point, espaces acceptés.
              </HelperText>
            </div>
          ) : question.type === 'calcul' ? (
            <div className="stack stack-xs">
              <Label htmlFor="calc-value">Votre résultat</Label>
              <InputGroup rightAddon={question.payload.unit || undefined}>
                <Input
                  id="calc-value"
                  className="text-mono"
                  inputMode="decimal"
                  autoComplete="off"
                  value={value}
                  onChange={(e) => setValue(e.target.value)}
                  autoFocus
                />
              </InputGroup>
              {question.payload.decimals !== null && question.payload.decimals !== undefined && (
                <HelperText>Arrondi à {question.payload.decimals} décimale(s) ; virgule ou point acceptés.</HelperText>
              )}
            </div>
          ) : (
            <div className={choiceListClass(question.type)} role="radiogroup" aria-label="Réponses possibles">
              {question.payload.choices?.map((c) => (
                <button key={c.key} type="button" role="radio" aria-checked={selected === c.key} className={`choice${selected === c.key ? ' is-selected' : ''}`} onClick={() => setSelected(c.key)} disabled={sending}>
                  <span className="choice-key" aria-hidden="true">
                    {choiceBadge(c.key)}
                  </span>
                  <span className="flex-1">
                    <RichText text={c.label} />
                  </span>
                </button>
              ))}
            </div>
          )}
        </Card.Body>
        <Card.Footer className="row row-end">
          <Button type="submit" $loading={sending} disabled={!canSend || sending}>
            Valider la réponse <Icon name="arrowRight" size={16} />
          </Button>
        </Card.Footer>
      </Card>
    </div>
  );
};

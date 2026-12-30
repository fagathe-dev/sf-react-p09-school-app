import { requestOrThrow } from '@/http/client';
import type { AnswerAck, AttemptMode, AttemptResult, AttemptSummary, CurrentQuestionResponse, QuestionResponse, ResultItem } from '@/types/api';

export const startAttempt = (quizSlug: string, mode: AttemptMode): Promise<AttemptSummary> =>
  requestOrThrow(`/quizzes/${encodeURIComponent(quizSlug)}/attempts`, 'Impossible de démarrer le quiz.', { method: 'POST', body: { mode } });

/** Résumé d'une tentative en cours, ou son résultat si elle est terminée. */
export const fetchAttempt = (attemptId: string): Promise<AttemptSummary | AttemptResult> =>
  requestOrThrow(`/attempts/${attemptId}`, 'Tentative introuvable.');

export const fetchCurrentQuestion = (attemptId: string): Promise<CurrentQuestionResponse> =>
  requestOrThrow(`/attempts/${attemptId}/current`, 'Impossible de charger la question.');

export const submitAnswer = (attemptId: string, questionSlug: string, response: QuestionResponse): Promise<AnswerAck> =>
  requestOrThrow(`/quiz/attempts/${attemptId}/answer`, 'Réponse non enregistrée.', { method: 'POST', body: { questionSlug, response } });

export const finishAttempt = (attemptId: string): Promise<AttemptResult> =>
  requestOrThrow(`/attempts/${attemptId}/finish`, 'Impossible de terminer la tentative.', { method: 'POST' });

export const fetchResults = (): Promise<ResultItem[]> => requestOrThrow('/results', 'Impossible de charger vos résultats.');

export const isResult = (attempt: AttemptSummary | AttemptResult): attempt is AttemptResult => 'scorePercent' in attempt;

import { requestOrThrow } from '@/http/client';
import type { AvailabilityView, EnrollmentsView, MessageResponse, PlanningView, PriorDiploma, PriorLearningView, User } from '@/types/api';

/** Acquis : diplôme déjà obtenu et UE dispensées (accueil « Vos acquis », modifiable dans le profil). */
export const fetchPriorLearning = (): Promise<PriorLearningView> => requestOrThrow('/profile/prior-learning', 'Acquis indisponibles.');

export const savePriorLearning = (priorDiploma: PriorDiploma, exemptedUnits: string[]): Promise<PriorLearningView> =>
  requestOrThrow('/profile/prior-learning', 'Acquis non enregistrés.', { method: 'PUT', body: { priorDiploma, exemptedUnits } });

export const updateAccount = (payload: { displayName?: string; email?: string }): Promise<User> =>
  requestOrThrow('/profile', 'Profil non enregistré.', { method: 'PATCH', body: payload });

export const changePassword = (currentPassword: string, newPassword: string): Promise<MessageResponse> =>
  requestOrThrow('/profile/password', 'Mot de passe non modifié.', { method: 'POST', body: { currentPassword, newPassword } });

export const fetchAvailability = (): Promise<AvailabilityView> => requestOrThrow('/profile/availability', 'Disponibilités indisponibles.');

export const saveAvailability = (slots: { weekday: number; period: string }[]): Promise<AvailabilityView> =>
  requestOrThrow('/profile/availability', 'Disponibilités non enregistrées.', { method: 'PUT', body: { slots } });

export const fetchEnrollments = (): Promise<EnrollmentsView> => requestOrThrow('/profile/enrollments', 'Inscriptions indisponibles.');

export const saveEnrollments = (tracks: string[]): Promise<EnrollmentsView> =>
  requestOrThrow('/profile/enrollments', 'Inscriptions non enregistrées.', { method: 'PUT', body: { tracks } });

/** Change le parcours actif (et y inscrit l'apprenant s'il ne l'était pas, dans la limite de 2 parcours). */
export const setActiveTrack = (track: string): Promise<EnrollmentsView> =>
  requestOrThrow('/profile/active-track', 'Parcours non changé.', { method: 'PUT', body: { track } });

export const fetchPlanning = (from?: string, to?: string): Promise<PlanningView> => {
  const query = new URLSearchParams();
  if (from) query.set('from', from);
  if (to) query.set('to', to);
  const qs = query.toString();
  return requestOrThrow(`/planning${qs ? `?${qs}` : ''}`, 'Planning indisponible.');
};

export const regeneratePlanning = (): Promise<PlanningView> =>
  requestOrThrow('/planning/regenerate', 'Planning non régénéré.', { method: 'POST' });

import { requestOrThrow } from '@/http/client';
import type { CourseDetail, CourseProgressView, ModuleView, TrackDetail, TracksResponse } from '@/types/api';

const slug = (value: string) => encodeURIComponent(value);

export const fetchTracks = (): Promise<TracksResponse> => requestOrThrow('/tracks', 'Impossible de charger les parcours.');

export const fetchTrack = (trackSlug: string): Promise<TrackDetail> =>
  requestOrThrow(`/tracks/${slug(trackSlug)}`, 'Parcours introuvable.');

export const fetchModule = (moduleSlug: string): Promise<ModuleView> =>
  requestOrThrow(`/modules/${slug(moduleSlug)}`, 'Module introuvable.');

export const fetchCourse = (courseSlug: string): Promise<CourseDetail> =>
  requestOrThrow(`/courses/${slug(courseSlug)}`, 'Chapitre introuvable.');

/** Lecture du cours ou de la fiche de synthèse (débloque la relecture approfondie après 3 échecs). */
export const markRead = (courseSlug: string, kind: 'course' | 'synthesis'): Promise<CourseProgressView> =>
  requestOrThrow(`/courses/${slug(courseSlug)}/read-events`, 'Lecture non enregistrée.', { method: 'POST', body: { kind } });

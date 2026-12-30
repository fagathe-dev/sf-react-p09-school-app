/** URL de l'API (préfixe /api compris), sans barre finale. */
export const API_URL = (import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api').replace(/\/+$/, '');

/** Jeux de données des TP hors application, servis par le LMS lui-même (frontend/public/datasets/). */
export const datasetUrl = (filename: string): string => `/datasets/${encodeURIComponent(filename)}`;

export const APP_NAME = 'Digital School';

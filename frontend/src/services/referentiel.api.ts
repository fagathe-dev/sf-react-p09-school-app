import { requestOrThrow } from '@/http/client';
import type { GlossaryTerm, ImportRun, MementoBoard, PcgReferentiel, SearchResults } from '@/types/api';

/**
 * Version du format de réponse du glossaire, ajoutée à l'URL : l'API sert le glossaire avec un cache navigateur
 * d'une heure, incrémenter cette valeur à chaque évolution du format évite de relire une réponse périmée.
 * v2 : module.tracks (filtre par parcours).
 */
const GLOSSARY_FORMAT = 2;

export const fetchGlossary = (tag?: string): Promise<GlossaryTerm[]> =>
  requestOrThrow(`/referentiels/glossary?v=${GLOSSARY_FORMAT}${tag ? `&tag=${encodeURIComponent(tag)}` : ''}`, 'Glossaire indisponible.');

/** Plan Comptable Général 2025 : classes, comptes (mots-clés, contreparties) et comptes supprimés (ANC 2022-06). */
export const fetchPcg = (): Promise<PcgReferentiel> => requestOrThrow('/referentiels/pcg', 'Plan Comptable Général indisponible.');

export const fetchTags =(): Promise<string[]> => requestOrThrow('/referentiels/tags', 'Étiquettes indisponibles.');

/** Mémentos & antisèches, filtrables par étiquette (SQL, Pandas, DAX…), parcours et module. */
export const fetchMementos = (filters: { tag?: string | null; track?: string | null; module?: string | null } = {}): Promise<MementoBoard[]> => {
  const query = new URLSearchParams();
  if (filters.tag) query.set('tag', filters.tag);
  if (filters.track) query.set('track', filters.track);
  if (filters.module) query.set('module', filters.module);
  const qs = query.toString();
  return requestOrThrow(`/mementos${qs ? `?${qs}` : ''}`, 'Mémentos indisponibles.');
};

export const searchCatalog = (q: string): Promise<SearchResults> =>
  requestOrThrow(`/search?q=${encodeURIComponent(q)}`, 'Recherche indisponible.');

export const fetchImportRuns = (): Promise<ImportRun[]> => requestOrThrow('/admin/content/imports', 'Historique des imports indisponible.');

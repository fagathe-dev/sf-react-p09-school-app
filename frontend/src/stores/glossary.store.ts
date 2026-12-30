import { create } from 'zustand';
import { fetchGlossary } from '@/services/referentiel.api';
import type { GlossaryTerm } from '@/types/api';

/**
 * Réponse normalisée : une réponse plus ancienne (cache HTTP du navigateur) peut ne pas porter tous les champs ;
 * les filtres de la page Glossaire ne doivent jamais planter pour autant.
 */
const normalize = (t: GlossaryTerm): GlossaryTerm => ({
  ...t,
  tags: t.tags ?? [],
  module: t.module ? { ...t.module, tracks: t.module.tracks ?? [] } : null,
});

/** Glossaire chargé une fois par session : libellés des {{terme:…}} et définitions du tiroir. */
interface GlossaryState {
  status: 'idle' | 'loading' | 'ready' | 'error';
  terms: GlossaryTerm[];
  bySlug: Record<string, GlossaryTerm>;
  load: () => Promise<void>;
}

export const useGlossaryStore = create<GlossaryState>((set, get) => ({
  status: 'idle',
  terms: [],
  bySlug: {},
  load: async () => {
    if (get().status === 'loading' || get().status === 'ready') return;
    set({ status: 'loading' });
    try {
      const terms = (await fetchGlossary()).map(normalize);
      set({ status: 'ready', terms, bySlug: Object.fromEntries(terms.map((t) => [t.slug, t])) });
    } catch {
      set({ status: 'error' });
    }
  },
}));

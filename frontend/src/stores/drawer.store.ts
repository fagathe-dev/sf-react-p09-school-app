import { create } from 'zustand';

/**
 * Tiroir « Mémentos & Antisèches » (remplace l'explorateur PCG) : consultable à tout moment, y compris pendant
 * un quiz, sans quitter la page. Onglet mémentos (filtres étiquette / parcours) ou définition du glossaire.
 */
export type DrawerTab = 'mementos' | 'glossary';

interface DrawerState {
  open: boolean;
  tab: DrawerTab;
  tag: string | null;
  track: string | null;
  module: string | null;
  termSlug: string | null;
  openMementos: (filters?: { tag?: string | null; track?: string | null; module?: string | null }) => void;
  openTerm: (slug: string) => void;
  setTab: (tab: DrawerTab) => void;
  setFilters: (filters: { tag?: string | null; track?: string | null; module?: string | null }) => void;
  close: () => void;
}

export const useDrawerStore = create<DrawerState>((set) => ({
  open: false,
  tab: 'mementos',
  tag: null,
  track: null,
  module: null,
  termSlug: null,
  openMementos: (filters = {}) => set((s) => ({ open: true, tab: 'mementos', tag: filters.tag ?? s.tag, track: filters.track ?? s.track, module: filters.module ?? null })),
  openTerm: (slug) => set({ open: true, tab: 'glossary', termSlug: slug }),
  setTab: (tab) => set({ tab }),
  setFilters: (filters) => set((s) => ({ ...s, ...filters })),
  close: () => set({ open: false }),
}));

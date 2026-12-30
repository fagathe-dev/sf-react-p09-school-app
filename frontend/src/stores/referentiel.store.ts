import { create } from 'zustand';
import { fetchPcg } from '@/services/referentiel.api';
import type { PcgAccount, PcgClass, PcgDeprecated } from '@/types/api';

/**
 * Plan Comptable Général chargé une fois par session (≈ 1 000 comptes) : page PCG, autocomplétion du N° de compte
 * et libellés des comptes en T de l'Atelier.
 */
interface ReferentielState {
  status: 'idle' | 'loading' | 'ready' | 'error';
  pcgAccounts: PcgAccount[];
  pcgClasses: PcgClass[];
  pcgByCode: Record<string, PcgAccount>;
  deprecatedByCode: Record<string, PcgDeprecated>;
  load: () => Promise<void>;
}

export const useReferentielStore = create<ReferentielState>((set, get) => ({
  status: 'idle',
  pcgAccounts: [],
  pcgClasses: [],
  pcgByCode: {},
  deprecatedByCode: {},
  load: async () => {
    if (get().status === 'loading' || get().status === 'ready') return;
    set({ status: 'loading' });
    try {
      const { accounts = [], classes = [], deprecated = [] } = await fetchPcg();
      set({
        status: 'ready',
        pcgAccounts: accounts,
        pcgClasses: classes,
        pcgByCode: Object.fromEntries(accounts.map((a) => [a.code, a])),
        deprecatedByCode: Object.fromEntries(deprecated.map((d) => [d.oldCode, d])),
      });
    } catch {
      set({ status: 'error' });
    }
  },
}));

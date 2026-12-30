import { create } from 'zustand';
import { getErrorMessage } from '@/http/apiError';
import { fetchTracks } from '@/services/learning.api';
import { setActiveTrack } from '@/services/profile.api';
import type { TrackSummary } from '@/types/api';
import { useAuthStore } from './auth.store';

/**
 * Parcours (métiers de la data, diplômes comptables BTS CG / DCG / DSCG) et parcours actif de l'apprenant.
 * `version` change après chaque bascule : les pages qui dépendent du parcours se rechargent.
 */
interface TracksState {
  status: 'idle' | 'loading' | 'ready' | 'error';
  tracks: TrackSummary[];
  activeTrack: string | null;
  version: number;
  error: string | null;
  load: (force?: boolean) => Promise<void>;
  switchTo: (slug: string) => Promise<void>;
}

export const TRACK_CODES: Record<string, string> = {
  'business-analyst': 'BA',
  'data-analyst': 'DA',
  'data-engineer': 'DE',
  'chef-de-projet': 'CP',
  btscg: 'BTS',
  dcg: 'DCG',
  dscg: 'DSCG',
};

export const useTracksStore = create<TracksState>((set, get) => ({
  status: 'idle',
  tracks: [],
  activeTrack: null,
  version: 0,
  error: null,

  load: async (force = false) => {
    if (!force && (get().status === 'loading' || get().status === 'ready')) return;
    set({ status: 'loading' });
    try {
      const res = await fetchTracks();
      set({ status: 'ready', tracks: res.tracks, activeTrack: res.activeTrack, error: null });
    } catch (err) {
      set({ status: 'error', error: getErrorMessage(err, 'Parcours indisponibles.') });
    }
  },

  switchTo: async (slug) => {
    if (slug === get().activeTrack) return;
    const enrollments = await setActiveTrack(slug);
    const user = useAuthStore.getState().user;
    if (user) useAuthStore.getState().setUser({ ...user, activeTrack: enrollments.activeTrack });
    set((s) => ({ activeTrack: enrollments.activeTrack, version: s.version + 1 }));
    await get().load(true);
  },
}));

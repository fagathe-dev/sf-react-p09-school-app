import { create } from 'zustand';
import { UNAUTHORIZED_EVENT } from '@/http/client';
import { appStorage, readToken, TEST_MODE_KEY, TOKEN_KEY } from '@/http/storage';
import { fetchMe } from '@/services/auth.api';
import type { AuthResponse, User } from '@/types/api';

interface AuthState {
  token: string | null;
  user: User | null;
  /** Vrai tant que la session stockée n'a pas été vérifiée auprès de l'API. */
  isLoading: boolean;
  setSession: (session: AuthResponse) => void;
  setUser: (user: User) => void;
  logout: () => void;
  checkSession: () => Promise<void>;
}

/** Charge utile d'un JWT (sans vérification de signature : seule l'expiration est lue côté client). */
const tokenExpiresAt = (token: string): number | null => {
  try {
    const payload = JSON.parse(atob((token.split('.')[1] ?? '').replace(/-/g, '+').replace(/_/g, '/'))) as { exp?: number };
    return typeof payload.exp === 'number' ? payload.exp * 1000 : null;
  } catch {
    return null;
  }
};

export const useAuthStore = create<AuthState>((set, get) => ({
  token: readToken(),
  user: null,
  isLoading: true,

  setSession: ({ token, user }) => {
    appStorage.set(TOKEN_KEY, token);
    set({ token, user, isLoading: false });
  },

  setUser: (user) => set({ user }),

  logout: () => {
    appStorage.remove(TOKEN_KEY);
    // Le mode test ne survit jamais à la session (un autre compte peut se connecter sur l'appareil)
    appStorage.remove(TEST_MODE_KEY);
    set({ token: null, user: null, isLoading: false });
  },

  checkSession: async () => {
    const { token } = get();
    const expiresAt = token ? tokenExpiresAt(token) : null;
    if (!token || (expiresAt !== null && expiresAt <= Date.now())) {
      get().logout();
      return;
    }
    try {
      set({ user: await fetchMe(), isLoading: false });
    } catch {
      get().logout();
    }
  },
}));

// Un 401 sur une requête authentifiée : la session est expirée, retour à la connexion
window.addEventListener(UNAUTHORIZED_EVENT, () => {
  if (useAuthStore.getState().token) useAuthStore.getState().logout();
});

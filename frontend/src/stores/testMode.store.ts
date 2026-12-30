import { create } from 'zustand';
import { appStorage, isTestModeStored, TEST_MODE_KEY } from '@/http/storage';

/**
 * Mode test administrateur : tous les chapitres s'ouvrent pour la recette, sans rien enregistrer
 * (ni lecture, ni progression, ni tentative). L'API n'honore l'en-tête `X-Test-Mode` que pour un admin.
 */
interface TestModeState {
  enabled: boolean;
  setEnabled: (enabled: boolean) => void;
}

export const useTestModeStore = create<TestModeState>((set) => ({
  enabled: isTestModeStored(),
  setEnabled: (enabled) => {
    if (enabled) appStorage.set(TEST_MODE_KEY, '1');
    else appStorage.remove(TEST_MODE_KEY);
    set({ enabled });
  },
}));

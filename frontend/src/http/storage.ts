import { StorageService } from 'core-ts';

/** Stockage local du LMS (core-ts) : jeton JWT et préférence « mode test » d'un administrateur. */
export const appStorage = new StorageService('local');

export const TOKEN_KEY = 'data_school_token';
export const TEST_MODE_KEY = 'data_school_test_mode';

export const readToken = (): string | null => {
  const value = appStorage.get(TOKEN_KEY);
  return typeof value === 'string' && value !== '' ? value : null;
};

export const isTestModeStored = (): boolean => appStorage.get(TEST_MODE_KEY) === '1';

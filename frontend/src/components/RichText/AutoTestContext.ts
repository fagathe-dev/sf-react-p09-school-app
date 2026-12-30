import { createContext, useContext } from 'react';

/**
 * Onglet « Auto-Test » : les passages {{secret:…}} sont floutés et se révèlent au clic.
 * `version` change à chaque réactivation pour tout re-masquer sans effet de bord.
 */
export interface AutoTestState {
  enabled: boolean;
  revealAll: boolean;
  version: number;
}

export const AutoTestContext = createContext<AutoTestState>({ enabled: false, revealAll: false, version: 0 });

export const useAutoTest = () => useContext(AutoTestContext);

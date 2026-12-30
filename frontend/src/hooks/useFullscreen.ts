import { useSyncExternalStore } from 'react';

const subscribe = (onChange: () => void) => {
  document.addEventListener('fullscreenchange', onChange);
  return () => document.removeEventListener('fullscreenchange', onChange);
};

const isFullscreen = () => document.fullscreenElement !== null;

/**
 * Plein écran du navigateur (API Fullscreen) sur toute l'application.
 * L'état suit aussi les sorties par Échap ou F11 grâce à l'événement `fullscreenchange`.
 */
export const useFullscreen = () => {
  const active = useSyncExternalStore(subscribe, isFullscreen, () => false);
  const supported = typeof document !== 'undefined' && document.fullscreenEnabled;

  const toggle = () => {
    if (document.fullscreenElement) {
      void document.exitFullscreen();
    } else {
      // Refus possible (iframe sans allowfullscreen, réglage du navigateur) : l'app reste utilisable telle quelle.
      document.documentElement.requestFullscreen().catch(() => undefined);
    }
  };

  return { active, supported, toggle };
};

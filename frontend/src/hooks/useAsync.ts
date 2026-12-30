import { useCallback, useEffect, useRef, useState } from 'react';
import { getErrorMessage } from '@/http/apiError';

export interface AsyncState<T> {
  data: T | null;
  error: string | null;
  loading: boolean;
  reload: () => void;
  setData: (data: T) => void;
}

interface Settled<T> {
  key: string | null;
  data: T | null;
  error: string | null;
}

/**
 * Charge une ressource au montage et à chaque changement de `deps` (valeurs simples : chaînes, nombres, booléens).
 * `loading` se déduit de la clé de la dernière réponse reçue : aucune mise à jour d'état synchrone dans l'effet,
 * et une réponse périmée (deps changées entre-temps) est ignorée. Les données précédentes restent affichées
 * pendant le rechargement.
 */
export function useAsync<T>(loader: () => Promise<T>, deps: unknown[], fallbackError = 'Chargement impossible.'): AsyncState<T> {
  const [tick, setTick] = useState(0);
  const [settled, setSettled] = useState<Settled<T>>({ key: null, data: null, error: null });
  const loaderRef = useRef(loader);
  const key = `${JSON.stringify(deps)}#${tick}`;

  useEffect(() => {
    loaderRef.current = loader;
  });

  useEffect(() => {
    let active = true;
    loaderRef.current().then(
      (data) => {
        if (active) setSettled({ key, data, error: null });
      },
      (err: unknown) => {
        if (active) setSettled((prev) => ({ key, data: prev.data, error: getErrorMessage(err, fallbackError) }));
      },
    );
    return () => {
      active = false;
    };
  }, [key, fallbackError]);

  const reload = useCallback(() => setTick((t) => t + 1), []);
  const setData = useCallback((data: T) => setSettled((prev) => ({ ...prev, data })), []);
  const loading = settled.key !== key;

  return { data: settled.data, error: loading ? null : settled.error, loading, reload, setData };
}

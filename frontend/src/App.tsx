import { useEffect } from 'react';
import { RouterProvider } from 'react-router-dom';
import { router } from './router';
import { useAuthStore } from './stores/auth.store';
import { AppProviders } from './ui/AppProviders';

/**
 * Racine du LMS : fournisseurs du kit core-react (thème, liens, icônes, toasts), puis vérification du JWT stocké
 * (expiration puis /account/me) avant d'afficher les pages protégées.
 */
export const App = () => {
  const checkSession = useAuthStore((s) => s.checkSession);

  useEffect(() => {
    void checkSession();
  }, [checkSession]);

  return (
    <AppProviders>
      <RouterProvider router={router} />
    </AppProviders>
  );
};

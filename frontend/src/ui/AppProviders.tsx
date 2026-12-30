import type { ReactNode } from 'react';
import { UIProvider } from 'core-react';
import { useTheme } from 'core-react/theme';
import { ToastContainer } from 'core-react/ui';
import { Link as RouterLink } from 'react-router-dom';
import { ThemeProvider } from 'styled-components';
import { router } from '@/router';
import { APP_ICONS } from './appIcons';
import { darkTheme, lightTheme } from './theme';

/** Navigation du kit (BackButton…) branchée sur le routeur de données, utilisable hors des routes. */
const navigation = {
  back: () => void router.navigate(-1),
  push: (url: string) => void router.navigate(url),
};

/**
 * Fournisseurs du kit core-react : thème de la charte (clair ou sombre selon le store de thème du kit, initialisé
 * dans main.tsx), liens react-router (`to`), icônes propres à l'app, notifications. Enveloppe le RouterProvider.
 */
export const AppProviders = ({ children }: { children: ReactNode }) => {
  const { isDark } = useTheme();
  return (
    <ThemeProvider theme={isDark ? darkTheme : lightTheme}>
      <UIProvider linkComponent={RouterLink} linkHrefProp="to" navigation={navigation} icons={APP_ICONS}>
        {children}
        <ToastContainer />
      </UIProvider>
    </ThemeProvider>
  );
};

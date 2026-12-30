import type { ReactNode } from 'react';
import { Navigate, useLocation } from 'react-router-dom';
import { Spinner } from '@/components/ui';
import { useAuthStore } from '@/stores/auth.store';
import { ONBOARDING_PATH } from './paths';

/** Pages réservées aux apprenants connectés : sinon retour à /login (page demandée conservée). */
export const RequireAuth = ({ children }: { children: ReactNode }) => {
  const { user, isLoading } = useAuthStore();
  const location = useLocation();
  if (isLoading) return <Spinner label="Ouverture de votre session…" />;
  if (!user) return <Navigate to={`/login?redirect=${encodeURIComponent(location.pathname + location.search)}`} replace />;
  // Accueil « Vos acquis » à passer une fois avant le reste du LMS
  if (!user.onboardedAt && location.pathname !== ONBOARDING_PATH) return <Navigate to={ONBOARDING_PATH} replace />;
  return <>{children}</>;
};

export const RequireAdmin = ({ children }: { children: ReactNode }) => {
  const user = useAuthStore((s) => s.user);
  if (!user?.isAdmin) return <Navigate to="/" replace />;
  return <>{children}</>;
};

/** Connexion / inscription : un apprenant déjà connecté va directement au tableau de bord. */
export const GuestOnly = ({ children }: { children: ReactNode }) => {
  const { user, isLoading } = useAuthStore();
  if (isLoading) return <Spinner />;
  if (user) return <Navigate to="/" replace />;
  return <>{children}</>;
};

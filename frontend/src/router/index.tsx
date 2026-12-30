import { createBrowserRouter } from 'react-router-dom';
import { AppLayout } from '@/layouts/AppLayout';
import { AuthLayout } from '@/layouts/AuthLayout';
import { ImportsPage } from '@/pages/admin/ImportsPage';
import { AtelierPage } from '@/pages/atelier/AtelierPage';
import { ForgotPasswordPage } from '@/pages/auth/ForgotPasswordPage';
import { LoginPage } from '@/pages/auth/LoginPage';
import { RegisterPage } from '@/pages/auth/RegisterPage';
import { ResetPasswordPage } from '@/pages/auth/ResetPasswordPage';
import { VerifyEmailPage } from '@/pages/auth/VerifyEmailPage';
import { CoursePage } from '@/pages/course/CoursePage';
import { DashboardPage } from '@/pages/DashboardPage';
import { ModulePage } from '@/pages/learning/ModulePage';
import { TrackPage } from '@/pages/learning/TrackPage';
import { TracksPage } from '@/pages/learning/TracksPage';
import { NotFoundPage } from '@/pages/NotFoundPage';
import { OnboardingPage } from '@/pages/OnboardingPage';
import { PlanningPage } from '@/pages/PlanningPage';
import { ProfilePage } from '@/pages/ProfilePage';
import { QuizRunnerPage } from '@/pages/quiz/QuizRunnerPage';
import { GlossaryPage } from '@/pages/resources/GlossaryPage';
import { MementosPage } from '@/pages/resources/MementosPage';
import { PcgPage } from '@/pages/resources/PcgPage';
import { SearchPage } from '@/pages/resources/SearchPage';
import { ResultsPage } from '@/pages/ResultsPage';
import { RouteErrorPage } from '@/pages/RouteErrorPage';
import { GuestOnly, RequireAdmin, RequireAuth } from './guards';
import { ONBOARDING_PATH } from './paths';

/**
 * Deux espaces : l'authentification directe (connexion, inscription immédiate, mot de passe oublié) et le LMS
 * protégé. Aucun site public, CRM ni SSO.
 */
export const router = createBrowserRouter([
  {
    element: <AuthLayout />,
    errorElement: <RouteErrorPage />,
    children: [
      { path: '/login', element: <GuestOnly><LoginPage /></GuestOnly> },
      { path: '/register', element: <GuestOnly><RegisterPage /></GuestOnly> },
      { path: '/forgot-password', element: <GuestOnly><ForgotPasswordPage /></GuestOnly> },
      { path: '/reset-password', element: <ResetPasswordPage /> },
      { path: '/verify-email', element: <VerifyEmailPage /> },
    ],
  },
  {
    element: (
      <RequireAuth>
        <AppLayout />
      </RequireAuth>
    ),
    errorElement: <RouteErrorPage />,
    children: [
      {
        // Erreur dans une page : message affiché DANS le layout (menu conservé).
        errorElement: <RouteErrorPage />,
        children: [
          { path: '/', element: <DashboardPage /> },
          { path: ONBOARDING_PATH, element: <OnboardingPage /> },
          { path: '/parcours', element: <TracksPage /> },
          { path: '/parcours/:slug', element: <TrackPage /> },
          { path: '/modules/:slug', element: <ModulePage /> },
          { path: '/cours/:slug', element: <CoursePage /> },
          { path: '/quiz/:attemptId', element: <QuizRunnerPage /> },
          { path: '/planning', element: <PlanningPage /> },
          { path: '/resultats', element: <ResultsPage /> },
          { path: '/glossaire', element: <GlossaryPage /> },
          { path: '/memento', element: <MementosPage /> },
          { path: '/recherche', element: <SearchPage /> },
          { path: '/atelier', element: <AtelierPage /> },
          { path: '/pcg', element: <PcgPage /> },
          { path: '/profil', element: <ProfilePage /> },
          { path: '/admin/imports', element: <RequireAdmin><ImportsPage /></RequireAdmin> },
          { path: '*', element: <NotFoundPage /> },
        ],
      },
    ],
  },
]);

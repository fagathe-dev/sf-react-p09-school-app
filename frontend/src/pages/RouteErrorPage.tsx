import { Button } from 'core-react/ui';
import { isRouteErrorResponse, useRouteError } from 'react-router-dom';
import { Icon } from '@/components/Icon';

/**
 * Écran d'erreur des routes (errorElement) : remplace l'écran technique de React Router.
 * Le détail technique n'est affiché qu'en développement.
 */
export const RouteErrorPage = () => {
  const error = useRouteError();
  const status = isRouteErrorResponse(error) ? error.status : null;
  const detail = isRouteErrorResponse(error) ? error.statusText : error instanceof Error ? error.message : String(error);

  return (
    <div className="page-state" role="alert">
      <Icon name="alert" size={32} />
      <h1 className="mb-0">{status === 404 ? 'Page introuvable' : 'Cette page a rencontré un problème'}</h1>
      <p className="mb-0">Rechargez la page ; si le problème persiste, revenez à l'accueil et réessayez dans un instant.</p>
      {import.meta.env.DEV && detail && <pre className="route-error-detail">{detail}</pre>}
      <div className="row route-error-actions">
        <Button $size="sm" onClick={() => window.location.reload()}>
          <Icon name="refresh" size={16} /> Recharger la page
        </Button>
        <Button href="/" $variant="outline" $size="sm">
          Retour à l'accueil
        </Button>
      </div>
    </div>
  );
};

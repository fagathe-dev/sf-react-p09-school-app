import { Button } from 'core-react/ui';
import { Icon } from '@/components/Icon';

/** Page 404. Pas d'EmptyState du kit ici : son titre est un h4, alors qu'une page a besoin d'un h1. */
export const NotFoundPage = () => (
  <div className="page-state">
    <Icon name="compass" size={32} />
    <h1>Page introuvable</h1>
    <p className="mb-0">Cette adresse ne correspond à aucune page du LMS.</p>
    <Button href="/">Retour au tableau de bord</Button>
  </div>
);

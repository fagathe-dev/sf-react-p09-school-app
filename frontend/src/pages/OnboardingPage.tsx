import { useState } from 'react';
import { Button, Card } from 'core-react/ui';
import { useNavigate } from 'react-router-dom';
import { PageError, PageHeader, Spinner } from '@/components/ui';
import { PriorLearningForm } from '@/components/PriorLearningForm';
import { useAsync } from '@/hooks/useAsync';
import { getErrorMessage } from '@/http/apiError';
import { fetchPriorLearning, savePriorLearning } from '@/services/profile.api';
import { useAuthStore } from '@/stores/auth.store';
import { useTracksStore } from '@/stores/tracks.store';
import type { PriorLearningView } from '@/types/api';

/**
 * Accueil « Vos acquis », proposé une fois après l'inscription : aucun parcours n'est imposé, l'apprenant
 * indique simplement ce qu'il a déjà validé (ex. BTS CGO → BTS acquis, UE 1, 5, 6, 8, 9 et 13 du DCG
 * dispensées), puis choisit ses parcours. Modifiable ensuite dans le profil.
 */
export const OnboardingPage = () => {
  const navigate = useNavigate();
  const user = useAuthStore((s) => s.user);
  const setUser = useAuthStore((s) => s.setUser);
  const reloadTracks = useTracksStore((s) => s.load);
  const prior = useAsync(fetchPriorLearning, []);
  const [skipError, setSkipError] = useState<string | null>(null);
  const [skipping, setSkipping] = useState(false);

  const finish = async (view: PriorLearningView) => {
    if (user) setUser({ ...user, onboardedAt: view.onboardedAt, priorDiploma: view.priorDiploma });
    await reloadTracks(true);
    navigate('/parcours', { replace: true });
  };

  // Aucun acquis : tout le cursus reste à faire
  const skip = async () => {
    setSkipping(true);
    setSkipError(null);
    try {
      await finish(await savePriorLearning('none', []));
    } catch (err) {
      setSkipError(getErrorMessage(err, 'Étape non enregistrée.'));
      setSkipping(false);
    }
  };

  return (
    <>
      <PageHeader eyebrow="Bienvenue" title="Vos acquis" lead="Avez-vous déjà validé certains savoirs ? Vous ne referez pas ce qui est acquis, et pourrez toujours relire les cours." />
      {prior.loading && <Spinner />}
      {prior.error && <PageError message={prior.error} onRetry={prior.reload} />}
      {prior.data && (
        <Card as="section" className="card">
          <Card.Body>
            {skipError && <PageError message={skipError} />}
            <PriorLearningForm
              initial={prior.data}
              onSaved={finish}
              submitLabel="Enregistrer et choisir mes parcours"
              extraActions={
                <Button $variant="ghost" $loading={skipping} disabled={skipping} onClick={() => void skip()}>
                  Je n'ai aucun acquis
                </Button>
              }
            />
          </Card.Body>
        </Card>
      )}
    </>
  );
};

import { useSearchParams } from 'react-router-dom';
import { PcgExplorer } from '@/components/accounting/PcgExplorer';
import { PageHeader } from '@/components/ui';

/** Plan Comptable Général 2025 ; `?code=512` ouvre directement la fiche d'un compte (liens des cours). */
export const PcgPage = () => {
  const [params] = useSearchParams();
  const code = params.get('code');
  return (
    <>
      <PageHeader eyebrow="Outils comptables" title="Plan Comptable Général 2025" lead="Règlement ANC n° 2022-06 — recherche par numéro, intitulé ou mot-clé métier." />
      <PcgExplorer key={code ?? ''} initialCode={code} />
    </>
  );
};

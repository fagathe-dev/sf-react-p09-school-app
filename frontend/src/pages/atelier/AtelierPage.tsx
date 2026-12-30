import { Button, Card, Input, useToast } from 'core-react/ui';
import { useEffect, useRef, useState } from 'react';
import { BlankBordereau, BlankGrid } from '@/components/accounting/BlankPrintSheet';
import { BordereauTable } from '@/components/accounting/BordereauTable';
import { FinancialGrid } from '@/components/accounting/FinancialGrid';
import { FINANCIAL_TEMPLATES } from '@/components/accounting/financialTemplates';
import { TAccountsView } from '@/components/accounting/TAccountsView';
import type { BordereauSheet, FinancialTemplateId, GridState } from '@/components/accounting/types';
import { Icon, type IconName } from '@/components/Icon';
import { SwitchField } from '@/components/SwitchField';
import { Alert, PageHeader } from '@/components/ui';
import { appStorage } from '@/http/storage';
import { useReferentielStore } from '@/stores/referentiel.store';
import { ATELIER_TEMPLATES, buildExport, parseExport, type AtelierTemplate } from './atelierExport';
import { EXAM_MODE_KEY, initialGrid, initialSheet, loadAllGrids, loadExamMode, loadSheet, storageKey } from './atelierStorage';

const TEMPLATE_META: Record<AtelierTemplate, { title: string; description: string; icon: IconName }> = {
  bordereau: { title: 'Bordereau d’écritures', description: 'Écritures en 4 colonnes, PCG 2025, comptes en T', icon: 'fileEdit' },
  balance: { title: 'Balance', description: FINANCIAL_TEMPLATES.balance.description, icon: 'table' },
  sig_caf: { title: 'SIG & CAF', description: FINANCIAL_TEMPLATES.sig_caf.description, icon: 'listNumbered' },
  bilan_fonctionnel_bfr: { title: 'Bilan fonctionnel & BFR', description: FINANCIAL_TEMPLATES.bilan_fonctionnel_bfr.description, icon: 'grid' },
  tableau_amortissement: { title: 'Tableau d’amortissement', description: FINANCIAL_TEMPLATES.tableau_amortissement.description, icon: 'calendarClock' },
};

const download = (filename: string, content: string) => {
  const url = URL.createObjectURL(new Blob([content], { type: 'application/json' }));
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  link.click();
  URL.revokeObjectURL(url);
};

/**
 * Atelier « Bordereaux & tableaux libres » : bac à sable sans chronomètre, sans notation ni appel serveur (hors
 * chargement du PCG). Brouillon sauvegardé par gabarit dans le navigateur, export / import JSON, impression A4 de
 * la feuille ou d'un modèle vierge pour s'entraîner au stylo. Mode Examen blanc : ni suggestion ni aide au calcul.
 */
export const AtelierPage = () => {
  const toast = useToast();
  const referentielStatus = useReferentielStore((s) => s.status);
  const loadReferentiel = useReferentielStore((s) => s.load);
  const [template, setTemplate] = useState<AtelierTemplate>('bordereau');
  const [examMode, setExamMode] = useState(loadExamMode);
  const [sheet, setSheet] = useState<BordereauSheet>(loadSheet);
  const [grids, setGrids] = useState<Record<FinancialTemplateId, GridState>>(loadAllGrids);
  const [showTAccounts, setShowTAccounts] = useState(true);
  const [printTAccounts, setPrintTAccounts] = useState(false);
  const [landscape, setLandscape] = useState(true);
  const [printing, setPrinting] = useState<null | 'filled' | 'blank'>(null);
  const fileInput = useRef<HTMLInputElement>(null);

  useEffect(() => {
    void loadReferentiel();
  }, [loadReferentiel]);

  // Sauvegarde automatique, par gabarit
  useEffect(() => {
    appStorage.set(storageKey('bordereau'), sheet);
  }, [sheet]);
  useEffect(() => {
    for (const [id, state] of Object.entries(grids)) appStorage.set(storageKey(id as FinancialTemplateId), state);
  }, [grids]);
  useEffect(() => {
    appStorage.set(EXAM_MODE_KEY, examMode);
  }, [examMode]);

  // Impression : le rendu bascule (feuille ou modèle vierge), puis window.print(), puis retour à la vue normale
  useEffect(() => {
    if (!printing) return;
    const restore = () => setPrinting(null);
    window.addEventListener('afterprint', restore);
    const timer = window.setTimeout(() => window.print(), 50);
    return () => {
      window.clearTimeout(timer);
      window.removeEventListener('afterprint', restore);
    };
  }, [printing]);

  const isBordereau = template === 'bordereau';
  const gridId: FinancialTemplateId | null = template === 'bordereau' ? null : template;
  const gridTemplate = gridId ? FINANCIAL_TEMPLATES[gridId] : null;
  const orientation = gridTemplate?.id === 'balance' && landscape ? 'landscape' : 'portrait';

  const reset = () => {
    if (!window.confirm(`Réinitialiser « ${TEMPLATE_META[template].title} » ? La saisie en cours sera effacée.`)) return;
    if (gridId) setGrids((current) => ({ ...current, [gridId]: initialGrid(gridId) }));
    else setSheet(initialSheet());
  };

  const exportJson = () => {
    const data = gridId ? grids[gridId] : sheet;
    download(`atelier-${template}-${new Date().toISOString().slice(0, 10)}.json`, JSON.stringify(buildExport(template, data), null, 2));
  };

  const importJson = async (file: File) => {
    const parsed = parseExport(await file.text());
    if (!parsed) {
      toast.error("Ce fichier n'est pas un export de l'Atelier.");
      return;
    }
    if (parsed.template === 'bordereau') setSheet(parsed.data as BordereauSheet);
    else setGrids((current) => ({ ...current, [parsed.template]: parsed.data as GridState }));
    setTemplate(parsed.template);
    toast.success(`« ${TEMPLATE_META[parsed.template].title} » importé.`);
  };

  return (
    <>
      {/* Format de page A4 : paysage conseillé pour la balance (6 colonnes) */}
      <style>{`@media print { @page { size: A4 ${orientation}; margin: 12mm; } }`}</style>
      <PageHeader
        eyebrow="Outils comptables"
        title="Atelier — Bordereaux & tableaux libres"
        lead="Entraînement libre : pas de chronomètre, pas de note. Votre saisie reste dans ce navigateur."
      />

      <div className="atelier-templates no-print" role="radiogroup" aria-label="Gabarit">
        {ATELIER_TEMPLATES.map((id) => (
          <button key={id} type="button" role="radio" aria-checked={template === id} className={`atelier-template${template === id ? ' is-active' : ''}`} onClick={() => setTemplate(id)}>
            <span className="row">
              <Icon name={TEMPLATE_META[id].icon} size={18} />
              <strong>{TEMPLATE_META[id].title}</strong>
            </span>
            <small>{TEMPLATE_META[id].description}</small>
          </button>
        ))}
      </div>

      <div className="atelier-toolbar row no-print" role="toolbar" aria-label="Actions">
        <SwitchField label="Mode Examen blanc" checked={examMode} onChange={setExamMode} />
        <Button $size="sm" onClick={() => setPrinting('filled')}>
          <Icon name="printer" size={16} /> Imprimer ma feuille complétée
        </Button>
        <Button $size="sm" $variant="secondary" onClick={() => setPrinting('blank')}>
          <Icon name="fileBlank" size={16} /> Imprimer un modèle vierge
        </Button>
        <Button $size="sm" $variant="ghost" onClick={exportJson}>
          <Icon name="download" size={16} /> Exporter JSON
        </Button>
        <Button $size="sm" $variant="ghost" onClick={() => fileInput.current?.click()}>
          <Icon name="upload" size={16} /> Importer JSON
        </Button>
        <Button $size="sm" $variant="ghost" onClick={reset}>
          <Icon name="refresh" size={16} /> Réinitialiser
        </Button>
        <input
          ref={fileInput}
          type="file"
          accept="application/json,.json"
          hidden
          aria-label="Fichier JSON à importer"
          onChange={(e) => {
            const file = e.target.files?.[0];
            e.target.value = '';
            if (file) void importJson(file);
          }}
        />
      </div>

      {examMode && (
        <div className="mb-2 no-print">
          <Alert variant="info" title="Mode Examen blanc">
            Pas de suggestion de comptes, pas de formule d'aide ni de calcul automatique : comme le jour de l'épreuve.
          </Alert>
        </div>
      )}
      {isBordereau && !examMode && referentielStatus === 'loading' && <p className="text-small text-muted no-print">Chargement du plan comptable pour les suggestions…</p>}
      {isBordereau && !examMode && referentielStatus === 'error' && (
        <div className="mb-2 no-print">
          <Alert variant="warning">Plan comptable indisponible : saisissez les numéros de compte sans suggestion.</Alert>
        </div>
      )}

      {/* Feuille de travail : imprimée telle quelle (« feuille complétée ») */}
      <div className={printing === 'blank' ? undefined : 'print-root'}>
        {isBordereau ? (
          <div className="stack">
            <Input aria-label="Titre de la séance" placeholder="Titre de la séance (ex. Opérations d'achat — mars)" value={sheet.title} onChange={(e) => setSheet({ ...sheet, title: e.target.value })} />
            {printing === 'filled' && sheet.title && <h1 className="print-title">{sheet.title}</h1>}
            <BordereauTable sheet={sheet} onChange={setSheet} mode="sandbox" suggestionsEnabled={!examMode} />

            <Card className={`card${printTAccounts ? '' : ' no-print'}`}>
              <Card.Body className="stack stack-sm">
                <div className="row row-between">
                  <h2 className="atelier-heading">Comptes en T</h2>
                  <div className="row no-print">
                    <SwitchField label="Afficher" checked={showTAccounts} onChange={setShowTAccounts} />
                    <SwitchField label="Inclure à l'impression" checked={printTAccounts} onChange={setPrintTAccounts} />
                  </div>
                </div>
                {(showTAccounts || printTAccounts) && <TAccountsView sheet={sheet} />}
              </Card.Body>
            </Card>
          </div>
        ) : (
          gridTemplate &&
          gridId && (
            <div className="stack stack-sm">
              <h2 className="atelier-heading">{gridTemplate.title}</h2>
              {gridTemplate.id === 'balance' && <SwitchField className="no-print" label="Impression en paysage" checked={landscape} onChange={setLandscape} />}
              <FinancialGrid
                key={gridTemplate.id}
                template={gridTemplate}
                state={grids[gridId]}
                onChange={(state) => setGrids((current) => ({ ...current, [gridId]: state }))}
                mode="sandbox"
                examMode={examMode}
              />
            </div>
          )
        )}
      </div>

      {/* Modèle vierge : rendu uniquement le temps de l'impression */}
      {printing === 'blank' && (
        <div className="print-root print-only">{isBordereau ? <BlankBordereau /> : gridTemplate && gridId && <BlankGrid template={gridTemplate} state={grids[gridId]} />}</div>
      )}
    </>
  );
};

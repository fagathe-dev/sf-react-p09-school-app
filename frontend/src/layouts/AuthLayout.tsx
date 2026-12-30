import { ThemeModeSwitcher } from 'core-react/ui';
import { Outlet } from 'react-router-dom';
import { APP_NAME } from '@/config';
import { BrandMark } from './AppLayout';

const TRACKS = [
  { title: 'Business Analyst', tools: 'BPMN · Gherkin · SQL' },
  { title: 'Data Analyst', tools: 'SQL · Pandas · Power BI' },
  { title: 'Data Engineer', tools: 'SQL · Python · Bash' },
  { title: 'Chef de projet', tools: 'Agile · WBS · KPI' },
  { title: 'BTS CG', tools: 'Bac+2 · 7 processus' },
  { title: 'DCG', tools: 'Bac+3 · 13 UE' },
  { title: 'DSCG', tools: 'Bac+5 · 6 UE' },
];

/** Écrans publics (connexion, inscription, mot de passe oublié) : présentation des parcours + formulaire. */
export const AuthLayout = () => (
  <div className="auth-page">
    <aside className="auth-aside">
      <div className="row auth-brand">
        <BrandMark size={36} />
        <strong>{APP_NAME}</strong>
      </div>
      <div className="stack">
        <h2>Les métiers de la data et de la finance, un chapitre à la fois.</h2>
        <p className="mb-0">
          Parcours Data &amp; Digital et diplômes de l'expertise comptable (BTS CG, DCG, DSCG) : cours, auto-tests, quiz
          d'audit, tableaux à compléter et TP réalisés sur vos propres outils (DBeaver, VS Code, Excel, Power BI…).
        </p>
      </div>
      <div className="auth-tracks">
        {TRACKS.map((t) => (
          <div key={t.title} className="auth-track">
            <strong>{t.title}</strong>
            <span>{t.tools}</span>
          </div>
        ))}
      </div>
    </aside>
    <main className="auth-main">
      <div className="auth-theme">
        <ThemeModeSwitcher size="sm" />
      </div>
      <div className="auth-card">
        <Outlet />
      </div>
    </main>
  </div>
);

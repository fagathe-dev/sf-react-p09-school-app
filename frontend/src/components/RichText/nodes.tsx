import katex from 'katex';
import { type ReactNode, useMemo, useState } from 'react';
import { useDrawerStore } from '@/stores/drawer.store';
import { useGlossaryStore } from '@/stores/glossary.store';
import { plainText } from '@/utils/format';
import { useAutoTest } from './AutoTestContext';

// Rendu des nœuds du mini-DSL (un composant par type, choisi par le registre de RichText).

export const Highlight = ({ children }: { children: ReactNode }) => <mark className="hl">{children}</mark>;

export const Secret = ({ children }: { children: ReactNode }) => {
  const { enabled, revealAll, version } = useAutoTest();
  const [revealedIn, setRevealedIn] = useState<number | null>(null);
  const revealed = revealedIn === version;

  if (!enabled) return <strong>{children}</strong>;
  const hidden = !revealAll && !revealed;

  return (
    <button
      type="button"
      className={`secret${hidden ? ' is-hidden' : ''}`}
      aria-label={hidden ? 'Révéler la réponse' : undefined}
      aria-pressed={!hidden}
      onClick={() => setRevealedIn(revealed ? null : version)}
    >
      {children}
    </button>
  );
};

/** Terme du glossaire : ouvre sa définition dans le tiroir, sans quitter la page. */
export const TermLink = ({ slug, label }: { slug: string; label: string | null }) => {
  const openTerm = useDrawerStore((s) => s.openTerm);
  const term = useGlossaryStore((s) => s.bySlug[slug]);

  return (
    <button type="button" className="term-link" onClick={() => openTerm(slug)} title="Voir la définition">
      {label ?? (term ? plainText(term.term) : slug)}
    </button>
  );
};

/** Formule KaTeX : seul HTML injecté, produit par KaTeX à partir de la formule (jamais du contenu brut). */
export const MathTex = ({ tex, display }: { tex: string; display: boolean }) => {
  const html = useMemo(() => katex.renderToString(tex, { displayMode: display, throwOnError: false, strict: 'ignore', trust: false }), [tex, display]);
  return <span className={display ? 'math-block' : undefined} dangerouslySetInnerHTML={{ __html: html }} />;
};

/** Balise héritée ({{pcg:…}}, {{taux:…}}) : rendue comme texte neutre, l'import la signale en erreur. */
export const LegacyTag = ({ value }: { value: string }) => <span className="inline-code">{value}</span>;

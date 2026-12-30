import { useClipboard } from 'core-react';
import { useMemo } from 'react';
import { Icon } from '@/components/Icon';
import { LANGUAGE_LABELS, tokenizeLine } from './highlight';

interface CodeBlockProps {
  language: string;
  code: string;
  caption?: string | null;
  /** Numéros de ligne (affichés par défaut au-delà de 3 lignes). */
  lineNumbers?: boolean;
  compact?: boolean;
}

/**
 * Bloc de code en lecture seule (SQL, Python, DAX, VBA, Gherkin, Bash) : police à chasse fixe, coloration
 * minimale et bouton « Copier » (core-react / core-ts). Aucun code n'est exécuté, ni ici ni sur le serveur :
 * l'apprenant le reprend dans ses propres outils (DBeaver, VS Code / Jupyter, Excel, Power BI).
 */
export const CodeBlock = ({ language, code, caption, lineNumbers, compact = false }: CodeBlockProps) => {
  const { copy, isCopied } = useClipboard({ timeout: 1800 });
  const lines = useMemo(() => code.replace(/\r\n?/g, '\n').split('\n'), [code]);
  const tokens = useMemo(() => lines.map((line) => tokenizeLine(line, language)), [lines, language]);
  const showNumbers = lineNumbers ?? lines.length > 3;
  const label = LANGUAGE_LABELS[language.toLowerCase()] ?? (language || 'Texte');

  return (
    <figure className={`code-block${compact ? ' code-block-compact' : ''}`}>
      <figcaption className="code-block-header">
        <span className="code-lang">{label}</span>
        {caption && <span className="code-caption">{caption}</span>}
        <button
          type="button"
          className={`btn-copy${isCopied ? ' is-copied' : ''}`}
          onClick={() => void copy(code)}
          aria-label={isCopied ? 'Code copié' : 'Copier le code'}
        >
          <Icon name={isCopied ? 'check' : 'copy'} size={14} />
          {isCopied ? 'Copié' : 'Copier'}
        </button>
      </figcaption>
      <pre className="code-body">
        <code>
          {tokens.map((line, i) => (
            <span className="code-line" key={i}>
              {showNumbers && <span className="code-ln">{i + 1}</span>}
              {line.map((token, j) =>
                token.kind === 'txt' ? (
                  token.text
                ) : (
                  <span key={j} className={`tok-${token.kind}`}>
                    {token.text}
                  </span>
                ),
              )}
            </span>
          ))}
        </code>
      </pre>
    </figure>
  );
};

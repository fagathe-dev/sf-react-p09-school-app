import { Fragment, type ReactNode, useMemo } from 'react';
import { aerate, type ProseBlock } from '@/dsl/aerate';
import { type DslNode, parseDsl } from '@/dsl/parseDsl';
import { Highlight, LegacyTag, MathTex, Secret, TermLink } from './nodes';

/**
 * Texte de contenu : TOUJOURS rendu par ce composant (jamais une chaîne brute de cours, jamais de HTML injecté).
 * Registre de rendu des nœuds du mini-DSL : ajouter une balise = ajouter une entrée.
 */
type ContainerNode = Extract<DslNode, { children: DslNode[] }>;
type Renderer = (node: DslNode, key: string, render: (nodes: DslNode[], prefix: string) => ReactNode[]) => ReactNode;

/** Code en ligne `…` (syntaxe Markdown) : police à chasse fixe, jamais avec ses backticks. */
const renderText = (value: string, key: string): ReactNode => {
  const parts = value.split(/`([^`\n]+)`/);
  if (parts.length === 1) return <Fragment key={key}>{value}</Fragment>;
  return (
    <Fragment key={key}>
      {parts.map((part, i) =>
        i % 2 === 0 ? (
          part
        ) : (
          <code key={i} className="inline-code">
            {part}
          </code>
        ),
      )}
    </Fragment>
  );
};

const RENDERERS: Record<DslNode['type'], Renderer> = {
  text: (node, key) => renderText((node as Extract<DslNode, { type: 'text' }>).value, key),
  br: (_node, key) => <br key={key} />,
  bold: (node, key, render) => <strong key={key}>{render((node as ContainerNode).children, key)}</strong>,
  italic: (node, key, render) => <em key={key}>{render((node as ContainerNode).children, key)}</em>,
  hl: (node, key, render) => <Highlight key={key}>{render((node as ContainerNode).children, key)}</Highlight>,
  secret: (node, key, render) => <Secret key={key}>{render((node as ContainerNode).children, key)}</Secret>,
  terme: (node, key) => {
    const n = node as Extract<DslNode, { type: 'terme' }>;
    return <TermLink key={key} slug={n.slug} label={n.label} />;
  },
  pcg: (node, key) => {
    const n = node as Extract<DslNode, { type: 'pcg' }>;
    return <LegacyTag key={key} value={n.label ?? n.code} />;
  },
  taux: (node, key) => <LegacyTag key={key} value={(node as Extract<DslNode, { type: 'taux' }>).key} />,
  math: (node, key) => {
    const n = node as Extract<DslNode, { type: 'math' }>;
    return <MathTex key={key} tex={n.tex} display={n.display} />;
  },
};

const renderNodes = (nodes: DslNode[], prefix: string): ReactNode[] =>
  nodes.map((node, index) => RENDERERS[node.type](node, `${prefix}.${index}`, renderNodes));

const renderInline = (text: string, key: string): ReactNode[] => renderNodes(parseDsl(text), key);

/** Titre Markdown « # … » d'une note (corrigés rédigés des TP) : rendu en intertitre. */
const HEADING = /^#{1,4}\s+(.+)$/;

const renderBlock = (block: ProseBlock, key: string): ReactNode => {
  if (block.kind === 'p') {
    const heading = HEADING.exec(block.text);
    if (heading) {
      return (
        <h4 key={key} className="prose-heading">
          {renderInline(heading[1] ?? '', key)}
        </h4>
      );
    }
    return <p key={key}>{renderInline(block.text, key)}</p>;
  }
  const List = block.ordered ? 'ol' : 'ul';
  return (
    <Fragment key={key}>
      {block.intro && <p>{renderInline(block.intro, `${key}.intro`)}</p>}
      <List>
        {block.items.map((item, i) => (
          <li key={`${key}.${i}`}>{renderInline(item, `${key}.${i}`)}</li>
        ))}
      </List>
    </Fragment>
  );
};

interface RichTextProps {
  text: string | null | undefined;
  /** `div` : texte de cours rendu en blocs aérés (paragraphes, listes) ; `span` : rendu en ligne. */
  as?: 'span' | 'div';
  className?: string;
}

export const RichText = ({ text, as: Tag = 'span', className }: RichTextProps) => {
  const content = useMemo(() => {
    if (!text) return null;
    if (Tag === 'span') return renderNodes(parseDsl(text), 'n');
    return aerate(text).map((block, i) => renderBlock(block, `b${i}`));
  }, [text, Tag]);

  if (!text) return null;
  return Tag === 'span' ? <span className={className}>{content}</span> : <div className={['prose', className].filter(Boolean).join(' ')}>{content}</div>;
};

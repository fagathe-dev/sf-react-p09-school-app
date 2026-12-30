import { useState } from 'react';
import { Badge, Button, Card, Checkbox } from 'core-react/ui';
import { CodeBlock } from '@/components/code/CodeBlock';
import { LANGUAGE_LABELS } from '@/components/code/highlight';
import { Icon } from '@/components/Icon';
import { RichText } from '@/components/RichText';
import { Collapse } from '@/components/ui';
import { datasetUrl } from '@/config';
import type { OffAppTp } from '@/types/api';
import { Callout, RichList } from './CourseContent';

/**
 * TP hors application : l'apprenant télécharge le jeu de données et travaille dans ses propres outils (DBeaver,
 * VS Code / Jupyter, Excel, Power BI, Draw.io…). Rien n'est exécuté ici : auto-contrôle par check-list, puis
 * solution technique repliée et restitution (storytelling).
 */
export const TpTab = ({ tp }: { tp: OffAppTp }) => {
  const [checked, setChecked] = useState<Set<number>>(() => new Set());
  const done = checked.size;
  const total = tp.audit_checklist.length;
  const solutionLanguage = tp.solution_code.language.toLowerCase();
  const isCode = solutionLanguage !== '' && solutionLanguage in LANGUAGE_LABELS;

  const toggle = (index: number) =>
    setChecked((prev) => {
      const next = new Set(prev);
      if (next.has(index)) next.delete(index);
      else next.add(index);
      return next;
    });

  return (
    <div className="stack">
      <div className="tp-hero">
        <div>
          <h2><RichText text={tp.title} /></h2>
          <div className="row text-small">
            {tp.estimated_minutes && (
              <span>
                <Icon name="clock" size={14} /> {tp.estimated_minutes} min
              </span>
            )}
            {tp.dataset_filename && (
              <span className="tp-dataset">
                <Icon name="database" size={14} /> {tp.dataset_filename}
              </span>
            )}
          </div>
        </div>
        {/* Lien natif (as="a") : un fichier statique ne passe pas par le routeur ; `download` n'est pas typé sur Button. */}
        {tp.dataset_filename && (
          <Button as="a" href={datasetUrl(tp.dataset_filename)} {...{ download: tp.dataset_filename }} $variant="tertiary" $size="lg">
            <Icon name="download" size={16} /> Télécharger le jeu de données
          </Button>
        )}
      </div>

      <Card as="section" className="card">
        <Card.Header>
          <Card.Title>Outils à utiliser sur votre poste</Card.Title>
        </Card.Header>
        <Card.Body className="tool-list">
          {tp.tools_required.map((tool) => (
            <span key={tool} className="tool-chip">
              <Icon name="tool" size={12} /> {tool}
            </span>
          ))}
        </Card.Body>
      </Card>

      <Card as="section" className="card">
        <Card.Header>
          <Card.Title>Brief métier</Card.Title>
        </Card.Header>
        <Card.Body>
          <RichText as="div" text={tp.business_brief} />
        </Card.Body>
      </Card>

      {tp.deliverables.length > 0 && (
        <Callout icon="target" title="Livrables attendus">
          <RichList items={tp.deliverables} />
        </Callout>
      )}

      {total > 0 && (
        <Card as="section" className="card">
          <Card.Header>
            <Card.Title>Auto-contrôle</Card.Title>
            <Badge $variant={done === total ? 'success' : 'neutral'} $pill className="text-mono">
              {done}/{total}
            </Badge>
          </Card.Header>
          <Card.Body>
            <ul className="checklist">
              {tp.audit_checklist.map((item, i) => (
                <li key={i} className={checked.has(i) ? 'is-checked' : undefined}>
                  <label className="form-check">
                    <Checkbox checked={checked.has(i)} onChange={() => toggle(i)} />
                    <span>
                      <RichText text={item} />
                    </span>
                  </label>
                </li>
              ))}
            </ul>
          </Card.Body>
        </Card>
      )}

      <Collapse title="Solution technique (à consulter après votre propre tentative)" icon="code">
        {isCode ? (
          <CodeBlock language={tp.solution_code.language} code={tp.solution_code.code} caption={tp.solution_code.caption} />
        ) : (
          <div className="tp-solution-note">
            <RichText as="div" text={tp.solution_code.code} />
          </div>
        )}
      </Collapse>

      {tp.storytelling_restitution && (
        <Collapse title="Restitution : raconter le résultat au métier" icon="chart">
          <RichText as="div" text={tp.storytelling_restitution} />
        </Collapse>
      )}
    </div>
  );
};

import type { ReactNode } from 'react';
import { Badge, Card } from 'core-react/ui';
import { CodeBlock } from '@/components/code/CodeBlock';
import { Icon, type IconName } from '@/components/Icon';
import { RichText } from '@/components/RichText';
import { Collapse, DataTable } from '@/components/ui';
import type { CourseDetail, CourseSection, Exercise } from '@/types/api';
import { sectionAnchor } from './anchors';

// Blocs de rendu partagés par les onglets « Cours » et « Auto-Test ».

const humanize = (key: string) => {
  const text = key.replace(/[_-]+/g, ' ').trim();
  return text.charAt(0).toUpperCase() + text.slice(1);
};

export const RichList = ({ items, ordered = false, className }: { items: string[] | undefined; ordered?: boolean; className?: string }) => {
  if (!items || items.length === 0) return null;
  const List = ordered ? 'ol' : 'ul';
  return (
    <List className={className}>
      {items.map((item, i) => (
        <li key={i}>
          {/* Un seul nœud par élément : la pastille des listes numérotées reste alignée sur la première ligne */}
          <span>
            <RichText text={item} />
          </span>
        </li>
      ))}
    </List>
  );
};

export const Callout = ({ tone, icon, title, children }: { tone?: 'success' | 'warning' | 'dark'; icon: IconName; title: string; children: ReactNode }) => (
  <div className={`callout${tone ? ` callout-${tone}` : ''}`}>
    <div className="callout-title">
      <Icon name={icon} size={16} /> {title}
    </div>
    {children}
  </div>
);

/** Numérotation saisie dans le contenu (« 1. », « 2) », « II – ») : la pastille de la liste la remplace. */
const stripNumbering = (item: string): string => item.replace(/^\s*(?:\d+|[IVX]+)\s*[.)–-]\s+/, '');

export const CourseIntroduction =({ course }: { course: CourseDetail }) => {
  const intro = course.introduction;
  return (
    <Card as="section" className="card">
      <Card.Body className="stack">
        <RichText as="div" text={intro.position} />
        {intro.prerequisites.length > 0 && (
          <div>
            <h3>Prérequis</h3>
            <RichList items={intro.prerequisites} />
          </div>
        )}
        {intro.objectives.length > 0 && (
          <div>
            <h3>Objectifs</h3>
            <RichList items={intro.objectives} />
          </div>
        )}
        {intro.utility && (
          <Callout tone="success" icon="target" title="Utilité métier">
            <RichText as="div" text={intro.utility} />
          </Callout>
        )}
        {intro.plan.length > 0 && (
          <div>
            <h3>Plan du chapitre</h3>
            <RichList items={intro.plan.map(stripNumbering)} ordered className="steps" />
          </div>
        )}
      </Card.Body>
    </Card>
  );
};

export const CourseSectionView = ({ section }: { section: CourseSection }) => (
  <Card as="section" id={sectionAnchor(section.id)} className="card course-section">
    <Card.Body className="stack">
      <div>
        {section.level && <span className="section-level">{section.level}</span>}
        <h2><RichText text={section.title} /></h2>
        <RichText as="div" text={section.explanation} />
      </div>

      {section.method_steps && section.method_steps.length > 0 && (
        <div>
          <h3>Méthode</h3>
          <RichList items={section.method_steps} ordered className="steps" />
        </div>
      )}

      {section.code_block && <CodeBlock language={section.code_block.language} code={section.code_block.code} caption={section.code_block.caption} />}

      {section.visual_table && <DataTable table={section.visual_table} />}

      {section.examples &&
        Object.entries(section.examples).map(([key, text]) => (
          <Callout key={key} icon="bulb" title={humanize(key)}>
            <RichText as="div" text={text} />
          </Callout>
        ))}

      {section.case_study && (
        <div className="stack stack-sm">
          <h3>
            <Icon name="flask" size={18} /> {section.case_study.title ?? 'Cas pratique'}
          </h3>
          <RichText as="div" text={section.case_study.enonce} />
          <Collapse title="Voir la correction">
            <RichText as="div" text={section.case_study.correction} />
          </Collapse>
        </div>
      )}

      {section.pitfalls && section.pitfalls.length > 0 && (
        <Callout tone="warning" icon="alert" title="Pièges fréquents">
          <RichList items={section.pitfalls} />
        </Callout>
      )}

      {section.vigilance_exceptions && section.vigilance_exceptions.length > 0 && (
        <Callout tone="warning" icon="eye" title="Points de vigilance">
          <RichList items={section.vigilance_exceptions} />
        </Callout>
      )}
    </Card.Body>
  </Card>
);

export const ExerciseCard = ({ exercise }: { exercise: Exercise }) => (
  <Card as="article" className="card">
    <Card.Header>
      <Card.Title as="h3">
        <RichText text={exercise.title} />
      </Card.Title>
      <Badge $variant="neutral" $pill>
        {exercise.kind === 'guided' ? 'Guidé' : exercise.kind === 'autonomous' ? 'Autonome' : humanize(exercise.kind)}
      </Badge>
    </Card.Header>
    <Card.Body className="stack">
      <RichText as="div" text={exercise.enonce} />
      {exercise.questions.length > 0 && <RichList items={exercise.questions} ordered />}
      {exercise.hints.length > 0 && (
        <Collapse title={`Indices (${exercise.hints.length})`} icon="bulb">
          <RichList items={exercise.hints} />
        </Collapse>
      )}
      {exercise.expected_method && (
        <Collapse title="Méthode attendue" icon="target">
          <RichText as="div" text={exercise.expected_method} />
        </Collapse>
      )}
      <Collapse title="Corrigé" icon="checkCircle">
        <RichText as="div" text={exercise.correction} />
      </Collapse>
    </Card.Body>
  </Card>
);

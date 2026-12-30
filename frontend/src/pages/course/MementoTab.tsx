import { Button, Card } from 'core-react/ui';
import { CodeBlock } from '@/components/code/CodeBlock';
import { Icon } from '@/components/Icon';
import { RichText } from '@/components/RichText';
import { DataTable } from '@/components/ui';
import { useDrawerStore } from '@/stores/drawer.store';
import type { CourseDetail } from '@/types/api';
import { Callout, RichList } from './CourseContent';
import { formatDate } from '@/utils/format';

/** Fiche de synthèse + mémento opérationnel (syntaxes, seuils, table de décision) du chapitre. */
export const MementoTab = ({ course, onMarkRead, saving }: { course: CourseDetail; onMarkRead: () => void; saving: boolean }) => {
  const openMementos = useDrawerStore((s) => s.openMementos);
  const { synthesis, memo } = course;

  return (
    <div className="stack">
      <Card as="section" className="card">
        <Card.Header className="card-header-wrap">
          <Card.Title as="h2">Fiche de synthèse</Card.Title>
          <Button $variant="outline" onClick={() => openMementos({ module: course.module.slug })}>
            <Icon name="memo" size={16} /> Antisèches du module
          </Button>
        </Card.Header>
        <Card.Body className="stack">
          {synthesis.key_points.length > 0 && (
            <div>
              <h3>Points clés</h3>
              <RichList items={synthesis.key_points} />
            </div>
          )}
          {synthesis.rules_to_remember.length > 0 && (
            <Callout tone="success" icon="checkCircle" title="Règles à retenir">
              <RichList items={synthesis.rules_to_remember} />
            </Callout>
          )}
          {synthesis.method_steps.length > 0 && (
            <div>
              <h3>Méthode</h3>
              <RichList items={synthesis.method_steps} ordered className="steps" />
            </div>
          )}
          {synthesis.summary_table && <DataTable table={synthesis.summary_table} />}
          {synthesis.common_confusions.length > 0 && (
            <Callout tone="warning" icon="alert" title="Confusions fréquentes">
              <RichList items={synthesis.common_confusions} />
            </Callout>
          )}
          {synthesis.exam_expectations && (
            <Callout tone="dark" icon="target" title="Ce qu'on attend de vous en situation professionnelle">
              <RichText as="div" text={synthesis.exam_expectations} />
            </Callout>
          )}
        </Card.Body>
      </Card>

      <Card as="section" className="card card-indigo">
        <Card.Header>
          <Card.Title as="h2">
            <RichText text={memo.title ?? 'Mémento opérationnel'} />
          </Card.Title>
        </Card.Header>
        <Card.Body className="stack">
          {memo.usage_note && <p className="text-muted mb-0">{memo.usage_note}</p>}
          {memo.formulas_or_rules.length > 0 && (
            <div>
              <h3>Formules et règles</h3>
              <RichList items={memo.formulas_or_rules} />
            </div>
          )}
          {memo.syntax.map((block, i) => (
            <CodeBlock key={i} language={block.language} code={block.code} caption={block.caption} compact />
          ))}
          {memo.procedures_checklists.length > 0 && (
            <div>
              <h3>Procédures et check-lists</h3>
              <RichList items={memo.procedures_checklists} />
            </div>
          )}
          {memo.thresholds_deadlines.length > 0 && (
            <div>
              <h3>Seuils et repères</h3>
              <RichList items={memo.thresholds_deadlines} className="text-mono" />
            </div>
          )}
          {memo.decision_table && <DataTable table={memo.decision_table} />}
        </Card.Body>
      </Card>

      <div className="row row-between">
        <span className="text-small text-muted">
          {course.progress.synthesisReviewedAt ? `Fiche relue le ${formatDate(course.progress.synthesisReviewedAt, { dateStyle: 'medium', timeStyle: 'short' })}.` : 'Fiche pas encore relue.'}
        </span>
        <Button $loading={saving} disabled={saving} onClick={onMarkRead}>
          <Icon name="check" size={16} /> J'ai relu la fiche de synthèse
        </Button>
      </div>
    </div>
  );
};

import type { ReactNode } from 'react';
import { Alert as KitAlert, Badge, Button, EmptyState, Loading, Progress, Table, Tbody, Td, Th, Thead, TRow } from 'core-react/ui';
import { RichText } from '@/components/RichText';
import type { CourseAccess, TableData } from '@/types/api';
import { ACCESS_META } from './accessMeta';
import { Icon, type IconName } from './Icon';

// Composants d'interface partagés, construits sur le kit core-react (core-react/ui).

export const Spinner = ({ label }: { label?: string }) => (
  <div className="page-state">
    <Loading size="lg" label={label ?? 'Chargement en cours…'} />
    {label && <span aria-hidden="true">{label}</span>}
  </div>
);

export const PageError = ({ message, onRetry }: { message: string; onRetry?: () => void }) => (
  <EmptyState
    icon="alert-outline"
    title={message}
    action={
      onRetry && (
        <Button $variant="outline" onClick={onRetry}>
          <Icon name="refresh" size={16} /> Réessayer
        </Button>
      )
    }
  />
);

type AlertVariant = 'info' | 'success' | 'warning' | 'danger';

export const Alert = ({ variant = 'info', title, children, onClose }: { variant?: AlertVariant; title?: string; children: ReactNode; onClose?: () => void }) => (
  <KitAlert variant={variant} title={title} onClose={onClose}>
    {children}
  </KitAlert>
);

export const ProgressBar = ({ value, max = 100, label, tone }: { value: number; max?: number; label?: string; tone?: 'success' | 'warning' | 'danger' }) => {
  const percent = max > 0 ? Math.max(0, Math.min(100, (value / max) * 100)) : 0;
  return (
    <div>
      {label && (
        <div className="progress-label">
          <span>{label}</span>
          <span className="progress-value">
            {value}/{max}
          </span>
        </div>
      )}
      <Progress value={Math.round(percent)} height="8px" variant={tone ?? (percent >= 100 ? 'success' : 'primary')} />
    </div>
  );
};

export const AccessBadge = ({ access }: { access: CourseAccess }) => {
  const meta = ACCESS_META[access];
  return (
    <Badge $variant={meta.variant} $pill>
      <Icon name={meta.icon} size={12} /> {meta.label}
    </Badge>
  );
};

const NUMERIC = /^[-+]?[\d\s .,]+(?:%|€|k€|M€|h|j|pts?)?$/;

/** Tableau de contenu (tableaux visuels, synthèses, mémentos) : valeurs chiffrées en chasse fixe alignée. */
export const DataTable = ({ table }: { table: TableData }) => (
  <div className="table-wrap">
    <Table $dense $hoverable className="data-table">
      {table.title && <caption>{table.title}</caption>}
      {(table.headers ?? []).length > 0 && (
        <Thead>
          <TRow>
            {(table.headers ?? []).map((h, i) => (
              <Th key={i} scope="col">
                <RichText text={h} />
              </Th>
            ))}
          </TRow>
        </Thead>
      )}
      <Tbody>
        {(table.rows ?? []).map((row, r) => (
          <TRow key={r}>
            {(Array.isArray(row) ? row : Object.values(row ?? {})).map((cell, c) => {
              const text = cell === null ? '' : String(cell).trim();
              const numeric = text !== '' && NUMERIC.test(text);
              return (
                <Td key={c} $align={numeric ? 'right' : 'left'} className={numeric ? 'cell-number' : undefined}>
                  <RichText text={text} />
                </Td>
              );
            })}
          </TRow>
        ))}
      </Tbody>
    </Table>
  </div>
);

export const PageHeader = ({ eyebrow, title, lead, actions, crumbs }: { eyebrow?: ReactNode; title: ReactNode; lead?: ReactNode; actions?: ReactNode; crumbs?: ReactNode }) => (
  <header className="page-header">
    <div>
      {crumbs && <nav className="breadcrumb">{crumbs}</nav>}
      {eyebrow && <div className="page-eyebrow">{eyebrow}</div>}
      <h1>{title}</h1>
      {lead && <p className="page-lead">{lead}</p>}
    </div>
    {actions && <div className="row">{actions}</div>}
  </header>
);

/** Panneau repliable natif (<details>) : corrigés, solutions techniques. Le kit n'a pas de panneau isolé équivalent. */
export const Collapse = ({ title, icon = 'eye', children, defaultOpen = false }: { title: ReactNode; icon?: IconName; children: ReactNode; defaultOpen?: boolean }) => (
  <details className="collapse-panel" open={defaultOpen}>
    <summary>
      <Icon name={icon} size={18} />
      {title}
      <Icon name="chevronDown" size={18} className="collapse-icon" />
    </summary>
    <div className="collapse-body">{children}</div>
  </details>
);

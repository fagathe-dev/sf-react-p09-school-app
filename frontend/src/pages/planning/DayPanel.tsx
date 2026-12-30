import { Badge, Card } from 'core-react/ui';
import { Link } from 'react-router-dom';
import type { StudySession } from '@/types/api';
import { RichText } from '@/components/RichText';
import { formatDay, formatTime, KIND_CLASS } from './calendar';

interface DayPanelProps {
  day: Date;
  sessions: StudySession[];
  windows: { start: string; end: string }[];
}

/** Détail du jour sélectionné : sessions (liens vers le cours ou le quiz) et créneaux libres déclarés. */
export const DayPanel = ({ day, sessions, windows }: DayPanelProps) => (
  <Card as="aside" $elevation="none" className="card planning-day-panel" aria-live="polite">
    <Card.Body className="stack stack-sm">
      <h2 className="planning-day-title">{formatDay(day, { weekday: 'long', day: 'numeric', month: 'long' })}</h2>
      {windows.length > 0 && (
        <p className="text-small text-muted mb-0">
          Créneaux disponibles : {windows.map((w) => `${formatTime(w.start)}–${formatTime(w.end)}`).join(', ')}
        </p>
      )}
      {sessions.length === 0 && <p className="text-small text-muted mb-0">Aucune session ce jour-là.</p>}
      {sessions.map((s) => (
        <div key={s.id} className={`session ${KIND_CLASS[s.kind]}${s.status === 'done' ? ' is-done' : ''}`}>
          <span className="session-time">
            {formatTime(s.startsAt)}–{formatTime(s.endsAt)}
          </span>
          <div className="flex-1">
            <Link to={`/cours/${s.course.slug}${s.kind === 'study' ? '' : '?tab=quiz'}`} className="fw-semibold">
              <RichText text={s.course.title} />
            </Link>
            <div className="text-small text-muted">
              {s.kindLabel} · <span className="text-mono">{s.course.code}</span> · <RichText text={s.course.moduleTitle} />
              {s.reason ? ` · ${s.reason}` : ''}
            </div>
          </div>
          {s.status === 'done' && (
            <Badge $variant="success" $pill>
              Fait
            </Badge>
          )}
          {s.status === 'missed' && (
            <Badge $variant="warning" $pill>
              Manquée
            </Badge>
          )}
        </div>
      ))}
    </Card.Body>
  </Card>
);

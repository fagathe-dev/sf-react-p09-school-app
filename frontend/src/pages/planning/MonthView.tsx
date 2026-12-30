import type { StudySession } from '@/types/api';
import { formatDay, formatTime, isoDay, KIND_CLASS, sameDay, WEEKDAYS } from './calendar';

interface MonthViewProps {
  days: Date[];
  month: number;
  today: Date;
  selected: Date;
  sessionsByDay: Map<string, StudySession[]>;
  availableDays: Set<string>;
  onSelect: (day: Date) => void;
}

/** Nombre de sessions affichées dans une case avant le « +N ». */
const MAX_EVENTS = 3;

const plural = (n: number, word: string) => `${n} ${word}${n > 1 ? 's' : ''}`;

/** Vue mois : une case par jour (semaines complètes), sessions résumées en pastilles colorées par type. */
export const MonthView = ({ days, month, today, selected, sessionsByDay, availableDays, onSelect }: MonthViewProps) => (
  <div className="calendar calendar-month-view">
    <div className="calendar-weekdays" aria-hidden="true">
      {WEEKDAYS.map((d) => (
        <span key={d}>{d}</span>
      ))}
    </div>
    <ol className="calendar-month">
      {days.map((day) => {
        const key = isoDay(day);
        const sessions = sessionsByDay.get(key) ?? [];
        const classes = [
          'calendar-day',
          day.getMonth() !== month && 'is-outside',
          sameDay(day, today) && 'is-today',
          sameDay(day, selected) && 'is-selected',
          availableDays.has(key) && 'has-availability',
        ].filter(Boolean);
        const label = `${formatDay(day, { weekday: 'long', day: 'numeric', month: 'long' })}${sessions.length ? ` : ${plural(sessions.length, 'session')}` : ''}${sameDay(day, today) ? " (aujourd'hui)" : ''}`;

        return (
          <li key={key}>
            <button type="button" className={classes.join(' ')} aria-pressed={sameDay(day, selected)} aria-label={label} onClick={() => onSelect(day)}>
              <span className="calendar-day-number">{day.getDate()}</span>
              {sessions.length > 0 && (
                <span className="calendar-events" aria-hidden="true">
                  {sessions.slice(0, MAX_EVENTS).map((s) => (
                    <span key={s.id} className={`calendar-event ${KIND_CLASS[s.kind]}${s.status === 'done' ? ' is-done' : ''}${s.status === 'missed' ? ' is-missed' : ''}`}>
                      <span className="calendar-event-time">{formatTime(s.startsAt)}</span> {s.course.code}
                    </span>
                  ))}
                  {sessions.length > MAX_EVENTS && <span className="calendar-more">+{sessions.length - MAX_EVENTS}</span>}
                  <span className="calendar-dots">
                    {sessions.map((s) => (
                      <span key={s.id} className={`calendar-dot ${KIND_CLASS[s.kind]}`} />
                    ))}
                  </span>
                </span>
              )}
            </button>
          </li>
        );
      })}
    </ol>
  </div>
);

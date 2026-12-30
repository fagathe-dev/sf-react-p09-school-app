import type { CSSProperties } from 'react';
import { Link } from 'react-router-dom';
import { useAvailableHeight } from '@/hooks/useAvailableHeight';
import type { StudySession } from '@/types/api';
import { plainText } from '@/utils/format';
import { RichText } from '@/components/RichText';
import { fitHourHeight, formatDay, formatTime, isoDay, KIND_CLASS, minutesOfDay, sameDay } from './calendar';

interface WeekViewProps {
  days: Date[];
  today: Date;
  selected: Date;
  hours: { from: number; to: number };
  sessionsByDay: Map<string, StudySession[]>;
  availability: { start: string; end: string }[];
  onSelect: (day: Date) => void;
}

/** Place réservée sous la grille (légende) quand on ajuste la grille à la hauteur de la fenêtre. */
const LEGEND_GAP = 44;
/** En dessous de cette hauteur (px), un bloc n'affiche que son horaire. */
const SHORT_BLOCK_PX = 34;

/** Position verticale d'un intervalle dans la colonne d'un jour (bornée à la plage horaire affichée). */
const place = (start: Date, end: Date, day: Date, hours: { from: number; to: number }, hourPx: number) => {
  const min = hours.from * 60;
  const max = hours.to * 60;
  const top = Math.max(min, sameDay(start, day) ? minutesOfDay(start) : min);
  const bottom = Math.min(max, sameDay(end, day) ? minutesOfDay(end) : max);
  return { top: ((top - min) / 60) * hourPx, height: Math.max(((bottom - top) / 60) * hourPx, 16) };
};

/**
 * Vue semaine : les 7 jours tiennent dans la largeur de la page et la plage horaire dans la hauteur de la fenêtre.
 * Créneaux disponibles hachurés, sessions positionnées à la minute près.
 */
export const WeekView = ({ days, today, selected, hours, sessionsByDay, availability, onSelect }: WeekViewProps) => {
  const [bodyRef, available] = useAvailableHeight<HTMLDivElement>(LEGEND_GAP);
  const slots = Array.from({ length: hours.to - hours.from }, (_, i) => hours.from + i);
  const hourPx = fitHourHeight(available, slots.length);
  const height = slots.length * hourPx;
  const bodyStyle = { '--hour-px': `${hourPx}px` } as CSSProperties;

  return (
    <div className="calendar calendar-week-view">
      <div className="calendar-week-head">
        <span />
        {days.map((day) => (
          <button
            key={isoDay(day)}
            type="button"
            className={`calendar-week-day${sameDay(day, today) ? ' is-today' : ''}${sameDay(day, selected) ? ' is-selected' : ''}`}
            aria-pressed={sameDay(day, selected)}
            onClick={() => onSelect(day)}
          >
            <span className="calendar-week-weekday">{formatDay(day, { weekday: 'short' })}</span>
            <span className="calendar-week-date">{day.getDate()}</span>
          </button>
        ))}
      </div>

      <div className="calendar-week-body" ref={bodyRef} style={bodyStyle}>
        <div className="calendar-hours" style={{ height }} aria-hidden="true">
          {slots.map((h) => (
            <span key={h} style={{ top: (h - hours.from) * hourPx }}>
              {String(h).padStart(2, '0')}:00
            </span>
          ))}
        </div>
        {days.map((day) => {
          const key = isoDay(day);
          const dayStart = day.getTime();
          const dayEnd = new Date(day.getFullYear(), day.getMonth(), day.getDate() + 1).getTime();
          const windows = availability.filter((w) => new Date(w.start).getTime() < dayEnd && new Date(w.end).getTime() > dayStart);

          return (
            <div key={key} className={`calendar-column${sameDay(day, selected) ? ' is-selected' : ''}`} style={{ height }}>
              {windows.map((w) => (
                <span key={w.start} className="calendar-slot" style={place(new Date(w.start), new Date(w.end), day, hours, hourPx)} title={`Créneau disponible ${formatTime(w.start)}–${formatTime(w.end)}`} />
              ))}
              {(sessionsByDay.get(key) ?? []).map((s) => {
                const pos = place(new Date(s.startsAt), new Date(s.endsAt), day, hours, hourPx);
                return (
                  <Link
                    key={s.id}
                    to={`/cours/${s.course.slug}${s.kind === 'study' ? '' : '?tab=quiz'}`}
                    className={`calendar-block ${KIND_CLASS[s.kind]}${s.status === 'done' ? ' is-done' : ''}${s.status === 'missed' ? ' is-missed' : ''}${pos.height < SHORT_BLOCK_PX ? ' is-short' : ''}`}
                    style={pos}
                    title={`${s.kindLabel} · ${s.course.code} · ${plainText(s.course.title)} (${formatTime(s.startsAt)}–${formatTime(s.endsAt)})`}
                  >
                    <span className="calendar-block-time">
                      {formatTime(s.startsAt)}–{formatTime(s.endsAt)}
                      <span className="calendar-block-kind"> · {s.kindLabel}</span>
                    </span>
                    <span className="calendar-block-title"><RichText text={s.course.title} /></span>
                  </Link>
                );
              })}
            </div>
          );
        })}
      </div>
    </div>
  );
};

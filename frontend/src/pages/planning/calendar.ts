import type { StudySession } from '@/types/api';

// Calcul de calendrier (dates locales, semaine du lundi au dimanche). Les jours sont ajoutés via le constructeur
// Date (jamais en millisecondes) : pas de décalage d'un jour aux changements d'heure d'été / d'hiver.

export type CalendarView = 'mois' | 'semaine';

export const startOfDay = (d: Date): Date => new Date(d.getFullYear(), d.getMonth(), d.getDate());

export const addDays = (d: Date, days: number): Date => new Date(d.getFullYear(), d.getMonth(), d.getDate() + days);

export const mondayOf = (d: Date): Date => addDays(startOfDay(d), -((d.getDay() + 6) % 7));

export const isoDay = (d: Date): string =>
  `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

/** « AAAA-MM-JJ » → date locale ; null si la valeur n'est pas une date valide. */
export const parseIsoDay = (value: string | null): Date | null => {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value ?? '');
  if (!match) return null;
  const d = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
  return isoDay(d) === value ? d : null;
};

export const sameDay = (a: Date, b: Date): boolean => isoDay(a) === isoDay(b);

/** Jours affichés : semaines complètes couvrant le mois (5 ou 6 lignes), ou les 7 jours de la semaine. */
export const visibleDays = (anchor: Date, view: CalendarView): Date[] => {
  if (view === 'semaine') {
    const monday = mondayOf(anchor);
    return Array.from({ length: 7 }, (_, i) => addDays(monday, i));
  }
  const first = new Date(anchor.getFullYear(), anchor.getMonth(), 1);
  const last = new Date(anchor.getFullYear(), anchor.getMonth() + 1, 0);
  const start = mondayOf(first);
  const count = Math.round((addDays(mondayOf(last), 7).getTime() - start.getTime()) / 86_400_000);
  return Array.from({ length: count }, (_, i) => addDays(start, i));
};

/** Mois ou semaine précédent(e) / suivant(e) ; en vue mois, on se place sur le 1er (ou aujourd'hui s'il en fait partie). */
export const shiftAnchor = (anchor: Date, view: CalendarView, step: number, today: Date): Date => {
  if (view === 'semaine') return addDays(anchor, 7 * step);
  const target = new Date(anchor.getFullYear(), anchor.getMonth() + step, 1);
  return target.getFullYear() === today.getFullYear() && target.getMonth() === today.getMonth() ? startOfDay(today) : target;
};

/** Sessions regroupées par jour de début (clé AAAA-MM-JJ), dans l'ordre chronologique. */
export const groupByDay = (sessions: StudySession[]): Map<string, StudySession[]> => {
  const groups = new Map<string, StudySession[]>();
  for (const s of [...sessions].sort((a, b) => a.startsAt.localeCompare(b.startsAt))) {
    const key = isoDay(new Date(s.startsAt));
    groups.set(key, [...(groups.get(key) ?? []), s]);
  }
  return groups;
};

export const minutesOfDay = (d: Date): number => d.getHours() * 60 + d.getMinutes();

/** Plage horaire de la vue semaine : englobe sessions et créneaux, au moins 8 h → 20 h, arrondie à l'heure. */
export const hourRange = (intervals: { start: string; end: string }[]): { from: number; to: number } => {
  let from = 8;
  let to = 20;
  for (const { start, end } of intervals) {
    const s = new Date(start);
    const e = new Date(end);
    from = Math.min(from, Math.floor(minutesOfDay(s) / 60));
    to = Math.max(to, sameDay(s, e) ? Math.ceil(minutesOfDay(e) / 60) : 24);
  }
  return { from: Math.max(0, from), to: Math.min(24, to) };
};

/**
 * Hauteur d'une heure dans la vue semaine pour que toute la plage horaire tienne dans la hauteur disponible,
 * bornée pour rester lisible (en dessous du minimum, la page défile un peu).
 */
export const fitHourHeight = (available: number | null, hours: number, min = 36, max = 72): number => {
  if (available === null || hours <= 0) return 48;
  return Math.max(min, Math.min(max, Math.floor(available / hours)));
};

const fr = (options: Intl.DateTimeFormatOptions) => new Intl.DateTimeFormat('fr-FR', options);
const TIME = fr({ hour: '2-digit', minute: '2-digit' });

export const formatTime = (iso: string): string => TIME.format(new Date(iso));

export const formatDay = (d: Date, options: Intl.DateTimeFormatOptions): string => fr(options).format(d);

/** Titre de la barre d'outils : « décembre 2026 » ou « 14 → 20 déc. 2026 ». */
export const periodTitle = (days: Date[], anchor: Date, view: CalendarView): string => {
  if (view === 'mois') return formatDay(anchor, { month: 'long', year: 'numeric' });
  const first = days[0] ?? anchor;
  const last = days[days.length - 1] ?? anchor;
  return `${formatDay(first, { day: 'numeric', month: 'short' })} → ${formatDay(last, { day: 'numeric', month: 'short', year: 'numeric' })}`;
};

export const WEEKDAYS = ['lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.'];

export const KIND_CLASS: Record<StudySession['kind'], string> = { study: 'kind-study', quiz: 'kind-quiz', retake: 'kind-retake' };

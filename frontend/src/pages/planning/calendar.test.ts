import { describe, expect, it } from 'vitest';
import type { StudySession } from '@/types/api';
import { addDays, fitHourHeight, groupByDay, hourRange, isoDay, mondayOf, parseIsoDay, shiftAnchor, visibleDays } from './calendar';

const session = (startsAt: string, endsAt: string): StudySession => ({
  id: startsAt,
  kind: 'study',
  kindLabel: 'Étude',
  reason: null,
  status: 'planned',
  startsAt,
  endsAt,
  course: { slug: 'c', code: 'C1', title: 'Cours', moduleSlug: 'm', moduleCode: 'M1', moduleTitle: 'Module', domain: 'SQL' },
});

describe('calendrier du planning', () => {
  it('couvre décembre 2026 en 5 semaines, du lundi 30 novembre au dimanche 3 janvier', () => {
    const days = visibleDays(new Date(2026, 11, 12), 'mois');
    expect(days).toHaveLength(35);
    expect(isoDay(days[0] as Date)).toBe('2026-11-30');
    expect(isoDay(days[34] as Date)).toBe('2027-01-03');
  });

  it('passe à 6 semaines quand le mois déborde (août 2026)', () => {
    const days = visibleDays(new Date(2026, 7, 1), 'mois');
    expect(days).toHaveLength(42);
    expect(isoDay(days[0] as Date)).toBe('2026-07-27');
  });

  it('donne les 7 jours de la semaine, du lundi au dimanche', () => {
    const days = visibleDays(new Date(2026, 11, 12), 'semaine').map(isoDay);
    expect(days).toEqual(['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12', '2026-12-13']);
  });

  it('ne se décale pas au passage à l’heure d’hiver (25 octobre 2026)', () => {
    expect(isoDay(addDays(new Date(2026, 9, 19), 7))).toBe('2026-10-26');
    expect(isoDay(mondayOf(new Date(2026, 9, 25, 23, 30)))).toBe('2026-10-19');
  });

  it('navigue de mois en mois en se plaçant sur le 1er, ou sur aujourd’hui', () => {
    const today = new Date(2026, 11, 12);
    expect(isoDay(shiftAnchor(new Date(2026, 10, 30), 'mois', 1, today))).toBe('2026-12-12');
    expect(isoDay(shiftAnchor(new Date(2026, 11, 31), 'mois', 1, today))).toBe('2027-01-01');
    expect(isoDay(shiftAnchor(new Date(2026, 11, 12), 'semaine', -1, today))).toBe('2026-12-05');
  });

  it('refuse les dates invalides dans l’URL', () => {
    expect(parseIsoDay('2026-02-30')).toBeNull();
    expect(parseIsoDay('demain')).toBeNull();
    expect(isoDay(parseIsoDay('2026-12-14') as Date)).toBe('2026-12-14');
  });

  it('regroupe les sessions par jour et dans l’ordre chronologique', () => {
    const a = new Date(2026, 11, 14, 18, 30).toISOString();
    const b = new Date(2026, 11, 14, 9, 0).toISOString();
    const c = new Date(2026, 11, 15, 9, 0).toISOString();
    const groups = groupByDay([session(a, a), session(c, c), session(b, b)]);
    expect([...groups.keys()]).toEqual(['2026-12-14', '2026-12-15']);
    expect(groups.get('2026-12-14')?.map((s) => s.startsAt)).toEqual([b, a]);
  });

  it('élargit la plage horaire de la vue semaine aux sessions tardives', () => {
    const start = new Date(2026, 11, 14, 7, 15).toISOString();
    const end = new Date(2026, 11, 14, 21, 40).toISOString();
    expect(hourRange([])).toEqual({ from: 8, to: 20 });
    expect(hourRange([{ start, end }])).toEqual({ from: 7, to: 22 });
  });

  it("ajuste la hauteur d'une heure à l'écran, dans des bornes lisibles", () => {
    expect(fitHourHeight(null, 13)).toBe(48);
    expect(fitHourHeight(650, 13)).toBe(50);
    expect(fitHourHeight(300, 13)).toBe(36);
    expect(fitHourHeight(2000, 13)).toBe(72);
  });
});

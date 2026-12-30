import { useMemo, useState } from 'react';
import { Button, EmptyState, SegmentedControl, type SegmentedOption } from 'core-react/ui';
import { useSearchParams } from 'react-router-dom';
import { Icon } from '@/components/Icon';
import { Alert, PageError, PageHeader, Spinner } from '@/components/ui';
import { useAsync } from '@/hooks/useAsync';
import { getErrorMessage } from '@/http/apiError';
import { fetchPlanning, regeneratePlanning } from '@/services/profile.api';
import { useTracksStore } from '@/stores/tracks.store';
import { formatDate } from '@/utils/format';
import { DayPanel } from './planning/DayPanel';
import { MonthView } from './planning/MonthView';
import { WeekView } from './planning/WeekView';
import { addDays, type CalendarView, groupByDay, hourRange, isoDay, parseIsoDay, periodTitle, shiftAnchor, startOfDay, visibleDays } from './planning/calendar';

const VIEWS: SegmentedOption<CalendarView>[] = [
  { value: 'mois', label: 'Mois', icon: 'calendar' },
  { value: 'semaine', label: 'Semaine', icon: 'calendar-week' },
];

/**
 * Planning adaptatif en calendrier (vue mois ou semaine) : sessions d'étude, de quiz et de reprise réparties
 * sur les créneaux déclarés. La vue et le jour sélectionné vivent dans l'URL (?vue=semaine&date=2026-12-14).
 */
export const PlanningPage = () => {
  const version = useTracksStore((s) => s.version);
  const [params, setParams] = useSearchParams();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const today = startOfDay(new Date());
  const view: CalendarView = params.get('vue') === 'semaine' ? 'semaine' : 'mois';
  const selected = parseIsoDay(params.get('date')) ?? today;
  const days = visibleDays(selected, view);
  // Borne « to » exclusive côté API : le lendemain du dernier jour affiché.
  const from = isoDay(days[0] ?? selected);
  const to = isoDay(addDays(days[days.length - 1] ?? selected, 1));
  const planning = useAsync(() => fetchPlanning(from, to), [from, to, version]);

  const sessionsByDay = useMemo(() => groupByDay(planning.data?.sessions ?? []), [planning.data]);
  const availability = useMemo(() => planning.data?.availability ?? [], [planning.data]);
  const availableDays = useMemo(() => new Set(availability.map((w) => isoDay(new Date(w.start)))), [availability]);
  const hours = useMemo(
    () => hourRange([...availability, ...(planning.data?.sessions ?? []).map((s) => ({ start: s.startsAt, end: s.endsAt }))]),
    [availability, planning.data],
  );

  const navigate = (next: { view?: CalendarView; date?: Date }) => {
    const nextParams = new URLSearchParams(params);
    nextParams.set('vue', next.view ?? view);
    nextParams.set('date', isoDay(next.date ?? selected));
    setParams(nextParams, { replace: true });
  };

  const regenerate = async () => {
    setBusy(true);
    setError(null);
    try {
      await regeneratePlanning();
      planning.reload();
    } catch (err) {
      setError(getErrorMessage(err, 'Planning non régénéré.'));
    } finally {
      setBusy(false);
    }
  };

  const selectedKey = isoDay(selected);
  const dayStart = selected.getTime();
  const dayEnd = addDays(selected, 1).getTime();
  const dayWindows = availability.filter((w) => new Date(w.start).getTime() < dayEnd && new Date(w.end).getTime() > dayStart);
  const periodLabel = view === 'mois' ? 'Mois' : 'Semaine';

  return (
    <>
      <PageHeader
        eyebrow="Planning"
        title="Mon planning de révision"
        lead="Les sessions suivent l'ordre de votre parcours actif et s'adaptent à vos résultats (reprises après échec, quiz d'audit)."
        actions={
          <>
            <Button href="/profil#disponibilites" $variant="ghost">
              <Icon name="settings" size={16} /> Disponibilités
            </Button>
            <Button $loading={busy} disabled={busy} onClick={() => void regenerate()}>
              <Icon name="refresh" size={16} /> Recalculer
            </Button>
          </>
        }
      />

      {error && (
        <Alert variant="danger" onClose={() => setError(null)}>
          {error}
        </Alert>
      )}

      <div className="calendar-toolbar">
        <div className="btn-group">
          <Button $variant="outline" aria-label={`${periodLabel} précédent${view === 'semaine' ? 'e' : ''}`} onClick={() => navigate({ date: shiftAnchor(selected, view, -1, today) })}>
            <Icon name="arrowLeft" size={16} />
          </Button>
          <Button $variant="outline" onClick={() => navigate({ date: today })}>
            Aujourd'hui
          </Button>
          <Button $variant="outline" aria-label={`${periodLabel} suivant${view === 'semaine' ? 'e' : ''}`} onClick={() => navigate({ date: shiftAnchor(selected, view, 1, today) })}>
            <Icon name="arrowRight" size={16} />
          </Button>
        </div>
        <h2 className="calendar-title" aria-live="polite">
          {periodTitle(days, selected, view)}
        </h2>
        <SegmentedControl options={VIEWS} value={view} onChange={(v) => navigate({ view: v })} aria-label="Affichage du calendrier" size="sm" />
      </div>

      {planning.error && <PageError message={planning.error} onRetry={planning.reload} />}

      <div className={`planning-layout${view === 'semaine' ? ' is-week' : ''}${planning.loading ? ' is-loading' : ''}`}>
        <div className="stack stack-sm">
          {view === 'mois' ? (
            <MonthView days={days} month={selected.getMonth()} today={today} selected={selected} sessionsByDay={sessionsByDay} availableDays={availableDays} onSelect={(d) => navigate({ date: d })} />
          ) : (
            <WeekView days={days} today={today} selected={selected} hours={hours} sessionsByDay={sessionsByDay} availability={availability} onSelect={(d) => navigate({ date: d })} />
          )}
          <div className="calendar-legend text-small text-muted">
            <span>
              <span className="calendar-dot kind-study" /> Étude
            </span>
            <span>
              <span className="calendar-dot kind-quiz" /> Quiz
            </span>
            <span>
              <span className="calendar-dot kind-retake" /> Reprise
            </span>
            <span>
              <span className="calendar-legend-slot" /> Créneau disponible
            </span>
          </div>
        </div>

        <div className="stack stack-sm">
          {planning.loading && !planning.data ? <Spinner label="Chargement du planning…" /> : <DayPanel day={selected} sessions={sessionsByDay.get(selectedKey) ?? []} windows={dayWindows} />}
          {planning.data && planning.data.sessions.length === 0 && (
            <EmptyState icon="calendar" title="Aucune session sur cette période." description="Déclarez vos créneaux disponibles dans votre profil, puis cliquez sur « Recalculer »." />
          )}
        </div>
      </div>

      {planning.data?.generatedAt && <p className="text-xs text-muted mt-2">Calculé le {formatDate(planning.data.generatedAt, { dateStyle: 'medium', timeStyle: 'short' })}.</p>}
    </>
  );
};

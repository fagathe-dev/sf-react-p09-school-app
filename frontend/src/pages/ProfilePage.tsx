import { useState, type FormEvent } from 'react';
import { Badge, Button, Card, Checkbox, Table, Tbody, Td, TextField, Th, Thead, TRow } from 'core-react/ui';
import { Alert, PageError, PageHeader, Spinner } from '@/components/ui';
import { useAsync } from '@/hooks/useAsync';
import { getErrorMessage, getFieldErrors } from '@/http/apiError';
import { PriorLearningForm } from '@/components/PriorLearningForm';
import { changePassword, fetchAvailability, fetchEnrollments, fetchPriorLearning, saveAvailability, saveEnrollments, updateAccount } from '@/services/profile.api';
import { useAuthStore } from '@/stores/auth.store';
import { TRACK_CODES, useTracksStore } from '@/stores/tracks.store';
import type { AvailabilityView, EnrollmentsView, PriorLearningView, TrackCategory } from '@/types/api';

type Feedback = { variant: 'success' | 'danger'; message: string } | null;

const AccountCard = () => {
  const user = useAuthStore((s) => s.user);
  const setUser = useAuthStore((s) => s.setUser);
  const [displayName, setDisplayName] = useState(user?.displayName ?? '');
  const [email, setEmail] = useState(user?.email ?? '');
  const [fields, setFields] = useState<Record<string, string>>({});
  const [feedback, setFeedback] = useState<Feedback>(null);
  const [saving, setSaving] = useState(false);

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setSaving(true);
    setFields({});
    setFeedback(null);
    try {
      setUser(await updateAccount({ displayName, email }));
      setFeedback({ variant: 'success', message: 'Profil enregistré.' });
    } catch (err) {
      setFields(getFieldErrors(err));
      setFeedback({ variant: 'danger', message: getErrorMessage(err, 'Profil non enregistré.') });
    } finally {
      setSaving(false);
    }
  };

  return (
    <form className="card-form" onSubmit={submit} noValidate>
      <Card className="card">
        <Card.Header>
          <Card.Title as="h2">Compte</Card.Title>
        </Card.Header>
        <Card.Body className="stack stack-sm">
          {feedback && <Alert variant={feedback.variant}>{feedback.message}</Alert>}
          <TextField id="displayName" label="Nom affiché" value={displayName} error={fields.displayName} onChange={(e) => setDisplayName(e.target.value)} />
          <TextField id="email" type="email" label="Adresse e-mail" value={email} error={fields.email} onChange={(e) => setEmail(e.target.value)} />
        </Card.Body>
        <Card.Footer className="row row-end">
          <Button type="submit" $loading={saving} disabled={saving}>
            Enregistrer
          </Button>
        </Card.Footer>
      </Card>
    </form>
  );
};

const PasswordCard = () => {
  const [current, setCurrent] = useState('');
  const [next, setNext] = useState('');
  const [fields, setFields] = useState<Record<string, string>>({});
  const [feedback, setFeedback] = useState<Feedback>(null);
  const [saving, setSaving] = useState(false);

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setSaving(true);
    setFields({});
    setFeedback(null);
    try {
      const res = await changePassword(current, next);
      setFeedback({ variant: 'success', message: res.message });
      setCurrent('');
      setNext('');
    } catch (err) {
      setFields(getFieldErrors(err));
      setFeedback({ variant: 'danger', message: getErrorMessage(err, 'Mot de passe non modifié.') });
    } finally {
      setSaving(false);
    }
  };

  return (
    <form className="card-form" onSubmit={submit} noValidate>
      <Card className="card">
        <Card.Header>
          <Card.Title as="h2">Mot de passe</Card.Title>
        </Card.Header>
        <Card.Body className="stack stack-sm">
          {feedback && <Alert variant={feedback.variant}>{feedback.message}</Alert>}
          <TextField
            id="currentPassword"
            type="password"
            autoComplete="current-password"
            label="Mot de passe actuel"
            value={current}
            error={fields.currentPassword}
            onChange={(e) => setCurrent(e.target.value)}
          />
          <TextField
            id="newPassword"
            type="password"
            autoComplete="new-password"
            label="Nouveau mot de passe"
            hint="10 caractères au minimum."
            value={next}
            error={fields.newPassword}
            onChange={(e) => setNext(e.target.value)}
          />
        </Card.Body>
        <Card.Footer className="row row-end">
          <Button type="submit" $loading={saving} disabled={saving || !current || !next}>
            Modifier
          </Button>
        </Card.Footer>
      </Card>
    </form>
  );
};

const slotKey = (weekday: number, period: string) => `${weekday}:${period}`;

const AvailabilityCard = ({ initial }: { initial: AvailabilityView }) => {
  const [slots, setSlots] = useState(() => new Set(initial.slots.map((s) => slotKey(s.weekday, s.period))));
  const [feedback, setFeedback] = useState<Feedback>(null);
  const [saving, setSaving] = useState(false);

  const toggle = (key: string) =>
    setSlots((prev) => {
      const next = new Set(prev);
      if (next.has(key)) next.delete(key);
      else next.add(key);
      return next;
    });

  const save = async () => {
    setSaving(true);
    setFeedback(null);
    try {
      const payload = [...slots].map((key) => {
        const [weekday = '0', period = ''] = key.split(':');
        return { weekday: Number(weekday), period };
      });
      const res = await saveAvailability(payload);
      setSlots(new Set(res.slots.map((s) => slotKey(s.weekday, s.period))));
      setFeedback({ variant: 'success', message: 'Disponibilités enregistrées : le planning a été recalculé.' });
    } catch (err) {
      setFeedback({ variant: 'danger', message: getErrorMessage(err, 'Disponibilités non enregistrées.') });
    } finally {
      setSaving(false);
    }
  };

  return (
    <Card as="section" id="disponibilites" className="card availability-grid">
      <Card.Header>
        <Card.Title as="h2">Disponibilités hebdomadaires</Card.Title>
      </Card.Header>
      <Card.Body className="stack">
        {feedback && <Alert variant={feedback.variant}>{feedback.message}</Alert>}
        <div className="table-wrap">
          <Table $dense $hoverable className="data-table">
            <Thead>
              <TRow>
                <Th scope="col">Jour</Th>
                {initial.periods.map((p) => (
                  <Th key={p.value} scope="col" $align="center">
                    {p.label}
                    <div className="text-xs text-mono text-muted">{p.intervals.map((i) => i.join('–')).join(' / ')}</div>
                  </Th>
                ))}
              </TRow>
            </Thead>
            <Tbody>
              {initial.weekdays.map((d) => (
                <TRow key={d.value}>
                  <Th scope="row">{d.label}</Th>
                  {initial.periods.map((p) => {
                    const key = slotKey(d.value, p.value);
                    return (
                      <Td key={p.value} $align="center">
                        <Checkbox aria-label={`${d.label} — ${p.label}`} checked={slots.has(key)} onChange={() => toggle(key)} />
                      </Td>
                    );
                  })}
                </TRow>
              ))}
            </Tbody>
          </Table>
        </div>
      </Card.Body>
      <Card.Footer className="row row-end">
        <Button $loading={saving} disabled={saving} onClick={() => void save()}>
          Enregistrer mes créneaux
        </Button>
      </Card.Footer>
    </Card>
  );
};

const CATEGORY_LABELS: Record<TrackCategory, string> = { data: 'Métiers de la data', compta: 'Comptabilité et finance' };

/** Acquis : diplôme déjà obtenu et UE dispensées (même formulaire que l'accueil). */
const PriorLearningCard = ({ initial, onSaved }: { initial: PriorLearningView; onSaved: () => void }) => {
  const user = useAuthStore((s) => s.user);
  const setUser = useAuthStore((s) => s.setUser);
  const reloadTracks = useTracksStore((s) => s.load);
  const [feedback, setFeedback] = useState<Feedback>(null);

  const saved = async (view: PriorLearningView) => {
    if (user) setUser({ ...user, onboardedAt: view.onboardedAt, priorDiploma: view.priorDiploma });
    await reloadTracks(true);
    onSaved();
    setFeedback({ variant: 'success', message: 'Acquis enregistrés : parcours et planning mis à jour.' });
  };

  return (
    <Card as="section" id="acquis" className="card">
      <Card.Header>
        <Card.Title as="h2">Mes acquis</Card.Title>
      </Card.Header>
      <Card.Body className="stack stack-sm">
        {feedback && <Alert variant={feedback.variant}>{feedback.message}</Alert>}
        <PriorLearningForm initial={initial} onSaved={saved} submitLabel="Enregistrer mes acquis" />
      </Card.Body>
    </Card>
  );
};

const EnrollmentsCard = ({ initial }: { initial: EnrollmentsView }) => {
  const reloadTracks = useTracksStore((s) => s.load);
  const [view, setView] = useState(initial);
  const [selected, setSelected] = useState(() => initial.tracks.filter((t) => t.enrolled).map((t) => t.slug));
  const [feedback, setFeedback] = useState<Feedback>(null);
  const [saving, setSaving] = useState(false);

  const toggle = (slug: string) => setSelected((prev) => (prev.includes(slug) ? prev.filter((s) => s !== slug) : [...prev, slug]));

  const save = async () => {
    setSaving(true);
    setFeedback(null);
    try {
      const res = await saveEnrollments(selected);
      setView(res);
      setSelected(res.tracks.filter((t) => t.enrolled).map((t) => t.slug));
      await reloadTracks(true);
      setFeedback({ variant: 'success', message: 'Parcours mis à jour.' });
    } catch (err) {
      setFeedback({ variant: 'danger', message: getErrorMessage(err, 'Inscriptions non enregistrées.') });
    } finally {
      setSaving(false);
    }
  };

  return (
    <Card as="section" className="card">
      <Card.Header>
        <Card.Title as="h2">Mes parcours</Card.Title>
        <span className="text-small text-muted">{view.maxTracks} parcours au maximum</span>
      </Card.Header>
      <Card.Body className="stack stack-sm">
        {feedback && <Alert variant={feedback.variant}>{feedback.message}</Alert>}
        {(['data', 'compta'] as const).map((category) => {
          const tracks = view.tracks.filter((t) => t.category === category);
          if (tracks.length === 0) return null;
          return (
            <fieldset key={category} className="form-fieldset">
              <legend className="form-label">{CATEGORY_LABELS[category]}</legend>
              <div className="stack stack-sm">
                {tracks.map((t) => {
                  const checked = selected.includes(t.slug);
                  // Diplôme fermé tant que le précédent n'est pas terminé ou déclaré acquis
                  const disabled = !checked && (t.locked || selected.length >= view.maxTracks);
                  const prerequisite = view.tracks.find((p) => p.slug === t.prerequisite)?.title ?? t.prerequisite;
                  return (
                    <label key={t.slug} className={`track-choice${checked ? ' is-active' : ''}${disabled ? ' is-disabled' : ''}`}>
                      <Checkbox checked={checked} disabled={disabled} onChange={() => toggle(t.slug)} />
                      <span className="flex-1">
                        <Badge $variant="primary" className="text-mono">
                          {TRACK_CODES[t.slug] ?? '—'}
                        </Badge>{' '}
                        <strong>{t.title}</strong>
                        {t.acquired && (
                          <>
                            {' '}
                            <Badge $variant="success">Acquis</Badge>
                          </>
                        )}
                        <span className="form-hint d-block">
                          {t.level}
                          {view.activeTrack === t.slug ? ' · parcours actif' : ''}
                          {t.acquired ? ' · relecture libre' : ''}
                          {t.locked && prerequisite ? ` · s'ouvre après ${prerequisite}` : ''}
                        </span>
                      </span>
                    </label>
                  );
                })}
              </div>
            </fieldset>
          );
        })}
      </Card.Body>
      <Card.Footer className="row row-end">
        <Button $loading={saving} disabled={saving} onClick={() => void save()}>
          Enregistrer
        </Button>
      </Card.Footer>
    </Card>
  );
};

/** Profil : compte, mot de passe, acquis, parcours suivis (2 au maximum) et créneaux de révision. */
export const ProfilePage = () => {
  const availability = useAsync(fetchAvailability, []);
  const enrollments = useAsync(fetchEnrollments, []);
  const prior = useAsync(fetchPriorLearning, []);

  return (
    <>
      <PageHeader eyebrow="Profil" title="Mon profil" />
      <div className="stack stack-lg">
        <div className="grid grid-2">
          <AccountCard />
          <PasswordCard />
        </div>
        {prior.loading && <Spinner />}
        {prior.error && <PageError message={prior.error} onRetry={prior.reload} />}
        {prior.data && <PriorLearningCard initial={prior.data} onSaved={enrollments.reload} />}
        {enrollments.loading && <Spinner />}
        {enrollments.error && <PageError message={enrollments.error} onRetry={enrollments.reload} />}
        {enrollments.data && <EnrollmentsCard key={JSON.stringify(enrollments.data.tracks.map((t) => [t.slug, t.locked, t.acquired]))} initial={enrollments.data} />}
        {availability.loading && <Spinner />}
        {availability.error && <PageError message={availability.error} onRetry={availability.reload} />}
        {availability.data && <AvailabilityCard initial={availability.data} />}
      </div>
    </>
  );
};

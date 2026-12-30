import { useState, type FormEvent } from 'react';
import { Button, TextField } from 'core-react/ui';
import { Link, useNavigate } from 'react-router-dom';
import { Alert } from '@/components/ui';
import { getErrorMessage, getFieldErrors } from '@/http/apiError';
import { ONBOARDING_PATH } from '@/router/paths';
import { register } from '@/services/auth.api';
import { useAuthStore } from '@/stores/auth.store';

/**
 * Inscription : l'API renvoie directement un JWT (201). Sans mailer actif, le compte est vérifié d'office.
 * Aucun parcours n'est choisi ici : l'accueil « Vos acquis » suit, puis le choix des parcours.
 */
export const RegisterPage = () => {
  const navigate = useNavigate();
  const setSession = useAuthStore((s) => s.setSession);
  const [form, setForm] = useState({ displayName: '', email: '', password: '' });
  const [error, setError] = useState<string | null>(null);
  const [fields, setFields] = useState<Record<string, string>>({});
  const [sending, setSending] = useState(false);

  const update = (key: keyof typeof form) => (value: string) => setForm((f) => ({ ...f, [key]: value }));

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setSending(true);
    setError(null);
    setFields({});
    try {
      setSession(await register(form));
      navigate(ONBOARDING_PATH, { replace: true });
    } catch (err) {
      setFields(getFieldErrors(err));
      setError(getErrorMessage(err, 'Inscription impossible.'));
    } finally {
      setSending(false);
    }
  };

  return (
    <>
      <h1>Créer un compte</h1>
      <p className="auth-lead">Vous indiquerez ensuite ce que vous avez déjà acquis, puis choisirez vos parcours.</p>
      <form onSubmit={submit} noValidate className="stack">
        {error && <Alert variant="danger">{error}</Alert>}
        <TextField id="displayName" autoComplete="name" label="Nom affiché" value={form.displayName} error={fields.displayName} onChange={(e) => update('displayName')(e.target.value)} required />
        <TextField id="email" type="email" autoComplete="email" label="Adresse e-mail" value={form.email} error={fields.email} onChange={(e) => update('email')(e.target.value)} required />
        <TextField
          id="password"
          type="password"
          autoComplete="new-password"
          minLength={10}
          label="Mot de passe"
          hint="10 caractères au minimum."
          value={form.password}
          error={fields.password}
          onChange={(e) => update('password')(e.target.value)}
          required
        />
        <Button type="submit" $variant="tertiary" $size="lg" $fullWidth $loading={sending} disabled={sending}>
          Créer mon compte
        </Button>
      </form>
      <p className="auth-switch">
        Déjà inscrit ? <Link to="/login">Se connecter</Link>
      </p>
    </>
  );
};

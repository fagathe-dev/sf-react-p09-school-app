import { useState, type FormEvent } from 'react';
import { Button, TextField } from 'core-react/ui';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { Alert } from '@/components/ui';
import { getErrorMessage, getFieldErrors } from '@/http/apiError';
import { resetPassword } from '@/services/auth.api';

/** Lien reçu par e-mail : /reset-password?token=… (jeton à usage unique, 60 min). */
export const ResetPasswordPage = () => {
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const token = params.get('token') ?? '';
  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const [sending, setSending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fields, setFields] = useState<Record<string, string>>({});

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    if (password !== confirm) {
      setFields({ confirm: 'Les deux mots de passe ne correspondent pas.' });
      return;
    }
    setSending(true);
    setError(null);
    setFields({});
    try {
      await resetPassword(token, password);
      navigate('/login?reset=1', { replace: true });
    } catch (err) {
      setFields(getFieldErrors(err));
      setError(getErrorMessage(err, 'Réinitialisation impossible.'));
    } finally {
      setSending(false);
    }
  };

  if (!token) {
    return (
      <>
        <h1>Lien incomplet</h1>
        <Alert variant="warning">Ce lien de réinitialisation est incomplet. Refaites une demande.</Alert>
        <p className="auth-switch">
          <Link to="/forgot-password">Nouvelle demande</Link>
        </p>
      </>
    );
  }

  return (
    <>
      <h1>Nouveau mot de passe</h1>
      <p className="auth-lead">Choisissez un mot de passe d'au moins 10 caractères.</p>
      <form onSubmit={submit} noValidate className="stack mt-2">
        {error && <Alert variant="danger">{error}</Alert>}
        <TextField id="password" type="password" autoComplete="new-password" label="Mot de passe" value={password} error={fields.password} onChange={(e) => setPassword(e.target.value)} required />
        <TextField id="confirm" type="password" autoComplete="new-password" label="Confirmation" value={confirm} error={fields.confirm} onChange={(e) => setConfirm(e.target.value)} required />
        <Button type="submit" $size="lg" $fullWidth $loading={sending} disabled={sending}>
          Enregistrer
        </Button>
      </form>
    </>
  );
};

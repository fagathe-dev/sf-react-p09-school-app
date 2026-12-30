import { useState, type FormEvent } from 'react';
import { Button, TextField } from 'core-react/ui';
import { Link } from 'react-router-dom';
import { Alert } from '@/components/ui';
import { getErrorMessage } from '@/http/apiError';
import { forgotPassword } from '@/services/auth.api';

/**
 * Mot de passe oublié : réponse neutre (aucune information sur l'existence du compte). Tant que le mailer est
 * désactivé (MAILER_ENABLED=false), aucun e-mail ne part : on le dit clairement plutôt que de faire attendre.
 */
export const ForgotPasswordPage = () => {
  const [email, setEmail] = useState('');
  const [sending, setSending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [done, setDone] = useState<{ message: string; mailerEnabled: boolean } | null>(null);

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setSending(true);
    setError(null);
    try {
      const res = await forgotPassword(email);
      setDone({ message: res.message, mailerEnabled: res.mailerEnabled ?? false });
    } catch (err) {
      setError(getErrorMessage(err, 'Demande impossible.'));
    } finally {
      setSending(false);
    }
  };

  return (
    <>
      <h1>Mot de passe oublié</h1>
      <p className="auth-lead">Indiquez l'adresse de votre compte pour recevoir un lien de réinitialisation.</p>
      {done ? (
        <div className="stack">
          <Alert variant="success">{done.message}</Alert>
          {!done.mailerEnabled && (
            <Alert variant="info">L'envoi d'e-mails n'est pas encore activé sur cette plateforme : contactez votre formateur pour réinitialiser votre accès.</Alert>
          )}
        </div>
      ) : (
        <form onSubmit={submit} noValidate className="stack mt-2">
          {error && <Alert variant="danger">{error}</Alert>}
          <TextField id="email" type="email" autoComplete="email" label="Adresse e-mail" value={email} onChange={(e) => setEmail(e.target.value)} required />
          <Button type="submit" $size="lg" $fullWidth $loading={sending} disabled={sending}>
            Envoyer le lien
          </Button>
        </form>
      )}
      <p className="auth-switch">
        <Link to="/login">Retour à la connexion</Link>
      </p>
    </>
  );
};

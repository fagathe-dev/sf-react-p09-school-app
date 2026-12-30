import { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { Alert, Spinner } from '@/components/ui';
import { getErrorMessage } from '@/http/apiError';
import { verifyEmail } from '@/services/auth.api';

/** Lien de confirmation d'adresse (/verify-email?token=…), utilisé seulement quand le mailer est actif. */
export const VerifyEmailPage = () => {
  const [params] = useSearchParams();
  const token = params.get('token') ?? '';
  const [outcome, setOutcome] = useState<{ ok: boolean; message: string } | null>(null);

  useEffect(() => {
    if (!token) return;
    let active = true;
    verifyEmail(token)
      .then((res) => active && setOutcome({ ok: true, message: res.message }))
      .catch((err: unknown) => active && setOutcome({ ok: false, message: getErrorMessage(err, 'Confirmation impossible.') }));
    return () => {
      active = false;
    };
  }, [token]);

  const shown = token ? outcome : { ok: false, message: 'Lien de confirmation incomplet.' };

  return (
    <>
      <h1>Confirmation de l'adresse</h1>
      {!shown && <Spinner label="Vérification du lien…" />}
      {shown && <Alert variant={shown.ok ? 'success' : 'danger'}>{shown.message}</Alert>}
      <p className="auth-switch">
        <Link to="/">Accéder à mon espace</Link>
      </p>
    </>
  );
};

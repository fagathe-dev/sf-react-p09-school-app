import { useState, type FormEvent } from 'react';
import { Button, HelperText, IconButton, Input, InputGroup, Label, TextField } from 'core-react/ui';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { ICON_NAMES } from '@/components/iconNames';
import { Alert } from '@/components/ui';
import { getErrorMessage, getFieldErrors } from '@/http/apiError';
import { safeRedirect } from '@/router/safeRedirect';
import { login } from '@/services/auth.api';
import { useAuthStore } from '@/stores/auth.store';

/** Connexion directe : POST /api/login → JWT, puis ouverture immédiate du LMS. */
export const LoginPage = () => {
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const setSession = useAuthStore((s) => s.setSession);
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fields, setFields] = useState<Record<string, string>>({});
  const [sending, setSending] = useState(false);

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setSending(true);
    setError(null);
    setFields({});
    try {
      setSession(await login(email, password));
      navigate(safeRedirect(params.get('redirect')), { replace: true });
    } catch (err) {
      setFields(getFieldErrors(err));
      setError(getErrorMessage(err, 'Connexion impossible.'));
    } finally {
      setSending(false);
    }
  };

  return (
    <>
      <h1>Connexion</h1>
      <p className="auth-lead">Reprenez votre parcours là où vous l'avez laissé.</p>
      {params.get('reset') === '1' && <Alert variant="success">Mot de passe modifié : vous pouvez vous connecter.</Alert>}
      <form onSubmit={submit} noValidate className="stack mt-2">
        {error && <Alert variant="danger">{error}</Alert>}
        <TextField id="email" type="email" autoComplete="email" label="Adresse e-mail" value={email} error={fields.email} onChange={(e) => setEmail(e.target.value)} required />
        <div className="form-field">
          <div className="row row-between">
            <Label htmlFor="password">Mot de passe</Label>
            <Link to="/forgot-password" className="text-small">
              Mot de passe oublié ?
            </Link>
          </div>
          <InputGroup
            rightAddon={
              <IconButton
                name={ICON_NAMES[showPassword ? 'eyeOff' : 'eye']}
                size="sm"
                variant="ghost"
                onClick={() => setShowPassword((v) => !v)}
                aria-label={showPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}
              />
            }
          >
            <Input
              id="password"
              type={showPassword ? 'text' : 'password'}
              autoComplete="current-password"
              value={password}
              $validationState={fields.password ? 'invalid' : undefined}
              onChange={(e) => setPassword(e.target.value)}
              required
            />
          </InputGroup>
          {fields.password && <HelperText $state="invalid">{fields.password}</HelperText>}
        </div>
        <Button type="submit" $size="lg" $fullWidth $loading={sending} disabled={sending}>
          Se connecter
        </Button>
      </form>
      <p className="auth-switch">
        Pas encore de compte ? <Link to="/register">Créer un compte</Link>
      </p>
    </>
  );
};

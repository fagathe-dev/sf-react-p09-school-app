import { requestOrThrow } from '@/http/client';
import type { AuthResponse, MessageResponse, User } from '@/types/api';

// Authentification directe par JWT (sans SSO ni OTP) : la session démarre dès la connexion ou l'inscription.

export const login = (email: string, password: string): Promise<AuthResponse> =>
  requestOrThrow('/login', 'Connexion impossible.', { method: 'POST', body: { email, password }, anonymous: true });

export const register = (payload: { displayName: string; email: string; password: string }): Promise<AuthResponse> =>
  requestOrThrow('/register', 'Inscription impossible.', { method: 'POST', body: payload, anonymous: true });

export const forgotPassword = (email: string): Promise<MessageResponse> =>
  requestOrThrow('/forgot-password', 'Demande impossible.', { method: 'POST', body: { email }, anonymous: true });

export const resetPassword = (token: string, password: string): Promise<MessageResponse> =>
  requestOrThrow('/reset-password', 'Réinitialisation impossible.', { method: 'POST', body: { token, password }, anonymous: true });

export const verifyEmail = (token: string): Promise<MessageResponse & { user: User }> =>
  requestOrThrow('/verify-email', 'Confirmation impossible.', { method: 'POST', body: { token }, anonymous: true });

export const fetchMe = (): Promise<User> => requestOrThrow('/account/me', 'Session expirée.');

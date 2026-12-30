import axios, { AxiosHeaders, type AxiosRequestConfig } from 'axios';
import { API_URL } from '@/config';
import { toApiError } from './apiError';
import { isTestModeStored, readToken } from './storage';

/** Émis quand l'API répond 401 à une requête authentifiée : la session a expiré. */
export const UNAUTHORIZED_EVENT = 'data-school:unauthorized';

export interface RequestOptions extends Omit<AxiosRequestConfig, 'data' | 'url'> {
  body?: unknown;
  /** N'ajoute pas le jeton (connexion, inscription, mot de passe oublié). */
  anonymous?: boolean;
}

export interface JsonResponse<T> {
  ok: boolean;
  status: number;
  data: T;
}

/**
 * Appel JSON de l'API : JWT en en-tête, `X-Test-Mode` pour un administrateur en recette,
 * aucune exception sur un statut HTTP (le service appelant décide). Les composants passent toujours par un service.
 */
export async function request<T = unknown>(endpoint: string, options: RequestOptions = {}): Promise<JsonResponse<T>> {
  const { body, headers: custom, method = 'GET', anonymous = false, ...rest } = options;
  const headers = new AxiosHeaders(custom as Record<string, string> | undefined);
  headers.set('Accept', 'application/json');

  const token = anonymous ? null : readToken();
  if (token) headers.set('Authorization', `Bearer ${token}`);
  // L'API n'honore ce mode que pour un compte ROLE_ADMIN : rien n'est alors enregistré
  if (isTestModeStored()) headers.set('X-Test-Mode', '1');
  if (body !== undefined && !(body instanceof FormData)) headers.set('Content-Type', 'application/json');

  let status = 0;
  let data: unknown = null;
  try {
    const response = await axios.request({
      url: `${API_URL}${endpoint.startsWith('/') ? '' : '/'}${endpoint}`,
      method,
      headers,
      data: body,
      validateStatus: () => true,
      ...rest,
    });
    status = response.status;
    data = status === 204 ? null : response.data;
  } catch {
    // réseau coupé, API arrêtée : statut 0, message générique côté service
  }

  if (status === 401 && token) window.dispatchEvent(new CustomEvent(UNAUTHORIZED_EVENT));

  return { ok: status >= 200 && status < 300, status, data: data as T };
}

/** Variante qui lève une `ApiError` (message de l'API ou `fallback`) si la réponse n'est pas 2xx. */
export async function requestOrThrow<T>(endpoint: string, fallback: string, options: RequestOptions = {}): Promise<T> {
  const res = await request<T>(endpoint, options);
  if (!res.ok) throw toApiError(res, fallback);
  return res.data;
}

import Constants from 'expo-constants';

import { getToken } from './storage';

const APP_VERSION = Constants.expoConfig?.version ?? '0.0.0';

const BASE_URL = (process.env.EXPO_PUBLIC_API_URL ?? 'http://10.0.2.2:8000/api').replace(/\/$/, '');

/** Délai long : l'offre gratuite de Render s'endort et met jusqu'à ~1 minute à se réveiller. */
const TIMEOUT_MS = 60_000;

export class ApiError extends Error {
  constructor(
    public status: number,
    message: string,
    /** Erreurs de validation Laravel : { champ: ["message", ...] } */
    public errors?: Record<string, string[]>,
    /** Corps brut de la réponse d'erreur (ex. { mfa_required: true } à la connexion d'un administrateur). */
    public body?: Record<string, unknown> | null,
  ) {
    super(message);
    this.name = 'ApiError';
  }

  fieldError(field: string): string | undefined {
    return this.errors?.[field]?.[0];
  }
}

let onUnauthorized: (() => void) | null = null;

let onUpdateRequired: (() => void) | null = null;

/** Appelé quand l'API répond 426 : cette version de l'application n'est plus acceptée. */
export function setUpdateRequiredHandler(handler: (() => void) | null): void {
  onUpdateRequired = handler;
}

/** Appelé quand l'API répond 401 sur une route protégée (jeton expiré ou révoqué). */
export function setUnauthorizedHandler(handler: (() => void) | null): void {
  onUnauthorized = handler;
}

interface RequestOptions {
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
  body?: unknown;
  /** Routes publiques (inscription, connexion) : un 401 y signifie « identifiants incorrects ». */
  public?: boolean;
}

export async function api<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), TIMEOUT_MS);

  try {
    const token = options.public ? null : await getToken();
    const response = await fetch(`${BASE_URL}${path}`, {
      method: options.method ?? 'GET',
      headers: {
        Accept: 'application/json',
        'X-App-Version': APP_VERSION,
        'Content-Type': 'application/json',
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
      body: options.body === undefined ? undefined : JSON.stringify(options.body),
      signal: controller.signal,
    });

    const data = response.status === 204 ? null : await response.json().catch(() => null);

    if (!response.ok) {
      if (response.status === 401 && !options.public) onUnauthorized?.();
      if (response.status === 426) onUpdateRequired?.();
      throw new ApiError(
        response.status,
        (data as { message?: string } | null)?.message ?? 'Une erreur est survenue. Réessayez plus tard.',
        (data as { errors?: Record<string, string[]> } | null)?.errors,
        data as Record<string, unknown> | null,
      );
    }
    return data as T;
  } catch (error) {
    if (error instanceof ApiError) throw error;
    throw new ApiError(0, 'Connexion impossible. Vérifiez votre réseau et réessayez.');
  } finally {
    clearTimeout(timer);
  }
}

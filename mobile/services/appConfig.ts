import { api } from './api';

export interface AppConfig {
  min_version: string | null;
  store_url: string | null;
  /** Montant par retrait (FCFA) au-dessus duquel l'identité vérifiée est exigée ; null = jamais. */
  withdrawal_identity_threshold: number | null;
}

export const fetchAppConfig = () => api<AppConfig>('/config', { public: true });

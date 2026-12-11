import { api } from './api';

export interface AppConfig {
  min_version: string | null;
  store_url: string | null;
}

export const fetchAppConfig = () => api<AppConfig>('/config', { public: true });

import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';

import type { User } from '@/lib/types';
import { setUnauthorizedHandler, ApiError } from '@/services/api';
import * as authApi from '@/services/auth';
import { unregisterPush } from '@/services/push';
import { clearToken, getToken, setToken } from '@/services/storage';

interface AuthContextValue {
  user: User | null;
  /** true tant qu'on vérifie la session enregistrée au démarrage. */
  loading: boolean;
  /** Erreur réseau au démarrage : la session n'est pas effacée, on propose de réessayer. */
  startupError: string | null;
  signIn: (phone: string, password: string, otpCode?: string) => Promise<void>;
  signUp: (input: authApi.RegisterInput) => Promise<void>;
  signOut: () => Promise<void>;
  retry: () => void;
  refreshUser: () => Promise<void>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null);
  const [loading, setLoading] = useState(true);
  const [startupError, setStartupError] = useState<string | null>(null);
  const [attempt, setAttempt] = useState(0);

  const dropSession = useCallback(async () => {
    await clearToken();
    setUser(null);
  }, []);

  // Un 401 sur une route protégée (jeton expiré ou révoqué) renvoie à la connexion
  useEffect(() => {
    setUnauthorizedHandler(() => void dropSession());
    return () => setUnauthorizedHandler(null);
  }, [dropSession]);

  useEffect(() => {
    let cancelled = false;
    (async () => {
      setLoading(true);
      setStartupError(null);
      try {
        if (!(await getToken())) return;
        const me = await authApi.fetchMe();
        if (!cancelled) setUser(me);
      } catch (error) {
        // Réseau coupé : on garde la session. Jeton refusé : le gestionnaire 401 l'a déjà effacée.
        if (!cancelled && error instanceof ApiError && error.status === 0) setStartupError(error.message);
      } finally {
        if (!cancelled) setLoading(false);
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [attempt]);

  const value = useMemo<AuthContextValue>(
    () => ({
      user,
      loading,
      startupError,
      signIn: async (phone, password, otpCode) => {
        const { user: u, token } = await authApi.login(phone, password, otpCode);
        await setToken(token);
        setUser(u);
      },
      signUp: async (input) => {
        const { user: u, token } = await authApi.register(input);
        await setToken(token);
        setUser(u);
      },
      signOut: async () => {
        await unregisterPush(); // avant de perdre le jeton d'authentification
        try {
          await authApi.logout();
        } catch {
          // Même si le serveur est injoignable, on quitte la session localement
        }
        await dropSession();
      },
      retry: () => setAttempt((n) => n + 1),
      refreshUser: async () => setUser(await authApi.fetchMe()),
    }),
    [user, loading, startupError, dropSession],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth doit être utilisé dans <AuthProvider>.');
  return ctx;
}

import * as SecureStore from 'expo-secure-store';

const TOKEN_KEY = 'auth_token';

/** Le jeton d'authentification est stocké dans le coffre sécurisé, jamais en clair. */
export const getToken = (): Promise<string | null> => SecureStore.getItemAsync(TOKEN_KEY);
export const setToken = (token: string): Promise<void> => SecureStore.setItemAsync(TOKEN_KEY, token);
export const clearToken = (): Promise<void> => SecureStore.deleteItemAsync(TOKEN_KEY);

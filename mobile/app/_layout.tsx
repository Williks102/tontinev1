import '../global.css';

import { Inter_400Regular, Inter_500Medium, Inter_600SemiBold, Inter_700Bold } from '@expo-google-fonts/inter';
import { Sora_700Bold } from '@expo-google-fonts/sora';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { useFonts } from 'expo-font';
import Constants from 'expo-constants';
import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { useEffect, useState } from 'react';
import { ActivityIndicator, View } from 'react-native';

import { ErrorState } from '@/components/ui/ErrorState';
import { ForceUpdate } from '@/components/ui/ForceUpdate';
import { AuthProvider, useAuth } from '@/hooks/useAuth';
import { usePushNotifications } from '@/hooks/usePushNotifications';
import { initSentry } from '@/lib/sentry';
import { colors } from '@/lib/theme';
import { isOlder } from '@/lib/version';
import { setUpdateRequiredHandler } from '@/services/api';
import { fetchAppConfig } from '@/services/appConfig';

initSentry();

const queryClient = new QueryClient();

function RootStack() {
  const { user, loading, startupError, retry } = useAuth();
  usePushNotifications(user);
  const [update, setUpdate] = useState<{ required: boolean; storeUrl: string | null }>({ required: false, storeUrl: null });

  // Mise à jour forcée : vérifiée au démarrage, et dès que l'API répond 426. Un échec réseau ne bloque jamais l'application.
  useEffect(() => {
    const current = Constants.expoConfig?.version ?? '0.0.0';
    setUpdateRequiredHandler(() => setUpdate((u) => ({ ...u, required: true })));
    fetchAppConfig()
      .then((config) => setUpdate({ required: !!config.min_version && isOlder(current, config.min_version), storeUrl: config.store_url }))
      .catch(() => undefined);
    return () => setUpdateRequiredHandler(null);
  }, []);
  const [fontsLoaded, fontError] = useFonts({ Inter_400Regular, Inter_500Medium, Inter_600SemiBold, Inter_700Bold, Sora_700Bold });

  if (update.required) return <ForceUpdate storeUrl={update.storeUrl} />;

  // Si les polices échouent, on continue avec la police du système plutôt que de bloquer l'application.
  if (loading || (!fontsLoaded && !fontError)) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (startupError) return <ErrorState message={startupError} onRetry={retry} />;

  return (
    <Stack screenOptions={{ headerShown: false }}>
      <Stack.Protected guard={!!user && user.role !== 'admin'}>
        <Stack.Screen name="(app)" />
      </Stack.Protected>
      <Stack.Protected guard={!!user && user.role === 'admin'}>
        <Stack.Screen name="admin" />
      </Stack.Protected>
      <Stack.Protected guard={!user}>
        <Stack.Screen name="(auth)" />
      </Stack.Protected>
    </Stack>
  );
}

export default function RootLayout() {
  return (
    <QueryClientProvider client={queryClient}>
      <AuthProvider>
        <StatusBar style="dark" />
        <RootStack />
      </AuthProvider>
    </QueryClientProvider>
  );
}

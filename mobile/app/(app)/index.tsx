import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { ActivityIndicator, RefreshControl, ScrollView, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { useAuth } from '@/hooks/useAuth';
import { formatFcfa } from '@/lib/format';
import { colors } from '@/lib/theme';
import { fetchWallet } from '@/services/wallet';

export default function Home() {
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { user, signOut } = useAuth();
  const wallet = useQuery({ queryKey: ['wallet'], queryFn: fetchWallet });

  if (wallet.isPending) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (wallet.isError) return <ErrorState message={wallet.error.message} onRetry={() => void wallet.refetch()} />;

  return (
    <ScrollView
      className="flex-1 bg-surface"
      contentContainerStyle={{ paddingTop: insets.top + 16, paddingBottom: 32, paddingHorizontal: 20 }}
      refreshControl={<RefreshControl refreshing={wallet.isRefetching} onRefresh={() => void wallet.refetch()} tintColor={colors.brand} />}
    >
      <Text className="text-base text-muted">Bonjour,</Text>
      <Text className="mb-6 text-2xl font-bold text-ink">{user?.full_name}</Text>

      <View className="mb-6 rounded-2xl bg-brand p-6">
        <Text className="text-sm text-white/80">Solde du portefeuille</Text>
        <Text className="mt-1 text-4xl font-bold text-white">{formatFcfa(wallet.data.balance)}</Text>
      </View>

      <Button title="Recharger" onPress={() => router.push('/recharge')} />
      <View className="mt-3">
        <Button title="Mes cartes d'épargne" variant="outline" onPress={() => router.push('/cards')} />
      </View>
      <View className="mt-3">
        <Button title="Retirer de l'argent" variant="outline" onPress={() => router.push('/withdraw')} />
      </View>
      <View className="mt-3">
        <Button title="Parrainage" variant="outline" onPress={() => router.push('/referral')} />
      </View>
      {user?.identity_status !== 'verified' ? (
        <View className="mt-3">
          <Button title={user?.identity_status === 'pending' ? 'Identité : en cours d\'examen' : 'Vérifier mon identité'} variant="outline" onPress={() => router.push('/identity')} />
        </View>
      ) : null}
      {user && !user.phone_verified ? (
        <View className="mt-3">
          <Button title="Vérifier mon numéro" variant="outline" onPress={() => router.push('/verify-phone')} />
        </View>
      ) : null}
      <View className="mt-3">
        <Button title="Support" variant="outline" onPress={() => router.push('/support')} />
      </View>
      {user?.role === 'admin' ? (
        <View className="mt-3">
          <Button title="Administration" variant="outline" onPress={() => router.push('/admin')} />
        </View>
      ) : null}
      <View className="mt-3">
        <Button title="Bulles collectives" variant="outline" onPress={() => router.push('/bubbles')} />
      </View>

      <Text className="mb-3 mt-8 text-lg font-semibold text-ink">Dernières opérations</Text>
      {wallet.data.transactions.data.length === 0 ? (
        <Text className="text-muted">Aucune opération pour le moment.</Text>
      ) : (
        wallet.data.transactions.data.map((t) => (
          <View key={t.id} className="mb-2 flex-row items-center justify-between rounded-xl bg-white p-4">
            <View className="mr-3 flex-1">
              <Text className="text-base text-ink">{t.description}</Text>
              <Text className="text-xs text-muted">{new Date(t.created_at).toLocaleDateString('fr-FR')}</Text>
            </View>
            <Text className={`text-base font-semibold ${t.amount > 0 ? 'text-success' : 'text-danger'}`}>
              {t.amount > 0 ? '+' : '−'} {formatFcfa(Math.abs(t.amount))}
            </Text>
          </View>
        ))
      )}

      <View className="mt-8">
        <Button title="Se déconnecter" variant="outline" onPress={() => void signOut()} />
      </View>
    </ScrollView>
  );
}

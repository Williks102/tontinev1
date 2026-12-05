import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { BalanceCard } from '@/components/ui/Surface';
import { formatFcfa } from '@/lib/format';
import { colors } from '@/lib/theme';
import { fetchWallet } from '@/services/wallet';

export default function WalletTab() {
  const router = useRouter();
  const insets = useSafeAreaInsets();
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
      <Text className="mb-4 text-2xl font-display text-ink">Portefeuille</Text>

      <BalanceCard label="Solde disponible">
        <Text className="mt-1 text-4xl font-display text-white">{formatFcfa(wallet.data.balance)}</Text>
        <View className="mt-5 flex-row gap-3">
          <View className="flex-1">
            <Button title="Recharger" onPress={() => router.push('/recharge')} />
          </View>
          <Pressable
            accessibilityRole="button"
            onPress={() => router.push('/withdraw')}
            className="min-h-[52px] flex-1 items-center justify-center rounded-2xl border-[1.5px] border-white/60 active:bg-white/10"
          >
            <Text className="text-base font-body-bold text-white">Retirer</Text>
          </Pressable>
        </View>
      </BalanceCard>

      <Text className="mb-3 mt-6 text-lg font-display text-ink">Dernières opérations</Text>
      {wallet.data.transactions.data.length === 0 ? (
        <Text className="text-muted">Aucune opération pour le moment.</Text>
      ) : (
        <View className="rounded-2xl border border-line bg-white px-4">
          {wallet.data.transactions.data.map((t, i) => (
            <View key={t.id} className={`flex-row items-center justify-between py-3 ${i > 0 ? 'border-t border-line' : ''}`}>
              <View className="mr-3 flex-1">
                <Text className="text-base font-body-semi text-ink">{t.description}</Text>
                <Text className="text-xs text-muted">{new Date(t.created_at).toLocaleDateString('fr-FR')}</Text>
              </View>
              <Text className={`text-base font-display ${t.amount > 0 ? 'text-success' : 'text-ink'}`}>
                {t.amount > 0 ? '+' : '−'} {formatFcfa(Math.abs(t.amount))}
              </Text>
            </View>
          ))}
        </View>
      )}
    </ScrollView>
  );
}

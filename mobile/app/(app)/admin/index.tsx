import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { ActivityIndicator, RefreshControl, ScrollView, Text, View } from 'react-native';

import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { formatFcfa } from '@/lib/format';
import { colors } from '@/lib/theme';
import { fetchAdminStats } from '@/services/admin';

function Stat({ label, value }: { label: string; value: string }) {
  return (
    <View className="mb-3 w-[48%] rounded-2xl bg-white p-4">
      <Text className="text-sm text-muted">{label}</Text>
      <Text className="mt-1 text-xl font-bold text-ink">{value}</Text>
    </View>
  );
}

export default function AdminHome() {
  const router = useRouter();
  const stats = useQuery({ queryKey: ['admin', 'stats'], queryFn: fetchAdminStats });

  if (stats.isPending) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (stats.isError) return <ErrorState message={stats.error.message} onRetry={() => void stats.refetch()} />;

  const s = stats.data;
  const todo = s.pending_withdrawals + s.approved_withdrawals;

  return (
    <ScrollView
      className="flex-1 bg-surface"
      contentContainerClassName="p-5 pb-10"
      refreshControl={<RefreshControl refreshing={stats.isRefetching} onRefresh={() => void stats.refetch()} tintColor={colors.brand} />}
    >
      <View className="mb-4 flex-row flex-wrap justify-between">
        <Stat label="Utilisateurs" value={String(s.users)} />
        <Stat label="Soldes des portefeuilles" value={formatFcfa(s.wallet_total)} />
        <Stat label="Cartes actives" value={String(s.active_cards)} />
        <Stat label="Bulles en cours" value={`${s.active_bubbles} (+${s.open_bubbles} ouvertes)`} />
        <Stat label="Retraits à traiter" value={`${todo} · ${formatFcfa(s.withdrawals_in_progress_amount)}`} />
        <Stat label="Commissions de bulles" value={formatFcfa(s.bubble_fees_collected)} />
      </View>
      <Button title={`Retraits${todo > 0 ? ` (${todo})` : ''}`} onPress={() => router.push('/admin/withdrawals')} />
      <View className="mt-3">
        <Button title="Identités à vérifier" variant="outline" onPress={() => router.push('/admin/identity')} />
      </View>
      <View className="mt-3">
        <Button title="Support" variant="outline" onPress={() => router.push('/admin/support')} />
      </View>
      <View className="mt-3">
        <Button title="Barème de parrainage" variant="outline" onPress={() => router.push('/admin/settings')} />
      </View>
      <View className="mt-3">
        <Button title="Bulles" variant="outline" onPress={() => router.push('/admin/bubbles')} />
      </View>
    </ScrollView>
  );
}

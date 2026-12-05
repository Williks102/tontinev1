import { useQuery } from '@tanstack/react-query';
import { ActivityIndicator, RefreshControl, ScrollView, View } from 'react-native';
import { Text } from '@/components/ui/Text';

import { ErrorState } from '@/components/ui/ErrorState';
import { colors } from '@/lib/theme';
import { fetchAdminAudit } from '@/services/admin';

export default function AdminAudit() {
  const audit = useQuery({ queryKey: ['admin', 'audit'], queryFn: fetchAdminAudit });

  if (audit.isPending) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (audit.isError) return <ErrorState message={audit.error.message} onRetry={() => void audit.refetch()} />;

  return (
    <ScrollView
      className="flex-1 bg-surface"
      contentContainerClassName="p-5 pb-10"
      refreshControl={<RefreshControl refreshing={audit.isRefetching} onRefresh={() => void audit.refetch()} tintColor={colors.brand} />}
    >
      {audit.data.length === 0 ? <Text className="mt-6 text-center text-muted">Aucune action enregistrée.</Text> : null}
      {audit.data.map((a) => (
        <View key={a.id} className="mb-2 rounded-2xl border border-line bg-white p-3">
          <Text className="text-base font-body-bold text-ink">{a.action}</Text>
          <Text className="text-sm text-muted">
            {a.admin ?? 'Admin'} · {new Date(a.created_at).toLocaleString('fr-FR')}
          </Text>
        </View>
      ))}
    </ScrollView>
  );
}

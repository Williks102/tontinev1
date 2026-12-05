import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, View } from 'react-native';
import { Text } from '@/components/ui/Text';

import { ErrorState } from '@/components/ui/ErrorState';
import { colors } from '@/lib/theme';
import { fetchAdminSupport } from '@/services/extras';

export default function AdminSupport() {
  const router = useRouter();
  const list = useQuery({ queryKey: ['admin', 'support'], queryFn: fetchAdminSupport });

  if (list.isPending) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (list.isError) return <ErrorState message={list.error.message} onRetry={() => void list.refetch()} />;

  return (
    <ScrollView className="flex-1 bg-surface" contentContainerClassName="p-5" refreshControl={<RefreshControl refreshing={list.isRefetching} onRefresh={() => void list.refetch()} tintColor={colors.brand} />}>
      {list.data.length === 0 ? <Text className="mt-8 text-center text-muted">Aucune conversation.</Text> : null}
      {list.data.map((t) => (
        <Pressable key={t.user_id} onPress={() => router.push({ pathname: '/admin/support/[id]', params: { id: t.user_id } })} className="mb-2 flex-row items-center justify-between rounded-xl bg-white p-4">
          <View>
            <Text className="text-base text-ink">{t.full_name}</Text>
            <Text className="text-xs text-muted">{new Date(t.last_at).toLocaleString('fr-FR')}</Text>
          </View>
          {t.unread > 0 ? <Text className="rounded-full bg-brand px-3 py-1 text-xs font-body-semi text-white">{t.unread}</Text> : null}
        </Pressable>
      ))}
    </ScrollView>
  );
}

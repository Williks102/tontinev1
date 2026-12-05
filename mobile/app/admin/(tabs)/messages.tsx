import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, View } from 'react-native';

import { ErrorState } from '@/components/ui/ErrorState';
import { Pill } from '@/components/ui/Surface';
import { Text } from '@/components/ui/Text';
import { colors } from '@/lib/theme';
import { fetchAdminSupport } from '@/services/extras';

/** Messages des clients : les conversations qui attendent une lecture d'abord. Actualisé toutes les 30 s. */
export default function AdminMessages() {
  const router = useRouter();
  const list = useQuery({ queryKey: ['admin', 'support'], queryFn: fetchAdminSupport, refetchInterval: 30_000 });

  if (list.isPending) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (list.isError) return <ErrorState message={list.error.message} onRetry={() => void list.refetch()} />;

  return (
    <ScrollView
      className="flex-1 bg-surface"
      contentContainerClassName="p-5 pb-10"
      refreshControl={<RefreshControl refreshing={list.isRefetching} onRefresh={() => void list.refetch()} tintColor={colors.brand} />}
    >
      {list.data.length === 0 ? (
        <Text className="mt-8 text-center text-muted">Aucun message pour le moment. Les messages des clients apparaîtront ici.</Text>
      ) : null}
      {list.data.map((t) => (
        <Pressable
          key={t.user_id}
          accessibilityRole="button"
          accessibilityLabel={`${t.full_name ?? 'Client'}${t.unread > 0 ? `, ${t.unread} message${t.unread > 1 ? 's' : ''} non lu${t.unread > 1 ? 's' : ''}` : ''}`}
          onPress={() => router.push({ pathname: '/admin/support/[id]', params: { id: t.user_id } })}
          className={`mb-2 min-h-[56px] flex-row items-center justify-between rounded-2xl border bg-white p-4 active:bg-brand-soft ${t.unread > 0 ? 'border-brand' : 'border-line'}`}
        >
          <View className="mr-3 flex-1">
            <Text className={`text-base ${t.unread > 0 ? 'font-body-bold' : ''} text-ink`}>{t.full_name ?? 'Client'}</Text>
            <Text className="text-xs text-muted">{new Date(t.last_at).toLocaleString('fr-FR')}</Text>
          </View>
          {t.unread > 0 ? <Pill tone="brand">{`${t.unread} nouveau${t.unread > 1 ? 'x' : ''}`}</Pill> : null}
        </Pressable>
      ))}
    </ScrollView>
  );
}

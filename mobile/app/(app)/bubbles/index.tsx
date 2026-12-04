import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, Text, View } from 'react-native';

import { CardProgress } from '@/components/card/CardProgress';
import { ErrorState } from '@/components/ui/ErrorState';
import { formatFcfa } from '@/lib/format';
import { periodLabel, statusLabel } from '@/lib/bubble';
import { colors } from '@/lib/theme';
import { fetchBubbles } from '@/services/bubbles';

export default function Bubbles() {
  const router = useRouter();
  const bubbles = useQuery({ queryKey: ['bubbles'], queryFn: fetchBubbles });

  if (bubbles.isPending) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (bubbles.isError) return <ErrorState message={bubbles.error.message} onRetry={() => void bubbles.refetch()} />;

  return (
    <ScrollView
      className="flex-1 bg-surface"
      contentContainerClassName="p-5"
      refreshControl={<RefreshControl refreshing={bubbles.isRefetching} onRefresh={() => void bubbles.refetch()} tintColor={colors.brand} />}
    >
      {bubbles.data.length === 0 ? (
        <Text className="mt-8 text-center text-muted">Aucune bulle disponible pour le moment. Les bulles ouvertes apparaîtront ici.</Text>
      ) : (
        bubbles.data.map((b) => (
          <Pressable key={b.id} onPress={() => router.push({ pathname: '/bubbles/[id]', params: { id: b.id } })} className="mb-3 rounded-2xl bg-white p-4">
            <View className="mb-1 flex-row items-center justify-between">
              <Text className="mr-2 flex-1 text-lg font-semibold text-ink">{b.name}</Text>
              <Text className="rounded-full bg-brand-soft px-3 py-1 text-xs font-semibold text-brand">{statusLabel[b.status]}</Text>
            </View>
            <Text className="mb-3 text-muted">
              Cagnotte {formatFcfa(b.pot_amount)} · {formatFcfa(b.per_position_amount)} {periodLabel(b)}
            </Text>
            <CardProgress paid={b.filled_positions} total={b.max_positions} />
            <Text className="mt-2 text-sm text-muted">
              {b.filled_positions}/{b.max_positions} positions prises
              {b.my_positions > 0 ? ` · vous : ${b.my_positions} position${b.my_positions > 1 ? 's' : ''}` : ''}
            </Text>
          </Pressable>
        ))
      )}
    </ScrollView>
  );
}

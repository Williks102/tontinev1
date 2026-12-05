import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { CardProgress } from '@/components/card/CardProgress';
import { ErrorState } from '@/components/ui/ErrorState';
import { IconBadge, Pill } from '@/components/ui/Surface';
import { formatFcfa } from '@/lib/format';
import { periodLabel, statusLabel } from '@/lib/bubble';
import { colors } from '@/lib/theme';
import { fetchBubbles } from '@/services/bubbles';

export default function Bubbles() {
  const router = useRouter();
  const insets = useSafeAreaInsets();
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
      contentContainerStyle={{ paddingTop: insets.top + 16, paddingBottom: 32, paddingHorizontal: 20 }}
      refreshControl={<RefreshControl refreshing={bubbles.isRefetching} onRefresh={() => void bubbles.refetch()} tintColor={colors.brand} />}
    >
      <Text className="mb-4 text-2xl font-display text-ink">Bulles</Text>
      {bubbles.data.length === 0 ? (
        <Text className="mt-8 text-center text-muted">Aucune bulle disponible pour le moment. Les bulles ouvertes apparaîtront ici.</Text>
      ) : (
        bubbles.data.map((b) => (
          <Pressable
            key={b.id}
            onPress={() => router.push({ pathname: '/bubbles/[id]', params: { id: b.id } })}
            className="mb-3 rounded-2xl border border-line bg-white p-4 active:bg-brand-soft"
          >
            <View className="mb-3 flex-row items-center">
              <IconBadge name="people-outline" tone="gold" />
              <View className="mx-3 flex-1">
                <Text className="text-base font-display text-ink">{b.name}</Text>
                <Text className="text-sm text-muted">
                  Cagnotte {formatFcfa(b.pot_amount)} · {formatFcfa(b.per_position_amount)} {periodLabel(b)}
                </Text>
              </View>
              <Pill tone={b.status === 'active' ? 'gold' : 'brand'}>{statusLabel[b.status]}</Pill>
            </View>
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

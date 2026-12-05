import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { CardProgress } from '@/components/card/CardProgress';
import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { IconBadge, Pill } from '@/components/ui/Surface';
import { formatFcfa } from '@/lib/format';
import { colors } from '@/lib/theme';
import { fetchCards } from '@/services/cards';

export default function Cards() {
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const cards = useQuery({ queryKey: ['cards'], queryFn: fetchCards });

  if (cards.isPending) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (cards.isError) return <ErrorState message={cards.error.message} onRetry={() => void cards.refetch()} />;

  return (
    <ScrollView
      className="flex-1 bg-surface"
      contentContainerStyle={{ paddingTop: insets.top + 16, paddingBottom: 32, paddingHorizontal: 20 }}
      refreshControl={<RefreshControl refreshing={cards.isRefetching} onRefresh={() => void cards.refetch()} tintColor={colors.brand} />}
    >
      <Text className="mb-4 text-2xl font-display text-ink">Mes cartes</Text>
      <Button title="Nouvelle carte" onPress={() => router.push('/cards/new')} />

      {cards.data.length === 0 ? (
        <Text className="mt-8 text-center text-muted">
          Vous n'avez pas encore de carte. Créez-en une : choisissez un montant par jour et une durée, puis cochez une case à chaque cotisation.
        </Text>
      ) : (
        <View className="mt-5">
          {cards.data.map((c) => (
            <Pressable
              key={c.id}
              onPress={() => router.push({ pathname: '/cards/[id]', params: { id: c.id } })}
              className="mb-3 rounded-2xl border border-line bg-white p-4 active:bg-brand-soft"
            >
              <View className="mb-3 flex-row items-center">
                <IconBadge name="card-outline" />
                <View className="mx-3 flex-1">
                  <Text className="text-base font-display text-ink">{c.title}</Text>
                  <Text className="text-sm text-muted">
                    {formatFcfa(c.daily_amount)} par jour · {c.total_days} jours
                  </Text>
                </View>
                {c.status === 'completed' ? <Pill>Terminée</Pill> : null}
              </View>
              <View className="mb-2 flex-row justify-between">
                <Text className="text-sm font-body-bold text-ink">
                  {c.paid_count} / {c.total_days} cases
                </Text>
                <Text className="text-sm text-muted">{formatFcfa(c.paid_total)} cotisés</Text>
              </View>
              <CardProgress paid={c.paid_count} total={c.total_days} />
            </Pressable>
          ))}
        </View>
      )}
    </ScrollView>
  );
}

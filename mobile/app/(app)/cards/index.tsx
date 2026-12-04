import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, Text, View } from 'react-native';

import { CardProgress } from '@/components/card/CardProgress';
import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { formatFcfa } from '@/lib/format';
import { colors } from '@/lib/theme';
import { fetchCards } from '@/services/cards';

export default function Cards() {
  const router = useRouter();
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
      contentContainerClassName="p-5"
      refreshControl={<RefreshControl refreshing={cards.isRefetching} onRefresh={() => void cards.refetch()} tintColor={colors.brand} />}
    >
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
              className="mb-3 rounded-2xl bg-white p-4"
            >
              <View className="mb-1 flex-row items-center justify-between">
                <Text className="mr-2 flex-1 text-lg font-semibold text-ink">{c.title}</Text>
                {c.status === 'completed' ? (
                  <Text className="rounded-full bg-brand-soft px-3 py-1 text-xs font-semibold text-brand">Terminée</Text>
                ) : null}
              </View>
              <Text className="mb-3 text-muted">
                {formatFcfa(c.daily_amount)} par jour · {c.total_days} jours
              </Text>
              <CardProgress paid={c.paid_count} total={c.total_days} />
              <Text className="mt-2 text-sm text-muted">
                {c.paid_count}/{c.total_days} cases · {formatFcfa(c.paid_total)} cotisés
              </Text>
            </Pressable>
          ))}
        </View>
      )}
    </ScrollView>
  );
}

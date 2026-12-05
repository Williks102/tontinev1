import { keepPreviousData, useInfiniteQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, View } from 'react-native';
import { Text, TextInput } from '@/components/ui/Text';

import { CardProgress } from '@/components/card/CardProgress';
import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { Chip, IconBadge, Pill } from '@/components/ui/Surface';
import { useDebounced } from '@/hooks/useDebounced';
import { formatFcfa } from '@/lib/format';
import { colors } from '@/lib/theme';
import { fetchAdminCards } from '@/services/admin';

const FILTERS = [
  { key: '', label: 'Toutes' },
  { key: 'active', label: 'En cours' },
  { key: 'completed', label: 'Terminées' },
];

/** Cartes d'épargne de tous les clients, en lecture seule. */
export function CardsPanel({ initialStatus = '' }: { initialStatus?: string }) {
  const router = useRouter();
  const [status, setStatus] = useState(initialStatus);
  const [q, setQ] = useState('');
  const term = useDebounced(q.trim());
  const cards = useInfiniteQuery({
    queryKey: ['admin', 'cards', status, term],
    queryFn: ({ pageParam }) => fetchAdminCards({ status, q: term }, pageParam),
    initialPageParam: 1,
    getNextPageParam: (last, pages) => (last.has_more ? pages.length + 1 : undefined),
    placeholderData: keepPreviousData, // la liste reste affichée pendant qu'une nouvelle recherche charge
  });
  const rows = cards.data?.pages.flatMap((p) => p.data) ?? [];
  const counts = cards.data?.pages[0]?.counts;

  return (
    <View className="flex-1">
      <View className="px-5 pb-2">
        <TextInput
          value={q}
          onChangeText={setQ}
          placeholder="Titre de la carte ou nom du client"
          placeholderTextColor={colors.muted}
          autoCapitalize="none"
          className="min-h-[52px] rounded-2xl border-[1.5px] border-line bg-white px-4 text-base text-ink"
        />
        <View className="mt-3 flex-row flex-wrap gap-2">
          {FILTERS.map((f) => (
            <Chip
              key={f.key}
              label={f.key === 'active' && counts ? `${f.label} (${counts.active})` : f.key === 'completed' && counts ? `${f.label} (${counts.completed})` : f.label}
              selected={status === f.key}
              onPress={() => setStatus(f.key)}
            />
          ))}
        </View>
      </View>

      {cards.isPending ? (
        <View className="flex-1 items-center justify-center">
          <ActivityIndicator size="large" color={colors.brand} />
        </View>
      ) : cards.isError ? (
        <ErrorState message={cards.error.message} onRetry={() => void cards.refetch()} />
      ) : (
        <ScrollView
          contentContainerClassName="p-5 pb-10"
          keyboardShouldPersistTaps="handled"
          refreshControl={<RefreshControl refreshing={cards.isRefetching} onRefresh={() => void cards.refetch()} tintColor={colors.brand} />}
        >
          {rows.length === 0 ? <Text className="mt-6 text-center text-muted">Aucune carte ne correspond. Modifiez la recherche ou choisissez « Toutes ».</Text> : null}
          {rows.map((c) => (
            <Pressable
              key={c.id}
              accessibilityRole="button"
              onPress={() => router.push({ pathname: '/admin/cards/[id]', params: { id: c.id } })}
              className="mb-3 rounded-2xl border border-line bg-white p-4 active:bg-brand-soft"
            >
              <View className="mb-3 flex-row items-center">
                <IconBadge name="card-outline" />
                <View className="mx-3 flex-1">
                  <Text className="text-base font-display text-ink">{c.title}</Text>
                  <Text className="text-sm text-muted">
                    {c.user.full_name ?? 'Client supprimé'} · {formatFcfa(c.daily_amount)} par jour
                  </Text>
                </View>
                {c.status === 'completed' ? <Pill tone="success">Terminée</Pill> : c.days_behind >= 2 ? <Pill tone="gold">{c.days_behind} j de retard</Pill> : <Pill>En cours</Pill>}
              </View>
              <View className="mb-2 flex-row justify-between">
                <Text className="text-sm font-body-bold text-ink">
                  {c.paid_count} / {c.total_days} cases
                </Text>
                <Text className="text-sm text-muted">{formatFcfa(c.paid_total)}</Text>
              </View>
              <CardProgress paid={c.paid_count} total={c.total_days} />
            </Pressable>
          ))}
          {cards.hasNextPage ? <Button title="Voir plus" variant="outline" onPress={() => void cards.fetchNextPage()} loading={cards.isFetchingNextPage} /> : null}
        </ScrollView>
      )}
    </View>
  );
}

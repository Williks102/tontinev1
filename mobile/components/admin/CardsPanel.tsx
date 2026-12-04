import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, Text, TextInput, View } from 'react-native';

import { CardProgress } from '@/components/card/CardProgress';
import { ErrorState } from '@/components/ui/ErrorState';
import { Chip, IconBadge, Pill } from '@/components/ui/Surface';
import { formatFcfa } from '@/lib/format';
import { colors } from '@/lib/theme';
import { fetchAdminCards } from '@/services/admin';

const FILTERS = [
  { key: '', label: 'Toutes' },
  { key: 'active', label: 'En cours' },
  { key: 'completed', label: 'Terminées' },
];

/** Cartes d'épargne de tous les clients, en lecture seule. */
export function CardsPanel() {
  const router = useRouter();
  const [status, setStatus] = useState('');
  const [q, setQ] = useState('');
  const term = q.trim();
  const cards = useQuery({ queryKey: ['admin', 'cards', status, term], queryFn: () => fetchAdminCards({ status, q: term }) });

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
              label={f.key === 'active' && cards.data ? `${f.label} (${cards.data.counts.active})` : f.key === 'completed' && cards.data ? `${f.label} (${cards.data.counts.completed})` : f.label}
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
          {cards.data.data.length === 0 ? <Text className="mt-6 text-center text-muted">Aucune carte ne correspond.</Text> : null}
          {cards.data.data.map((c) => (
            <Pressable
              key={c.id}
              accessibilityRole="button"
              onPress={() => router.push({ pathname: '/admin/cards/[id]', params: { id: c.id } })}
              className="mb-3 rounded-2xl border border-line bg-white p-4 active:bg-brand-soft"
            >
              <View className="mb-3 flex-row items-center">
                <IconBadge name="card-outline" />
                <View className="mx-3 flex-1">
                  <Text className="text-base font-extrabold text-ink">{c.title}</Text>
                  <Text className="text-sm text-muted">
                    {c.user.full_name ?? 'Client supprimé'} · {formatFcfa(c.daily_amount)} par jour
                  </Text>
                </View>
                {c.status === 'completed' ? <Pill tone="success">Terminée</Pill> : c.days_behind >= 2 ? <Pill tone="gold">{c.days_behind} j de retard</Pill> : <Pill>En cours</Pill>}
              </View>
              <View className="mb-2 flex-row justify-between">
                <Text className="text-sm font-bold text-ink">
                  {c.paid_count} / {c.total_days} cases
                </Text>
                <Text className="text-sm text-muted">{formatFcfa(c.paid_total)}</Text>
              </View>
              <CardProgress paid={c.paid_count} total={c.total_days} />
            </Pressable>
          ))}
        </ScrollView>
      )}
    </View>
  );
}

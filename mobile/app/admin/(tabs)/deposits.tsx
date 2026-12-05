import { keepPreviousData, useInfiniteQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { ActivityIndicator, RefreshControl, ScrollView, View } from 'react-native';
import { Text } from '@/components/ui/Text';

import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { Chip, Pill, type Tone } from '@/components/ui/Surface';
import { formatFcfa } from '@/lib/format';
import { networkLabel } from '@/lib/network';
import { colors } from '@/lib/theme';
import type { AdminDeposit } from '@/lib/types';
import { fetchAdminDeposits } from '@/services/admin';

const FILTERS: { key: string; label: string }[] = [
  { key: '', label: 'Toutes' },
  { key: 'review', label: 'À vérifier' },
  { key: 'pending', label: 'En attente' },
  { key: 'succeeded', label: 'Réussies' },
  { key: 'failed', label: 'Échouées' },
];

const STATUS: Record<AdminDeposit['status'], { label: string; tone: Tone }> = {
  succeeded: { label: 'Créditée', tone: 'success' },
  pending: { label: 'En attente', tone: 'muted' },
  failed: { label: 'Échouée', tone: 'danger' },
  review: { label: 'À vérifier', tone: 'gold' },
};

export default function AdminDeposits() {
  const [status, setStatus] = useState('');
  const deposits = useInfiniteQuery({
    queryKey: ['admin', 'deposits', status],
    queryFn: ({ pageParam }) => fetchAdminDeposits(status || undefined, pageParam),
    initialPageParam: 1,
    getNextPageParam: (last, pages) => (last.has_more ? pages.length + 1 : undefined),
    placeholderData: keepPreviousData,
  });
  const rows = deposits.data?.pages.flatMap((p) => p.data) ?? [];

  return (
    <View className="flex-1 bg-surface">
      <ScrollView horizontal showsHorizontalScrollIndicator={false} className="max-h-16 grow-0" contentContainerClassName="gap-2 px-5 py-2">
        {FILTERS.map((f) => (
          <Chip key={f.key} label={f.label} selected={status === f.key} onPress={() => setStatus(f.key)} />
        ))}
      </ScrollView>

      {deposits.isPending ? (
        <View className="flex-1 items-center justify-center">
          <ActivityIndicator size="large" color={colors.brand} />
        </View>
      ) : deposits.isError ? (
        <ErrorState message={deposits.error.message} onRetry={() => void deposits.refetch()} />
      ) : (
        <ScrollView
          contentContainerClassName="p-5 pb-10"
          refreshControl={<RefreshControl refreshing={deposits.isRefetching} onRefresh={() => void deposits.refetch()} tintColor={colors.brand} />}
        >
          <Text className="mb-3 text-sm text-muted">
            Lecture seule : un portefeuille n'est crédité qu'après confirmation signée du prestataire de paiement.
          </Text>
          {rows.length === 0 ? <Text className="mt-6 text-center text-muted">Aucune recharge pour ce filtre. Choisissez « Toutes » pour tout voir.</Text> : null}
          {rows.map((d) => (
            <View key={d.id} className="mb-3 rounded-2xl border border-line bg-white p-4">
              <View className="flex-row items-center justify-between">
                <Text className="text-lg font-display text-ink">{formatFcfa(d.amount)}</Text>
                <Pill tone={STATUS[d.status].tone}>{STATUS[d.status].label}</Pill>
              </View>
              <Text className="mt-1 text-base text-ink">{d.user.full_name ?? 'Utilisateur supprimé'}</Text>
              <Text className="text-sm text-muted">
                {d.provider === 'feexpay' ? networkLabel(d.network ?? '') : 'Carte / autre'} · {new Date(d.created_at).toLocaleString('fr-FR')}
              </Text>
              {d.failure_reason ? <Text className="mt-1 text-sm text-danger">{d.failure_reason}</Text> : null}
            </View>
          ))}
          {deposits.hasNextPage ? <Button title="Voir plus" variant="outline" onPress={() => void deposits.fetchNextPage()} loading={deposits.isFetchingNextPage} /> : null}
        </ScrollView>
      )}
    </View>
  );
}

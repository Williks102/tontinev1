import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, Text, View } from 'react-native';

import { ErrorState } from '@/components/ui/ErrorState';
import { Pill } from '@/components/ui/Surface';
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

const STATUS: Record<AdminDeposit['status'], { label: string; tone: 'brand' | 'gold' | 'muted' }> = {
  succeeded: { label: 'Créditée', tone: 'brand' },
  pending: { label: 'En attente', tone: 'muted' },
  failed: { label: 'Échouée', tone: 'muted' },
  review: { label: 'À vérifier', tone: 'gold' },
};

export default function AdminDeposits() {
  const [status, setStatus] = useState('');
  const deposits = useQuery({ queryKey: ['admin', 'deposits', status], queryFn: () => fetchAdminDeposits(status || undefined) });

  return (
    <View className="flex-1 bg-surface">
      <ScrollView horizontal showsHorizontalScrollIndicator={false} className="max-h-14 grow-0" contentContainerClassName="gap-2 px-5 py-2">
        {FILTERS.map((f) => (
          <Pressable
            key={f.key}
            accessibilityRole="button"
            accessibilityState={{ selected: status === f.key }}
            onPress={() => setStatus(f.key)}
            className={`min-h-[40px] justify-center rounded-full border-2 px-4 ${status === f.key ? 'border-brand bg-brand' : 'border-line bg-white'}`}
          >
            <Text className={`text-sm font-bold ${status === f.key ? 'text-white' : 'text-ink'}`}>{f.label}</Text>
          </Pressable>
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
          {deposits.data.length === 0 ? <Text className="mt-6 text-center text-muted">Aucune recharge.</Text> : null}
          {deposits.data.map((d) => (
            <View key={d.id} className="mb-3 rounded-2xl border border-line bg-white p-4">
              <View className="flex-row items-center justify-between">
                <Text className="text-lg font-extrabold text-ink">{formatFcfa(d.amount)}</Text>
                <Pill tone={STATUS[d.status].tone}>{STATUS[d.status].label}</Pill>
              </View>
              <Text className="mt-1 text-base text-ink">{d.user.full_name ?? 'Utilisateur supprimé'}</Text>
              <Text className="text-sm text-muted">
                {d.provider === 'feexpay' ? networkLabel(d.network ?? '') : 'Carte / autre'} · {new Date(d.created_at).toLocaleString('fr-FR')}
              </Text>
              {d.failure_reason ? <Text className="mt-1 text-sm text-danger">{d.failure_reason}</Text> : null}
            </View>
          ))}
        </ScrollView>
      )}
    </View>
  );
}

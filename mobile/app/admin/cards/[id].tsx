import { useQuery } from '@tanstack/react-query';
import { useLocalSearchParams } from 'expo-router';
import { ActivityIndicator, RefreshControl, ScrollView, View } from 'react-native';
import { Text } from '@/components/ui/Text';

import { BoxGrid } from '@/components/card/BoxGrid';
import { ErrorState } from '@/components/ui/ErrorState';
import { Pill } from '@/components/ui/Surface';
import { formatFcfa } from '@/lib/format';
import { colors } from '@/lib/theme';
import { fetchAdminCard } from '@/services/admin';

function Line({ label, value }: { label: string; value: string }) {
  return (
    <View className="flex-row justify-between py-2">
      <Text className="text-muted">{label}</Text>
      <Text className="font-body-bold text-ink">{value}</Text>
    </View>
  );
}

export default function AdminCardDetail() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const card = useQuery({ queryKey: ['admin', 'cards', id], queryFn: () => fetchAdminCard(id) });

  if (card.isPending) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (card.isError) return <ErrorState message={card.error.message} onRetry={() => void card.refetch()} />;

  const c = card.data;
  const done = c.status === 'completed';

  return (
    <ScrollView
      className="flex-1 bg-surface"
      contentContainerClassName="p-5 pb-10"
      refreshControl={<RefreshControl refreshing={card.isRefetching} onRefresh={() => void card.refetch()} tintColor={colors.brand} />}
    >
      <View className="overflow-hidden rounded-[24px] bg-brand p-5">
        <View className="flex-row items-start justify-between">
          <View className="mr-2 flex-1">
            <Text className="text-sm text-white/85">{c.user.full_name ?? 'Client supprimé'}</Text>
            <Text className="text-2xl font-display text-white">{c.title}</Text>
          </View>
          {done ? <Pill tone="success">Terminée</Pill> : c.days_behind >= 2 ? <Pill tone="gold">{c.days_behind} j de retard</Pill> : <Pill>En cours</Pill>}
        </View>
        <Text className="mt-4 text-3xl font-display text-white">{formatFcfa(c.paid_total)}</Text>
        <Text className="text-sm text-white/85">
          {c.paid_count} / {c.total_days} cases · {formatFcfa(c.daily_amount)} par jour
        </Text>
      </View>

      <View className="mt-4 rounded-[24px] border border-line bg-white p-4">
        <BoxGrid total={c.total_days} paidDays={c.paid_days ?? []} nextIndex={c.next_day_index} />
      </View>

      <View className="mt-4 rounded-2xl border border-line bg-white px-4 py-2">
        <Line label="Créée le" value={new Date(c.created_at).toLocaleDateString('fr-FR')} />
        {c.completed_at ? <Line label="Clôturée le" value={new Date(c.completed_at).toLocaleDateString('fr-FR')} /> : null}
        <Line label={done ? 'Commission retenue' : 'Commission (simulation)'} value={formatFcfa(c.commission ?? 0)} />
        <Line label={done ? 'Somme versée' : 'Somme à verser (simulation)'} value={formatFcfa(c.payout ?? 0)} />
      </View>
      {!done && !c.can_withdraw ? (
        <Text className="mt-3 text-center text-sm text-muted">Le client ne peut pas encore retirer cette carte : les montants ci-dessus ne sont qu'une simulation.</Text>
      ) : null}
      <Text className="mt-3 text-center text-sm text-muted">Lecture seule : seul le client cotise ou retire sa carte.</Text>
    </ScrollView>
  );
}

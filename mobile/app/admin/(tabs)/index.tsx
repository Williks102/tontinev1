import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, View } from 'react-native';
import { Text } from '@/components/ui/Text';

import { ErrorState } from '@/components/ui/ErrorState';
import { BalanceCard, NavRow } from '@/components/ui/Surface';
import { useAuth } from '@/hooks/useAuth';
import { formatFcfa } from '@/lib/format';
import { colors } from '@/lib/theme';
import { fetchAdminStats } from '@/services/admin';

function Stat({ label, value, hint, wide, onPress }: { label: string; value: string; hint?: string; wide?: boolean; onPress: () => void }) {
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`${label} : ${value}${hint ? `, ${hint}` : ''}. Ouvrir le détail`}
      onPress={onPress}
      className={`mb-3 min-h-[44px] ${wide ? 'w-full' : 'w-[48.5%]'} rounded-2xl border border-line bg-white p-4 active:bg-brand-soft`}
    >
      <View className="flex-row items-center justify-between">
        <Text className="mr-1 flex-1 text-xs font-body-semi text-muted">{label}</Text>
        <Ionicons name="chevron-forward" size={16} color={colors.muted} />
      </View>
      <Text numberOfLines={1} adjustsFontSizeToFit className="mt-1 text-xl font-display text-ink">
        {value}
      </Text>
      {hint ? <Text className="mt-0.5 text-xs text-muted">{hint}</Text> : null}
    </Pressable>
  );
}

export default function AdminDashboard() {
  const router = useRouter();
  const { user } = useAuth();
  const stats = useQuery({
    queryKey: ['admin', 'stats'],
    queryFn: fetchAdminStats,
  });

  if (stats.isPending) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (stats.isError) return <ErrorState message={stats.error.message} onRetry={() => void stats.refetch()} />;

  const s = stats.data;
  const withdrawalsTodo = s.pending_withdrawals + s.approved_withdrawals;
  const nothingToDo = withdrawalsTodo === 0 && s.deposits_review === 0;

  return (
    <ScrollView
      className="flex-1 bg-surface"
      contentContainerClassName="p-5 pb-10"
      refreshControl={<RefreshControl refreshing={stats.isRefetching} onRefresh={() => void stats.refetch()} tintColor={colors.brand} />}
    >
      <Text className="mb-4 text-base text-muted">
        Bonjour <Text className="font-body-bold text-ink">{user?.full_name}</Text>, voici l'activité de la plateforme.
      </Text>

      <Pressable
        accessibilityRole="button"
        accessibilityLabel={`Recharges confirmées aujourd'hui : ${formatFcfa(s.deposits_today_amount)}. Commissions totales : ${formatFcfa(s.fees_collected_total)}. Ouvrir la liste des recharges`}
        onPress={() => router.push('/admin/deposits')}
      >
        <BalanceCard label="Recharges confirmées aujourd'hui">
          <Text className="mt-1 text-4xl font-display text-white">{formatFcfa(s.deposits_today_amount)}</Text>
          <View className="mt-3 flex-row items-center justify-between">
            <Text className="mr-2 flex-1 text-sm text-white/80">Commissions totales : {formatFcfa(s.fees_collected_total)}</Text>
            <Ionicons name="chevron-forward" size={18} color={colors.white} />
          </View>
        </BalanceCard>
      </Pressable>

      <Text className="mb-3 mt-6 text-lg font-display text-ink">À traiter</Text>
      {nothingToDo ? (
        <View className="rounded-2xl bg-brand-soft p-4">
          <Text className="font-body-bold text-brand">Tout est à jour</Text>
          <Text className="mt-1 text-muted">Aucun retrait ni aucune recharge en attente de votre décision.</Text>
        </View>
      ) : null}
      {withdrawalsTodo > 0 ? (
        <NavRow
          icon="arrow-up-circle-outline"
          tone="gold"
          title={`${withdrawalsTodo} retrait${withdrawalsTodo > 1 ? 's' : ''} à traiter`}
          subtitle={formatFcfa(s.withdrawals_in_progress_amount)}
          onPress={() => router.push('/admin/withdrawals')}
        />
      ) : null}
      {s.deposits_review > 0 ? (
        <NavRow
          icon="alert-circle-outline"
          tone="gold"
          title={`${s.deposits_review} recharge${s.deposits_review > 1 ? 's' : ''} à vérifier`}
          subtitle="Montant payé différent du montant demandé"
          onPress={() => router.push('/admin/deposits')}
        />
      ) : null}
      {s.deposits_pending > 0 ? (
        <NavRow
          icon="time-outline"
          title={`${s.deposits_pending} recharge${s.deposits_pending > 1 ? 's' : ''} en attente de paiement`}
          onPress={() => router.push('/admin/deposits')}
        />
      ) : null}

      <Text className="mb-3 mt-6 text-lg font-display text-ink">Activité</Text>
      <NavRow icon="stats-chart-outline" title="Statistiques par jour" subtitle="Recharges, commissions, retraits, nouveaux clients" onPress={() => router.push('/admin/insights')} />
      <View className="flex-row flex-wrap justify-between">
        <Stat label="Utilisateurs" value={String(s.users)} hint={`+${s.new_users_7d} en 7 jours`} onPress={() => router.push('/admin/users')} />
        <Stat label="Soldes des portefeuilles" value={formatFcfa(s.wallet_total)} onPress={() => router.push('/admin/users')} />
        <Stat
          label="Cartes actives"
          value={String(s.active_cards)}
          onPress={() =>
            router.push({
              pathname: '/admin/epargnes',
              params: { view: 'cards' },
            })
          }
        />
        <Stat
          label="Bulles en cours"
          value={String(s.active_bubbles)}
          hint={`${s.open_bubbles} ouverte${s.open_bubbles > 1 ? 's' : ''}`}
          onPress={() =>
            router.push({
              pathname: '/admin/epargnes',
              params: { view: 'bubbles' },
            })
          }
        />
        <Stat
          label="Commissions totales"
          wide
          value={formatFcfa(s.fees_collected_total)}
          hint={`Cartes ${formatFcfa(s.card_fees_collected)} · Bulles ${formatFcfa(s.bubble_fees_collected)}`}
          onPress={() => router.push('/admin/epargnes')}
        />
        <Stat
          label="Commissions de cartes"
          value={formatFcfa(s.card_fees_collected)}
          hint="Retenues au retrait"
          onPress={() =>
            router.push({
              pathname: '/admin/epargnes',
              params: { view: 'cards', status: 'completed' },
            })
          }
        />
        <Stat
          label="Commissions de bulles"
          value={formatFcfa(s.bubble_fees_collected)}
          onPress={() =>
            router.push({
              pathname: '/admin/epargnes',
              params: { view: 'bubbles' },
            })
          }
        />
      </View>
    </ScrollView>
  );
}

import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Ionicons } from '@expo/vector-icons';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, View } from 'react-native';
import { Text } from '@/components/ui/Text';

import { ErrorState } from '@/components/ui/ErrorState';
import { BalanceCard, Chip, NavRow } from '@/components/ui/Surface';
import { useAdminUnread } from '@/hooks/useAdminUnread';
import { useAuth } from '@/hooks/useAuth';
import { formatFcfa } from '@/lib/format';
import { colors } from '@/lib/theme';
import { trend, type InsightRange } from '@/lib/insights';
import { fetchAdminInsights, fetchAdminStats } from '@/services/admin';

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

const DASHBOARD_PERIODS: { range: 'day' | 'week' | 'month'; chip: string; label: string }[] = [
  { range: 'day', chip: 'Jour', label: "aujourd'hui" },
  { range: 'week', chip: 'Semaine', label: 'cette semaine' },
  { range: 'month', chip: 'Mois', label: 'ce mois-ci' },
];

/** Recharges et commissions de la période choisie, comparées à la période précédente de durée égale. */
function PeriodCard({ onOpen }: { onOpen: () => void }) {
  const [range, setRange] = useState<InsightRange>('day');
  const period = DASHBOARD_PERIODS.find((p) => p.range === range) ?? DASHBOARD_PERIODS[0];
  const insights = useQuery({ queryKey: ['admin', 'insights', range], queryFn: () => fetchAdminInsights(range) });
  const rows = insights.data?.rows ?? [];
  const deposits = rows.reduce((sum, r) => sum + r.deposits_amount, 0);
  const fees = rows.reduce((sum, r) => sum + r.fees_total, 0);
  const evolution = insights.data ? trend(deposits, insights.data.previous.deposits_amount, true, range) : null;
  const value = insights.data ? formatFcfa(deposits) : insights.isError ? 'Indisponible' : '…';

  return (
    <View>
      <View className="mb-3 flex-row flex-wrap gap-2">
        {DASHBOARD_PERIODS.map((p) => (
          <Chip key={p.range} label={p.chip} selected={range === p.range} onPress={() => setRange(p.range)} />
        ))}
      </View>
      <Pressable
        accessibilityRole="button"
        accessibilityLabel={`Recharges confirmées ${period.label} : ${value}. ${evolution ? `${evolution.text}. ` : ''}Commissions ${period.label} : ${formatFcfa(fees)}. Ouvrir la liste des recharges`}
        onPress={onOpen}
      >
        <BalanceCard label={`Recharges confirmées · ${period.label}`}>
          <Text numberOfLines={1} adjustsFontSizeToFit className="mt-1 text-4xl font-display text-white">
            {value}
          </Text>
          {evolution ? <Text className="mt-1 text-sm text-white/80">{evolution.text}</Text> : null}
          <View className="mt-3 flex-row items-center justify-between">
            <Text className="mr-2 flex-1 text-sm text-white/80">
              Commissions {period.label} : {insights.data ? formatFcfa(fees) : '…'}
            </Text>
            <Ionicons name="chevron-forward" size={18} color={colors.white} />
          </View>
          {insights.isError ? (
            <Pressable accessibilityRole="button" onPress={() => void insights.refetch()} className="mt-2 min-h-[44px] justify-center">
              <Text className="text-sm font-body-bold text-white underline">Réessayer</Text>
            </Pressable>
          ) : null}
        </BalanceCard>
      </Pressable>
    </View>
  );
}

export default function AdminDashboard() {
  const router = useRouter();
  const { user } = useAuth();
  const unread = useAdminUnread();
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
  const nothingToDo = withdrawalsTodo === 0 && s.deposits_review === 0 && unread.conversations === 0;

  return (
    <ScrollView
      className="flex-1 bg-surface"
      contentContainerClassName="p-5 pb-10"
      refreshControl={<RefreshControl refreshing={stats.isRefetching} onRefresh={() => void stats.refetch()} tintColor={colors.brand} />}
    >
      <View className="mb-4 flex-row items-center justify-between">
        <Text className="mr-3 flex-1 text-base text-muted">
          Bonjour <Text className="font-body-bold text-ink">{user?.full_name}</Text>, voici l'activité de la plateforme.
        </Text>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={unread.conversations > 0 ? `Messages : ${unread.conversations} conversation${unread.conversations > 1 ? 's' : ''} avec un message non lu` : 'Messages : rien de nouveau'}
          onPress={() => router.push('/admin/messages')}
          className="h-11 w-11 items-center justify-center rounded-full border border-line bg-white active:bg-brand-soft"
        >
          <Ionicons name={unread.conversations > 0 ? 'notifications' : 'notifications-outline'} size={22} color={colors.brand} />
          {unread.conversations > 0 ? (
            <View className="absolute -right-1 -top-1 min-w-[20px] items-center rounded-full bg-danger px-1">
              <Text className="text-xs font-body-bold text-white">{unread.conversations}</Text>
            </View>
          ) : null}
        </Pressable>
      </View>

      <PeriodCard onOpen={() => router.push({ pathname: '/admin/payments', params: { view: 'deposits' } })} />

      <Text className="mb-3 mt-6 text-lg font-display text-ink">À traiter</Text>
      {nothingToDo ? (
        <View className="rounded-2xl bg-brand-soft p-4">
          <Text className="font-body-bold text-brand">Tout est à jour</Text>
          <Text className="mt-1 text-muted">Aucun retrait, aucune recharge ni aucun message en attente.</Text>
        </View>
      ) : null}
      {unread.conversations > 0 ? (
        <NavRow
          icon="chatbubbles-outline"
          tone="gold"
          title={`${unread.conversations} conversation${unread.conversations > 1 ? 's' : ''} avec un message non lu`}
          subtitle={`${unread.messages} message${unread.messages > 1 ? 's' : ''} de clients à lire`}
          onPress={() => router.push('/admin/messages')}
        />
      ) : null}
      {withdrawalsTodo > 0 ? (
        <NavRow
          icon="arrow-up-circle-outline"
          tone="gold"
          title={`${withdrawalsTodo} retrait${withdrawalsTodo > 1 ? 's' : ''} à traiter`}
          subtitle={formatFcfa(s.withdrawals_in_progress_amount)}
          onPress={() => router.push({ pathname: '/admin/payments', params: { view: 'withdrawals' } })}
        />
      ) : null}
      {s.deposits_review > 0 ? (
        <NavRow
          icon="alert-circle-outline"
          tone="gold"
          title={`${s.deposits_review} recharge${s.deposits_review > 1 ? 's' : ''} à vérifier`}
          subtitle="Montant payé différent du montant demandé"
          onPress={() => router.push({ pathname: '/admin/payments', params: { view: 'deposits' } })}
        />
      ) : null}
      {s.deposits_pending > 0 ? (
        <NavRow
          icon="time-outline"
          title={`${s.deposits_pending} recharge${s.deposits_pending > 1 ? 's' : ''} en attente de paiement`}
          onPress={() => router.push({ pathname: '/admin/payments', params: { view: 'deposits' } })}
        />
      ) : null}

      <Text className="mb-3 mt-6 text-lg font-display text-ink">Activité</Text>
      <NavRow
        icon="stats-chart-outline"
        title="Statistiques par jour"
        subtitle="Recharges, commissions, retraits, nouveaux clients"
        onPress={() => router.push('/admin/insights')}
      />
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

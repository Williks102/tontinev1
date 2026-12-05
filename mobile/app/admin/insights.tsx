import { useQuery, keepPreviousData } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { ActivityIndicator, RefreshControl, ScrollView, View } from 'react-native';

import { BarChart, type BarPart } from '@/components/admin/BarChart';
import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { Chip, Pill, type Tone } from '@/components/ui/Surface';
import { Text } from '@/components/ui/Text';
import { formatFcfa } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { InsightRow } from '@/lib/types';
import { fetchAdminInsights } from '@/services/admin';

const PERIODS = [7, 30, 90] as const;

type MetricKey = 'deposits' | 'fees' | 'withdrawals' | 'users';

interface Metric {
  key: MetricKey;
  chip: string;
  title: string;
  money: boolean;
  /** Une hausse est-elle une bonne nouvelle ? (retraits : neutre) */
  goodWhenUp: boolean | null;
  value: (r: InsightRow) => number;
  parts: (r: InsightRow) => BarPart[];
  previous: (p: { deposits_amount: number; fees_total: number; withdrawals_paid_amount: number; new_users: number }) => number;
}

const METRICS: Metric[] = [
  {
    key: 'deposits',
    chip: 'Recharges',
    title: 'Recharges confirmées',
    money: true,
    goodWhenUp: true,
    value: (r) => r.deposits_amount,
    parts: (r) => [{ value: r.deposits_amount, className: 'bg-brand' }],
    previous: (p) => p.deposits_amount,
  },
  {
    key: 'fees',
    chip: 'Commissions',
    title: 'Commissions encaissées',
    money: true,
    goodWhenUp: true,
    value: (r) => r.fees_total,
    parts: (r) => [
      { value: r.card_fees, className: 'bg-gold' },
      { value: r.bubble_fees, className: 'bg-brand' },
    ],
    previous: (p) => p.fees_total,
  },
  {
    key: 'withdrawals',
    chip: 'Retraits payés',
    title: 'Retraits payés',
    money: true,
    goodWhenUp: null,
    value: (r) => r.withdrawals_paid_amount,
    parts: (r) => [{ value: r.withdrawals_paid_amount, className: 'bg-brand' }],
    previous: (p) => p.withdrawals_paid_amount,
  },
  {
    key: 'users',
    chip: 'Nouveaux clients',
    title: 'Nouveaux comptes',
    money: false,
    goodWhenUp: true,
    value: (r) => r.new_users,
    parts: (r) => [{ value: r.new_users, className: 'bg-brand' }],
    previous: (p) => p.new_users,
  },
];

const MONTHS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

/** « 2026-12-05 » → « 5 déc. » */
function formatDay(date: string): string {
  const [, m, d] = date.split('-').map(Number);
  return `${d} ${MONTHS[m - 1]}`;
}

/** Évolution par rapport à la période précédente, toujours dite en texte. */
function trend(current: number, previous: number, goodWhenUp: boolean | null): { text: string; tone: Tone } {
  if (previous === 0 && current === 0) return { text: 'Stable : aucune activité', tone: 'muted' };
  if (previous === 0) return { text: 'Nouveau : rien avant', tone: goodWhenUp === null ? 'brand' : 'success' };
  const pct = Math.round(((current - previous) / previous) * 100);
  if (pct === 0) return { text: 'Stable vs période précédente', tone: 'muted' };
  const up = pct > 0;
  const tone: Tone = goodWhenUp === null ? 'brand' : up === goodWhenUp ? 'success' : 'danger';
  return { text: `${up ? '+' : '−'}${Math.abs(pct)} % vs période précédente`, tone };
}

const SHOWN_DAYS = 14;

/** Statistiques par jour de la plateforme, en lecture seule. */
export default function AdminInsightsScreen() {
  const [days, setDays] = useState<number>(30);
  const [metricKey, setMetricKey] = useState<MetricKey>('deposits');
  const [showAll, setShowAll] = useState(false);
  const metric = METRICS.find((m) => m.key === metricKey) ?? METRICS[0];

  const insights = useQuery({
    queryKey: ['admin', 'insights', days],
    queryFn: () => fetchAdminInsights(days),
    placeholderData: keepPreviousData, // le graphique reste affiché pendant le changement de période
  });

  const data = insights.data;
  const summary = useMemo(() => {
    if (!data) return null;
    const total = data.rows.reduce((sum, r) => sum + metric.value(r), 0);
    return { total, average: Math.round(total / data.rows.length), trend: trend(total, metric.previous(data.previous), metric.goodWhenUp) };
  }, [data, metric]);

  if (!data) {
    if (insights.isError) return <ErrorState message={insights.error.message} onRetry={() => void insights.refetch()} />;
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }

  const fmt = (n: number) => (metric.money ? formatFcfa(n) : String(n));
  const rowsDesc = [...data.rows].reverse();
  const listed = showAll ? rowsDesc : rowsDesc.slice(0, SHOWN_DAYS);
  const best = data.rows.reduce((a, b) => (metric.value(b) > metric.value(a) ? b : a), data.rows[0]);
  const empty = summary?.total === 0;

  return (
    <ScrollView
      className="flex-1 bg-surface"
      contentContainerClassName="p-5 pb-10"
      refreshControl={<RefreshControl refreshing={insights.isRefetching} onRefresh={() => void insights.refetch()} tintColor={colors.brand} />}
    >
      <View className="flex-row flex-wrap gap-2">
        {PERIODS.map((p) => (
          <Chip key={p} label={`${p} jours`} selected={days === p} onPress={() => setDays(p)} />
        ))}
      </View>
      <View className="mt-3 flex-row flex-wrap gap-2">
        {METRICS.map((m) => (
          <Chip key={m.key} label={m.chip} selected={metricKey === m.key} onPress={() => setMetricKey(m.key)} />
        ))}
      </View>

      {insights.isError ? <Text className="mt-3 text-sm text-danger">Impossible de mettre à jour : les données affichées peuvent être anciennes.</Text> : null}

      <Text className="mt-5 text-sm text-muted">
        {metric.title}, du {formatDay(data.from)} au {formatDay(data.to)}
      </Text>
      <Text numberOfLines={1} adjustsFontSizeToFit className="mt-1 text-3xl font-display text-ink">
        {fmt(summary?.total ?? 0)}
      </Text>
      <View className="mt-2 flex-row flex-wrap items-center gap-2">
        <Pill tone={summary?.trend.tone ?? 'muted'}>{summary?.trend.text ?? ''}</Pill>
      </View>
      <Text className="mt-2 text-sm text-muted">
        Moyenne : {fmt(summary?.average ?? 0)} par jour
        {!empty ? ` · Meilleur jour : ${formatDay(best.date)} (${fmt(metric.value(best))})` : ''}
      </Text>

      <View className="mt-4">
        {empty ? (
          <View className="rounded-2xl bg-brand-soft p-4">
            <Text className="font-body-bold text-brand">Aucune activité sur cette période</Text>
            <Text className="mt-1 text-muted">Choisissez une période plus longue, ou revenez quand des clients auront cotisé ou rechargé.</Text>
          </View>
        ) : (
          <BarChart
            bars={data.rows.map((r) => metric.parts(r))}
            money={metric.money}
            label={`${metric.title} par jour sur ${days} jours. Total ${fmt(summary?.total ?? 0)}.`}
          />
        )}
        {metric.key === 'fees' ? (
          <View className="mt-2 flex-row flex-wrap gap-x-4">
            <View className="flex-row items-center">
              <View className="mr-2 h-3 w-3 rounded-sm bg-gold" />
              <Text className="text-sm text-ink">Cartes</Text>
            </View>
            <View className="flex-row items-center">
              <View className="mr-2 h-3 w-3 rounded-sm bg-brand" />
              <Text className="text-sm text-ink">Bulles</Text>
            </View>
          </View>
        ) : null}
      </View>

      <Text className="mb-3 mt-6 text-lg font-display text-ink">Jour par jour</Text>
      {listed.map((r) => (
        <View key={r.date} className="mb-2 min-h-[44px] flex-row items-center justify-between rounded-2xl border border-line bg-white px-4 py-3">
          <Text className="text-base text-ink">{formatDay(r.date)}</Text>
          <View className="items-end">
            <Text className="font-body-bold text-ink">{fmt(metric.value(r))}</Text>
            {metric.key === 'deposits' && r.deposits_count > 0 ? (
              <Text className="text-xs text-muted">
                {r.deposits_count} recharge{r.deposits_count > 1 ? 's' : ''}
              </Text>
            ) : null}
            {metric.key === 'fees' && r.fees_total > 0 ? (
              <Text className="text-xs text-muted">
                Cartes {formatFcfa(r.card_fees)} · Bulles {formatFcfa(r.bubble_fees)}
              </Text>
            ) : null}
          </View>
        </View>
      ))}
      {rowsDesc.length > SHOWN_DAYS ? (
        <View className="mt-2">
          <Button title={showAll ? 'Réduire' : `Afficher les ${rowsDesc.length} jours`} variant="outline" onPress={() => setShowAll((v) => !v)} />
        </View>
      ) : null}
      <Text className="mt-4 text-xs text-muted">
        Jours comptés à l'heure d'Abidjan. Les commissions de cartes sont comptées le jour du retrait, celles des bulles le jour de la cotisation.
      </Text>
    </ScrollView>
  );
}

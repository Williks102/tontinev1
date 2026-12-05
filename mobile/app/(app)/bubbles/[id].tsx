import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, Alert, Pressable, ScrollView, View } from 'react-native';
import { Text } from '@/components/ui/Text';

import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { Pill } from '@/components/ui/Surface';
import { useAuth } from '@/hooks/useAuth';
import { formatDate, periodLabel, statusLabel } from '@/lib/bubble';
import { formatFcfa } from '@/lib/format';
import { colors } from '@/lib/theme';
import { ApiError } from '@/services/api';
import { fetchBubble, joinBubble, leaveBubble, payBubbleCycle } from '@/services/bubbles';

export default function BubbleDetail() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const queryClient = useQueryClient();
  const { refreshUser } = useAuth();
  const [positions, setPositions] = useState(1);
  const bubble = useQuery({ queryKey: ['bubbles', id], queryFn: () => fetchBubble(id) });

  const refreshEverything = async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ['bubbles'] }),
      queryClient.invalidateQueries({ queryKey: ['wallet'] }),
      refreshUser(),
    ]);
  };

  const join = useMutation({
    mutationFn: () => joinBubble(id, positions),
    onSuccess: refreshEverything,
    onError: (error) => {
      Alert.alert('Impossible de rejoindre', error.message);
      void bubble.refetch();
    },
  });

  const leave = useMutation({
    mutationFn: () => leaveBubble(id),
    onSuccess: async () => {
      await refreshEverything();
      router.back();
    },
    onError: (error) => Alert.alert('Impossible de quitter', error.message),
  });

  const pay = useMutation({
    mutationFn: (cycleNumber: number) => payBubbleCycle(id, cycleNumber),
    onSuccess: refreshEverything,
    onError: (error) => {
      if (error instanceof ApiError && error.status === 422 && error.message.includes('Solde insuffisant')) {
        Alert.alert('Solde insuffisant', 'Rechargez votre portefeuille pour cotiser ce tour.', [
          { text: 'Plus tard', style: 'cancel' },
          { text: 'Recharger', onPress: () => router.push('/recharge') },
        ]);
      } else {
        Alert.alert('Cotisation impossible', error.message);
        void bubble.refetch();
      }
    },
  });

  if (bubble.isPending) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (bubble.isError) return <ErrorState message={bubble.error.message} onRetry={() => void bubble.refetch()} />;

  const b = bubble.data;
  const started = b.status === 'active' || b.status === 'completed';
  const maxJoin = Math.max(1, b.max_join_positions);
  const chosen = Math.min(positions, maxJoin);

  const confirmLeave = () =>
    Alert.alert('Quitter cette bulle ?', 'La bulle n\'a pas encore démarré : vous ne perdez rien, et les positions suivantes remontent d\'un rang.', [
      { text: 'Rester', style: 'cancel' },
      { text: 'Quitter', style: 'destructive', onPress: () => leave.mutate() },
    ]);

  return (
    <ScrollView className="flex-1 bg-surface" contentContainerClassName="p-5 pb-10">
      <View className="flex-row items-center justify-between">
        <Text className="mr-2 flex-1 text-2xl font-display text-ink">{b.name}</Text>
        <Pill tone={b.status === 'active' ? 'gold' : 'brand'}>{statusLabel[b.status]}</Pill>
      </View>

      <View className="mb-5 mt-4 rounded-[24px] bg-brand-dark p-5">
        <Text className="text-sm text-white/80">Cagnotte à chaque tour</Text>
        <Text className="mt-1 text-3xl font-display text-white">{formatFcfa(b.pot_amount)}</Text>
        <Text className="mt-3 text-white">
          Vous cotisez {formatFcfa(b.per_position_amount)} {periodLabel(b)} par position
        </Text>
        <Text className="text-sm text-white/80">
          dont {formatFcfa(b.contribution_amount)} de cotisation et {formatFcfa(b.fee_amount)} de commission
        </Text>
      </View>

      {b.start_date ? <Text className="mb-4 text-muted">Départ le {formatDate(b.start_date)}</Text> : null}

      {!started ? (
        <View className="mb-5 rounded-xl bg-white p-4">
          <Text className="font-body-semi text-ink">
            {b.filled_positions}/{b.max_positions} positions prises
          </Text>
          <Text className="mt-1 text-sm text-muted">
            L'ordre de passage est l'ordre d'arrivée. La bulle démarre quand elle est complète et que l'administrateur donne le départ. Rien n'est débité avant le premier tour.
          </Text>
          {b.my_positions > 0 ? (
            <Text className="mt-2 text-ink">
              Vos positions : {b.my_slot_numbers.map((n) => `n° ${n}`).join(', ')}
            </Text>
          ) : null}

          {b.can_join ? (
            <View className="mt-4">
              {maxJoin > 1 ? (
                <View className="mb-3 flex-row items-center justify-between">
                  <Text className="text-ink">Nombre de positions</Text>
                  <View className="flex-row items-center">
                    <Pressable onPress={() => setPositions(Math.max(1, chosen - 1))} className="h-11 w-11 items-center justify-center rounded-full border border-brand">
                      <Text className="text-xl text-brand">−</Text>
                    </Pressable>
                    <Text className="mx-4 text-lg font-body-semi text-ink">{chosen}</Text>
                    <Pressable onPress={() => setPositions(Math.min(maxJoin, chosen + 1))} className="h-11 w-11 items-center justify-center rounded-full border border-brand">
                      <Text className="text-xl text-brand">+</Text>
                    </Pressable>
                  </View>
                </View>
              ) : null}
              <Button
                title={b.my_positions > 0 ? 'Prendre une position de plus' : `Rejoindre (${formatFcfa(b.per_position_amount * chosen)} par tour)`}
                onPress={() => join.mutate()}
                loading={join.isPending}
              />
            </View>
          ) : null}
          {b.can_leave ? (
            <View className="mt-3">
              <Button title="Quitter la bulle" variant="outline" onPress={confirmLeave} loading={leave.isPending} />
            </View>
          ) : null}
        </View>
      ) : null}

      {b.members.length > 0 ? (
        <>
          <Text className="mb-2 text-lg font-display text-ink">Ordre de passage</Text>
          {b.members.map((m) => (
            <View
              key={m.slot_number}
              className={`mb-2 min-h-[52px] flex-row items-center rounded-2xl bg-white px-3 py-2 ${m.is_me ? 'border-2 border-brand' : 'border border-line'}`}
            >
              <View className={`h-7 w-7 items-center justify-center rounded-full ${m.has_received ? 'bg-brand' : 'bg-surface'}`}>
                <Text className={`text-xs font-display ${m.has_received ? 'text-white' : 'text-muted'}`}>{m.slot_number}</Text>
              </View>
              <Text className="ml-3 flex-1 text-base font-body-semi text-ink">{m.full_name}</Text>
              {m.is_me ? (
                <View className="mr-2 rounded-full bg-brand px-2 py-0.5">
                  <Text className="text-[11px] font-display text-white">Vous</Text>
                </View>
              ) : null}
              {m.has_received ? <Pill>Reçu</Pill> : null}
            </View>
          ))}
        </>
      ) : null}

      {started && b.cycles.length > 0 ? (
        <>
          <Text className="mb-2 mt-6 text-lg font-display text-ink">Tours</Text>
          {b.cycles.map((c) => (
            <View key={c.cycle_number} className={`mb-3 rounded-2xl bg-white p-4 ${c.is_mine ? 'border-2 border-brand' : 'border border-line'}`}>
              <View className="flex-row items-center justify-between">
                <Text className="text-base font-body-semi text-ink">Tour {c.cycle_number}</Text>
                <Text className="text-xs text-muted">
                  {c.status === 'pending' ? `échéance ${formatDate(c.due_at)}` : c.status === 'paid' ? 'cagnotte versée' : 'versée en partie'}
                </Text>
              </View>
              <Text className="mt-1 text-ink">{c.is_mine ? 'Vous recevez la cagnotte' : `Preneur : ${c.beneficiary_name}`}</Text>
              {c.status !== 'pending' ? <Text className="text-sm text-muted">{formatFcfa(c.paid_out)} versés sur {formatFcfa(b.pot_amount)}</Text> : null}

              {c.my_status === 'due' ? (
                c.can_pay ? (
                  <View className="mt-3">
                    <Button
                      title={`${c.status === 'pending' ? 'Payer' : 'Régulariser'} ${formatFcfa(c.my_amount ?? 0)}`}
                      onPress={() => pay.mutate(c.cycle_number)}
                      loading={pay.isPending && pay.variables === c.cycle_number}
                      disabled={pay.isPending}
                    />
                  </View>
                ) : (
                  <Text className="mt-2 text-sm text-muted">Ouvre le {formatDate(c.opens_at)} · {formatFcfa(c.my_amount ?? 0)}</Text>
                )
              ) : c.my_status ? (
                <Text className="mt-2 text-sm font-body-semi text-success">{c.my_status === 'paid_late' ? 'Cotisé en retard' : 'Cotisé'} · {formatFcfa(c.my_amount ?? 0)}</Text>
              ) : null}
            </View>
          ))}
        </>
      ) : null}
    </ScrollView>
  );
}

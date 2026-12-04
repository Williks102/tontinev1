import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { ActivityIndicator, Alert, ScrollView, Text, View } from 'react-native';

import { BoxGrid } from '@/components/card/BoxGrid';
import { CardProgress } from '@/components/card/CardProgress';
import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { useAuth } from '@/hooks/useAuth';
import { formatFcfa } from '@/lib/format';
import { colors } from '@/lib/theme';
import { ApiError } from '@/services/api';
import { fetchCard, payCard, withdrawCard } from '@/services/cards';

export default function CardDetail() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const queryClient = useQueryClient();
  const { refreshUser } = useAuth();
  const card = useQuery({ queryKey: ['cards', id], queryFn: () => fetchCard(id) });

  const refreshEverything = async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ['cards'] }),
      queryClient.invalidateQueries({ queryKey: ['wallet'] }),
      refreshUser(),
    ]);
  };

  const pay = useMutation({
    mutationFn: ({ dayIndex, count }: { dayIndex: number; count: number }) => payCard(id, dayIndex, count),
    onSuccess: refreshEverything,
    onError: (error) => {
      if (error instanceof ApiError && error.status === 422 && error.message.includes('Solde insuffisant')) {
        Alert.alert('Solde insuffisant', 'Rechargez votre portefeuille pour cotiser cette case.', [
          { text: 'Plus tard', style: 'cancel' },
          { text: 'Recharger', onPress: () => router.push('/recharge') },
        ]);
      } else {
        Alert.alert('Cotisation impossible', error.message);
        // L'état affiché était peut-être périmé (case déjà cotisée) : on le recharge
        void card.refetch();
      }
    },
  });

  const withdraw = useMutation({
    mutationFn: () => withdrawCard(id),
    onSuccess: async (result) => {
      await refreshEverything();
      Alert.alert('Retrait effectué', `${formatFcfa(result.payout)} ont été ajoutés à votre portefeuille.`);
    },
    onError: (error) => Alert.alert('Retrait impossible', error.message),
  });

  if (card.isPending) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (card.isError) return <ErrorState message={card.error.message} onRetry={() => void card.refetch()} />;

  const c = card.data;
  const confirmWithdraw = () =>
    Alert.alert(
      c.next_day_index === null ? 'Retirer cette carte ?' : 'Arrêter cette carte ?',
      `Total cotisé : ${formatFcfa(c.paid_total)}\nCommission de la plateforme : ${formatFcfa(c.commission ?? 0)}\nVous recevrez : ${formatFcfa(c.payout ?? 0)}${
        (c.payout ?? 0) === 0 ? '\n\nAttention : avec si peu de cotisations, tout part en commission.' : ''
      }\n\nLa carte sera clôturée et vous ne pourrez plus cotiser.`,
      [
        { text: 'Annuler', style: 'cancel' },
        { text: c.next_day_index === null ? 'Retirer' : 'Arrêter', onPress: () => withdraw.mutate() },
      ],
    );

  return (
    <ScrollView className="flex-1 bg-surface" contentContainerClassName="p-5 pb-10">
      <Text className="text-2xl font-bold text-ink">{c.title}</Text>
      <Text className="mb-4 mt-1 text-muted">
        {formatFcfa(c.daily_amount)} par jour · {c.total_days} jours
      </Text>

      <CardProgress paid={c.paid_count} total={c.total_days} />
      <Text className="mb-5 mt-2 text-sm text-muted">
        {c.paid_count}/{c.total_days} cases · {formatFcfa(c.paid_total)} cotisés
      </Text>

      <BoxGrid total={c.total_days} paidDays={c.paid_days ?? []} nextIndex={c.next_day_index} />

      <View className="mt-6">
        {c.status === 'completed' ? (
          <View className="rounded-xl bg-brand-soft p-4">
            <Text className="font-semibold text-brand">Carte terminée</Text>
            <Text className="mt-1 text-ink">
              {formatFcfa(c.payout ?? 0)} versés, dont une commission de {formatFcfa(c.commission ?? 0)} retenue.
            </Text>
          </View>
        ) : (
          <>
            {c.days_behind >= 2 && c.next_day_index !== null ? (
              <View className="mb-3 rounded-xl bg-brand-soft p-4">
                <Text className="font-semibold text-brand">{c.days_behind} jours de retard</Text>
                <Text className="mb-3 mt-1 text-ink">Vous pouvez rattraper tous les jours manqués en un seul paiement.</Text>
                <Button
                  title={`Rattraper ${c.days_behind} jours (${formatFcfa(c.catch_up_amount)})`}
                  onPress={() => pay.mutate({ dayIndex: c.next_day_index!, count: c.days_behind })}
                  loading={pay.isPending}
                />
              </View>
            ) : null}
            {c.next_day_index !== null ? (
              <Button
                variant={c.days_behind >= 2 ? 'outline' : 'primary'}
                title={`Cotiser ${formatFcfa(c.daily_amount)} (jour ${c.next_day_index + 1}/${c.total_days})`}
                onPress={() => pay.mutate({ dayIndex: c.next_day_index!, count: 1 })}
                loading={pay.isPending}
              />
            ) : (
              <Text className="mb-3 text-center text-muted">Toutes les cases sont cotisées.</Text>
            )}
            {c.can_withdraw ? (
              <View className="mt-3">
                <Button title={c.next_day_index === null ? 'Retirer' : 'Arrêter la carte et retirer'} variant={c.next_day_index === null ? 'primary' : 'outline'} onPress={confirmWithdraw} loading={withdraw.isPending} />
              </View>
            ) : (
              <Text className="mt-4 text-center text-sm text-muted">
                Cotisez une première case pour pouvoir arrêter la carte à tout moment. La plateforme retient une cotisation.
              </Text>
            )}
          </>
        )}
      </View>
    </ScrollView>
  );
}

import { useQuery } from '@tanstack/react-query';
import { ActivityIndicator, RefreshControl, ScrollView, Share, View } from 'react-native';
import { Text } from '@/components/ui/Text';

import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { formatFcfa } from '@/lib/format';
import { colors } from '@/lib/theme';
import { fetchReferral } from '@/services/extras';

const STATUS = { pending: 'En attente de sa 1re recharge', rewarded: 'Bonus reçu', skipped: 'Sans bonus' } as const;

export default function Referral() {
  const referral = useQuery({ queryKey: ['referral'], queryFn: fetchReferral });

  if (referral.isPending) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (referral.isError) return <ErrorState message={referral.error.message} onRetry={() => void referral.refetch()} />;

  const r = referral.data;
  const hasBonus = r.rules.referrer_bonus > 0 || r.rules.referee_bonus > 0;

  return (
    <ScrollView
      className="flex-1 bg-surface"
      contentContainerClassName="p-5 pb-10"
      refreshControl={<RefreshControl refreshing={referral.isRefetching} onRefresh={() => void referral.refetch()} tintColor={colors.brand} />}
    >
      <View className="mb-5 items-center rounded-2xl bg-brand p-6">
        <Text className="text-sm text-white/80">Votre code de parrainage</Text>
        <Text selectable className="mt-1 text-4xl font-body-bold tracking-widest text-white">{r.code}</Text>
      </View>

      <Button
        title="Inviter un ami"
        onPress={() => void Share.share({ message: `Rejoins-moi sur Tontine Pro ! Utilise mon code de parrainage ${r.code} à l'inscription.` })}
      />

      <View className="mt-5 rounded-2xl bg-white p-4">
        {hasBonus ? (
          <>
            <Text className="font-body-semi text-ink">Comment ça marche</Text>
            <Text className="mt-1 text-ink">
              {r.rules.referrer_bonus > 0 ? `Vous gagnez ${formatFcfa(r.rules.referrer_bonus)}` : 'Votre filleul est récompensé'}
              {r.rules.referee_bonus > 0 ? `, et votre filleul reçoit ${formatFcfa(r.rules.referee_bonus)}` : ''}
              {' '}dès sa première recharge d'au moins {formatFcfa(r.rules.min_first_deposit)}.
            </Text>
          </>
        ) : (
          <Text className="text-muted">Le programme de parrainage n'offre pas de bonus pour le moment. Invitez quand même vos proches : ils pourront rejoindre vos bulles.</Text>
        )}
      </View>

      <View className="my-5 flex-row justify-between">
        <View className="w-[32%] rounded-2xl bg-white p-3">
          <Text className="text-xs text-muted">Invités</Text>
          <Text className="text-xl font-body-bold text-ink">{r.total_referred}</Text>
        </View>
        <View className="w-[32%] rounded-2xl bg-white p-3">
          <Text className="text-xs text-muted">Récompensés</Text>
          <Text className="text-xl font-body-bold text-ink">{r.total_rewarded}</Text>
        </View>
        <View className="w-[32%] rounded-2xl bg-white p-3">
          <Text className="text-xs text-muted">Gagné</Text>
          <Text className="text-base font-body-bold text-ink">{formatFcfa(r.total_earned)}</Text>
        </View>
      </View>

      <Text className="mb-2 text-lg font-body-semi text-ink">Mes filleuls</Text>
      {r.referrals.length === 0 ? (
        <Text className="text-muted">Personne n'a encore utilisé votre code.</Text>
      ) : (
        r.referrals.map((f, i) => (
          <View key={i} className="mb-2 flex-row items-center justify-between rounded-xl bg-white p-3">
            <View>
              <Text className="text-ink">{f.name}</Text>
              <Text className="text-xs text-muted">{STATUS[f.status]}</Text>
            </View>
            {f.bonus > 0 ? <Text className="font-body-semi text-success">+ {formatFcfa(f.bonus)}</Text> : null}
          </View>
        ))
      )}
    </ScrollView>
  );
}

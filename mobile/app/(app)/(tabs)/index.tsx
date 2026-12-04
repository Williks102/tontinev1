import { Ionicons } from '@expo/vector-icons';
import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { CardProgress } from '@/components/card/CardProgress';
import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { BalanceCard, IconBadge, NavRow, Pill } from '@/components/ui/Surface';
import { useAuth } from '@/hooks/useAuth';
import { periodLabel } from '@/lib/bubble';
import { formatFcfa } from '@/lib/format';
import { colors } from '@/lib/theme';
import { fetchBubbles } from '@/services/bubbles';
import { fetchCards } from '@/services/cards';
import { fetchWallet } from '@/services/wallet';

const initials = (name: string) =>
  name
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((w) => w[0]!.toUpperCase())
    .join('');

export default function Home() {
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { user, signOut } = useAuth();
  const wallet = useQuery({ queryKey: ['wallet'], queryFn: fetchWallet });
  const cards = useQuery({ queryKey: ['cards'], queryFn: fetchCards });
  const bubbles = useQuery({ queryKey: ['bubbles'], queryFn: fetchBubbles });

  if (wallet.isPending) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (wallet.isError) return <ErrorState message={wallet.error.message} onRetry={() => void wallet.refetch()} />;

  const activeCards = (cards.data ?? []).filter((c) => c.status === 'active').slice(0, 2);
  const myBubbles = (bubbles.data ?? []).filter((b) => b.my_positions > 0).slice(0, 2);
  const refreshAll = () => void Promise.all([wallet.refetch(), cards.refetch(), bubbles.refetch()]);

  return (
    <ScrollView
      className="flex-1 bg-surface"
      contentContainerStyle={{ paddingTop: insets.top + 16, paddingBottom: 32, paddingHorizontal: 20 }}
      refreshControl={<RefreshControl refreshing={wallet.isRefetching} onRefresh={refreshAll} tintColor={colors.brand} />}
    >
      <View className="mb-5 flex-row items-center">
        <View className="h-11 w-11 items-center justify-center rounded-full bg-brand">
          <Text className="font-extrabold text-white">{initials(user?.full_name ?? '')}</Text>
        </View>
        <View className="ml-3">
          <Text className="text-sm text-muted">Bonjour,</Text>
          <Text className="text-lg font-extrabold text-ink">{user?.full_name}</Text>
        </View>
      </View>

      <BalanceCard label="Solde disponible">
        <Text className="mt-1 text-4xl font-extrabold text-white">{formatFcfa(wallet.data.balance)}</Text>
        <View className="mt-5 flex-row gap-3">
          <View className="flex-1">
            <Button title="Recharger" onPress={() => router.push('/recharge')} />
          </View>
          <Pressable
            accessibilityRole="button"
            onPress={() => router.push('/withdraw')}
            className="min-h-[52px] flex-1 items-center justify-center rounded-2xl border-[1.5px] border-white/60 active:bg-white/10"
          >
            <Text className="text-base font-bold text-white">Retirer</Text>
          </Pressable>
        </View>
      </BalanceCard>

      <View className="mb-3 mt-6 flex-row items-baseline justify-between">
        <Text className="text-lg font-extrabold text-ink">Mes épargnes</Text>
        <Pressable accessibilityRole="link" onPress={() => router.push('/cards')}>
          <Text className="font-bold text-brand">Tout voir</Text>
        </Pressable>
      </View>

      {activeCards.length === 0 && myBubbles.length === 0 ? (
        <View className="rounded-2xl border border-line bg-white p-4">
          <Text className="mb-3 text-muted">Aucune épargne en cours. Créez une carte ou rejoignez une bulle.</Text>
          <Button title="Nouvelle carte" onPress={() => router.push('/cards/new')} />
        </View>
      ) : null}

      {activeCards.map((c) => (
        <Pressable
          key={c.id}
          onPress={() => router.push({ pathname: '/cards/[id]', params: { id: c.id } })}
          className="mb-3 rounded-2xl border border-line bg-white p-4 active:bg-brand-soft"
        >
          <View className="mb-3 flex-row items-center">
            <IconBadge name="card-outline" />
            <View className="mx-3 flex-1">
              <Text className="text-base font-extrabold text-ink">Carte · {c.title}</Text>
              <Text className="text-sm text-muted">{formatFcfa(c.daily_amount)} par jour</Text>
            </View>
            {c.days_behind > 0 && c.next_day_index !== null ? <Pill tone="gold">À cotiser</Pill> : null}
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

      {myBubbles.map((b) => (
        <Pressable
          key={b.id}
          onPress={() => router.push({ pathname: '/bubbles/[id]', params: { id: b.id } })}
          className="mb-3 rounded-2xl border border-line bg-white p-4 active:bg-brand-soft"
        >
          <View className="flex-row items-center">
            <IconBadge name="people-outline" tone="gold" />
            <View className="mx-3 flex-1">
              <Text className="text-base font-extrabold text-ink">Bulle · {b.name}</Text>
              <Text className="text-sm text-muted">
                {formatFcfa(b.per_position_amount)} {periodLabel(b)}
              </Text>
            </View>
            <Ionicons name="chevron-forward" size={20} color={colors.muted} />
          </View>
        </Pressable>
      ))}

      <Text className="mb-3 mt-4 text-lg font-extrabold text-ink">Plus</Text>
      <NavRow icon="gift-outline" tone="gold" title="Parrainage" subtitle="Invitez vos proches" onPress={() => router.push('/referral')} />
      {user?.identity_status !== 'verified' ? (
        <NavRow
          icon="shield-checkmark-outline"
          title={user?.identity_status === 'pending' ? 'Identité en cours d\'examen' : 'Vérifier mon identité'}
          onPress={() => router.push('/identity')}
        />
      ) : null}
      {user && !user.phone_verified ? <NavRow icon="call-outline" title="Vérifier mon numéro" onPress={() => router.push('/verify-phone')} /> : null}
      <NavRow icon="chatbubbles-outline" title="Support" onPress={() => router.push('/support')} />
      {user?.role === 'admin' ? <NavRow icon="construct-outline" title="Administration" onPress={() => router.push('/admin')} /> : null}

      <View className="mt-4">
        <Button title="Se déconnecter" variant="outline" onPress={() => void signOut()} />
      </View>
    </ScrollView>
  );
}

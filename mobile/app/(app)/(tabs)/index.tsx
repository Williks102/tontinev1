import { Ionicons } from '@expo/vector-icons';
import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { BubbleTeaser } from '@/components/bubble/BubbleTeaser';
import { CardProgress } from '@/components/card/CardProgress';
import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { BalanceCard, IconBadge, Pill } from '@/components/ui/Surface';
import { useAuth } from '@/hooks/useAuth';
import { useSupportUnread } from '@/hooks/useSupportUnread';
import { periodLabel } from '@/lib/bubble';
import { formatFcfa } from '@/lib/format';
import { colors } from '@/lib/theme';
import { fetchBubbleDiscover, fetchBubbles } from '@/services/bubbles';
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
  const { user } = useAuth();
  const supportUnread = useSupportUnread();
  const wallet = useQuery({ queryKey: ['wallet'], queryFn: fetchWallet });
  const cards = useQuery({ queryKey: ['cards'], queryFn: fetchCards });
  const bubbles = useQuery({ queryKey: ['bubbles'], queryFn: fetchBubbles });
  const discover = useQuery({ queryKey: ['bubbles', 'discover'], queryFn: fetchBubbleDiscover });

  if (wallet.isPending) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (wallet.isError) return <ErrorState message={wallet.error.message} onRetry={() => void wallet.refetch()} />;

  const activeCards = (cards.data ?? []).filter((c) => c.status === 'active').slice(0, 2);
  const trending = discover.data?.trending ?? [];
  const trendingIds = new Set(trending.map((b) => b.id));
  const fresh = (discover.data?.new ?? []).filter((b) => !trendingIds.has(b.id)); // une bulle n'apparaît qu'une fois
  const shownIds = new Set([...trendingIds, ...fresh.map((b) => b.id)]);
  const others = (discover.data?.open ?? []).filter((b) => !shownIds.has(b.id));
  const openBubble = (id: string) => router.push({ pathname: '/bubbles/[id]', params: { id } });
  const myBubbles = (bubbles.data ?? []).filter((b) => b.my_positions > 0).slice(0, 2);
  const refreshAll = () => void Promise.all([wallet.refetch(), cards.refetch(), bubbles.refetch(), discover.refetch()]);

  return (
    <ScrollView
      className="flex-1 bg-surface"
      contentContainerStyle={{ paddingTop: insets.top + 16, paddingBottom: 32, paddingHorizontal: 20 }}
      refreshControl={<RefreshControl refreshing={wallet.isRefetching} onRefresh={refreshAll} tintColor={colors.brand} />}
    >
      <View className="mb-5 flex-row items-center">
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={`Mon profil, ${user?.full_name ?? ''}`}
          onPress={() => router.push('/profile')}
          className="min-h-[44px] flex-1 flex-row items-center"
        >
          <View className="h-11 w-11 items-center justify-center rounded-full bg-brand">
            <Text className="font-display text-white">{initials(user?.full_name ?? '')}</Text>
          </View>
          <View className="ml-3 flex-1">
            <Text className="text-sm text-muted">Bonjour,</Text>
            <Text className="text-lg font-display text-ink">{user?.full_name}</Text>
          </View>
        </Pressable>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={supportUnread > 0 ? `Messages du support : ${supportUnread} non lu${supportUnread > 1 ? 's' : ''}` : 'Messages du support : rien de nouveau'}
          onPress={() => router.push('/support')}
          className="h-11 w-11 items-center justify-center rounded-full border border-line bg-white active:bg-brand-soft"
        >
          <Ionicons name={supportUnread > 0 ? 'notifications' : 'notifications-outline'} size={22} color={colors.brand} />
          {supportUnread > 0 ? (
            <View className="absolute -right-1 -top-1 min-w-[20px] items-center rounded-full bg-danger px-1">
              <Text className="text-xs font-body-bold text-white">{supportUnread}</Text>
            </View>
          ) : null}
        </Pressable>
      </View>

      <BalanceCard label="Solde disponible">
        <Text className="mt-1 text-4xl font-display text-white">{formatFcfa(wallet.data.balance)}</Text>
        <View className="mt-5 flex-row gap-3">
          <View className="flex-1">
            <Button title="Recharger" onPress={() => router.push('/recharge')} />
          </View>
          <Pressable
            accessibilityRole="button"
            onPress={() => router.push('/withdraw')}
            className="min-h-[52px] flex-1 items-center justify-center rounded-2xl border-[1.5px] border-white/60 active:bg-white/10"
          >
            <Text className="text-base font-body-bold text-white">Retirer</Text>
          </Pressable>
        </View>
      </BalanceCard>

      <View className="mb-3 mt-6 flex-row items-baseline justify-between">
        <Text className="text-lg font-display text-ink">Mes épargnes</Text>
        <Pressable accessibilityRole="link" onPress={() => router.push('/cards')}>
          <Text className="font-body-bold text-brand">Tout voir</Text>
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
              <Text className="text-base font-display text-ink">Carte · {c.title}</Text>
              <Text className="text-sm text-muted">{formatFcfa(c.daily_amount)} par jour</Text>
            </View>
            {c.days_behind > 0 && c.next_day_index !== null ? <Pill tone="gold">À cotiser</Pill> : null}
          </View>
          <View className="mb-2 flex-row justify-between">
            <Text className="text-sm font-body-bold text-ink">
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
              <Text className="text-base font-display text-ink">Bulle · {b.name}</Text>
              <Text className="text-sm text-muted">
                {formatFcfa(b.per_position_amount)} {periodLabel(b)}
              </Text>
            </View>
            <Ionicons name="chevron-forward" size={20} color={colors.muted} />
          </View>
        </Pressable>
      ))}

      <View className="mb-3 mt-6 flex-row items-baseline justify-between">
        <Text className="text-lg font-display text-ink">Bulles à rejoindre</Text>
        <Pressable accessibilityRole="link" onPress={() => router.push('/bubbles')}>
          <Text className="font-body-bold text-brand">Tout voir</Text>
        </Pressable>
      </View>
      {discover.isPending ? (
        <View className="my-4">
          <ActivityIndicator color={colors.brand} />
        </View>
      ) : null}
      {discover.isError ? (
        <View className="rounded-2xl border border-line bg-white p-4">
          <Text className="mb-3 text-muted">Impossible de charger les bulles.</Text>
          <Button title="Réessayer" variant="outline" onPress={() => void discover.refetch()} />
        </View>
      ) : null}
      {discover.data && trending.length === 0 && fresh.length === 0 && others.length === 0 ? (
        <View className="rounded-2xl border border-line bg-white p-4">
          <Text className="text-muted">Aucune bulle ouverte pour le moment. Revenez bientôt : les nouvelles bulles apparaîtront ici.</Text>
        </View>
      ) : null}
      {trending.map((b) => (
        <BubbleTeaser key={b.id} bubble={b} badge="trending" onOpen={() => openBubble(b.id)} />
      ))}
      {fresh.map((b) => (
        <BubbleTeaser key={b.id} bubble={b} badge="new" onOpen={() => openBubble(b.id)} />
      ))}
      {others.map((b) => (
        <BubbleTeaser key={b.id} bubble={b} badge="open" onOpen={() => openBubble(b.id)} />
      ))}
    </ScrollView>
  );
}

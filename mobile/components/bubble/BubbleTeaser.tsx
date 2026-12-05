import { Pressable, View } from 'react-native';

import { CardProgress } from '@/components/card/CardProgress';
import { Button } from '@/components/ui/Button';
import { IconBadge, Pill } from '@/components/ui/Surface';
import { Text } from '@/components/ui/Text';
import { periodLabel } from '@/lib/bubble';
import { formatFcfa } from '@/lib/format';
import type { DiscoverBubble } from '@/lib/types';

/** Carte d'une bulle ouverte proposée sur l'accueil : cagnotte, cotisation, places restantes, et un bouton pour la rejoindre. */
export function BubbleTeaser({ bubble, badge, onOpen }: { bubble: DiscoverBubble; badge: 'new' | 'trending' | 'open'; onOpen: () => void }) {
  const left = bubble.free_positions;
  const isMember = bubble.my_positions > 0;

  return (
    <View className="mb-3 rounded-2xl border border-line bg-white p-4">
      <Pressable accessibilityRole="button" accessibilityLabel={`${bubble.name}, voir le détail`} onPress={onOpen}>
        <View className="mb-3 flex-row items-center">
          <IconBadge name="people-outline" tone="gold" />
          <View className="mx-3 flex-1">
            <Text className="text-base font-display text-ink">{bubble.name}</Text>
            <Text className="text-sm text-muted">Cagnotte {formatFcfa(bubble.pot_amount)}</Text>
          </View>
        </View>
        <View className="mb-3 flex-row flex-wrap items-center gap-2">
          {badge === 'trending' ? (
            <Pill tone="gold">{`Ça cartonne : +${bubble.recent_joins} cette semaine`}</Pill>
          ) : badge === 'new' ? (
            <Pill tone="brand">Nouveau</Pill>
          ) : (
            <Pill tone="muted">Ouverte</Pill>
          )}
          {isMember ? <Pill tone="success">Vous y êtes</Pill> : null}
        </View>
        <Text className="mb-2 text-sm text-ink">
          {formatFcfa(bubble.per_position_amount)} par position, {periodLabel(bubble)}
        </Text>
        <CardProgress paid={bubble.filled_positions} total={bubble.max_positions} />
        <Text className="mb-3 mt-2 text-sm text-muted">
          {left > 0 ? `${left} place${left > 1 ? 's' : ''} restante${left > 1 ? 's' : ''} sur ${bubble.max_positions}` : 'Complète'}
        </Text>
      </Pressable>
      <Button title={bubble.can_join ? 'Rejoindre' : 'Voir la bulle'} variant="outline" onPress={onOpen} />
    </View>
  );
}

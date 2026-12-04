import { Text, View } from 'react-native';

import { formatFcfa } from '@/lib/format';

/** Écran d'accueil provisoire (Sprint 0) : sera remplacé par la connexion puis le tableau de bord. */
export default function Home() {
  return (
    <View className="flex-1 items-center justify-center bg-surface px-6">
      <Text className="text-3xl font-bold text-brand">Tontine Pro</Text>
      <Text className="mt-2 text-center text-muted">
        Épargne individuelle et bulles collectives
      </Text>
      <Text className="mt-6 text-gold">{formatFcfa(55000)}</Text>
    </View>
  );
}

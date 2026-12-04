import { View } from 'react-native';

/** Barre de progression d'une carte : cases cotisées / total. */
export function CardProgress({ paid, total }: { paid: number; total: number }) {
  const percent = total > 0 ? Math.min(100, Math.round((paid / total) * 100)) : 0;
  return (
    <View className="h-2 overflow-hidden rounded-full bg-brand-soft">
      <View className="h-2 rounded-full bg-brand" style={{ width: `${percent}%` }} />
    </View>
  );
}

import { Text, View } from 'react-native';

interface Props {
  total: number;
  paidDays: number[];
  nextIndex: number | null;
}

/** Grille de cases numérotées : cotisée (violet), prochaine (bordure or), à venir (gris). */
export function BoxGrid({ total, paidDays, nextIndex }: Props) {
  const paid = new Set(paidDays);

  return (
    <View className="flex-row flex-wrap gap-2">
      {Array.from({ length: total }, (_, i) => {
        const isPaid = paid.has(i);
        const isNext = i === nextIndex;
        return (
          <View
            key={i}
            accessibilityLabel={`Case ${i + 1} ${isPaid ? 'cotisée' : isNext ? 'à cotiser' : 'à venir'}`}
            className={`h-11 w-11 items-center justify-center rounded-lg border-2 ${
              isPaid ? 'border-brand bg-brand' : isNext ? 'border-gold bg-white' : 'border-line bg-white'
            }`}
          >
            <Text className={`text-sm font-semibold ${isPaid ? 'text-white' : isNext ? 'text-gold' : 'text-muted'}`}>
              {isPaid ? '✓' : i + 1}
            </Text>
          </View>
        );
      })}
    </View>
  );
}

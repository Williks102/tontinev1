import { View } from 'react-native';
import { Text } from '@/components/ui/Text';

interface Props {
  total: number;
  paidDays: number[];
  nextIndex: number | null;
}

const COLUMNS = 7;

/** Grille de cases en 7 colonnes : cotisée (violet), prochaine (or), à venir (gris doux). */
export function BoxGrid({ total, paidDays, nextIndex }: Props) {
  const paid = new Set(paidDays);
  const rows: number[][] = [];
  for (let start = 0; start < total; start += COLUMNS) {
    rows.push(Array.from({ length: Math.min(COLUMNS, total - start) }, (_, k) => start + k));
  }

  return (
    <View className="gap-2">
      {rows.map((row) => (
        <View key={row[0]} className="flex-row gap-2">
          {row.map((i) => {
            const isPaid = paid.has(i);
            const isNext = i === nextIndex;
            return (
              <View
                key={i}
                accessibilityLabel={`Case ${i + 1} ${isPaid ? 'cotisée' : isNext ? 'à cotiser' : 'à venir'}`}
                className={`aspect-square flex-1 items-center justify-center rounded-xl border-2 ${
                  isPaid ? 'border-brand bg-brand' : isNext ? 'border-gold bg-gold-soft' : 'border-transparent bg-surface'
                }`}
              >
                <Text className={`text-sm font-body-bold ${isPaid ? 'text-white' : isNext ? 'text-ink' : 'text-muted'}`}>{isPaid ? '✓' : i + 1}</Text>
              </View>
            );
          })}
          {row.length < COLUMNS
            ? Array.from({ length: COLUMNS - row.length }, (_, k) => <View key={`pad${k}`} className="flex-1" />)
            : null}
        </View>
      ))}
    </View>
  );
}

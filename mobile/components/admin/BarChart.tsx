import { View } from 'react-native';

import { Text } from '@/components/ui/Text';
import { formatFcfa } from '@/lib/format';

export interface BarPart {
  value: number;
  /** Classe de fond issue des jetons (bg-gold, bg-brand…). */
  className: string;
}

/**
 * Histogramme simple, une barre par jour (barres empilées si plusieurs parties). Purement visuel :
 * le détail chiffré est toujours donné en texte par l'écran (liste des jours), jamais par la couleur seule.
 */
export function BarChart({ bars, money, label }: { bars: BarPart[][]; money: boolean; label: string }) {
  const totals = bars.map((parts) => parts.reduce((sum, p) => sum + p.value, 0));
  const max = Math.max(1, ...totals);
  const fmt = (n: number) => (money ? formatFcfa(n) : String(n));

  return (
    <View accessible accessibilityRole="image" accessibilityLabel={label} className="rounded-2xl border border-line bg-white p-4">
      <View className="flex-row items-center justify-between">
        <Text className="text-xs text-muted">Maximum : {fmt(max)}</Text>
      </View>
      <View className="mt-3 h-40 flex-row items-end border-b border-line" style={{ columnGap: bars.length > 45 ? 1 : 2 }}>
        {bars.map((parts, i) => (
          <View key={i} className="flex-1 justify-end" style={{ height: '100%' }}>
            {totals[i] > 0 ? (
              <View style={{ height: `${Math.max(3, (totals[i] / max) * 100)}%` }} className="overflow-hidden rounded-t-sm">
                {parts
                  .filter((p) => p.value > 0)
                  .map((p, j) => (
                    <View key={j} className={p.className} style={{ flex: p.value }} />
                  ))}
              </View>
            ) : null}
          </View>
        ))}
      </View>
    </View>
  );
}

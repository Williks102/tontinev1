import { Ionicons } from '@expo/vector-icons';
import type { ComponentProps, ReactNode } from 'react';
import { Pressable, Text, View } from 'react-native';

import { colors } from '@/lib/theme';

type IconName = ComponentProps<typeof Ionicons>['name'];

/** Pastille d'icône carrée (violet doux ou or doux). */
export function IconBadge({ name, tone = 'brand' }: { name: IconName; tone?: 'brand' | 'gold' }) {
  return (
    <View className={`h-11 w-11 items-center justify-center rounded-2xl ${tone === 'gold' ? 'bg-gold-soft' : 'bg-brand-soft'}`}>
      <Ionicons name={name} size={22} color={tone === 'gold' ? colors.goldInk : colors.brand} />
    </View>
  );
}

/** Petit libellé d'état arrondi. */
export function Pill({ children, tone = 'brand' }: { children: ReactNode; tone?: 'brand' | 'gold' | 'muted' }) {
  const bg = tone === 'gold' ? 'bg-gold-soft' : tone === 'muted' ? 'bg-surface' : 'bg-brand-soft';
  const fg = tone === 'gold' ? 'text-gold-ink' : tone === 'muted' ? 'text-muted' : 'text-brand';
  return (
    <View className={`rounded-full px-3 py-1.5 ${bg}`}>
      <Text className={`text-xs font-bold ${fg}`}>{children}</Text>
    </View>
  );
}

/** Ligne de navigation (icône, titre, sous-titre, chevron). */
export function NavRow({ icon, title, subtitle, onPress, tone }: { icon: IconName; title: string; subtitle?: string; onPress: () => void; tone?: 'brand' | 'gold' }) {
  return (
    <Pressable accessibilityRole="button" onPress={onPress} className="mb-2 flex-row items-center rounded-2xl border border-line bg-white p-3 active:bg-brand-soft">
      <IconBadge name={icon} tone={tone} />
      <View className="mx-3 flex-1">
        <Text className="text-base font-bold text-ink">{title}</Text>
        {subtitle ? <Text className="text-sm text-muted">{subtitle}</Text> : null}
      </View>
      <Ionicons name="chevron-forward" size={20} color={colors.muted} />
    </Pressable>
  );
}

/** Carte du solde (violet profond, deux cercles décoratifs). */
export function BalanceCard({ label, children }: { label: string; children: ReactNode }) {
  return (
    <View className="overflow-hidden rounded-[28px] bg-brand-dark p-5">
      <View className="absolute -right-10 -top-10 h-40 w-40 rounded-full bg-brand" />
      <View className="absolute right-8 top-16 h-16 w-16 rounded-full bg-gold opacity-90" />
      <Text className="text-sm text-white/80">{label}</Text>
      {children}
    </View>
  );
}

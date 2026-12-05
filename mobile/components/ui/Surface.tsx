import { Ionicons } from '@expo/vector-icons';
import type { ComponentProps, ReactNode } from 'react';
import { Pressable, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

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

export type Tone = 'brand' | 'gold' | 'muted' | 'success' | 'danger';

const TONES: Record<Tone, { box: string; text: string; dot: string }> = {
  brand: { box: 'bg-brand-soft', text: 'text-brand', dot: 'bg-brand' },
  gold: { box: 'bg-gold-soft', text: 'text-gold-ink', dot: 'bg-gold' },
  muted: { box: 'bg-surface', text: 'text-muted', dot: 'bg-muted' },
  success: { box: 'bg-success-soft', text: 'text-success', dot: 'bg-success' },
  danger: { box: 'bg-danger-soft', text: 'text-danger', dot: 'bg-danger' },
};

/** Pastille d'état : du texte toujours, la couleur et le point ne font que renforcer (jamais l'information seule). */
export function Pill({ children, tone = 'brand' }: { children: ReactNode; tone?: Tone }) {
  const t = TONES[tone];
  return (
    <View className={`flex-row items-center gap-1.5 rounded-full px-3 py-1.5 ${t.box}`}>
      <View accessibilityElementsHidden importantForAccessibility="no" className={`h-1.5 w-1.5 rounded-full ${t.dot}`} />
      <Text className={`text-xs font-body-bold ${t.text}`}>{children}</Text>
    </View>
  );
}

/** Puce de choix (zone tactile de 44 px au moins). */
export function Chip({ label, selected, onPress }: { label: string; selected: boolean; onPress: () => void }) {
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityState={{ selected }}
      onPress={onPress}
      className={`min-h-[44px] items-center justify-center rounded-full border-2 px-4 ${selected ? 'border-brand bg-brand' : 'border-line bg-white'}`}
    >
      <Text className={`text-sm font-body-bold ${selected ? 'text-white' : 'text-ink'}`}>{label}</Text>
    </Pressable>
  );
}

/** Barre d'action collée en bas d'un formulaire (bouton principal toujours visible, ombre légère). */
export function ActionBar({ children }: { children: ReactNode }) {
  const insets = useSafeAreaInsets();
  return (
    <View className="border-t border-line bg-white px-5 pt-3 shadow-lg" style={{ paddingBottom: Math.max(insets.bottom, 12) }}>
      {children}
    </View>
  );
}

/** Ligne de navigation (icône, titre, sous-titre, chevron). */
export function NavRow({ icon, title, subtitle, onPress, tone }: { icon: IconName; title: string; subtitle?: string; onPress: () => void; tone?: 'brand' | 'gold' }) {
  return (
    <Pressable accessibilityRole="button" onPress={onPress} className="mb-2 flex-row items-center rounded-2xl border border-line bg-white p-3 active:bg-brand-soft">
      <IconBadge name={icon} tone={tone} />
      <View className="mx-3 flex-1">
        <Text className="text-base font-body-bold text-ink">{title}</Text>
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

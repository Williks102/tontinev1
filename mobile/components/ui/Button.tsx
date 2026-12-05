import { ActivityIndicator, Pressable } from 'react-native';
import { Text } from '@/components/ui/Text';

import { colors } from '@/lib/theme';

interface Props {
  title: string;
  onPress: () => void;
  loading?: boolean;
  disabled?: boolean;
  /** primary : action principale (or). outline : action secondaire (contour violet). */
  variant?: 'primary' | 'outline';
}

export function Button({ title, onPress, loading, disabled, variant = 'primary' }: Props) {
  const isDisabled = disabled || loading;
  const primary = variant === 'primary';

  return (
    <Pressable
      accessibilityRole="button"
      onPress={onPress}
      disabled={isDisabled}
      className={`min-h-[52px] items-center justify-center rounded-2xl px-5 ${
        primary ? 'bg-gold active:opacity-80' : 'border-[1.5px] border-brand bg-white active:bg-brand-soft'
      } ${isDisabled ? 'opacity-50' : ''}`}
    >
      {loading ? (
        <ActivityIndicator color={primary ? colors.ink : colors.brand} />
      ) : (
        <Text className={`text-base font-display ${primary ? 'text-ink' : 'text-brand'}`}>{title}</Text>
      )}
    </Pressable>
  );
}

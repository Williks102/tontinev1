import { ActivityIndicator, Pressable, Text } from 'react-native';

interface Props {
  title: string;
  onPress: () => void;
  loading?: boolean;
  disabled?: boolean;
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
      className={`h-12 items-center justify-center rounded-xl px-4 ${
        primary ? 'bg-brand' : 'border border-brand bg-white'
      } ${isDisabled ? 'opacity-50' : ''}`}
    >
      {loading ? (
        <ActivityIndicator color={primary ? '#fff' : '#6b3aa0'} />
      ) : (
        <Text className={`text-base font-semibold ${primary ? 'text-white' : 'text-brand'}`}>{title}</Text>
      )}
    </Pressable>
  );
}

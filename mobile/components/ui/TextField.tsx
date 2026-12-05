import { View, type TextInputProps } from 'react-native';
import { Text, TextInput } from '@/components/ui/Text';

import { colors } from '@/lib/theme';

interface Props extends TextInputProps {
  label: string;
  error?: string;
}

export function TextField({ label, error, ...input }: Props) {
  return (
    <View className="mb-4">
      <Text className="mb-1.5 text-sm font-body-bold text-ink">{label}</Text>
      <TextInput
        placeholderTextColor={colors.muted}
        autoCapitalize="none"
        className={`min-h-[52px] rounded-2xl border-[1.5px] bg-white px-4 text-base text-ink ${error ? 'border-danger' : 'border-line'}`}
        {...input}
      />
      {error ? <Text className="mt-1 text-sm text-danger">{error}</Text> : null}
    </View>
  );
}

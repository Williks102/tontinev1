import { Text, TextInput, View, type TextInputProps } from 'react-native';

interface Props extends TextInputProps {
  label: string;
  error?: string;
}

export function TextField({ label, error, ...input }: Props) {
  return (
    <View className="mb-4">
      <Text className="mb-1 text-sm font-medium text-ink">{label}</Text>
      <TextInput
        placeholderTextColor="#94a3b8"
        autoCapitalize="none"
        className={`h-12 rounded-xl border bg-white px-4 text-base text-ink ${error ? 'border-danger' : 'border-line'}`}
        {...input}
      />
      {error ? <Text className="mt-1 text-sm text-danger">{error}</Text> : null}
    </View>
  );
}

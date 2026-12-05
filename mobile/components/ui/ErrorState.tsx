import { View } from 'react-native';
import { Text } from '@/components/ui/Text';

import { Button } from './Button';

export function ErrorState({ message, onRetry }: { message: string; onRetry: () => void }) {
  return (
    <View className="flex-1 items-center justify-center bg-surface px-8">
      <Text className="mb-4 text-center text-base text-ink">{message}</Text>
      <Button title="Réessayer" onPress={onRetry} />
    </View>
  );
}

import { Ionicons } from '@expo/vector-icons';
import { Linking, View } from 'react-native';

import { Button } from '@/components/ui/Button';
import { Text } from '@/components/ui/Text';
import { colors } from '@/lib/theme';

/** Écran bloquant : la version installée est trop ancienne pour parler à l'API. */
export function ForceUpdate({ storeUrl }: { storeUrl: string | null }) {
  return (
    <View className="flex-1 items-center justify-center bg-surface px-8">
      <View className="mb-5 h-16 w-16 items-center justify-center rounded-full bg-brand-soft">
        <Ionicons name="cloud-download-outline" size={32} color={colors.brand} />
      </View>
      <Text className="text-center text-xl font-display text-ink">Mise à jour nécessaire</Text>
      <Text className="mt-2 text-center text-base text-muted">
        Cette version de Tontine Pro n'est plus prise en charge. Installez la dernière version pour continuer à épargner en toute sécurité.
      </Text>
      {storeUrl ? (
        <View className="mt-6 w-full">
          <Button title="Mettre à jour" onPress={() => void Linking.openURL(storeUrl)} />
        </View>
      ) : (
        <Text className="mt-6 text-center text-sm font-body-semi text-ink">Demandez le nouveau fichier d'installation à l'équipe Tontine Pro.</Text>
      )}
    </View>
  );
}

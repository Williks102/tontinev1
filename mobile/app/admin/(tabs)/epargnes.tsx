import { useLocalSearchParams, useRouter } from 'expo-router';
import { View } from 'react-native';

import { BubblesPanel } from '@/components/admin/BubblesPanel';
import { CardsPanel } from '@/components/admin/CardsPanel';
import { Chip } from '@/components/ui/Surface';

/** Épargnes de la plateforme : cartes individuelles et bulles collectives. Le paramètre `view` de l'adresse décide du panneau (une tuile du tableau de bord le fixe, les puces le changent). */
export default function AdminSavings() {
  const router = useRouter();
  const params = useLocalSearchParams<{ view?: string; status?: string }>();
  const view = params.view === 'bubbles' ? 'bubbles' : 'cards';

  return (
    <View className="flex-1 bg-surface">
      <View className="flex-row gap-2 px-5 py-3">
        <Chip label="Cartes" selected={view === 'cards'} onPress={() => router.setParams({ view: 'cards' })} />
        <Chip label="Bulles" selected={view === 'bubbles'} onPress={() => router.setParams({ view: 'bubbles' })} />
      </View>
      {view === 'cards' ? <CardsPanel key={params.status ?? ''} initialStatus={params.status === 'completed' ? 'completed' : ''} /> : <BubblesPanel />}
    </View>
  );
}

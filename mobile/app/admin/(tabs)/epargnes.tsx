import { useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { View } from 'react-native';

import { BubblesPanel } from '@/components/admin/BubblesPanel';
import { CardsPanel } from '@/components/admin/CardsPanel';
import { Chip } from '@/components/ui/Surface';

type View_ = 'cards' | 'bubbles';

/** Épargnes de la plateforme : cartes individuelles et bulles collectives. */
export default function AdminSavings() {
  const params = useLocalSearchParams<{ view?: string }>();
  const [view, setView] = useState<View_>(params.view === 'bubbles' ? 'bubbles' : 'cards');

  useEffect(() => {
    if (params.view === 'cards' || params.view === 'bubbles') setView(params.view);
  }, [params.view]);

  return (
    <View className="flex-1 bg-surface">
      <View className="flex-row gap-2 px-5 py-3">
        <Chip label="Cartes" selected={view === 'cards'} onPress={() => setView('cards')} />
        <Chip label="Bulles" selected={view === 'bubbles'} onPress={() => setView('bubbles')} />
      </View>
      {view === 'cards' ? <CardsPanel /> : <BubblesPanel />}
    </View>
  );
}

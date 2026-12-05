import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { ActivityIndicator, Alert, ScrollView, View } from 'react-native';
import { Text } from '@/components/ui/Text';

import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { TextField } from '@/components/ui/TextField';
import { colors } from '@/lib/theme';
import { fetchAdminSettings, saveAdminSettings } from '@/services/extras';

export default function AdminSettings() {
  const queryClient = useQueryClient();
  const settings = useQuery({ queryKey: ['admin', 'settings'], queryFn: fetchAdminSettings });
  const [edits, setEdits] = useState<Record<string, string>>({});

  const save = useMutation({
    mutationFn: () => {
      const payload: Record<string, number> = {};
      for (const [key, value] of Object.entries(edits)) payload[key] = Number(value);
      return saveAdminSettings(payload);
    },
    onSuccess: async () => {
      setEdits({});
      await queryClient.invalidateQueries({ queryKey: ['admin', 'settings'] });
      await queryClient.invalidateQueries({ queryKey: ['referral'] });
      Alert.alert('Enregistré', 'Le nouveau barème est en vigueur pour les prochaines recharges.');
    },
    onError: (e) => Alert.alert('Enregistrement impossible', e.message),
  });

  if (settings.isPending) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (settings.isError) return <ErrorState message={settings.error.message} onRetry={() => void settings.refetch()} />;

  const dirty = Object.keys(edits).length > 0 && Object.values(edits).every((v) => v.trim() !== '' && Number.isInteger(Number(v)));

  return (
    <ScrollView className="flex-1 bg-surface" contentContainerClassName="p-5 pb-10" keyboardShouldPersistTaps="handled">
      <Text className="mb-1 text-lg font-body-semi text-ink">Parrainage</Text>
      <Text className="mb-4 text-muted">
        Le bonus est versé après la première vraie recharge du filleul. Il est financé par la plateforme : à 0, le parrainage ne rapporte rien. Un changement ne s'applique qu'aux prochaines recharges.
      </Text>
      {settings.data.map((s) => (
        <View key={s.key}>
          <TextField
            label={s.label}
            keyboardType="number-pad"
            value={edits[s.key] ?? String(s.value)}
            onChangeText={(v) => setEdits((e) => ({ ...e, [s.key]: v.replace(/[^0-9]/g, '') }))}
          />
          <Text className="-mt-3 mb-4 text-xs text-muted">
            {s.hint} · de {s.min} à {s.max}
          </Text>
        </View>
      ))}
      <Button title="Enregistrer" onPress={() => save.mutate()} loading={save.isPending} disabled={!dirty} />
    </ScrollView>
  );
}

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { ActivityIndicator, Alert, Pressable, RefreshControl, ScrollView, Text, View } from 'react-native';

import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { TextField } from '@/components/ui/TextField';
import { periodLabel, statusLabel } from '@/lib/bubble';
import { formatFcfa } from '@/lib/format';
import { colors } from '@/lib/theme';
import { ApiError } from '@/services/api';
import { cancelAdminBubble, createAdminBubble, fetchAdminBubbles, startAdminBubble } from '@/services/admin';

export default function AdminBubbles() {
  const queryClient = useQueryClient();
  const list = useQuery({ queryKey: ['admin', 'bubbles'], queryFn: fetchAdminBubbles });
  const [name, setName] = useState('');
  const [pot, setPot] = useState('');
  const [positions, setPositions] = useState('');
  const [unit, setUnit] = useState<'days' | 'month'>('month');
  const [value, setValue] = useState('1');
  const [error, setError] = useState<ApiError | string | null>(null);

  const refresh = () => Promise.all([queryClient.invalidateQueries({ queryKey: ['admin'] }), queryClient.invalidateQueries({ queryKey: ['bubbles'] })]);
  const fieldError = (f: string) => (error instanceof ApiError ? error.fieldError(f) : undefined);

  const create = useMutation({
    mutationFn: () => createAdminBubble({ name: name.trim(), pot_amount: Number(pot), max_positions: Number(positions), period_unit: unit, period_value: Number(value) }),
    onSuccess: async () => {
      setName('');
      setPot('');
      setPositions('');
      setError(null);
      await refresh();
    },
    onError: (e) => setError(e instanceof ApiError ? e : 'Une erreur est survenue.'),
  });

  const act = useMutation({
    mutationFn: ({ id, action }: { id: string; action: 'start' | 'cancel' }) => (action === 'start' ? startAdminBubble(id) : cancelAdminBubble(id)),
    onSuccess: refresh,
    onError: async (e) => {
      Alert.alert('Action impossible', e.message);
      await refresh();
    },
  });

  const confirm = (id: string, action: 'start' | 'cancel', label: string) =>
    Alert.alert(label, action === 'start' ? 'Les tours et les cotisations sont créés. Cette action est définitive.' : 'La bulle sera annulée et les places libérées.', [
      { text: 'Retour', style: 'cancel' },
      { text: label, onPress: () => act.mutate({ id, action }) },
    ]);

  if (list.isPending) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (list.isError) return <ErrorState message={list.error.message} onRetry={() => void list.refetch()} />;

  const potNum = Number(pot);
  const posNum = Number(positions);
  const preview = potNum > 0 && posNum >= 2 && potNum % posNum === 0 ? `Cotisation ${formatFcfa(potNum / posNum)} + commission ${formatFcfa(Math.round((potNum / posNum) * 0.1))}` : null;

  return (
    <ScrollView
      className="flex-1 bg-surface"
      contentContainerClassName="p-5 pb-10"
      keyboardShouldPersistTaps="handled"
      refreshControl={<RefreshControl refreshing={list.isRefetching} onRefresh={() => void list.refetch()} tintColor={colors.brand} />}
    >
      <Text className="mb-3 text-lg font-semibold text-ink">Nouvelle bulle</Text>
      <TextField label="Nom" value={name} onChangeText={setName} autoCapitalize="sentences" error={fieldError('name')} />
      <TextField label="Cagnotte à chaque tour (FCFA)" keyboardType="number-pad" value={pot} onChangeText={setPot} error={fieldError('pot_amount')} />
      <TextField label="Nombre de positions" keyboardType="number-pad" value={positions} onChangeText={setPositions} error={fieldError('max_positions')} />
      <View className="mb-2 flex-row">
        {(['month', 'days'] as const).map((u) => (
          <Pressable key={u} onPress={() => setUnit(u)} className={`mr-2 rounded-full border px-4 py-2 ${unit === u ? 'border-brand bg-brand' : 'border-line bg-white'}`}>
            <Text className={unit === u ? 'text-white' : 'text-ink'}>{u === 'month' ? 'Mois' : 'Jours'}</Text>
          </Pressable>
        ))}
      </View>
      <TextField label={unit === 'month' ? 'Tous les … mois' : 'Tous les … jours'} keyboardType="number-pad" value={value} onChangeText={setValue} error={fieldError('period_value')} />
      {preview ? <Text className="mb-3 text-muted">{preview}</Text> : null}
      {error ? <Text className="mb-3 text-danger">{typeof error === 'string' ? error : error.message}</Text> : null}
      <Button title="Créer la bulle" onPress={() => create.mutate()} loading={create.isPending} disabled={!name.trim() || !pot || !positions} />

      <Text className="mb-3 mt-8 text-lg font-semibold text-ink">Bulles</Text>
      {list.data.map((b) => (
        <View key={b.id} className="mb-3 rounded-2xl bg-white p-4">
          <View className="flex-row items-center justify-between">
            <Text className="mr-2 flex-1 text-base font-semibold text-ink">{b.name}</Text>
            <Text className="text-xs font-semibold text-brand">{statusLabel[b.status]}</Text>
          </View>
          <Text className="mt-1 text-sm text-muted">
            Cagnotte {formatFcfa(b.pot_amount)} · {formatFcfa(b.contribution_amount + b.fee_amount)} {periodLabel(b)}
          </Text>
          <Text className="text-sm text-muted">{b.filled_positions ?? '–'}/{b.max_positions} positions</Text>
          {b.status === 'ready' ? (
            <View className="mt-3">
              <Button title="Donner le go" onPress={() => confirm(b.id, 'start', 'Donner le go')} disabled={act.isPending} />
            </View>
          ) : null}
          {b.status === 'filling' || b.status === 'ready' ? (
            <View className="mt-2">
              <Button title="Annuler la bulle" variant="outline" onPress={() => confirm(b.id, 'cancel', 'Annuler la bulle')} disabled={act.isPending} />
            </View>
          ) : null}
        </View>
      ))}
    </ScrollView>
  );
}

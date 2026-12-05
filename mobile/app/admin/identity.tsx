import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { ActivityIndicator, Alert, Image, RefreshControl, ScrollView, View } from 'react-native';
import { Text, TextInput } from '@/components/ui/Text';

import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { colors } from '@/lib/theme';
import type { AdminIdentityRequest } from '@/lib/types';
import { approveIdentity, fetchAdminIdentity, rejectIdentity } from '@/services/extras';

function Row({ item, onDone }: { item: AdminIdentityRequest; onDone: () => Promise<void> }) {
  const [rejecting, setRejecting] = useState(false);
  const [reason, setReason] = useState('');
  const run = useMutation({
    mutationFn: (approve: boolean) => (approve ? approveIdentity(item.id) : rejectIdentity(item.id, reason.trim())),
    onSuccess: onDone,
    onError: async (e) => {
      Alert.alert('Action impossible', e.message);
      await onDone();
    },
  });

  return (
    <View className="mb-4 rounded-2xl bg-white p-4">
      <Text className="mb-2 text-base font-body-semi text-ink">{item.user.full_name}</Text>
      <View className="mb-3 flex-row">
        {[item.document_url, item.selfie_url].map((url, i) => (
          <View key={i} className="mr-2 h-40 flex-1 overflow-hidden rounded-xl bg-surface">
            {url ? <Image source={{ uri: url }} className="h-full w-full" resizeMode="contain" /> : <Text className="p-2 text-muted">Photo indisponible</Text>}
          </View>
        ))}
      </View>
      {rejecting ? (
        <>
          <TextInput value={reason} onChangeText={setReason} placeholder="Motif (visible par le client)" placeholderTextColor="#94a3b8" className="mb-3 h-12 rounded-xl border border-line px-4 text-base text-ink" />
          <Button title="Confirmer le refus" onPress={() => run.mutate(false)} loading={run.isPending} disabled={reason.trim().length < 3} />
          <View className="mt-2">
            <Button title="Retour" variant="outline" onPress={() => setRejecting(false)} disabled={run.isPending} />
          </View>
        </>
      ) : (
        <>
          <Button title="Valider l'identité" onPress={() => run.mutate(true)} loading={run.isPending} />
          <View className="mt-2">
            <Button title="Refuser" variant="outline" onPress={() => setRejecting(true)} disabled={run.isPending} />
          </View>
        </>
      )}
    </View>
  );
}

export default function AdminIdentity() {
  const queryClient = useQueryClient();
  const list = useQuery({ queryKey: ['admin', 'identity'], queryFn: fetchAdminIdentity });
  const done = () => queryClient.invalidateQueries({ queryKey: ['admin'] });

  if (list.isPending) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (list.isError) return <ErrorState message={list.error.message} onRetry={() => void list.refetch()} />;

  return (
    <ScrollView
      className="flex-1 bg-surface"
      contentContainerClassName="p-5 pb-10"
      keyboardShouldPersistTaps="handled"
      refreshControl={<RefreshControl refreshing={list.isRefetching} onRefresh={() => void list.refetch()} tintColor={colors.brand} />}
    >
      {list.data.length === 0 ? <Text className="mt-8 text-center text-muted">Aucune demande en attente.</Text> : list.data.map((i) => <Row key={i.id} item={i} onDone={done} />)}
    </ScrollView>
  );
}

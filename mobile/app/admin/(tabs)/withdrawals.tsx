import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { ActivityIndicator, Alert, RefreshControl, ScrollView, View } from 'react-native';
import { Text, TextInput } from '@/components/ui/Text';

import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { Pill } from '@/components/ui/Surface';
import { formatFcfa } from '@/lib/format';
import { networkLabel } from '@/lib/network';
import { colors } from '@/lib/theme';
import type { Withdrawal } from '@/lib/types';
import { approveWithdrawal, fetchAdminWithdrawals, payWithdrawal, rejectWithdrawal } from '@/services/admin';

type Mode = 'pay' | 'reject';

function Row({ w, onChanged }: { w: Withdrawal; onChanged: () => Promise<void> }) {
  const [mode, setMode] = useState<Mode | null>(null);
  const [text, setText] = useState('');

  const run = useMutation({
    mutationFn: async (action: 'approve' | Mode) => {
      if (action === 'approve') return approveWithdrawal(w.id);
      if (action === 'pay') return payWithdrawal(w.id, text.trim());
      return rejectWithdrawal(w.id, text.trim());
    },
    onSuccess: async () => {
      setMode(null);
      setText('');
      await onChanged();
    },
    onError: async (e) => {
      Alert.alert('Action impossible', e.message);
      await onChanged(); // l'état affiché était peut-être périmé
    },
  });

  const open = w.status === 'pending' || w.status === 'approved';

  return (
    <View className="mb-3 rounded-2xl bg-white p-4">
      <View className="flex-row items-center justify-between">
        <Text className="text-base font-body-semi text-ink">{formatFcfa(w.amount)}</Text>
        <Pill tone={w.status === 'paid' ? 'success' : w.status === 'rejected' ? 'danger' : w.status === 'cancelled' ? 'muted' : 'gold'}>{w.status === 'pending' ? 'À valider' : w.status === 'approved' ? 'À envoyer' : w.status === 'paid' ? 'Envoyé' : w.status === 'rejected' ? 'Refusé' : 'Annulé'}</Pill>
      </View>
      <Text className="mt-1 text-ink">{w.user?.full_name}</Text>
      <Text className="text-sm text-muted">
        {networkLabel(w.network)} · {w.phone} · {new Date(w.created_at).toLocaleString('fr-FR')}
      </Text>
      {w.payout_reference ? <Text className="mt-1 text-sm text-muted">Réf. {w.payout_reference}</Text> : null}

      {open && mode === null ? (
        <View className="mt-3">
          {w.status === 'pending' ? (
            <Button title="Valider" onPress={() => run.mutate('approve')} loading={run.isPending} />
          ) : (
            <Button title="J'ai envoyé l'argent" onPress={() => setMode('pay')} />
          )}
          <View className="mt-2">
            <Button title="Refuser (rembourser)" variant="outline" onPress={() => setMode('reject')} disabled={run.isPending} />
          </View>
        </View>
      ) : null}

      {open && mode !== null ? (
        <View className="mt-3">
          <Text className="mb-1 text-sm text-ink">{mode === 'pay' ? 'Référence du transfert Mobile Money' : 'Motif du refus (visible par le client)'}</Text>
          <TextInput value={text} onChangeText={setText} autoCapitalize="none" className="mb-3 h-12 rounded-xl border border-line bg-white px-4 text-base text-ink" />
          <Button title={mode === 'pay' ? 'Confirmer l\'envoi' : 'Confirmer le refus'} onPress={() => run.mutate(mode)} loading={run.isPending} disabled={text.trim().length < 3} />
          <View className="mt-2">
            <Button title="Retour" variant="outline" onPress={() => setMode(null)} disabled={run.isPending} />
          </View>
        </View>
      ) : null}
    </View>
  );
}

export default function AdminWithdrawals() {
  const queryClient = useQueryClient();
  const list = useQuery({ queryKey: ['admin', 'withdrawals'], queryFn: () => fetchAdminWithdrawals() });
  const changed = async () => {
    await Promise.all([queryClient.invalidateQueries({ queryKey: ['admin'] })]);
  };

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
      {list.data.length === 0 ? <Text className="mt-8 text-center text-muted">Aucun retrait.</Text> : list.data.map((w) => <Row key={w.id} w={w} onChanged={changed} />)}
    </ScrollView>
  );
}

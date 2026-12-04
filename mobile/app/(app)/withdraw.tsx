import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { ActivityIndicator, Alert, Pressable, ScrollView, Text, View } from 'react-native';

import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { TextField } from '@/components/ui/TextField';
import { useAuth } from '@/hooks/useAuth';
import { formatFcfa } from '@/lib/format';
import { NETWORKS, networkLabel } from '@/lib/network';
import { colors } from '@/lib/theme';
import type { WithdrawalStatus } from '@/lib/types';
import { ApiError } from '@/services/api';
import { cancelWithdrawal, createWithdrawal, fetchWithdrawals } from '@/services/withdrawals';

const STATUS: Record<WithdrawalStatus, { label: string; color: string }> = {
  pending: { label: 'En attente de validation', color: 'text-muted' },
  approved: { label: 'Validé, virement en cours', color: 'text-brand' },
  paid: { label: 'Envoyé', color: 'text-success' },
  rejected: { label: 'Refusé', color: 'text-danger' },
  cancelled: { label: 'Annulé', color: 'text-muted' },
};

export default function Withdraw() {
  const queryClient = useQueryClient();
  const { user, refreshUser } = useAuth();
  const list = useQuery({ queryKey: ['withdrawals'], queryFn: fetchWithdrawals });
  const [amount, setAmount] = useState('');
  const [network, setNetwork] = useState(NETWORKS[0].code);
  const [phone, setPhone] = useState(user?.phone ?? '');
  const [error, setError] = useState<ApiError | string | null>(null);

  const refresh = async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ['withdrawals'] }),
      queryClient.invalidateQueries({ queryKey: ['wallet'] }),
      refreshUser(),
    ]);
  };

  const create = useMutation({
    mutationFn: () => createWithdrawal({ amount: Number(amount), network, phone }),
    onSuccess: async () => {
      setAmount('');
      setError(null);
      await refresh();
      Alert.alert('Demande envoyée', 'Le montant est mis de côté. Un administrateur va valider votre retrait puis envoyer l\'argent.');
    },
    onError: (e) => setError(e instanceof ApiError ? e : 'Une erreur est survenue.'),
  });

  const cancel = useMutation({
    mutationFn: (id: string) => cancelWithdrawal(id),
    onSuccess: refresh,
    onError: (e) => Alert.alert('Annulation impossible', e.message),
  });

  const fieldError = (field: string) => (error instanceof ApiError ? error.fieldError(field) : undefined);

  return (
    <ScrollView className="flex-1 bg-surface" contentContainerClassName="p-5 pb-10" keyboardShouldPersistTaps="handled">
      <Text className="mb-1 text-muted">Solde disponible</Text>
      <Text className="mb-5 text-3xl font-bold text-ink">{formatFcfa(user?.balance ?? 0)}</Text>

      <TextField label="Montant à retirer (FCFA)" keyboardType="number-pad" value={amount} onChangeText={setAmount} error={fieldError('amount')} />

      <Text className="mb-2 text-sm font-medium text-ink">Réseau</Text>
      <View className="mb-4 flex-row flex-wrap">
        {NETWORKS.map((n) => (
          <Pressable
            key={n.code}
            onPress={() => setNetwork(n.code)}
            className={`mb-2 mr-2 rounded-full border px-4 py-2 ${network === n.code ? 'border-brand bg-brand' : 'border-line bg-white'}`}
          >
            <Text className={network === n.code ? 'text-white' : 'text-ink'}>{n.label}</Text>
          </Pressable>
        ))}
      </View>

      <TextField label="Numéro Mobile Money" keyboardType="phone-pad" value={phone} onChangeText={setPhone} error={fieldError('phone')} />

      {typeof error === 'string' || (error instanceof ApiError && !fieldError('amount') && !fieldError('phone') && !fieldError('network')) ? (
        <Text className="mb-3 text-danger">{typeof error === 'string' ? error : error.message}</Text>
      ) : null}

      <Button title="Demander le retrait" onPress={() => create.mutate()} loading={create.isPending} disabled={!amount} />
      <Text className="mt-3 text-center text-sm text-muted">Le montant est débité tout de suite. Si le retrait est refusé ou annulé, il vous est rendu.</Text>

      <Text className="mb-3 mt-8 text-lg font-semibold text-ink">Mes retraits</Text>
      {list.isPending ? (
        <ActivityIndicator color={colors.brand} />
      ) : list.isError ? (
        <ErrorState message={list.error.message} onRetry={() => void list.refetch()} />
      ) : list.data.length === 0 ? (
        <Text className="text-muted">Aucun retrait pour le moment.</Text>
      ) : (
        list.data.map((w) => (
          <View key={w.id} className="mb-3 rounded-2xl bg-white p-4">
            <View className="flex-row items-center justify-between">
              <Text className="text-base font-semibold text-ink">{formatFcfa(w.amount)}</Text>
              <Text className={`text-sm font-semibold ${STATUS[w.status].color}`}>{STATUS[w.status].label}</Text>
            </View>
            <Text className="mt-1 text-sm text-muted">
              {networkLabel(w.network)} · {w.phone} · {new Date(w.created_at).toLocaleDateString('fr-FR')}
            </Text>
            {w.status === 'rejected' && w.reject_reason ? <Text className="mt-1 text-sm text-danger">Motif : {w.reject_reason}</Text> : null}
            {w.can_cancel ? (
              <View className="mt-3">
                <Button title="Annuler la demande" variant="outline" onPress={() => cancel.mutate(w.id)} loading={cancel.isPending && cancel.variables === w.id} disabled={cancel.isPending} />
              </View>
            ) : null}
          </View>
        ))
      )}
    </ScrollView>
  );
}

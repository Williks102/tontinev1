import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import * as LocalAuthentication from 'expo-local-authentication';
import { useRouter } from 'expo-router';
import { usePreventScreenCapture } from 'expo-screen-capture';
import { useState } from 'react';
import { ActivityIndicator, Alert, Pressable, ScrollView, View, KeyboardAvoidingView, Platform } from 'react-native';
import { Text } from '@/components/ui/Text';

import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { ActionBar, Chip, Pill, type Tone } from '@/components/ui/Surface';
import { TextField } from '@/components/ui/TextField';
import { useAuth } from '@/hooks/useAuth';
import { formatFcfa } from '@/lib/format';
import { NETWORKS, networkLabel } from '@/lib/network';
import { colors } from '@/lib/theme';
import type { WithdrawalStatus } from '@/lib/types';
import { ApiError } from '@/services/api';
import { fetchAppConfig } from '@/services/appConfig';
import { cancelWithdrawal, createWithdrawal, fetchWithdrawals } from '@/services/withdrawals';

/** Empreinte ou visage du téléphone. Sans verrouillage biométrique sur l'appareil, on s'en remet au mot de passe (vérifié par le serveur). */
async function confirmWithBiometrics(): Promise<boolean> {
  const available = (await LocalAuthentication.hasHardwareAsync()) && (await LocalAuthentication.isEnrolledAsync());
  if (!available) return true;
  const result = await LocalAuthentication.authenticateAsync({ promptMessage: 'Confirmez le retrait', cancelLabel: 'Annuler' });
  return result.success;
}

const STATUS: Record<WithdrawalStatus, { label: string; tone: Tone }> = {
  pending: { label: 'En attente de validation', tone: 'muted' },
  approved: { label: 'Validé, virement en cours', tone: 'brand' },
  paid: { label: 'Envoyé', tone: 'success' },
  rejected: { label: 'Refusé', tone: 'danger' },
  cancelled: { label: 'Annulé', tone: 'muted' },
};

export default function Withdraw() {
  usePreventScreenCapture(); // écran sensible : pas de capture, aperçu masqué dans le sélecteur d'applications
  const queryClient = useQueryClient();
  const router = useRouter();
  const { user, refreshUser } = useAuth();
  const list = useQuery({
    queryKey: ['withdrawals'],
    queryFn: fetchWithdrawals,
  });
  const [amount, setAmount] = useState('');
  const [network, setNetwork] = useState(NETWORKS[0].code);
  const [phone, setPhone] = useState(user?.phone ?? '');
  const [password, setPassword] = useState('');
  const config = useQuery({ queryKey: ['app-config'], queryFn: fetchAppConfig, staleTime: 5 * 60_000 });
  const threshold = config.data?.withdrawal_identity_threshold ?? null;
  const [error, setError] = useState<ApiError | string | null>(null);

  const refresh = async () => {
    await Promise.all([queryClient.invalidateQueries({ queryKey: ['withdrawals'] }), queryClient.invalidateQueries({ queryKey: ['wallet'] }), refreshUser()]);
  };

  const create = useMutation({
    mutationFn: () => createWithdrawal({ amount: Number(amount), network, phone, password }),
    onSuccess: async () => {
      setAmount('');
      setPassword('');
      setError(null);
      await refresh();
      Alert.alert('Demande envoyée', "Le montant est mis de côté. Un administrateur va valider votre retrait puis envoyer l'argent.");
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
    <KeyboardAvoidingView className="flex-1 bg-surface" behavior={Platform.OS === 'ios' ? 'padding' : 'height'}>
      <ScrollView className="flex-1" contentContainerClassName="p-5 pb-10" keyboardShouldPersistTaps="handled">
        {user?.identity_status !== 'verified' && threshold !== null && (Number(amount) > threshold || user?.identity_status === 'pending') ? (
          <View className="mb-5 rounded-2xl border border-line bg-white p-4">
            <Text className="text-base font-body-bold text-ink">
              {user?.identity_status === 'pending' ? 'Identité en cours d\'examen' : 'Vérifiez votre identité'}
            </Text>
            <Text className="mb-3 mt-1 text-sm text-muted">
              {user?.identity_status === 'pending'
                ? `Au-dessus de ${formatFcfa(threshold)}, vous pourrez retirer dès que votre identité sera validée.`
                : `Au-dessus de ${formatFcfa(threshold)} par retrait, votre identité (pièce et selfie) doit être vérifiée.`}
            </Text>
            {user?.identity_status !== 'pending' ? <Button title="Vérifier mon identité" variant="outline" onPress={() => router.push('/identity')} /> : null}
          </View>
        ) : null}

        <Text className="mb-1 text-muted">Solde disponible</Text>
        <Text className="mb-5 text-3xl font-body-bold text-ink">{formatFcfa(user?.balance ?? 0)}</Text>

        <TextField label="Montant à retirer (FCFA)" keyboardType="number-pad" value={amount} onChangeText={setAmount} error={fieldError('amount')} />

        <Text className="mb-2 text-sm font-body-medium text-ink">Réseau</Text>
        <View className="mb-4 flex-row flex-wrap gap-2">
          {NETWORKS.map((n) => (
            <Chip key={n.code} label={n.label} selected={network === n.code} onPress={() => setNetwork(n.code)} />
          ))}
        </View>

        <TextField label="Numéro Mobile Money" keyboardType="phone-pad" value={phone} onChangeText={setPhone} error={fieldError('phone')} />
        <TextField label="Mot de passe (pour confirmer)" secureTextEntry value={password} onChangeText={setPassword} error={fieldError('password')} autoComplete="current-password" />

        {typeof error === 'string' || (error instanceof ApiError && !fieldError('amount') && !fieldError('phone') && !fieldError('network') && !fieldError('password')) ? (
          <Text className="mb-3 text-danger">{typeof error === 'string' ? error : error.message}</Text>
        ) : null}

        <Text className="text-center text-sm text-muted">Le montant est débité tout de suite. Si le retrait est refusé ou annulé, il vous est rendu.</Text>

        <Text className="mb-3 mt-8 text-lg font-body-semi text-ink">Mes retraits</Text>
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
                <Text className="text-base font-body-semi text-ink">{formatFcfa(w.amount)}</Text>
                <Pill tone={STATUS[w.status].tone}>{STATUS[w.status].label}</Pill>
              </View>
              <Text className="mt-1 text-sm text-muted">
                {networkLabel(w.network)} · {w.phone} · {new Date(w.created_at).toLocaleDateString('fr-FR')}
              </Text>
              {w.status === 'rejected' && w.reject_reason ? <Text className="mt-1 text-sm text-danger">Motif : {w.reject_reason}</Text> : null}
              {w.can_cancel ? (
                <View className="mt-3">
                  <Button
                    title="Annuler la demande"
                    variant="outline"
                    onPress={() => cancel.mutate(w.id)}
                    loading={cancel.isPending && cancel.variables === w.id}
                    disabled={cancel.isPending}
                  />
                </View>
              ) : null}
            </View>
          ))
        )}
      </ScrollView>
      <ActionBar>
        <Button
          title="Demander le retrait"
          onPress={async () => {
            setError(null);
            if (!(await confirmWithBiometrics())) {
              setError('Confirmation annulée : le retrait n\'a pas été demandé.');
              return;
            }
            create.mutate();
          }}
          loading={create.isPending}
          disabled={!amount || !password}
        />
      </ActionBar>
    </KeyboardAvoidingView>
  );
}

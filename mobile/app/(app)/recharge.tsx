import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Linking, Pressable, ScrollView, Text, View } from 'react-native';

import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { TextField } from '@/components/ui/TextField';
import { useAuth } from '@/hooks/useAuth';
import { formatFcfa } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { Deposit } from '@/lib/types';
import { ApiError } from '@/services/api';
import { createDeposit, fetchDeposit, fetchPaymentMethods } from '@/services/wallet';

const QUICK_AMOUNTS = [1000, 5000, 10000, 25000];
const POLL_EVERY_MS = 3000;
const POLL_FOR_MS = 3 * 60 * 1000;

const PROVIDER_LABELS: Record<string, string> = { feexpay: 'Mobile Money', paystack: 'Carte / autre' };

export default function Recharge() {
  const router = useRouter();
  const queryClient = useQueryClient();
  const { refreshUser } = useAuth();
  const methods = useQuery({ queryKey: ['payment-methods'], queryFn: fetchPaymentMethods });

  const [provider, setProvider] = useState<string | null>(null);
  const [network, setNetwork] = useState<string | null>(null);
  const [phone, setPhone] = useState('');
  const [amount, setAmount] = useState('');
  const [error, setError] = useState<ApiError | string | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const [deposit, setDeposit] = useState<Deposit | null>(null);
  const [timedOut, setTimedOut] = useState(false);

  const selectedProvider = provider ?? methods.data?.providers[0] ?? null;
  const fieldError = (field: string) => (error instanceof ApiError ? error.fieldError(field) : undefined);

  // Suivi d'une recharge en attente : on interroge le serveur (qui relit l'état chez le prestataire)
  const pollRef = useRef<ReturnType<typeof setInterval> | null>(null);
  useEffect(() => {
    if (!deposit || deposit.status !== 'pending') return;
    const startedAt = Date.now();

    pollRef.current = setInterval(async () => {
      try {
        const latest = await fetchDeposit(deposit.id);
        if (latest.status !== 'pending') {
          setDeposit(latest);
          if (latest.status === 'succeeded') {
            void queryClient.invalidateQueries({ queryKey: ['wallet'] });
            void refreshUser();
          }
        } else if (Date.now() - startedAt > POLL_FOR_MS) {
          setTimedOut(true);
        }
      } catch {
        // Erreur réseau passagère : on réessaie au prochain tour
      }
    }, POLL_EVERY_MS);

    return () => {
      if (pollRef.current) clearInterval(pollRef.current);
    };
  }, [deposit, queryClient, refreshUser]);

  if (methods.isPending) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (methods.isError) return <ErrorState message={methods.error.message} onRetry={() => void methods.refetch()} />;
  if (methods.data.providers.length === 0) {
    return <ErrorState message="La recharge n'est pas disponible pour le moment." onRetry={() => void methods.refetch()} />;
  }

  const submit = async () => {
    setError(null);
    setSubmitting(true);
    try {
      const created = await createDeposit({
        amount: Number(amount),
        provider: selectedProvider!,
        ...(selectedProvider === 'feexpay' ? { network: network ?? undefined, phone } : {}),
      });
      setTimedOut(false);
      setDeposit(created);
      // Paystack, Wave, Orange : on ouvre la page de paiement
      if (created.payment_url) void Linking.openURL(created.payment_url);
    } catch (e) {
      setError(e instanceof ApiError ? e : 'Une erreur est survenue.');
    } finally {
      setSubmitting(false);
    }
  };

  // ----- Résultat / attente -----
  if (deposit) {
    return (
      <View className="flex-1 items-center justify-center bg-surface px-8">
        {deposit.status === 'pending' && !timedOut && (
          <>
            <ActivityIndicator size="large" color={colors.brand} />
            <Text className="mt-6 text-center text-lg font-semibold text-ink">En attente de votre paiement</Text>
            <Text className="mt-2 text-center text-muted">
              {deposit.payment_url
                ? 'Terminez le paiement sur la page ouverte, puis revenez ici.'
                : 'Validez la demande reçue sur votre téléphone (code secret Mobile Money).'}
            </Text>
            {deposit.payment_url ? (
              <View className="mt-6 w-full">
                <Button title="Rouvrir la page de paiement" variant="outline" onPress={() => void Linking.openURL(deposit.payment_url!)} />
              </View>
            ) : null}
          </>
        )}
        {deposit.status === 'pending' && timedOut && (
          <>
            <Text className="text-center text-lg font-semibold text-ink">Paiement non confirmé</Text>
            <Text className="mb-6 mt-2 text-center text-muted">
              Si vous avez payé, votre solde sera mis à jour dès la confirmation. Vous pouvez quitter cet écran.
            </Text>
            <Button title="Retour" onPress={() => router.back()} />
          </>
        )}
        {deposit.status === 'succeeded' && (
          <>
            <Text className="text-4xl text-success">✓</Text>
            <Text className="mt-2 text-center text-lg font-semibold text-ink">Recharge réussie</Text>
            <Text className="mb-6 mt-1 text-center text-muted">{formatFcfa(deposit.amount)} ajoutés à votre portefeuille.</Text>
            <Button title="Terminer" onPress={() => router.back()} />
          </>
        )}
        {deposit.status === 'failed' && (
          <>
            <Text className="text-center text-lg font-semibold text-danger">Paiement échoué</Text>
            <Text className="mb-6 mt-2 text-center text-muted">Aucun montant n'a été ajouté. Vous pouvez réessayer.</Text>
            <Button title="Réessayer" onPress={() => setDeposit(null)} />
          </>
        )}
        {deposit.status === 'review' && (
          <>
            <Text className="text-center text-lg font-semibold text-ink">Paiement en vérification</Text>
            <Text className="mb-6 mt-2 text-center text-muted">
              Le montant payé ne correspond pas à la demande. Notre équipe va le vérifier : contactez le support si besoin.
            </Text>
            <Button title="Retour" onPress={() => router.back()} />
          </>
        )}
      </View>
    );
  }

  // ----- Formulaire -----
  const { min, max, networks, providers } = methods.data;
  const amountNumber = Number(amount);
  const amountValid = Number.isInteger(amountNumber) && amountNumber >= min && amountNumber <= max;
  const ready = amountValid && (selectedProvider !== 'feexpay' || (network !== null && phone.length > 0));

  return (
    <ScrollView className="flex-1 bg-surface" contentContainerClassName="p-5" keyboardShouldPersistTaps="handled">
      {providers.length > 1 && (
        <View className="mb-5 flex-row gap-2">
          {providers.map((p) => (
            <Pressable
              key={p}
              onPress={() => setProvider(p)}
              className={`flex-1 items-center rounded-xl border py-3 ${selectedProvider === p ? 'border-brand bg-brand-soft' : 'border-line bg-white'}`}
            >
              <Text className={selectedProvider === p ? 'font-semibold text-brand' : 'text-ink'}>{PROVIDER_LABELS[p] ?? p}</Text>
            </Pressable>
          ))}
        </View>
      )}

      <Text className="mb-2 text-sm font-medium text-ink">Montant</Text>
      <View className="mb-3 flex-row flex-wrap gap-2">
        {QUICK_AMOUNTS.filter((a) => a >= min && a <= max).map((a) => (
          <Pressable key={a} onPress={() => setAmount(String(a))} className={`rounded-full border px-4 py-2 ${amount === String(a) ? 'border-brand bg-brand-soft' : 'border-line bg-white'}`}>
            <Text className={amount === String(a) ? 'font-semibold text-brand' : 'text-ink'}>{formatFcfa(a)}</Text>
          </Pressable>
        ))}
      </View>
      <TextField
        label="Ou saisissez un montant (FCFA)"
        value={amount}
        onChangeText={(v) => setAmount(v.replace(/\D/g, ''))}
        keyboardType="number-pad"
        placeholder={`${min} à ${max}`}
        error={fieldError('amount') ?? (amount !== '' && !amountValid ? `Entre ${formatFcfa(min)} et ${formatFcfa(max)}.` : undefined)}
      />

      {selectedProvider === 'feexpay' && (
        <>
          <Text className="mb-2 text-sm font-medium text-ink">Réseau</Text>
          <View className="mb-1 flex-row flex-wrap gap-2">
            {networks.map((n) => (
              <Pressable key={n.code} onPress={() => setNetwork(n.code)} className={`rounded-full border px-4 py-2 ${network === n.code ? 'border-brand bg-brand-soft' : 'border-line bg-white'}`}>
                <Text className={network === n.code ? 'font-semibold text-brand' : 'text-ink'}>{n.label}</Text>
              </Pressable>
            ))}
          </View>
          {fieldError('network') ? <Text className="mb-2 text-sm text-danger">{fieldError('network')}</Text> : null}
          <View className="mt-3">
            <TextField label="Numéro Mobile Money" value={phone} onChangeText={setPhone} keyboardType="phone-pad" placeholder="07 07 00 00 00" error={fieldError('phone')} />
          </View>
        </>
      )}

      {typeof error === 'string' || (error instanceof ApiError && !error.errors) ? (
        <Text className="mb-4 text-danger">{typeof error === 'string' ? error : error.message}</Text>
      ) : null}

      <Button title={ready ? `Payer ${formatFcfa(amountNumber)}` : 'Payer'} onPress={submit} loading={submitting} disabled={!ready} />
    </ScrollView>
  );
}

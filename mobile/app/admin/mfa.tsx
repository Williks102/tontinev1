import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Linking, ScrollView, View } from 'react-native';

import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { Pill } from '@/components/ui/Surface';
import { Text } from '@/components/ui/Text';
import { TextField } from '@/components/ui/TextField';
import { ApiError } from '@/services/api';
import { disableAdminMfa, enableAdminMfa, fetchAdminMfa, setupAdminMfa } from '@/services/admin';
import { colors } from '@/lib/theme';

const message = (e: unknown) => (e instanceof ApiError ? e.message : 'Une erreur est survenue.');

/** Inscription (ou retrait) de la double authentification : clé à saisir dans une application d'authentification, puis un code pour confirmer. */
export default function AdminMfa() {
  const queryClient = useQueryClient();
  const router = useRouter();
  const status = useQuery({ queryKey: ['admin', 'mfa'], queryFn: fetchAdminMfa });
  const [key, setKey] = useState<{ secret: string; otpauth_uri: string } | null>(null);
  const [code, setCode] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);

  const done = async () => {
    setKey(null);
    setCode('');
    setPassword('');
    await queryClient.invalidateQueries({ queryKey: ['admin', 'mfa'] });
    await queryClient.invalidateQueries({ queryKey: ['admin', 'stats'] });
  };
  const setup = useMutation({ mutationFn: setupAdminMfa, onSuccess: setKey, onError: (e) => setError(message(e)) });
  const enable = useMutation({
    mutationFn: () => enableAdminMfa(code),
    onSuccess: async () => {
      await done();
      router.replace('/admin');
    },
    onError: (e) => setError(message(e)),
  });
  const disable = useMutation({ mutationFn: () => disableAdminMfa(password, code), onSuccess: done, onError: (e) => setError(message(e)) });

  if (status.isError) return <ErrorState message={status.error.message} onRetry={() => void status.refetch()} />;
  if (!status.data) return null;
  const { enabled, required } = status.data;

  return (
    <ScrollView className="flex-1 bg-surface" contentContainerClassName="p-5 pb-10" keyboardShouldPersistTaps="handled">
      <View className="mb-4 flex-row items-center justify-between">
        <Text className="text-lg font-display text-ink">Double authentification</Text>
        <Pill tone={enabled ? 'success' : required ? 'danger' : 'muted'}>{enabled ? 'Activée' : required ? 'Obligatoire' : 'Désactivée'}</Pill>
      </View>

      {enabled ? (
        <>
          <Text className="mb-4 text-base text-muted">
            À chaque connexion, votre mot de passe ne suffit plus : l'application d'authentification donne un code à 6 chiffres, valable une seule fois.
          </Text>
          {required ? (
            <Text className="text-base text-ink">Elle est obligatoire pour les administrateurs et ne peut pas être retirée.</Text>
          ) : (
            <>
              <Text className="mb-3 text-base font-body-bold text-ink">Désactiver</Text>
              <TextField label="Mot de passe" value={password} onChangeText={setPassword} secureTextEntry />
              <TextField label="Code actuel" value={code} onChangeText={setCode} keyboardType="number-pad" maxLength={6} />
              {error ? <Text className="mb-3 text-danger">{error}</Text> : null}
              <Button title="Désactiver" variant="outline" loading={disable.isPending} disabled={!password || code.length !== 6} onPress={() => { setError(null); disable.mutate(); }} />
            </>
          )}
        </>
      ) : key ? (
        <>
          <Text className="mb-2 text-base text-ink">1. Dans une application d'authentification (Google Authenticator, Microsoft Authenticator, Aegis…), ajoutez un compte avec cette clé :</Text>
          <View className="mb-3 rounded-2xl bg-brand-soft p-4">
            <Text selectable className="text-center text-lg font-body-bold tracking-widest text-brand-dark">{key.secret}</Text>
          </View>
          <View className="mb-5">
            <Button title="Ouvrir dans l'application" variant="outline" onPress={() => void Linking.openURL(key.otpauth_uri).catch(() => setError("Aucune application d'authentification trouvée : saisissez la clé à la main."))} />
          </View>
          <Text className="mb-2 text-base text-ink">2. Saisissez le code à 6 chiffres affiché pour confirmer :</Text>
          <TextField label="Code" value={code} onChangeText={setCode} keyboardType="number-pad" maxLength={6} placeholder="123456" />
          {error ? <Text className="mb-3 text-danger">{error}</Text> : null}
          <Button title="Activer" loading={enable.isPending} disabled={code.length !== 6} onPress={() => { setError(null); enable.mutate(); }} />
          <Text className="mt-4 text-sm text-muted">Gardez cette clé en lieu sûr : en cas de téléphone perdu, un accès au serveur est nécessaire pour réinitialiser le compte.</Text>
        </>
      ) : (
        <>
          <Text className="mb-4 text-base text-muted">
            Les comptes administrateurs voient les pièces d'identité et les paiements : protégez-les par un code à usage unique en plus du mot de passe.
          </Text>
          {error ? <Text className="mb-3 text-danger">{error}</Text> : null}
          <Button title="Commencer" loading={setup.isPending} onPress={() => { setError(null); setup.mutate(); }} />
        </>
      )}
    </ScrollView>
  );
}

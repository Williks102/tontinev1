import { useMutation } from '@tanstack/react-query';
import { usePreventScreenCapture } from 'expo-screen-capture';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Alert, View } from 'react-native';
import { Text } from '@/components/ui/Text';

import { Button } from '@/components/ui/Button';
import { TextField } from '@/components/ui/TextField';
import { useAuth } from '@/hooks/useAuth';
import { requestOtp, verifyOtp } from '@/services/extras';

export default function VerifyPhone() {
  usePreventScreenCapture(); // écran sensible : pas de capture, aperçu masqué dans le sélecteur d'applications
  const router = useRouter();
  const { user, refreshUser } = useAuth();
  const [sent, setSent] = useState(false);
  const [code, setCode] = useState('');

  const request = useMutation({
    mutationFn: requestOtp,
    onSuccess: () => setSent(true),
    onError: (e) => Alert.alert('Envoi impossible', e.message),
  });
  const verify = useMutation({
    mutationFn: () => verifyOtp(code),
    onSuccess: async () => {
      await refreshUser();
      Alert.alert('Numéro vérifié', 'Merci !', [{ text: 'OK', onPress: () => router.back() }]);
    },
    onError: (e) => Alert.alert('Vérification impossible', e.message),
  });

  if (user?.phone_verified) {
    return (
      <View className="flex-1 items-center justify-center bg-surface px-8">
        <Text className="text-4xl text-success">✓</Text>
        <Text className="mt-2 text-lg font-body-semi text-ink">Numéro vérifié</Text>
      </View>
    );
  }

  return (
    <View className="flex-1 bg-surface p-5">
      <Text className="mb-4 text-muted">Nous envoyons un code à 6 chiffres par SMS au {user?.phone}.</Text>
      {sent ? (
        <>
          <TextField label="Code reçu" keyboardType="number-pad" maxLength={6} value={code} onChangeText={setCode} />
          <Button title="Valider" onPress={() => verify.mutate()} loading={verify.isPending} disabled={code.length !== 6} />
          <View className="mt-3">
            <Button title="Renvoyer le code" variant="outline" onPress={() => request.mutate()} loading={request.isPending} />
          </View>
        </>
      ) : (
        <Button title="Recevoir le code" onPress={() => request.mutate()} loading={request.isPending} />
      )}
    </View>
  );
}

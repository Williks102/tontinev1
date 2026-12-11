import { Link } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, View } from 'react-native';
import { Text } from '@/components/ui/Text';

import { Button } from '@/components/ui/Button';
import { TextField } from '@/components/ui/TextField';
import { useAuth } from '@/hooks/useAuth';
import { ApiError } from '@/services/api';

export default function Login() {
  const { signIn } = useAuth();
  const [phone, setPhone] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [code, setCode] = useState('');
  const [needsCode, setNeedsCode] = useState(false);
  const [loading, setLoading] = useState(false);

  const submit = async () => {
    setError(null);
    setLoading(true);
    try {
      await signIn(phone, password, needsCode ? code : undefined);
    } catch (e) {
      if (e instanceof ApiError && e.body?.mfa_required) setNeedsCode(true); // compte administrateur : second facteur demandé
      setError(e instanceof ApiError ? e.message : 'Une erreur est survenue.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <KeyboardAvoidingView className="flex-1 bg-surface" behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <ScrollView contentContainerClassName="flex-grow justify-center px-6" keyboardShouldPersistTaps="handled">
        <View className="mb-6 h-16 w-16 items-center justify-center rounded-[20px] bg-brand-dark">
          <View className="h-8 w-8 rounded-full bg-gold" />
        </View>
        <Text className="text-3xl font-display text-brand-dark">Tontine Pro</Text>
        <Text className="mb-8 mt-1 text-muted">Connectez-vous à votre compte</Text>

        <TextField label="Téléphone" value={phone} onChangeText={setPhone} keyboardType="phone-pad" placeholder="07 07 00 00 00" />
        <TextField label="Mot de passe" value={password} onChangeText={setPassword} secureTextEntry />
        {needsCode ? (
          <TextField label="Code de l'application d'authentification" value={code} onChangeText={setCode} keyboardType="number-pad" maxLength={6} placeholder="123456" autoComplete="one-time-code" />
        ) : null}

        {error ? <Text className="mb-4 text-danger">{error}</Text> : null}
        <Button title="Se connecter" onPress={submit} loading={loading} disabled={!phone || !password || (needsCode && code.length !== 6)} />

        <View className="mt-6 flex-row justify-center">
          <Text className="text-muted">Pas encore de compte ? </Text>
          <Link href="/register" className="font-body-semi text-brand">
            Créer un compte
          </Link>
        </View>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

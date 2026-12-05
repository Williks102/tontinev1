import { Link } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, View } from 'react-native';
import { Text } from '@/components/ui/Text';

import { Button } from '@/components/ui/Button';
import { TextField } from '@/components/ui/TextField';
import { useAuth } from '@/hooks/useAuth';
import { ApiError } from '@/services/api';

export default function Register() {
  const { signUp } = useAuth();
  const [form, setForm] = useState({ full_name: '', phone: '', password: '', referral_code: '' });
  const [error, setError] = useState<ApiError | string | null>(null);
  const [loading, setLoading] = useState(false);

  const set = (key: keyof typeof form) => (value: string) => setForm((f) => ({ ...f, [key]: value }));
  const fieldError = (field: string) => (error instanceof ApiError ? error.fieldError(field) : undefined);

  const submit = async () => {
    setError(null);
    setLoading(true);
    try {
      await signUp({ ...form, referral_code: form.referral_code || undefined });
    } catch (e) {
      setError(e instanceof ApiError ? e : 'Une erreur est survenue.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <KeyboardAvoidingView className="flex-1 bg-surface" behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <ScrollView contentContainerClassName="flex-grow justify-center px-6 py-10" keyboardShouldPersistTaps="handled">
        <Text className="text-3xl font-display text-brand-dark">Créer un compte</Text>
        <Text className="mb-8 mt-1 text-muted">Rejoignez Tontine Pro</Text>

        <TextField label="Nom complet" value={form.full_name} onChangeText={set('full_name')} autoCapitalize="words" error={fieldError('full_name')} />
        <TextField label="Téléphone" value={form.phone} onChangeText={set('phone')} keyboardType="phone-pad" placeholder="07 07 00 00 00" error={fieldError('phone')} />
        <TextField
          label="Mot de passe"
          value={form.password}
          onChangeText={set('password')}
          secureTextEntry
          placeholder="8 caractères minimum, lettres et chiffres"
          error={fieldError('password')}
        />
        <TextField label="Code de parrainage (facultatif)" value={form.referral_code} onChangeText={set('referral_code')} autoCapitalize="characters" error={fieldError('referral_code')} />

        {typeof error === 'string' || (error instanceof ApiError && !error.errors) ? (
          <Text className="mb-4 text-danger">{typeof error === 'string' ? error : error.message}</Text>
        ) : null}
        <Button title="Créer mon compte" onPress={submit} loading={loading} disabled={!form.full_name || !form.phone || !form.password} />

        <View className="mt-6 flex-row justify-center">
          <Text className="text-muted">Déjà inscrit ? </Text>
          <Link href="/login" className="font-body-semi text-brand">
            Se connecter
          </Link>
        </View>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

import { ScrollView, View } from 'react-native';

import { Button } from '@/components/ui/Button';
import { NavRow, Pill, type Tone } from '@/components/ui/Surface';
import { Text } from '@/components/ui/Text';
import { useAuth } from '@/hooks/useAuth';
import { formatFcfa } from '@/lib/format';
import { useRouter } from 'expo-router';

const initials = (name: string) =>
  name
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((w) => w[0]!.toUpperCase())
    .join('');

const IDENTITY: Record<string, { label: string; tone: Tone }> = {
  verified: { label: 'Identité vérifiée', tone: 'success' },
  pending: { label: "Identité en cours d'examen", tone: 'gold' },
  rejected: { label: 'Identité refusée', tone: 'danger' },
  none: { label: 'Identité non vérifiée', tone: 'muted' },
};

/** Profil du membre : ses informations, l'état de ses vérifications, parrainage, support et déconnexion. */
export default function Profile() {
  const router = useRouter();
  const { user, signOut } = useAuth();
  if (!user) return null;
  const identity = IDENTITY[user.identity_status] ?? IDENTITY.none;

  return (
    <ScrollView className="flex-1 bg-surface" contentContainerClassName="p-5 pb-10">
      <View className="mb-5 items-center rounded-2xl border border-line bg-white p-5">
        <View className="h-16 w-16 items-center justify-center rounded-full bg-brand">
          <Text className="text-xl font-display text-white">{initials(user.full_name)}</Text>
        </View>
        <Text className="mt-3 text-xl font-display text-ink">{user.full_name}</Text>
        <Text className="mt-1 text-base text-muted">{user.phone}</Text>
        <Text className="mt-1 text-sm text-muted">Solde : {formatFcfa(user.balance)}</Text>
        <View className="mt-3 flex-row flex-wrap justify-center gap-2">
          <Pill tone={identity.tone}>{identity.label}</Pill>
          <Pill tone={user.phone_verified ? 'success' : 'muted'}>{user.phone_verified ? 'Numéro vérifié' : 'Numéro non vérifié'}</Pill>
        </View>
      </View>

      <NavRow icon="gift-outline" tone="gold" title="Parrainage" subtitle="Invitez vos proches" onPress={() => router.push('/referral')} />
      {user.identity_status !== 'verified' ? (
        <NavRow
          icon="shield-checkmark-outline"
          title={user.identity_status === 'pending' ? "Identité en cours d'examen" : 'Vérifier mon identité'}
          onPress={() => router.push('/identity')}
        />
      ) : null}
      {!user.phone_verified ? <NavRow icon="call-outline" title="Vérifier mon numéro" onPress={() => router.push('/verify-phone')} /> : null}
      <NavRow icon="chatbubbles-outline" title="Support" onPress={() => router.push('/support')} />

      <View className="mt-4">
        <Button title="Se déconnecter" variant="outline" onPress={() => void signOut()} />
      </View>
    </ScrollView>
  );
}

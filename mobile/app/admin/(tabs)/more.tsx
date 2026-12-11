import { useRouter } from 'expo-router';
import { ScrollView, View } from 'react-native';

import { Button } from '@/components/ui/Button';
import { NavRow } from '@/components/ui/Surface';
import { useAuth } from '@/hooks/useAuth';

export default function AdminMore() {
  const router = useRouter();
  const { signOut } = useAuth();

  return (
    <ScrollView className="flex-1 bg-surface" contentContainerClassName="p-5 pb-10">
      <NavRow icon="stats-chart-outline" tone="gold" title="Statistiques" subtitle="Recharges, commissions, retraits par jour" onPress={() => router.push('/admin/insights')} />
      <NavRow icon="lock-closed-outline" tone="gold" title="Double authentification" subtitle="Code à usage unique à chaque connexion" onPress={() => router.push('/admin/mfa')} />
      <NavRow icon="people-circle-outline" title="Utilisateurs" subtitle="Rechercher, suspendre, réactiver" onPress={() => router.push('/admin/users')} />
      <NavRow icon="shield-checkmark-outline" title="Identités à vérifier" onPress={() => router.push('/admin/identity')} />
      <NavRow icon="gift-outline" tone="gold" title="Barème de parrainage" onPress={() => router.push('/admin/settings')} />
      <NavRow icon="document-text-outline" title="Journal d'audit" subtitle="Actions des administrateurs" onPress={() => router.push('/admin/audit')} />
      <View className="mt-4">
        <Button title="Se déconnecter" variant="outline" onPress={() => void signOut()} />
      </View>
    </ScrollView>
  );
}

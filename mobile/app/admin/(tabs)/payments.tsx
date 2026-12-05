import { useQuery } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { View } from 'react-native';

import { DepositsPanel } from '@/components/admin/DepositsPanel';
import { WithdrawalsPanel } from '@/components/admin/WithdrawalsPanel';
import { Chip } from '@/components/ui/Surface';
import { fetchAdminStats } from '@/services/admin';

/** Paiements de la plateforme : retraits à valider et recharges. Le paramètre `view` de l'adresse décide du panneau (le tableau de bord le fixe, les puces le changent). */
export default function AdminPayments() {
  const router = useRouter();
  const params = useLocalSearchParams<{ view?: string }>();
  const view = params.view === 'deposits' ? 'deposits' : 'withdrawals';
  const stats = useQuery({ queryKey: ['admin', 'stats'], queryFn: fetchAdminStats });
  const withdrawalsTodo = stats.data ? stats.data.pending_withdrawals + stats.data.approved_withdrawals : 0;
  const depositsTodo = stats.data?.deposits_review ?? 0;

  return (
    <View className="flex-1 bg-surface">
      <View className="flex-row gap-2 px-5 py-3">
        <Chip
          label={withdrawalsTodo > 0 ? `Retraits (${withdrawalsTodo} à traiter)` : 'Retraits'}
          selected={view === 'withdrawals'}
          onPress={() => router.setParams({ view: 'withdrawals' })}
        />
        <Chip
          label={depositsTodo > 0 ? `Recharges (${depositsTodo} à vérifier)` : 'Recharges'}
          selected={view === 'deposits'}
          onPress={() => router.setParams({ view: 'deposits' })}
        />
      </View>
      {view === 'withdrawals' ? <WithdrawalsPanel /> : <DepositsPanel />}
    </View>
  );
}

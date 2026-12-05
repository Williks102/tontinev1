import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { ActivityIndicator, Alert, ScrollView, View } from 'react-native';
import { Text, TextInput } from '@/components/ui/Text';

import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { Pill } from '@/components/ui/Surface';
import { useDebounced } from '@/hooks/useDebounced';
import { formatFcfa } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { AdminUser } from '@/lib/types';
import { fetchAdminUsers, setUserBanned } from '@/services/admin';

function Row({ u, onChanged }: { u: AdminUser; onChanged: () => Promise<void> }) {
  const toggle = useMutation({
    mutationFn: () => setUserBanned(u.id, !u.is_banned),
    onSuccess: onChanged,
    onError: (e) => Alert.alert('Action impossible', e.message),
  });

  const confirm = () =>
    Alert.alert(
      u.is_banned ? 'Réactiver ce compte ?' : 'Suspendre ce compte ?',
      u.is_banned ? `${u.full_name} pourra de nouveau se connecter.` : `${u.full_name} sera déconnecté immédiatement et ne pourra plus se connecter.`,
      [
        { text: 'Annuler', style: 'cancel' },
        { text: u.is_banned ? 'Réactiver' : 'Suspendre', style: u.is_banned ? 'default' : 'destructive', onPress: () => toggle.mutate() },
      ],
    );

  return (
    <View className="mb-3 rounded-2xl border border-line bg-white p-4">
      <View className="flex-row items-center justify-between">
        <Text className="mr-2 flex-1 text-base font-display text-ink">{u.full_name}</Text>
        {u.is_banned ? <Pill tone="gold">Suspendu</Pill> : u.role === 'admin' ? <Pill>Admin</Pill> : null}
      </View>
      <Text className="text-sm text-muted">
        {u.phone} · solde {formatFcfa(u.balance)}
      </Text>
      {u.role !== 'admin' ? (
        <View className="mt-3">
          <Button title={u.is_banned ? 'Réactiver' : 'Suspendre'} variant="outline" onPress={confirm} loading={toggle.isPending} />
        </View>
      ) : null}
    </View>
  );
}

export default function AdminUsers() {
  const queryClient = useQueryClient();
  const [q, setQ] = useState('');
  const term = useDebounced(q.trim());
  const users = useQuery({ queryKey: ['admin', 'users', term], queryFn: () => fetchAdminUsers(term), placeholderData: keepPreviousData });

  return (
    <View className="flex-1 bg-surface">
      <View className="px-5 pb-2 pt-3">
        <TextInput
          value={q}
          onChangeText={setQ}
          placeholder="Nom ou numéro de téléphone"
          placeholderTextColor={colors.muted}
          autoCapitalize="none"
          className="min-h-[52px] rounded-2xl border-[1.5px] border-line bg-white px-4 text-base text-ink"
        />
      </View>
      {users.isPending ? (
        <View className="flex-1 items-center justify-center">
          <ActivityIndicator size="large" color={colors.brand} />
        </View>
      ) : users.isError ? (
        <ErrorState message={users.error.message} onRetry={() => void users.refetch()} />
      ) : (
        <ScrollView contentContainerClassName="p-5 pb-10" keyboardShouldPersistTaps="handled">
          {users.data.length === 0 ? <Text className="mt-6 text-center text-muted">Aucun utilisateur. Modifiez le nom ou le numéro recherché.</Text> : null}
          {users.data.map((u) => (
            <Row key={u.id} u={u} onChanged={() => queryClient.invalidateQueries({ queryKey: ['admin', 'users'] })} />
          ))}
        </ScrollView>
      )}
    </View>
  );
}

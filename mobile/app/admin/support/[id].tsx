import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { ActivityIndicator, Alert, KeyboardAvoidingView, Platform, ScrollView, View } from 'react-native';
import { Text, TextInput } from '@/components/ui/Text';

import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { colors } from '@/lib/theme';
import { fetchAdminThread, replyAdminSupport } from '@/services/extras';

export default function AdminThread() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const queryClient = useQueryClient();
  const [text, setText] = useState('');
  const thread = useQuery({ queryKey: ['admin', 'support', id], queryFn: () => fetchAdminThread(id) });

  // Ouvrir la conversation marque les messages comme lus : on actualise la liste et la pastille
  useEffect(() => {
    if (!thread.isSuccess) return;
    void queryClient.invalidateQueries({ queryKey: ['admin', 'support'], exact: true });
    void queryClient.invalidateQueries({ queryKey: ['admin', 'support', 'unread'] });
  }, [thread.isSuccess, thread.dataUpdatedAt, queryClient]);

  const reply = useMutation({
    mutationFn: () => replyAdminSupport(id, text.trim()),
    onSuccess: async () => {
      setText('');
      await queryClient.invalidateQueries({ queryKey: ['admin', 'support'] });
    },
    onError: (e) => Alert.alert('Envoi impossible', e.message),
  });

  if (thread.isPending) {
    return (
      <View className="flex-1 items-center justify-center bg-surface">
        <ActivityIndicator size="large" color={colors.brand} />
      </View>
    );
  }
  if (thread.isError) return <ErrorState message={thread.error.message} onRetry={() => void thread.refetch()} />;

  return (
    <KeyboardAvoidingView className="flex-1 bg-surface" behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <ScrollView className="flex-1" contentContainerClassName="p-5">
        {thread.data.map((m) => (
          <View key={m.id} className={`mb-2 max-w-[85%] rounded-2xl p-3 ${m.from_admin ? 'self-end bg-brand' : 'self-start bg-white'}`}>
            <Text className={m.from_admin ? 'text-white' : 'text-ink'}>{m.content}</Text>
          </View>
        ))}
      </ScrollView>
      <View className="border-t border-line bg-white p-3">
        <TextInput value={text} onChangeText={setText} multiline maxLength={1000} placeholder="Votre réponse" placeholderTextColor={colors.muted} className="mb-2 max-h-28 rounded-xl border border-line px-4 py-2 text-base text-ink" />
        <Button title="Répondre" onPress={() => reply.mutate()} loading={reply.isPending} disabled={!text.trim()} />
      </View>
    </KeyboardAvoidingView>
  );
}

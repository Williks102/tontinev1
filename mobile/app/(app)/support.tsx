import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { ActivityIndicator, Alert, KeyboardAvoidingView, Platform, ScrollView, View } from 'react-native';
import { Text, TextInput } from '@/components/ui/Text';

import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { colors } from '@/lib/theme';
import { fetchSupport, sendSupport } from '@/services/extras';

export default function Support() {
  const queryClient = useQueryClient();
  const [text, setText] = useState('');
  const thread = useQuery({ queryKey: ['support'], queryFn: fetchSupport, refetchInterval: 15_000 });

  const send = useMutation({
    mutationFn: () => sendSupport(text.trim()),
    onSuccess: async () => {
      setText('');
      await queryClient.invalidateQueries({ queryKey: ['support'] });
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
        {thread.data.length === 0 ? (
          <Text className="mt-8 text-center text-muted">Une question ? Écrivez-nous, nous vous répondons ici.</Text>
        ) : (
          thread.data.map((m) => (
            <View key={m.id} className={`mb-2 max-w-[85%] rounded-2xl p-3 ${m.from_admin ? 'self-start bg-white' : 'self-end bg-brand'}`}>
              <Text className={m.from_admin ? 'text-ink' : 'text-white'}>{m.content}</Text>
            </View>
          ))
        )}
      </ScrollView>
      <View className="border-t border-line bg-white p-3">
        <TextInput value={text} onChangeText={setText} multiline maxLength={1000} placeholder="Votre message" placeholderTextColor={colors.muted} className="mb-2 max-h-28 rounded-xl border border-line px-4 py-2 text-base text-ink" />
        <Button title="Envoyer" onPress={() => send.mutate()} loading={send.isPending} disabled={!text.trim()} />
      </View>
    </KeyboardAvoidingView>
  );
}

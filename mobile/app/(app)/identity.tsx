import { useMutation } from '@tanstack/react-query';
import { usePreventScreenCapture } from 'expo-screen-capture';
import * as ImagePicker from 'expo-image-picker';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Alert, Image, Pressable, ScrollView, View } from 'react-native';
import { Text } from '@/components/ui/Text';

import { Button } from '@/components/ui/Button';
import { useAuth } from '@/hooks/useAuth';
import { fetchIdentitySignature, submitIdentity, uploadIdentityPhoto } from '@/services/extras';

type Slot = 'document' | 'selfie';

export default function Identity() {
  usePreventScreenCapture(); // écran sensible : pas de capture, aperçu masqué dans le sélecteur d'applications
  const router = useRouter();
  const { user, refreshUser } = useAuth();
  const [photos, setPhotos] = useState<Record<Slot, string | null>>({ document: null, selfie: null });

  const pick = async (slot: Slot) => {
    const permission = await ImagePicker.requestCameraPermissionsAsync();
    if (!permission.granted) {
      Alert.alert('Autorisation requise', "Autorisez l'appareil photo dans les réglages pour prendre cette photo.");
      return;
    }
    const result = await ImagePicker.launchCameraAsync({
      mediaTypes: ['images'],
      quality: 0.7,
      cameraType: slot === 'selfie' ? ImagePicker.CameraType.front : ImagePicker.CameraType.back,
    });
    if (!result.canceled) setPhotos((p) => ({ ...p, [slot]: result.assets[0].uri }));
  };

  const send = useMutation({
    mutationFn: async () => {
      // Chaque photo a sa propre signature (horodatée) ; les photos vont directement à Cloudinary, en livraison privée
      const documentId = await uploadIdentityPhoto(photos.document!, await fetchIdentitySignature());
      const selfieId = await uploadIdentityPhoto(photos.selfie!, await fetchIdentitySignature());
      return submitIdentity(documentId, selfieId);
    },
    onSuccess: async () => {
      await refreshUser();
      Alert.alert('Demande envoyée', 'Un administrateur va examiner vos photos.', [{ text: 'OK', onPress: () => router.back() }]);
    },
    onError: (e) => Alert.alert('Envoi impossible', e.message),
  });

  const status = user?.identity_status ?? 'none';

  if (status === 'verified' || status === 'pending') {
    return (
      <View className="flex-1 items-center justify-center bg-surface px-8">
        <Text className="text-4xl text-success">{status === 'verified' ? '✓' : '…'}</Text>
        <Text className="mt-2 text-center text-lg font-body-semi text-ink">{status === 'verified' ? 'Identité vérifiée' : 'Demande en cours d\'examen'}</Text>
        <Text className="mt-1 text-center text-muted">
          {status === 'verified' ? 'Merci, votre compte est vérifié.' : 'Vous serez prévenu dès la décision de l\'administrateur.'}
        </Text>
      </View>
    );
  }

  const Photo = ({ slot, label }: { slot: Slot; label: string }) => (
    <Pressable onPress={() => void pick(slot)} className="mb-4 h-48 items-center justify-center overflow-hidden rounded-2xl border border-dashed border-brand bg-white">
      {photos[slot] ? <Image source={{ uri: photos[slot]! }} className="h-full w-full" resizeMode="cover" /> : <Text className="text-brand">{label}</Text>}
    </Pressable>
  );

  return (
    <ScrollView className="flex-1 bg-surface" contentContainerClassName="p-5 pb-10">
      {status === 'rejected' ? (
        <View className="mb-4 rounded-xl bg-white p-4">
          <Text className="font-body-semi text-danger">Votre précédente demande a été refusée.</Text>
          <Text className="mt-1 text-muted">Reprenez des photos nettes et lisibles.</Text>
        </View>
      ) : null}
      <Text className="mb-4 text-muted">
        Prenez en photo votre pièce d'identité (CNI ou passeport), puis un selfie. Les photos sont envoyées de façon privée et supprimées après la décision.
      </Text>
      <Photo slot="document" label="Photo de la pièce d'identité" />
      <Photo slot="selfie" label="Votre selfie" />
      <Button title="Envoyer" onPress={() => send.mutate()} loading={send.isPending} disabled={!photos.document || !photos.selfie} />
    </ScrollView>
  );
}

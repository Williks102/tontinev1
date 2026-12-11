import { File } from 'expo-file-system';

import { api } from './api';
import type { AdminIdentityRequest, AdminSetting, AdminSupportThread, ReferralOverview, SupportMessage } from '@/lib/types';

export const fetchReferral = () => api<ReferralOverview>('/referral');

export const fetchSupport = () => api<SupportMessage[]>('/support');
export const fetchSupportUnread = () => api<{ unread: number }>('/support/unread');
export const sendSupport = (content: string) => api<{ id: string }>('/support', { method: 'POST', body: { content } });

export const requestOtp = () => api<{ sent: boolean }>('/otp/request', { method: 'POST' });
export const verifyOtp = (code: string) => api<{ verified: boolean }>('/otp/verify', { method: 'POST', body: { code } });

export interface UploadSignature {
  cloud_name: string;
  api_key: string;
  timestamp: number;
  folder: string;
  allowed_formats?: string;
  type: string;
  signature: string;
  upload_url: string;
}

export const fetchIdentitySignature = () => api<UploadSignature>('/identity/signature', { method: 'POST' });
export const submitIdentity = (documentId: string, selfieId: string) =>
  api<{ identity_status: string }>('/identity', { method: 'POST', body: { document_id: documentId, selfie_id: selfieId } });

/** Envoie une photo directement à Cloudinary (livraison privée) avec les paramètres signés par notre serveur. */
export async function uploadIdentityPhoto(uri: string, sig: UploadSignature): Promise<string> {
  const form = new FormData();
  // Le fetch d'Expo n'accepte pas l'ancien objet { uri, name, type } : un fichier (File) implémente l'interface Blob attendue
  form.append('file', new File(uri) as unknown as Blob);
  form.append('api_key', sig.api_key);
  form.append('timestamp', String(sig.timestamp));
  // Champ signé par le serveur : envoyé seulement s'il existe (un champ absent ferait échouer FormData sur Android)
  if (sig.allowed_formats) form.append('allowed_formats', String(sig.allowed_formats));
  form.append('folder', sig.folder);
  form.append('type', sig.type);
  form.append('signature', sig.signature);

  const response = await fetch(sig.upload_url, { method: 'POST', body: form });
  const data = (await response.json().catch(() => null)) as { public_id?: string } | null;
  if (!response.ok || !data?.public_id) throw new Error("L'envoi de la photo a échoué. Réessayez.");

  return data.public_id;
}

// ----- Administration -----
export const fetchAdminSettings = () => api<AdminSetting[]>('/admin/settings');
export const saveAdminSettings = (settings: Record<string, number>) =>
  api<AdminSetting[]>('/admin/settings', { method: 'PUT', body: { settings } });

export const fetchAdminIdentity = () => api<AdminIdentityRequest[]>('/admin/identity');
export const approveIdentity = (id: string) => api<{ status: string }>(`/admin/identity/${id}/approve`, { method: 'POST' });
export const rejectIdentity = (id: string, reason: string) =>
  api<{ status: string }>(`/admin/identity/${id}/reject`, { method: 'POST', body: { reason } });

export const fetchAdminSupport = () => api<AdminSupportThread[]>('/admin/support');
export const fetchAdminSupportUnread = () => api<{ messages: number; conversations: number }>('/admin/support/unread');
export const fetchAdminThread = (userId: string) => api<SupportMessage[]>(`/admin/support/${userId}`);
export const replyAdminSupport = (userId: string, content: string) =>
  api<{ id: string }>(`/admin/support/${userId}`, { method: 'POST', body: { content } });

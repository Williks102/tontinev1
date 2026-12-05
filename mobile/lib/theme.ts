/** Mêmes valeurs que global.css, pour les props qui n'acceptent pas de classes. */
export const colors = {
  brand: '#5b2fc2',
  brandDark: '#2b1466',
  brandSoft: '#eee8fb',
  gold: '#f2b134',
  goldSoft: '#fff1d2',
  goldInk: '#7a5200',
  ink: '#1b1530',
  muted: '#625a78',
  line: '#e5e0f0',
  surface: '#f7f5fb',
  success: '#1f7a4d',
  danger: '#c0392b',
  successSoft: '#e6f4ec',
  dangerSoft: '#fbe9e6',
  white: '#ffffff',
} as const;

/** Mêmes familles que global.css, pour les props qui n'acceptent pas de classes. */
export const fonts = {
  body: 'Inter_400Regular',
  bodyMedium: 'Inter_500Medium',
  bodySemi: 'Inter_600SemiBold',
  bodyBold: 'Inter_700Bold',
  display: 'Sora_700Bold',
} as const;

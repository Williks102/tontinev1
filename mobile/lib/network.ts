export const NETWORKS: { code: string; label: string }[] = [
  { code: 'mtn_ci', label: 'MTN MoMo' },
  { code: 'orange_ci', label: 'Orange Money' },
  { code: 'moov_ci', label: 'Moov Money' },
  { code: 'wave_ci', label: 'Wave' },
];

export const networkLabel = (code: string): string => NETWORKS.find((n) => n.code === code)?.label ?? code;

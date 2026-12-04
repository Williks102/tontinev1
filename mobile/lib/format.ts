/** Formate un montant entier en FCFA : 55000 -> "55 000 FCFA". */
export function formatFcfa(amount: number): string {
  const digits = Math.trunc(amount).toString();
  const grouped = digits.replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
  return `${grouped} FCFA`;
}

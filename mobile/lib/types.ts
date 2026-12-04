export interface User {
  id: string;
  full_name: string;
  phone: string;
  email: string | null;
  role: 'user' | 'admin';
  balance: number;
  referral_code: string;
  identity_status: 'none' | 'pending' | 'verified' | 'rejected';
}

export interface AuthResponse {
  user: User;
  token: string;
}

export interface WalletTransaction {
  id: string;
  type: string;
  /** Signé : positif = crédit, négatif = débit (XOF). */
  amount: number;
  balance_after: number;
  description: string;
  created_at: string;
}

export interface Wallet {
  balance: number;
  transactions: { data: WalletTransaction[] };
}

export interface PaymentMethods {
  providers: ('feexpay' | 'paystack')[];
  networks: { code: string; label: string }[];
  min: number;
  max: number;
  currency: string;
}

export interface Deposit {
  id: string;
  provider: 'feexpay' | 'paystack';
  network: string | null;
  amount: number;
  status: 'pending' | 'succeeded' | 'failed' | 'review';
  payment_url: string | null;
  created_at: string;
}

export interface Card {
  id: string;
  title: string;
  daily_amount: number;
  total_days: number;
  status: 'active' | 'completed';
  paid_count: number;
  paid_total: number;
  /** Indice (à partir de 0) de la prochaine case à cotiser ; null si complète ou clôturée. */
  next_day_index: number | null;
  /** Jours manqués depuis la création (le jour 1 est dû le jour de la création). */
  days_behind: number;
  /** Somme pour cotiser tous les jours manqués en un seul paiement. */
  catch_up_amount: number;
  can_withdraw: boolean;
  /** Commission retenue (ou à retenir) : une cotisation. */
  commission: number | null;
  /** Somme versée (ou qui serait versée) au retrait. */
  payout: number | null;
  /** Indices des cases cotisées (présent sur le détail d'une carte). */
  paid_days?: number[];
  created_at: string;
  completed_at: string | null;
}

export interface CardWithBalance {
  card: Card;
  balance: number;
}

export interface CardWithdrawal extends CardWithBalance {
  commission: number;
  payout: number;
}

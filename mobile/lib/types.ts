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

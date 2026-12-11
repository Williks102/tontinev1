export interface User {
  id: string;
  full_name: string;
  phone: string;
  email: string | null;
  role: 'user' | 'admin';
  balance: number;
  referral_code: string;
  identity_status: 'none' | 'pending' | 'verified' | 'rejected';
  phone_verified: boolean;
  mfa_enabled?: boolean;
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

export interface AdminCard extends Card {
  user: { id: string | null; full_name: string | null };
}

export interface CardWithBalance {
  card: Card;
  balance: number;
}

export interface CardWithdrawal extends CardWithBalance {
  commission: number;
  payout: number;
}

export type BubbleStatus = 'filling' | 'ready' | 'active' | 'completed' | 'cancelled';

export interface BubbleMember {
  slot_number: number;
  full_name: string;
  is_me: boolean;
  has_received: boolean;
}

export interface BubbleCycle {
  cycle_number: number;
  beneficiary_name: string;
  is_mine: boolean;
  opens_at: string;
  due_at: string;
  status: 'pending' | 'paid' | 'paid_partial';
  is_open: boolean;
  collected: number;
  paid_out: number;
  /** Ce que je dois pour ce tour (cotisation + commission) ; null si je n'y participe pas. */
  my_amount: number | null;
  my_status: 'due' | 'paid' | 'paid_late' | null;
  can_pay: boolean;
}

export interface Bubble {
  id: string;
  name: string;
  status: BubbleStatus;
  pot_amount: number;
  max_positions: number;
  filled_positions: number;
  contribution_amount: number;
  fee_amount: number;
  per_position_amount: number;
  period_unit: 'days' | 'month';
  period_value: number;
  max_positions_per_member: number;
  start_date: string | null;
  current_cycle: number;
  my_positions: number;
  my_slot_numbers: number[];
  can_join: boolean;
  max_join_positions: number;
  can_leave: boolean;
  members: BubbleMember[];
  cycles: BubbleCycle[];
}

export interface BubbleWithBalance {
  bubble: Bubble;
  balance: number;
}

export type WithdrawalStatus = 'pending' | 'approved' | 'paid' | 'rejected' | 'cancelled';

export interface Withdrawal {
  id: string;
  amount: number;
  network: string;
  phone: string;
  status: WithdrawalStatus;
  can_cancel: boolean;
  reject_reason: string | null;
  paid_at: string | null;
  created_at: string;
  /** Présents uniquement dans la vue administrateur. */
  user?: { id: string; full_name: string };
  payout_reference?: string | null;
}

export interface WithdrawalWithBalance {
  withdrawal: Withdrawal;
  balance: number;
}

export interface AdminStats {
  users: number;
  wallet_total: number;
  active_cards: number;
  active_bubbles: number;
  open_bubbles: number;
  pending_withdrawals: number;
  approved_withdrawals: number;
  withdrawals_in_progress_amount: number;
  bubble_fees_collected: number;
  card_fees_collected: number;
  fees_collected_total: number;
  deposits_today_amount: number;
  deposits_total_amount: number;
  deposits_pending: number;
  deposits_review: number;
  new_users_7d: number;
}

export interface AdminDeposit {
  id: string;
  user: { full_name: string | null };
  provider: 'feexpay' | 'paystack';
  network: string | null;
  amount: number;
  status: 'pending' | 'succeeded' | 'failed' | 'review';
  failure_reason: string | null;
  created_at: string;
  credited_at: string | null;
}

export interface AdminUser {
  id: string;
  full_name: string;
  phone: string;
  role: 'user' | 'admin';
  balance: number;
  is_banned: boolean;
  created_at: string | null;
}

export interface AuditEntry {
  id: string;
  admin: string | null;
  action: string;
  subject_type: string | null;
  subject_id: string | null;
  created_at: string;
}

export interface AdminBubble {
  id: string;
  name: string;
  status: BubbleStatus;
  pot_amount: number;
  max_positions: number;
  filled_positions: number | null;
  contribution_amount: number;
  fee_amount: number;
  period_unit: 'days' | 'month';
  period_value: number;
  start_date: string | null;
  current_cycle: number;
}

export interface ReferralOverview {
  code: string;
  rules: { referrer_bonus: number; referee_bonus: number; min_first_deposit: number };
  total_referred: number;
  total_rewarded: number;
  total_earned: number;
  referrals: { name: string; status: 'pending' | 'rewarded' | 'skipped'; bonus: number; created_at: string }[];
}

export interface SupportMessage {
  id: string;
  from_admin: boolean;
  content: string;
  created_at: string;
}

export interface AdminSetting {
  key: string;
  label: string;
  hint: string;
  min: number;
  max: number;
  default: number;
  value: number;
}

export interface AdminIdentityRequest {
  id: string;
  user: { id: string; full_name: string };
  document_url: string | null;
  selfie_url: string | null;
  created_at: string;
}

export interface AdminSupportThread {
  user_id: string;
  full_name: string | null;
  unread: number;
  last_at: string;
}

export interface InsightRow {
  date: string; // AAAA-MM-JJ
  deposits_amount: number;
  deposits_count: number;
  card_fees: number;
  bubble_fees: number;
  fees_total: number;
  withdrawals_paid_amount: number;
  new_users: number;
}

export interface AdminInsights {
  period: 'day' | 'week' | 'month' | null;
  days: number;
  previous_from: string;
  previous_to: string;
  from: string;
  to: string;
  rows: InsightRow[];
  previous: { deposits_amount: number; fees_total: number; withdrawals_paid_amount: number; new_users: number };
}

/** Bulle ouverte proposée sur l'accueil (vitrine) : jamais de nom ni de téléphone de membre. */
export interface DiscoverBubble {
  id: string;
  name: string;
  pot_amount: number;
  per_position_amount: number;
  period_unit: 'days' | 'month';
  period_value: number;
  max_positions: number;
  filled_positions: number;
  free_positions: number;
  my_positions: number;
  can_join: boolean;
  /** Positions prises sur les 7 derniers jours. */
  recent_joins: number;
  created_at: string;
}

export interface BubbleDiscover {
  /** Autres bulles ouvertes, même anciennes et calmes. */
  open: DiscoverBubble[];
  new: DiscoverBubble[];
  trending: DiscoverBubble[];
}

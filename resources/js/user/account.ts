import { reactive } from 'vue';

export type AccountInfoWallet = {
  balance: number;
  workflow_points: number;
};
export type AccountInfo = {
  user_id: number;
  phone: string;
  email?: string | null;
  has_password?: boolean;
  nick_name: string;
  created_at: string;
  group_id: number;
  group_name: string;
  referrer_user_id?: number | null;
  referral_reward_total?: number;
  referral_code?: string;
  share_link?: string;
  wallet: AccountInfoWallet;
};

function defaultInfo(): AccountInfo {
  return {
    user_id: 0,
    phone: '',
    nick_name: '',
    created_at: '',
    group_id: 0,
    group_name: '',
    referrer_user_id: null,
    referral_reward_total: 0,
    referral_code: '',
    share_link: '',
    wallet: {
      balance: 0,
      workflow_points: 0,
    }
  };
}

export const Account = reactive({
  login: false,
  checked: false,
  info: defaultInfo() as AccountInfo,
});

export type YesNo = 'yes' | 'no';

export interface PluginSettings {
  enabled: YesNo;
  default_connection_id: number;
  fallback_connection_id: number;
  log_emails: YesNo;
  log_body: YesNo;
  log_retention_days: number;
  health_check: YesNo;
  send_as_plain_text_alt: YesNo;
}

export interface ProviderField {
  key: string;
  label: string;
  type: 'text' | 'number' | 'password' | 'select' | 'yesno';
  required?: boolean;
  secret?: boolean;
  default?: string | number;
  options?: Array<{ value: string; label: string }>;
}

export interface ProviderMeta {
  key: string;
  label: string;
  fields: ProviderField[];
}

export interface Connection {
  id: number;
  title: string;
  provider: string;
  sender_email: string;
  sender_name: string;
  force_from_email: boolean;
  force_from_name: boolean;
  return_path: boolean;
  settings: Record<string, unknown>;
  is_active: boolean;
  is_default?: boolean;
  health_status: 'unknown' | 'healthy' | 'unhealthy' | string;
  health_message: string;
  health_checked_at: string | null;
  last_used_at: string | null;
  created_at: string;
  updated_at: string;
}

export interface EmailLog {
  id: number;
  connection_id: number | null;
  provider: string | null;
  from_email: string | null;
  from_name: string | null;
  to_primary: string | null;
  recipients: {
    to?: Array<{ email: string; name?: string }>;
    cc?: Array<{ email: string; name?: string }>;
    bcc?: Array<{ email: string; name?: string }>;
    reply_to?: Array<{ email: string; name?: string }>;
  };
  subject: string | null;
  body?: string | null;
  headers?: string[];
  attachments?: string[];
  status: 'sent' | 'failed' | string;
  response?: unknown;
  extra?: Record<string, unknown>;
  resent_count: number;
  source: string | null;
  created_at: string;
  updated_at: string;
  has_body?: boolean;
}

export interface Paginated<T> {
  items: T[];
  total: number;
  page: number;
  per_page: number;
  default_connection_id?: number | null;
}

export interface DashboardData {
  range: number;
  stats: {
    sent: number;
    failed: number;
    total: number;
    success_rate: number;
    deltas: {
      sent: number;
      failed: number;
      total: number;
      success_rate: number;
    };
  };
  series: Array<{ date: string; sent: number; failed: number }>;
  by_provider: Array<{ key: string; count: number }>;
  // `key` is the connection id; `label` is the title StatsService resolves for it.
  by_connection: Array<{ key: string; count: number; label?: string }>;
  recent_failures: Array<{
    id: number;
    to_primary: string | null;
    subject: string | null;
    provider: string | null;
    created_at: string;
    status: string;
  }>;
}

export interface SettingsPayload {
  settings: PluginSettings;
  dormant_reason: string | null;
  diagnostics: {
    php_version: string;
    wp_version: string;
    openssl_available: boolean;
    openssl_aead: boolean;
    cron_next_run: number | false | null;
    plugin_version: string;
  };
  extra?: Record<string, unknown>;
}

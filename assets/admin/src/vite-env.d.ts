/// <reference types="vite/client" />

interface KeluneSmtpBootstrap {
  api_url: string;
  nonce: string;
  locale: string;
  providers: import('./types').ProviderMeta[];
  default_connection_id: number | null;
  dormant_reason: string | null;
}

interface Window {
  keluneSmtp: KeluneSmtpBootstrap;
}

declare module '@wordpress/i18n' {
  export function __(text: string, domain?: string): string;
  export function _x(text: string, context: string, domain?: string): string;
  export function sprintf(format: string, ...args: Array<string | number>): string;
}

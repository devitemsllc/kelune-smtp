import axios, { AxiosError } from 'axios';
import { __ } from '@wordpress/i18n';

const bootstrap = () => window.keluneSmtp;

export const api = axios.create({
  headers: {
    'Content-Type': 'application/json',
  },
});

api.interceptors.request.use((config) => {
  const boot = bootstrap();
  config.baseURL = boot.api_url.replace(/\/$/, '');
  config.headers = config.headers ?? {};
  config.headers['X-WP-Nonce'] = boot.nonce;
  return config;
});

export function getErrorMessage(error: unknown, fallback = __('Request failed.', 'kelune-smtp')): string {
  if (axios.isAxiosError(error)) {
    const ax = error as AxiosError<{ message?: string; data?: { message?: string; status?: number } }>;
    const data = ax.response?.data as { message?: string; code?: string } | undefined;
    if (data?.message) {
      return data.message;
    }
    if (ax.message) {
      return ax.message;
    }
  }
  if (error instanceof Error) {
    return error.message;
  }
  return fallback;
}

export async function unwrapData<T>(promise: Promise<{ data: { success?: boolean; data?: T; message?: string } | T }>): Promise<T> {
  const res = await promise;
  const body = res.data as { success?: boolean; data?: T; message?: string } & T;
  if (body && typeof body === 'object' && 'success' in body && 'data' in body) {
    return body.data as T;
  }
  return body as T;
}

import { __ } from '@wordpress/i18n';
import type { ProviderMeta } from '../types';

/** Functions, not constants, so `__()` runs after wp.i18n has the locale's JSON. */

/** Catalogue entry for a stored provider key, or undefined for one no longer shipped. */
export function providerMeta(key: string): ProviderMeta | undefined {
  return (window.keluneSmtp?.providers || []).find((p) => p.key === key);
}

/** Translated provider name; the raw key is the fallback for a dropped provider. */
export function providerLabel(key: string | null | undefined): string {
  if (!key) {
    return '—';
  }
  return providerMeta(key)?.label || key;
}

/** Translated label for a log or connection status; unknown slugs pass through. */
export function statusLabel(status: string): string {
  switch (status) {
    case 'sent':
      return __('Sent', 'kelune-smtp');
    case 'failed':
      return __('Failed', 'kelune-smtp');
    case 'active':
      return __('Active', 'kelune-smtp');
    case 'inactive':
      return __('Inactive', 'kelune-smtp');
    case 'healthy':
      return __('Healthy', 'kelune-smtp');
    case 'unhealthy':
      return __('Unhealthy', 'kelune-smtp');
    case 'unknown':
      return __('Unknown', 'kelune-smtp');
    default:
      return status;
  }
}

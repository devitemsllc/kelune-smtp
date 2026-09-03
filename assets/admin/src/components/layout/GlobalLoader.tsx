import { useIsFetching, useIsMutating } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { __ } from '@wordpress/i18n';

/** Ignore work that finishes quickly, so the overlay never flashes. */
const SHOW_AFTER_MS = 150;

/** Overlay for any in-flight query or mutation; nothing else renders a placeholder. */
export function GlobalLoader() {
  const busy = useIsFetching() + useIsMutating() > 0;
  const [visible, setVisible] = useState(false);

  useEffect(() => {
    if (!busy) {
      setVisible(false);
      return;
    }
    const timer = window.setTimeout(() => setVisible(true), SHOW_AFTER_MS);
    return () => window.clearTimeout(timer);
  }, [busy]);

  if (!visible) {
    return null;
  }

  return (
    <div className="kelune-smtp-cc-overlay" role="status" aria-live="polite">
      <span className="kelune-smtp-cc-spinner" aria-hidden="true" />
      <span className="screen-reader-text">{__('Loading…', 'kelune-smtp')}</span>
    </div>
  );
}

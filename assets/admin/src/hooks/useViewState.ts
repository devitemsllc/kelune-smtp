import { useCallback, useState } from 'react';

/**
 * Persisted filter-bar state: one localStorage object, a sub-key per page. Only
 * filters — a restored row selection would act on ids the user cannot see.
 */
const STORAGE_KEY = 'kelune_smtp_view_state';

type Store = Record<string, unknown>;

function readStore(): Store {
  try {
    const raw = window.localStorage.getItem(STORAGE_KEY);
    const parsed = raw ? JSON.parse(raw) : null;
    return parsed && typeof parsed === 'object' ? (parsed as Store) : {};
  } catch {
    // Disabled storage throws on access, a hand-edited value on parse.
    return {};
  }
}

function writeStore(store: Store): void {
  try {
    window.localStorage.setItem(STORAGE_KEY, JSON.stringify(store));
  } catch {
    // Quota and private-mode failures are ignored.
  }
}

/** One page's saved state over `defaults`, so a field added later still gets a value. */
function readViewState<T extends object>(pageKey: string, defaults: T): T {
  const saved = readStore()[pageKey];

  return saved && typeof saved === 'object' ? { ...defaults, ...(saved as Partial<T>) } : defaults;
}

type Updater<T> = Partial<T> | ((prev: T) => T);

/** useState mirrored into the shared store; `update` takes a patch or an updater. */
export function useViewState<T extends object>(pageKey: string, defaults: T): [T, (patch: Updater<T>) => void] {
  const [state, setState] = useState<T>(() => readViewState(pageKey, defaults));

  const update = useCallback(
    (patch: Updater<T>) => {
      setState((prev) => {
        const next = typeof patch === 'function' ? patch(prev) : { ...prev, ...patch };
        // Re-read: another tab may have written its own key since this mounted.
        const store = readStore();
        store[pageKey] = next;
        writeStore(store);

        return next;
      });
    },
    [pageKey],
  );

  return [state, update];
}

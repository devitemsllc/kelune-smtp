import { MantineProvider } from '@mantine/core';
import { DatesProvider } from '@mantine/dates';
import { ModalsProvider } from '@mantine/modals';
import { Notifications } from '@mantine/notifications';
import { QueryClient, QueryClientProvider, useQuery } from '@tanstack/react-query';
import { useState, type ReactNode } from 'react';
import { HashRouter, Navigate, Route, Routes } from 'react-router-dom';
import { fetchSettings } from './api/queries';
import type { SettingsPayload } from './types';
import { AppHeader, AppNotice } from './components/layout/AppHeader';
import { GlobalLoader } from './components/layout/GlobalLoader';
import { TestEmailModal } from './components/testmail/TestEmailModal';
import { ConnectionsPage } from './pages/ConnectionsPage';
import { DashboardPage } from './pages/DashboardPage';
import { EmailLogsPage } from './pages/EmailLogsPage';
import { SettingsPage } from './pages/SettingsPage';
import { theme, Z_INDEX } from './theme';
import { __ } from '@wordpress/i18n';
import { datesLocale } from './utils/locale';
import '@mantine/core/styles.css';
import '@mantine/charts/styles.css';
import '@mantine/dates/styles.css';
import '@mantine/notifications/styles.css';
import './styles.scss';

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      refetchOnWindowFocus: false,
      retry: 1,
    },
  },
});

/** The one notice to show, or null. First match wins. */
function currentNotice(settings: SettingsPayload | undefined) {
  // The bootstrap covers the first paint only; the query is the live source after.
  const dormant = settings ? settings.dormant_reason : window.keluneSmtp?.dormant_reason ?? null;

  if ('disabled' === dormant) {
    return {
      message: __('Kelune SMTP is not routing mail: the master switch is off, so WordPress is sending mail with its default method.', 'kelune-smtp'),
      actionLabel: __('Open Settings', 'kelune-smtp'),
      actionTo: '/settings',
    };
  }
  if ('no_connection' === dormant) {
    return {
      message: __('Kelune SMTP is not routing mail: no connection is active. Add and activate a connection, and it will take over from WordPress.', 'kelune-smtp'),
      actionLabel: __('Add connection', 'kelune-smtp'),
      actionTo: '/connections',
    };
  }
  return null;
}

function AppShell({ onTestEmail, children }: { onTestEmail: () => void; children: ReactNode }) {
  const settings = useQuery({ queryKey: ['settings'], queryFn: fetchSettings });
  const notice = currentNotice(settings.data);

  return (
    <>
      <AppHeader onTestEmail={onTestEmail} />
      <div className="kelune-smtp-cc-app-shell">
        {notice ? <AppNotice {...notice} /> : null}
        {children}
      </div>
    </>
  );
}

export function App() {
  const [testOpen, setTestOpen] = useState(false);
  const [testConnectionId, setTestConnectionId] = useState<number | null>(null);

  const openTest = (id?: number) => {
    setTestConnectionId(id ?? null);
    setTestOpen(true);
  };

  return (
    <QueryClientProvider client={queryClient}>
      <MantineProvider
        theme={theme}
        classNamesPrefix="kelune-smtp-mantine"
        // Scope Mantine's variables to the plugin screen instead of :root.
        // getRootElement must move with cssVariablesSelector: Mantine keys the
        // variable blocks off the element carrying its colour-scheme attribute.
        cssVariablesSelector="body.toplevel_page_kelune-smtp"
        getRootElement={() => document.body}
      >
        {/* Calendar month and weekday names come from dayjs; see utils/locale.ts. */}
        <DatesProvider settings={{ locale: datesLocale() }}>
          <ModalsProvider>
            <Notifications position="top-center" zIndex={Z_INDEX.notifications} />
            <HashRouter>
              <AppShell onTestEmail={() => openTest()}>
                <Routes>
                  <Route path="/" element={<DashboardPage />} />
                  <Route path="/connections" element={<ConnectionsPage />} />
                  <Route path="/logs" element={<EmailLogsPage />} />
                  <Route path="/settings" element={<SettingsPage />} />
                  <Route path="*" element={<Navigate to="/" replace />} />
                </Routes>
              </AppShell>
              <TestEmailModal opened={testOpen} onClose={() => setTestOpen(false)} connectionId={testConnectionId} />
              <GlobalLoader />
            </HashRouter>
          </ModalsProvider>
        </DatesProvider>
      </MantineProvider>
    </QueryClientProvider>
  );
}

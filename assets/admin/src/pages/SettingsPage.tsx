import { Button, Divider, Group, NumberInput, Select, Stack, Switch, Table, Paper } from '@mantine/core';
import { useForm } from '@mantine/form';
import { notifySuccess, notifyError } from '../utils/notify';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect } from 'react';
import { fetchConnections, fetchSettings, saveSettings } from '../api/queries';
import { getErrorMessage } from '../api/client';
import { PageHeader } from '../components/common';
import { formatDate } from '../utils/format';
import { __ } from '@wordpress/i18n';

export function SettingsPage() {
  const qc = useQueryClient();
  const settingsQuery = useQuery({ queryKey: ['settings'], queryFn: fetchSettings });
  const connections = useQuery({
    queryKey: ['connections', 'settings'],
    queryFn: () => fetchConnections({ per_page: 100, status: 'active' }),
  });

  const form = useForm({
    initialValues: {
      enabled: true,
      default_connection_id: '',
      fallback_connection_id: '0',
      log_emails: true,
      log_body: true,
      log_retention_days: 14,
      health_check: true,
      send_as_plain_text_alt: false,
    },
  });

  useEffect(() => {
    const s = settingsQuery.data?.settings;
    if (!s) {
      return;
    }
    form.setValues({
      enabled: s.enabled === 'yes',
      default_connection_id: String(s.default_connection_id || ''),
      fallback_connection_id: String(s.fallback_connection_id || 0),
      log_emails: s.log_emails === 'yes',
      log_body: s.log_body === 'yes',
      log_retention_days: s.log_retention_days,
      health_check: s.health_check === 'yes',
      send_as_plain_text_alt: s.send_as_plain_text_alt === 'yes',
    });
    // Mantine's form object is a new reference on every render; adding it to the
    // dependency list would re-run this effect in a loop.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [settingsQuery.data]);

  const connOptions = (connections.data?.items || []).map((c) => ({
    value: String(c.id),
    label: `${c.title} (${c.sender_email})`,
  }));

  // With no connections the Select would render an empty dropdown; show a
  // disabled hint row instead, which can never be picked.
  const defaultConnOptions = connOptions.length
    ? connOptions
    : [{ value: '__none__', label: __('— No connections yet —', 'kelune-smtp'), disabled: true }];

  // A fallback equal to the default never runs. Disabled rather than hidden, so an
  // already-saved conflicting value still shows its label; the API rejects it anyway.
  const currentDefaultId = form.values.default_connection_id;
  const fallbackConnOptions = [
    { value: '0', label: __('None', 'kelune-smtp') },
    ...connOptions.map((o) => (o.value === currentDefaultId ? { ...o, disabled: true } : o)),
  ];

  const diagnostics = settingsQuery.data?.diagnostics;

  return (
    <div>
      <PageHeader title={__('Settings', 'kelune-smtp')} description={__('Global delivery, logging, and health options.', 'kelune-smtp')} />

      <Paper p="lg" withBorder mb="lg">
        <form
          onSubmit={form.onSubmit(async (values) => {
            try {
              await saveSettings({
                enabled: values.enabled ? 'yes' : 'no',
                default_connection_id: Number(values.default_connection_id || 0),
                fallback_connection_id: Number(values.fallback_connection_id || 0),
                log_emails: values.log_emails ? 'yes' : 'no',
                log_body: values.log_body ? 'yes' : 'no',
                log_retention_days: values.log_retention_days,
                health_check: values.health_check ? 'yes' : 'no',
                send_as_plain_text_alt: values.send_as_plain_text_alt ? 'yes' : 'no',
              });
              notifySuccess(__('Settings saved.', 'kelune-smtp'));
              qc.invalidateQueries({ queryKey: ['settings'] });
              qc.invalidateQueries({ queryKey: ['dashboard'] });
            } catch (e) {
              notifyError(getErrorMessage(e));
            }
          })}
        >
          <Stack gap="lg">
            <Switch
              label={__('Enable Kelune SMTP', 'kelune-smtp')}
              description={__('When off, WordPress sends mail with its default method and nothing is logged.', 'kelune-smtp')}
              {...form.getInputProps('enabled', { type: 'checkbox' })}
            />
            <Select
              label={__('Default connection', 'kelune-smtp')}
              placeholder={__('— Select connection —', 'kelune-smtp')}
              data={defaultConnOptions}
              clearable
              clearButtonProps={{ 'aria-label': __('Clear default connection', 'kelune-smtp') }}
              {...form.getInputProps('default_connection_id')}
            />
            <Select
              label={__('Fallback connection', 'kelune-smtp')}
              description={__('Retried once with this connection if a send fails. Must differ from the default.', 'kelune-smtp')}
              data={fallbackConnOptions}
              allowDeselect={false}
              {...form.getInputProps('fallback_connection_id')}
            />
            <Divider label={__('Logging', 'kelune-smtp')} labelPosition="left" />
            <Switch label={__('Log emails', 'kelune-smtp')} {...form.getInputProps('log_emails', { type: 'checkbox' })} />
            <Switch
              label={__('Store message body in logs', 'kelune-smtp')}
              description={__('Required for resending. Disable for stronger privacy.', 'kelune-smtp')}
              {...form.getInputProps('log_body', { type: 'checkbox' })}
            />
            <NumberInput
              label={__('Log retention days', 'kelune-smtp')}
              description={__('Use 0 to keep logs forever.', 'kelune-smtp')}
              min={0}
              {...form.getInputProps('log_retention_days')}
            />
            <Divider label={__('Delivery behavior', 'kelune-smtp')} labelPosition="left" />
            <Switch label={__('Daily connection health check', 'kelune-smtp')} {...form.getInputProps('health_check', { type: 'checkbox' })} />
            <Switch label={__('Auto plain-text alternative for HTML mail', 'kelune-smtp')} {...form.getInputProps('send_as_plain_text_alt', { type: 'checkbox' })} />
            <Group>
              <Button type="submit">{__('Save settings', 'kelune-smtp')}</Button>
            </Group>
          </Stack>
        </form>
      </Paper>

      {diagnostics ? (
        <Stack gap="lg">
          <Paper withBorder className="kelune-smtp-cc-table-card">
            <Table striped>
              <Table.Thead>
                <Table.Tr>
                  <Table.Th>{__('Environment', 'kelune-smtp')}</Table.Th>
                  <Table.Th ta="right">{__('Value', 'kelune-smtp')}</Table.Th>
                </Table.Tr>
              </Table.Thead>
              <Table.Tbody>
                {[
                  { label: __('PHP', 'kelune-smtp'), value: diagnostics.php_version },
                  { label: __('WordPress', 'kelune-smtp'), value: diagnostics.wp_version },
                  {
                    label: __('Secret encryption', 'kelune-smtp'),
                    value: diagnostics.openssl_aead
                      ? __('AES-256-GCM (authenticated)', 'kelune-smtp')
                      : diagnostics.openssl_available
                        ? __('AES-256-CTR with HMAC', 'kelune-smtp')
                        : __('Unavailable — secrets stored in plaintext', 'kelune-smtp'),
                  },
                  {
                    label: __('Next daily cron', 'kelune-smtp'),
                    value: diagnostics.cron_next_run
                      ? formatDate(new Date(Number(diagnostics.cron_next_run) * 1000).toISOString())
                      : __('Not scheduled', 'kelune-smtp'),
                  },
                  { label: __('Plugin version', 'kelune-smtp'), value: diagnostics.plugin_version },
                ].map((row) => (
                  <Table.Tr key={row.label}>
                    <Table.Td>{row.label}</Table.Td>
                    <Table.Td ta="right">{row.value}</Table.Td>
                  </Table.Tr>
                ))}
              </Table.Tbody>
            </Table>
          </Paper>
        </Stack>
      ) : null}
    </div>
  );
}

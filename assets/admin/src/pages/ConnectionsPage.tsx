import { ActionIcon, Badge, Button, Divider, Drawer, Group, Menu, NumberInput, Paper, Select, Stack, Switch, Table, Text, TextInput, Tooltip } from '@mantine/core';
import { useForm } from '@mantine/form';
import { notifySuccess, notifyError } from '../utils/notify';
import {
  IconCheck,
  IconDotsVertical,
  IconHeartRateMonitor,
  IconPencil,
  IconPlus,
  IconStar,
  IconTrash,
} from '@tabler/icons-react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import {
  bulkConnections,
  createConnection,
  deleteConnection,
  fetchConnections,
  saveSettings,
  setDefaultConnection,
  updateConnection,
} from '../api/queries';
import { getErrorMessage } from '../api/client';
import type { Connection } from '../types';
import { ConfirmPopover, DEFAULT_PER_PAGE, PageHeader, StatusBadge, TablePagination } from '../components/common';
import { useViewState } from '../hooks/useViewState';
import { formatDate } from '../utils/format';
import { providerMeta, statusLabel } from '../utils/labels';
import { __, sprintf } from '@wordpress/i18n';

/** Persisted view state for this screen, stored under the `connections` key. */
interface ConnectionsView {
  search: string;
  provider: string | null;
  status: string | null;
  page: number;
  perPage: number;
}

const DEFAULT_CONNECTIONS_VIEW: ConnectionsView = {
  search: '',
  provider: null,
  status: null,
  page: 1,
  perPage: DEFAULT_PER_PAGE,
};

export function ConnectionsPage() {
  const qc = useQueryClient();
  // Filters persist across reloads; selection and the open drawer stay per-visit.
  const [view, updateView] = useViewState<ConnectionsView>('connections', DEFAULT_CONNECTIONS_VIEW);
  const { search, provider, status, page, perPage } = view;
  const [selected, setSelected] = useState<number[]>([]);
  const [editing, setEditing] = useState<Connection | null | 'new'>(null);

  const query = useQuery({
    queryKey: ['connections', { search, provider, status, page, perPage }],
    queryFn: () =>
      fetchConnections({
        search,
        provider: provider || '',
        status: status || '',
        page,
        per_page: perPage,
        orderby: 'id',
        order: 'ASC',
      }),
  });

  // Selection means "these rows, on this screen": the bulk endpoints act on ids, so
  // a stale one from another page would be acted on unseen. Any query change drops it.
  useEffect(() => {
    setSelected([]);
  }, [search, provider, status, page, perPage]);

  const items = query.data?.items || [];
  // Indeterminate is the partial state between none and all of the visible rows.
  const allSelected = items.length > 0 && items.every((c) => selected.includes(c.id));
  const someSelected = selected.length > 0 && !allSelected;
  const total = query.data?.total || 0;

  // A connection change can flip the plugin between routing and dormant, which the
  // app notice and the dashboard read.
  const invalidate = () => {
    qc.invalidateQueries({ queryKey: ['connections'] });
    qc.invalidateQueries({ queryKey: ['settings'] });
    qc.invalidateQueries({ queryKey: ['dashboard'] });
  };

  const runHealthChecks = useMutation({
    mutationFn: () => saveSettings({ run_health_now: true }),
    onSuccess: () => {
      notifySuccess(__('Health checks completed.', 'kelune-smtp'));
      invalidate();
      qc.invalidateQueries({ queryKey: ['settings'] });
      qc.invalidateQueries({ queryKey: ['dashboard'] });
    },
    onError: (e) => notifyError(getErrorMessage(e)),
  });

  return (
    <div>
      <PageHeader
        title={__('Connections', 'kelune-smtp')}
        description={__('Each connection binds one provider to one sender address.', 'kelune-smtp')}
        actions={
          <Group gap="sm">
            <Button leftSection={<IconPlus size={16} />} onClick={() => setEditing('new')}>
              {__('Add connection', 'kelune-smtp')}
            </Button>
            <Menu position="bottom-end" withinPortal>
              <Menu.Target>
                <ActionIcon variant="default" size={36} aria-label={__('More actions', 'kelune-smtp')}>
                  <IconDotsVertical size={18} />
                </ActionIcon>
              </Menu.Target>
              <Menu.Dropdown>
                <Menu.Item leftSection={<IconHeartRateMonitor size={16} />} onClick={() => runHealthChecks.mutate()}>
                  {__('Run health checks now', 'kelune-smtp')}
                </Menu.Item>
              </Menu.Dropdown>
            </Menu>
          </Group>
        }
      />

      <Paper px="md" py="sm" withBorder mb="md">
        <Group justify="space-between" align="flex-end" wrap="wrap" gap="sm">
          <Group wrap="wrap" gap="sm">
            <Select
              placeholder={__('Status', 'kelune-smtp')}
              clearable
              clearButtonProps={{ 'aria-label': __('Clear status filter', 'kelune-smtp') }}
              data={[
                { value: 'active', label: __('Active', 'kelune-smtp') },
                { value: 'inactive', label: __('Inactive', 'kelune-smtp') },
              ]}
              value={status}
              onChange={(v) => updateView({ status: v, page: 1 })}
            />
            <Select
              placeholder={__('Provider', 'kelune-smtp')}
              clearable
              clearButtonProps={{ 'aria-label': __('Clear provider filter', 'kelune-smtp') }}
              data={(window.keluneSmtp.providers || []).map((p) => ({
                value: p.key,
                label: p.label,
              }))}
              value={provider}
              onChange={(v) => updateView({ provider: v, page: 1 })}
            />
          </Group>
          <TextInput
            placeholder={__('Search title or email…', 'kelune-smtp')}
            value={search}
            onChange={(e) => updateView({ search: e.currentTarget.value, page: 1 })}
            style={{ minWidth: 220 }}
          />
        </Group>
      </Paper>

      {selected.length > 0 ? (
        <Group mb="sm">
          <Text size="sm">
            {
              // translators: %d: number of selected rows.
              sprintf(__('%d selected', 'kelune-smtp'), selected.length)
            }
          </Text>
          <Button
            size="xs"
            variant="light"
            onClick={() =>
              bulkConnections('activate', selected)
                .then(invalidate)
                .then(() => setSelected([]))
            }
          >
            {__('Activate', 'kelune-smtp')}
          </Button>
          <Button
            size="xs"
            variant="light"
            onClick={() =>
              bulkConnections('deactivate', selected)
                .then(invalidate)
                .then(() => setSelected([]))
            }
          >
            {__('Deactivate', 'kelune-smtp')}
          </Button>
          <ConfirmPopover
            // translators: %d: number of connections about to be deleted.
            message={sprintf(__('Delete %d connections? Kelune SMTP will stop routing mail if none remain active.', 'kelune-smtp'), selected.length)}
            confirmLabel={__('Delete', 'kelune-smtp')}
            onConfirm={() => {
              bulkConnections('delete', selected)
                .then(invalidate)
                .then(() => setSelected([]));
            }}
          >
            <Button size="xs" color="red" variant="light">
              {__('Delete', 'kelune-smtp')}
            </Button>
          </ConfirmPopover>
        </Group>
      ) : null}

      <Paper withBorder className="kelune-smtp-cc-table-card">
        <Table.ScrollContainer minWidth={880} type="native">
        <Table striped highlightOnHover>
        <Table.Thead>
          <Table.Tr>
            <Table.Th>
              <input
                type="checkbox"
                aria-label={__('Select all connections on this page', 'kelune-smtp')}
                ref={(el) => {
                  if (el) {
                    el.indeterminate = someSelected;
                  }
                }}
                checked={allSelected}
                onChange={(e) => setSelected(e.target.checked ? items.map((c) => c.id) : [])}
              />
            </Table.Th>
            <Table.Th>{__('Title', 'kelune-smtp')}</Table.Th>
            <Table.Th>{__('Provider', 'kelune-smtp')}</Table.Th>
            <Table.Th>{__('Status', 'kelune-smtp')}</Table.Th>
            <Table.Th>{__('Health', 'kelune-smtp')}</Table.Th>
            <Table.Th>{__('Last used', 'kelune-smtp')}</Table.Th>
            <Table.Th ta="right">{__('Actions', 'kelune-smtp')}</Table.Th>
          </Table.Tr>
        </Table.Thead>
        <Table.Tbody>
          {items.length === 0 ? (
            <Table.Tr>
              <Table.Td colSpan={7}>
                <Text ta="center" c="dimmed">
                  {__('No connections yet', 'kelune-smtp')}
                </Text>
              </Table.Td>
            </Table.Tr>
          ) : null}
          {items.map((c) => {
            const meta = providerMeta(c.provider);
            return (
              <Table.Tr key={c.id}>
                <Table.Td>
                  <input
                    type="checkbox"
                    aria-label={__('Select this connection', 'kelune-smtp')}
                    checked={selected.includes(c.id)}
                    onChange={(e) => {
                      setSelected((prev) => (e.target.checked ? [...prev, c.id] : prev.filter((id) => id !== c.id)));
                    }}
                  />
                </Table.Td>
                <Table.Td>
                  <Stack gap={2}>
                    <Text fw={500}>{c.title}</Text>
                    <Text c="dimmed">{c.sender_name ? `${c.sender_name} <${c.sender_email}>` : c.sender_email}</Text>
                  </Stack>
                </Table.Td>
                <Table.Td>{meta?.label || c.provider}</Table.Td>
                <Table.Td>
                  <Stack gap={4} align="flex-start">
                    <StatusBadge status={c.is_active ? 'active' : 'inactive'} />
                    {c.is_default ? <Badge color="kelune">{__('Default', 'kelune-smtp')}</Badge> : null}
                  </Stack>
                </Table.Td>
                <Table.Td>
                  <Tooltip label={c.health_message || statusLabel(c.health_status)}>
                    <span>
                      <StatusBadge status={c.health_status} />
                    </span>
                  </Tooltip>
                </Table.Td>
                <Table.Td className="kelune-smtp-cc-cell-nowrap">{formatDate(c.last_used_at)}</Table.Td>
                <Table.Td ta="right">
                  <Group gap={4} wrap="nowrap" justify="flex-end">
                    {!c.is_default ? (
                      <Tooltip label={__('Set as default', 'kelune-smtp')} withArrow={false} position="top">
                        <ActionIcon
                          variant="default"
                          onClick={() =>
                            setDefaultConnection(c.id)
                              .then(invalidate)
                              .then(() => notifySuccess(__('Default connection updated.', 'kelune-smtp')))
                              .catch((e) => notifyError(getErrorMessage(e)))
                          }
                          aria-label={__('Set as default', 'kelune-smtp')}
                        >
                          <IconStar size={16} />
                        </ActionIcon>
                      </Tooltip>
                    ) : (
                      <Tooltip label={__('Default', 'kelune-smtp')} withArrow={false} position="top">
                        <ActionIcon variant="default" c="kelune" aria-label={__('Default', 'kelune-smtp')}>
                          <IconCheck size={16} />
                        </ActionIcon>
                      </Tooltip>
                    )}
                    <Tooltip label={__('Edit', 'kelune-smtp')} withArrow={false} position="top">
                      <ActionIcon variant="default" onClick={() => setEditing(c)} aria-label={__('Edit', 'kelune-smtp')}>
                        <IconPencil size={16} />
                      </ActionIcon>
                    </Tooltip>
                    <ConfirmPopover
                      message={__('Delete this connection?', 'kelune-smtp')}
                      confirmLabel={__('Delete', 'kelune-smtp')}
                      onConfirm={() =>
                        deleteConnection(c.id)
                          .then(invalidate)
                          .catch((e) => notifyError(getErrorMessage(e)))
                      }
                    >
                      <Tooltip label={__('Delete', 'kelune-smtp')} withArrow={false} position="top">
                        <ActionIcon variant="default" c="red" aria-label={__('Delete', 'kelune-smtp')}>
                          <IconTrash size={16} />
                        </ActionIcon>
                      </Tooltip>
                    </ConfirmPopover>
                  </Group>
                </Table.Td>
              </Table.Tr>
            );
          })}
        </Table.Tbody>
        </Table>
        </Table.ScrollContainer>
        <TablePagination
          page={page}
          perPage={perPage}
          total={total}
          onPageChange={(v) => updateView({ page: v })}
          onPerPageChange={(v) => updateView({ perPage: v, page: 1 })}
        />
      </Paper>

      <ConnectionFormDrawer
        opened={editing !== null}
        connection={editing === 'new' ? null : editing}
        onClose={() => setEditing(null)}
        onSaved={() => {
          setEditing(null);
          invalidate();
        }}
      />
    </div>
  );
}

/**
 * Catalogue defaults for a provider's fields. Inputs fall back to `field.default`
 * for display only, so without this an untouched required field would post nothing.
 */
function providerDefaults(providerKey: string): Record<string, unknown> {
  const out: Record<string, unknown> = {};
  (providerMeta(providerKey)?.fields || []).forEach((field) => {
    if (field.default !== undefined) {
      out[field.key] = field.default;
    }
  });
  return out;
}

function ConnectionFormDrawer({
  opened,
  connection,
  onClose,
  onSaved,
}: {
  opened: boolean;
  connection: Connection | null;
  onClose: () => void;
  onSaved: () => void;
}) {
  const providers = window.keluneSmtp.providers || [];
  const form = useForm({
    initialValues: {
      title: connection?.title || '',
      provider: connection?.provider || providers[0]?.key || 'smtp',
      sender_email: connection?.sender_email || '',
      sender_name: connection?.sender_name || '',
      force_from_email: connection?.force_from_email ?? true,
      force_from_name: connection?.force_from_name ?? false,
      return_path: connection?.return_path ?? true,
      is_active: connection?.is_active ?? true,
      settings: {
        ...providerDefaults(connection?.provider || providers[0]?.key || 'smtp'),
        ...(connection?.settings || {}),
      } as Record<string, unknown>,
    },
  });

  useEffect(() => {
    if (!opened) {
      return;
    }
    form.setValues({
      title: connection?.title || '',
      provider: connection?.provider || providers[0]?.key || 'smtp',
      sender_email: connection?.sender_email || '',
      sender_name: connection?.sender_name || '',
      force_from_email: connection?.force_from_email ?? true,
      force_from_name: connection?.force_from_name ?? false,
      return_path: connection?.return_path ?? true,
      is_active: connection?.is_active ?? true,
      settings: {
        ...providerDefaults(connection?.provider || providers[0]?.key || 'smtp'),
        ...(connection?.settings || {}),
      },
    });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [opened, connection?.id]);

  const meta = providerMeta(form.values.provider);

  const mutation = useMutation({
    mutationFn: async (values: typeof form.values) => {
      const payload = { ...values };
      if (connection) {
        return updateConnection(connection.id, payload);
      }
      return createConnection(payload);
    },
    onSuccess: () => {
      notifySuccess(connection ? __('Connection updated.', 'kelune-smtp') : __('Connection created.', 'kelune-smtp'));
      onSaved();
    },
    onError: (e) => {
      const err = e as {
        response?: {
          data?: {
            data?: { errors?: Record<string, string> };
            message?: string;
          };
        };
      };
      const errors = err.response?.data?.data?.errors;
      if (errors) {
        Object.entries(errors).forEach(([key, message]) => {
          if (
            key.startsWith('settings.') ||
            ['host', 'port', 'api_key', 'password', 'secret_key', 'domain', 'region', 'username', 'access_key', 'encryption'].includes(key)
          ) {
            form.setFieldError(`settings.${key}` as never, message);
          } else {
            form.setFieldError(key as never, message);
          }
        });
      }
      notifyError(getErrorMessage(e));
    },
  });

  return (
    <Drawer
      opened={opened}
      onClose={onClose}
      title={connection ? __('Edit connection', 'kelune-smtp') : __('Add connection', 'kelune-smtp')}
      position="right"
      size="lg"
      styles={{
        // Only the field list scrolls, so the header and footer stay put.
        content: {
          display: 'flex',
          flexDirection: 'column',
          overflow: 'hidden',
        },
        body: {
          flex: 1,
          minHeight: 0,
          display: 'flex',
          flexDirection: 'column',
          padding: 0,
        },
      }}
    >
      <form onSubmit={form.onSubmit((v) => mutation.mutate(v))} className="kelune-smtp-cc-dialog-form">
        <Stack gap="lg" className="kelune-smtp-cc-dialog-form__fields">
          <TextInput label={__('Title', 'kelune-smtp')} required {...form.getInputProps('title')} />
          <Select
            label={__('Provider', 'kelune-smtp')}
            data={providers.map((p) => ({ value: p.key, label: p.label }))}
            required
            disabled={!!connection}
            // Without this, re-picking the selected option clears the provider
            // and with it the whole credential form.
            allowDeselect={false}
            value={form.values.provider}
            error={form.errors.provider}
            // Credentials do not carry across providers, so the field list is
            // rebuilt from the new provider's defaults.
            onChange={(v) => {
              const key = v || form.values.provider;
              form.setFieldValue('provider', key);
              form.setFieldValue('settings', providerDefaults(key));
            }}
          />
          {meta?.fields.map((field) => {
            const key = field.key;
            const value = form.values.settings[key];
            const setValue = (v: unknown) =>
              form.setFieldValue('settings', {
                ...form.values.settings,
                [key]: v,
              });
            if (field.type === 'select') {
              return (
                <Select
                  key={key}
                  label={field.label}
                  data={(field.options || []).map((o) => ({
                    value: o.value,
                    label: o.label,
                  }))}
                  value={(value as string) || (field.default as string) || null}
                  onChange={(v) => setValue(v)}
                  required={field.required}
                  allowDeselect={false}
                />
              );
            }
            if (field.type === 'yesno') {
              return (
                <Switch
                  key={key}
                  label={field.label}
                  checked={(value as string) !== 'no' && value !== false}
                  onChange={(e) => setValue(e.currentTarget.checked ? 'yes' : 'no')}
                />
              );
            }
            if (field.type === 'number') {
              return (
                <NumberInput
                  key={key}
                  label={field.label}
                  value={Number(value ?? field.default ?? 0)}
                  onChange={(v) => setValue(v)}
                  required={field.required}
                />
              );
            }
            const setFlag = connection?.settings?.[`${key}_set`];
            return (
              <TextInput
                key={key}
                label={field.label}
                type={field.type === 'password' ? 'password' : 'text'}
                value={(value as string) || ''}
                onChange={(e) => setValue(e.currentTarget.value)}
                required={field.required && !setFlag}
                placeholder={field.secret && setFlag ? __('Leave blank to keep current value', 'kelune-smtp') : undefined}
              />
            );
          })}
          <Divider label={__('Sender', 'kelune-smtp')} labelPosition="left" />
          <TextInput label={__('Sender email', 'kelune-smtp')} required {...form.getInputProps('sender_email')} />
          <TextInput label={__('Sender name', 'kelune-smtp')} {...form.getInputProps('sender_name')} />
          <Divider label={__('Options', 'kelune-smtp')} labelPosition="left" />
          <Switch label={__('Force From Email', 'kelune-smtp')} {...form.getInputProps('force_from_email', { type: 'checkbox' })} />
          <Switch label={__('Force From Name', 'kelune-smtp')} {...form.getInputProps('force_from_name', { type: 'checkbox' })} />
          <Switch label={__('Set Return-Path', 'kelune-smtp')} {...form.getInputProps('return_path', { type: 'checkbox' })} />
          <Switch label={__('Active', 'kelune-smtp')} {...form.getInputProps('is_active', { type: 'checkbox' })} />
        </Stack>
        <Group justify="flex-end" className="kelune-smtp-cc-dialog-footer">
          <Button variant="default" onClick={onClose}>
            {__('Cancel', 'kelune-smtp')}
          </Button>
          <Button type="submit" loading={mutation.isPending}>
            {__('Validate & Save', 'kelune-smtp')}
          </Button>
        </Group>
      </form>
    </Drawer>
  );
}

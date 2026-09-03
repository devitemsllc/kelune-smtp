import { ActionIcon, Badge, Button, Drawer, Group, Menu, Paper, Select, Stack, Table, Text, TextInput, Code, Tooltip } from '@mantine/core';
import { DatePickerInput } from '@mantine/dates';
import { notifySuccess, notifyError, notifyWarning } from '../utils/notify';
import { IconDotsVertical, IconEye, IconRefresh, IconTrash } from '@tabler/icons-react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useMemo, useState } from 'react';
import { bulkLogs, clearLogs, deleteLog, fetchLog, fetchLogs, resendLog } from '../api/queries';
import { getErrorMessage } from '../api/client';
import { ConfirmPopover, DEFAULT_PER_PAGE, PageHeader, StatusBadge, TablePagination } from '../components/common';
import { useViewState } from '../hooks/useViewState';
import { modals } from '@mantine/modals';
import { formatDate } from '../utils/format';
import { providerLabel } from '../utils/labels';
import { __, sprintf } from '@wordpress/i18n';
import dayjs from 'dayjs';

/**
 * Persisted view state for this screen, stored under the `logs` key. Date bounds are
 * `YYYY-MM-DD` strings, not Dates: a Date does not survive JSON.stringify.
 */
interface LogsView {
  search: string;
  status: string | null;
  provider: string | null;
  dateFrom: string;
  dateTo: string;
  page: number;
  perPage: number;
}

const DEFAULT_LOGS_VIEW: LogsView = {
  search: '',
  status: null,
  provider: null,
  dateFrom: '',
  dateTo: '',
  page: 1,
  perPage: DEFAULT_PER_PAGE,
};

const DATE_FORMAT = 'YYYY-MM-DD';

/**
 * A stored bound back as a Date, built from the parts: `new Date('YYYY-MM-DD')` is
 * UTC midnight, a day early west of Greenwich. The month check rejects `2026-02-31`.
 */
function toPickerDate(value: string): Date | null {
  const parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);

  if (!parts) {
    return null;
  }

  const month = Number(parts[2]) - 1;
  const date = new Date(Number(parts[1]), month, Number(parts[3]));

  return date.getMonth() === month ? date : null;
}

export function EmailLogsPage() {
  const qc = useQueryClient();
  // Filters persist across reloads; selection and the open drawer stay per-visit.
  const [view, updateView] = useViewState<LogsView>('logs', DEFAULT_LOGS_VIEW);
  const { search, status, provider, page, perPage } = view;
  const [selected, setSelected] = useState<number[]>([]);
  const [detailId, setDetailId] = useState<number | null>(null);

  // DatePickerInput compares its value by identity, so the Dates are rebuilt
  // only when a stored bound actually changes.
  const range = useMemo<[Date | null, Date | null]>(
    () => [toPickerDate(view.dateFrom), toPickerDate(view.dateTo)],
    [view.dateFrom, view.dateTo],
  );

  const params = {
    search,
    status: status || '',
    provider: provider || '',
    page,
    per_page: perPage,
    date_from: view.dateFrom ? view.dateFrom + ' 00:00:00' : '',
    date_to: view.dateTo ? view.dateTo + ' 23:59:59' : '',
  };

  const query = useQuery({
    queryKey: ['logs', params],
    queryFn: () => fetchLogs(params),
  });

  const detail = useQuery({
    queryKey: ['log', detailId],
    queryFn: () => fetchLog(detailId!),
    enabled: !!detailId,
  });

  // Selection means "these rows, on this screen": the bulk endpoints act on ids, so
  // a stale one from another page would be acted on unseen. Any query change drops it.
  useEffect(() => {
    setSelected([]);
  }, [params.search, params.status, params.provider, params.page, params.per_page, params.date_from, params.date_to]);

  const items = query.data?.items || [];
  // Indeterminate is the partial state between none and all of the visible rows.
  const allSelected = items.length > 0 && items.every((log) => selected.includes(log.id));
  const someSelected = selected.length > 0 && !allSelected;
  const total = query.data?.total || 0;
  const invalidate = () => qc.invalidateQueries({ queryKey: ['logs'] });

  const clearAll = useMutation({
    mutationFn: () => clearLogs(),
    onSuccess: () => {
      notifySuccess(__('Logs deleted.', 'kelune-smtp'));
      invalidate();
      qc.invalidateQueries({ queryKey: ['dashboard'] });
    },
    onError: (e) => notifyError(getErrorMessage(e)),
  });

  const confirmClearAll = () =>
    modals.openConfirmModal({
      title: __('Delete all email logs?', 'kelune-smtp'),
      children: <Text size="sm">{__('Every logged email is removed. This cannot be undone.', 'kelune-smtp')}</Text>,
      labels: { confirm: __('Delete logs', 'kelune-smtp'), cancel: __('Cancel', 'kelune-smtp') },
      confirmProps: { color: 'red' },
      onConfirm: () => clearAll.mutate(),
    });

  return (
    <div>
      <PageHeader
        title={__('Email Logs', 'kelune-smtp')}
        description={__('Delivery history for mail routed by Kelune SMTP.', 'kelune-smtp')}
        actions={
          <Menu position="bottom-end" withinPortal>
            <Menu.Target>
              <ActionIcon variant="default" size={36} aria-label={__('More actions', 'kelune-smtp')}>
                <IconDotsVertical size={18} />
              </ActionIcon>
            </Menu.Target>
            <Menu.Dropdown>
              <Menu.Item color="red" leftSection={<IconTrash size={16} />} onClick={confirmClearAll}>
                {__('Delete logs now', 'kelune-smtp')}
              </Menu.Item>
            </Menu.Dropdown>
          </Menu>
        }
      />

      <Paper px="md" py="sm" withBorder mb="md">
        <Group justify="space-between" align="flex-end" wrap="wrap" gap="sm">
          <Group wrap="wrap" gap="sm">
            <Select
              clearable
              clearButtonProps={{ 'aria-label': __('Clear status filter', 'kelune-smtp') }}
              placeholder={__('Status', 'kelune-smtp')}
              data={[
                { value: 'sent', label: __('Sent', 'kelune-smtp') },
                { value: 'failed', label: __('Failed', 'kelune-smtp') },
              ]}
              value={status}
              onChange={(v) => updateView({ status: v, page: 1 })}
            />
            <Select
              clearable
              clearButtonProps={{ 'aria-label': __('Clear provider filter', 'kelune-smtp') }}
              placeholder={__('Provider', 'kelune-smtp')}
              data={(window.keluneSmtp.providers || []).map((p) => ({ value: p.key, label: p.label }))}
              value={provider}
              onChange={(v) => updateView({ provider: v, page: 1 })}
            />
            <DatePickerInput
              type="range"
              placeholder={__('Date range', 'kelune-smtp')}
              value={range}
              onChange={([from, to]) =>
                updateView({
                  dateFrom: from ? dayjs(from).format(DATE_FORMAT) : '',
                  dateTo: to ? dayjs(to).format(DATE_FORMAT) : '',
                  page: 1,
                })
              }
              clearable
              clearButtonProps={{ 'aria-label': __('Clear date range', 'kelune-smtp') }}
              // Calendar resolves each control as `ariaLabels?.<key> ?? nextLabel`.
              ariaLabels={{
                monthLevelControl: __('Change month', 'kelune-smtp'),
                yearLevelControl: __('Change year', 'kelune-smtp'),
                nextMonth: __('Next month', 'kelune-smtp'),
                previousMonth: __('Previous month', 'kelune-smtp'),
                nextYear: __('Next year', 'kelune-smtp'),
                previousYear: __('Previous year', 'kelune-smtp'),
                nextDecade: __('Next decade', 'kelune-smtp'),
                previousDecade: __('Previous decade', 'kelune-smtp'),
              }}
            />
          </Group>
          <TextInput
            placeholder={__('Search to or subject…', 'kelune-smtp')}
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
          <ConfirmPopover
            // translators: %d: number of emails about to be resent.
            message={sprintf(__('Resend %d emails?', 'kelune-smtp'), selected.length)}
            confirmLabel={__('Resend', 'kelune-smtp')}
            color="kelune"
            onConfirm={() =>
              bulkLogs('resend', selected)
                .then((res) => {
                  const r = res as { sent?: number; failed?: number };
                  notifySuccess(
                    // translators: 1: success count, 2: fail count
                    sprintf(__('Resend finished: %1$d succeeded, %2$d failed.', 'kelune-smtp'), r.sent || 0, r.failed || 0),
                  );
                  setSelected([]);
                  invalidate();
                })
                .catch((e) => notifyError(getErrorMessage(e)))
            }
          >
            <Button size="xs" variant="light">
              {__('Resend', 'kelune-smtp')}
            </Button>
          </ConfirmPopover>
          <ConfirmPopover
            // translators: %d: number of log rows about to be deleted.
            message={sprintf(__('Delete %d logs?', 'kelune-smtp'), selected.length)}
            confirmLabel={__('Delete', 'kelune-smtp')}
            onConfirm={() => bulkLogs('delete', selected).then(() => { setSelected([]); invalidate(); })}
          >
            <Button size="xs" color="red" variant="light">
              {__('Delete', 'kelune-smtp')}
            </Button>
          </ConfirmPopover>
        </Group>
      ) : null}

      <Paper withBorder className="kelune-smtp-cc-table-card">
        <Table.ScrollContainer minWidth={860} type="native">
        <Table striped highlightOnHover>
          <Table.Thead>
            <Table.Tr>
              <Table.Th>
                <input
                  type="checkbox"
                  aria-label={__('Select all emails on this page', 'kelune-smtp')}
                  ref={(el) => {
                    if (el) {
                      el.indeterminate = someSelected;
                    }
                  }}
                  checked={allSelected}
                  onChange={(e) => setSelected(e.target.checked ? items.map((log) => log.id) : [])}
                />
              </Table.Th>
              <Table.Th>{__('Status', 'kelune-smtp')}</Table.Th>
              <Table.Th>{__('To', 'kelune-smtp')}</Table.Th>
              <Table.Th>{__('Subject', 'kelune-smtp')}</Table.Th>
              <Table.Th>{__('Provider', 'kelune-smtp')}</Table.Th>
              <Table.Th>{__('Date', 'kelune-smtp')}</Table.Th>
              <Table.Th ta="right">{__('Actions', 'kelune-smtp')}</Table.Th>
            </Table.Tr>
          </Table.Thead>
          <Table.Tbody>
            {items.length === 0 ? (
              <Table.Tr>
                <Table.Td colSpan={7}>
                  <Text ta="center" c="dimmed">
                    {__('No email logs yet', 'kelune-smtp')}
                  </Text>
                </Table.Td>
              </Table.Tr>
            ) : null}
            {items.map((log) => (
              <Table.Tr key={log.id}>
                <Table.Td>
                  <input
                    type="checkbox"
                    aria-label={__('Select this email', 'kelune-smtp')}
                    checked={selected.includes(log.id)}
                    onChange={(e) => setSelected((prev) => (e.target.checked ? [...prev, log.id] : prev.filter((id) => id !== log.id)))}
                  />
                </Table.Td>
                <Table.Td>
                  <StatusBadge status={log.status} />
                </Table.Td>
                <Table.Td>{log.to_primary || '—'}</Table.Td>
                <Table.Td>{log.subject || '—'}</Table.Td>
                <Table.Td>
                  <Badge variant="light">{providerLabel(log.provider)}</Badge>
                </Table.Td>
                <Table.Td className="kelune-smtp-cc-cell-nowrap">{formatDate(log.created_at)}</Table.Td>
                <Table.Td ta="right">
                  <Group gap={4} wrap="nowrap" justify="flex-end">
                    <Tooltip label={__('View', 'kelune-smtp')} withArrow={false} position="top">
                      <ActionIcon variant="default" onClick={() => setDetailId(log.id)} aria-label={__('View', 'kelune-smtp')}>
                        <IconEye size={16} />
                      </ActionIcon>
                    </Tooltip>
                    <ConfirmPopover
                      message={log.has_body === false ? __('This log has no stored body and cannot be resent.', 'kelune-smtp') : __('Resend this email?', 'kelune-smtp')}
                      confirmLabel={__('Resend', 'kelune-smtp')}
                      color="kelune"
                      onConfirm={() => {
                        if (log.has_body === false) {
                          notifyWarning(__('Resend is unavailable because the message body was not stored.', 'kelune-smtp'));
                          return;
                        }
                        resendLog(log.id)
                          .then(() => {
                            notifySuccess(__('Email resent successfully.', 'kelune-smtp'));
                            invalidate();
                          })
                          .catch((e) => notifyError(getErrorMessage(e)));
                      }}
                    >
                      <Tooltip label={__('Resend', 'kelune-smtp')} withArrow={false} position="top">
                        <ActionIcon variant="default" aria-label={__('Resend', 'kelune-smtp')}>
                          <IconRefresh size={16} />
                        </ActionIcon>
                      </Tooltip>
                    </ConfirmPopover>
                    <ConfirmPopover
                      message={__('Delete this log?', 'kelune-smtp')}
                      confirmLabel={__('Delete', 'kelune-smtp')}
                      onConfirm={() => deleteLog(log.id).then(invalidate)}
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
            ))}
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

      <Drawer
        opened={!!detailId}
        onClose={() => setDetailId(null)}
        title={__('Email details', 'kelune-smtp')}
        position="right"
        size="lg"
      >
        {detail.data ? (
          <Stack>
            <Group>
              <StatusBadge status={detail.data.status} />
              <Text size="sm" c="dimmed">
                {formatDate(detail.data.created_at)}
              </Text>
            </Group>
            <div>
              <Text fw={500}>{__('Subject', 'kelune-smtp')}</Text>
              <Text>{detail.data.subject}</Text>
            </div>
            <div>
              <Text fw={500}>{__('Recipients', 'kelune-smtp')}</Text>
              <Code block>{JSON.stringify(detail.data.recipients, null, 2)}</Code>
            </div>
            <div>
              <Text fw={500} mb={6}>
                {__('Body', 'kelune-smtp')}
              </Text>
              {detail.data.body ? (
                <iframe
                  title={__('Body preview', 'kelune-smtp')}
                  sandbox=""
                  srcDoc={detail.data.body}
                  style={{ width: '100%', minHeight: 240, border: '1px solid #d7e2dc', borderRadius: 8, background: '#fff' }}
                />
              ) : (
                <Text c="dimmed">{__('Body was not stored for this message.', 'kelune-smtp')}</Text>
              )}
            </div>
            <div>
              <Text fw={500}>{__('Provider response', 'kelune-smtp')}</Text>
              <Code block>{JSON.stringify(detail.data.response, null, 2)}</Code>
            </div>
            <div>
              <Text fw={500}>{__('Extra', 'kelune-smtp')}</Text>
              <Code block>{JSON.stringify(detail.data.extra, null, 2)}</Code>
            </div>
          </Stack>
        ) : null}
      </Drawer>
    </div>
  );
}

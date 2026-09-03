import { ActionIcon, Group, Paper, SegmentedControl, Table, Text, Tooltip, RingProgress } from '@mantine/core';
import { AreaChart } from '@mantine/charts';
import { IconRefresh } from '@tabler/icons-react';
import { notifySuccess, notifyError } from '../utils/notify';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect } from 'react';
import { fetchDashboard, resendLog } from '../api/queries';
import { getErrorMessage } from '../api/client';
import { ConfirmPopover, PageHeader, StatusBadge } from '../components/common';
import { useViewState } from '../hooks/useViewState';
import { deltaLabel, formatDate, formatNumber } from '../utils/format';
import { providerLabel } from '../utils/labels';
import { __, _x, sprintf } from '@wordpress/i18n';

/** Persisted view state for this screen, stored under the `dashboard` key. */
interface DashboardView {
  range: string;
  breakdown: 'provider' | 'connection';
}

const DEFAULT_DASHBOARD_VIEW: DashboardView = {
  range: '7',
  breakdown: 'provider',
};

export function DashboardPage() {
  // Period and breakdown are kept in localStorage so they survive a reload.
  const [view, updateView] = useViewState<DashboardView>('dashboard', DEFAULT_DASHBOARD_VIEW);
  const { range, breakdown } = view;
  const qc = useQueryClient();

  const query = useQuery({
    queryKey: ['dashboard', range],
    queryFn: () => fetchDashboard(Number(range)),
  });

  useEffect(() => {
    if (query.isError) {
      notifyError(getErrorMessage(query.error));
    }
  }, [query.isError, query.error]);

  const data = query.data;
  // No loading branch: the cards show their zero state and the global overlay
  // covers the wait.
  const stats = data?.stats;
  const series = data?.series || [];
  const donut = (breakdown === 'provider' ? data?.by_provider : data?.by_connection) || [];
  const donutTotal = donut.reduce((sum, row) => sum + row.count, 0);
  // Only the share arithmetic needs the guard; the centre label prints the real count.
  const donutDivisor = donutTotal || 1;
  // Provider rows are keyed by slug and go through the localized catalogue;
  // connection rows carry the title StatsService resolved for the id.
  const donutLabel = (row: { key: string; label?: string }) =>
    breakdown === 'provider' ? providerLabel(row.key) : row.label || row.key || '—';

  return (
    <div>
      <PageHeader
        title={__('Dashboard', 'kelune-smtp')}
        description={__('Delivery overview for the selected period.', 'kelune-smtp')}
        actions={
          <SegmentedControl
            value={range}
            onChange={(v) => updateView({ range: v })}
            data={[
              { label: __('7 days', 'kelune-smtp'), value: '7' },
              { label: __('30 days', 'kelune-smtp'), value: '30' },
              { label: __('90 days', 'kelune-smtp'), value: '90' },
            ]}
          />
        }
      />

      <div className="kelune-smtp-cc-stat-grid" style={{ marginBottom: 20 }}>
        <StatCard label={__('Sent', 'kelune-smtp')} value={stats?.sent || 0} delta={stats?.deltas.sent || 0} />
        <StatCard label={__('Failed', 'kelune-smtp')} value={stats?.failed || 0} delta={stats?.deltas.failed || 0} />
        <StatCard label={__('Total', 'kelune-smtp')} value={stats?.total || 0} delta={stats?.deltas.total || 0} />
        <StatCard
          label={__('Success rate', 'kelune-smtp')}
          value={`${stats?.success_rate ?? 0}%`}
          delta={stats?.deltas.success_rate || 0}
          suffix={_x('pt', 'abbreviation for percentage points', 'kelune-smtp')}
        />
      </div>

      <div className="kelune-smtp-cc-chart-grid">
        <Paper p="md" withBorder>
          <Text fw={500} mb="sm">
            {__('Sends per day', 'kelune-smtp')}
          </Text>
          {series.length ? (
            <AreaChart
              h={260}
              data={series}
              dataKey="date"
              // `name` keys into the data rows and must stay the raw column name;
              // `label` is what the tooltip prints.
              series={[
                { name: 'sent', color: 'teal.6', label: __('Sent', 'kelune-smtp') },
                { name: 'failed', color: 'red.6', label: __('Failed', 'kelune-smtp') },
              ]}
              curveType="monotone"
            />
          ) : (
            <Text c="dimmed">{__('No sends in this period.', 'kelune-smtp')}</Text>
          )}
        </Paper>
        <Paper p="md" withBorder className="kelune-smtp-cc-share-card">
          <Group justify="space-between" mb="sm">
            <Text fw={500}>{__('Share', 'kelune-smtp')}</Text>
            <SegmentedControl
              size="xs"
              value={breakdown}
              onChange={(v) => updateView({ breakdown: v as 'provider' | 'connection' })}
              data={[
                { label: __('Provider', 'kelune-smtp'), value: 'provider' },
                { label: __('Connection', 'kelune-smtp'), value: 'connection' },
              ]}
            />
          </Group>
          <div className="kelune-smtp-cc-share-card__ring">
            <RingProgress
              size={240}
              thickness={26}
              sections={donut.map((row, i) => ({
                value: (row.count / donutDivisor) * 100,
                color: ['teal', 'cyan', 'grape', 'orange', 'blue'][i % 5],
                tooltip: `${donutLabel(row)}: ${row.count}`,
              }))}
              label={
                <Text ta="center" size="sm">
                  {formatNumber(donutTotal)}
                </Text>
              }
            />
          </div>
        </Paper>
      </div>

      <Text component="h2" size="md" fw={600} mb="sm">
        {__('Recent failures', 'kelune-smtp')}
      </Text>
      <Paper withBorder className="kelune-smtp-cc-table-card">
        <Table.ScrollContainer minWidth={800} type="native">
          <Table striped highlightOnHover>
            <Table.Thead>
              <Table.Tr>
                <Table.Th>{__('Status', 'kelune-smtp')}</Table.Th>
                <Table.Th>{__('To', 'kelune-smtp')}</Table.Th>
                <Table.Th>{__('Subject', 'kelune-smtp')}</Table.Th>
                <Table.Th>{__('Date', 'kelune-smtp')}</Table.Th>
                <Table.Th ta="right">{__('Actions', 'kelune-smtp')}</Table.Th>
              </Table.Tr>
            </Table.Thead>
            <Table.Tbody>
              {(data?.recent_failures || []).length === 0 ? (
                <Table.Tr>
                  <Table.Td colSpan={5}>
                    <Text ta="center" c="dimmed">
                      {__('No recent failures.', 'kelune-smtp')}
                    </Text>
                  </Table.Td>
                </Table.Tr>
              ) : null}
              {(data?.recent_failures || []).map((row) => (
                <Table.Tr key={row.id}>
                  <Table.Td>
                    <StatusBadge status={row.status} />
                  </Table.Td>
                  <Table.Td>{row.to_primary}</Table.Td>
                  <Table.Td>{row.subject}</Table.Td>
                  <Table.Td className="kelune-smtp-cc-cell-nowrap">{formatDate(row.created_at)}</Table.Td>
                  <Table.Td ta="right">
                    <Group gap={4} wrap="nowrap" justify="flex-end">
                      <ConfirmPopover
                        message={__('Resend this email?', 'kelune-smtp')}
                        confirmLabel={__('Resend', 'kelune-smtp')}
                        color="kelune"
                        onConfirm={() =>
                          resendLog(row.id)
                            .then(() => {
                              notifySuccess(__('Email resent successfully.', 'kelune-smtp'));
                              qc.invalidateQueries({ queryKey: ['dashboard'] });
                            })
                            .catch((e) => notifyError(getErrorMessage(e)))
                        }
                      >
                        <Tooltip label={__('Resend', 'kelune-smtp')} withArrow={false} position="top">
                          <ActionIcon variant="default" aria-label={__('Resend', 'kelune-smtp')}>
                            <IconRefresh size={16} />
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
      </Paper>
    </div>
  );
}

function StatCard({ label, value, delta, suffix }: { label: string; value: number | string; delta: number; suffix?: string }) {
  return (
    <Paper p="md" withBorder>
      <Text size="sm" c="dimmed">
        {label}
      </Text>
      <Text fw={700} size="xl">
        {typeof value === 'number' ? formatNumber(value) : value}
      </Text>
      <Text size="xs" c={delta >= 0 ? 'teal' : 'red'}>
        {suffix
          ? // translators: 1: signed change, e.g. "+12". 2: unit the change is measured in, e.g. "pt".
            sprintf(__('%1$s %2$s vs previous period', 'kelune-smtp'), deltaLabel(delta), suffix)
          : // translators: %s: signed change, e.g. "+12".
            sprintf(__('%s vs previous period', 'kelune-smtp'), deltaLabel(delta))}
      </Text>
    </Paper>
  );
}

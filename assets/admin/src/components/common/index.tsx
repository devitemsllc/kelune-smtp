import { Badge, Button, Group, Popover, Select, Stack, Text } from '@mantine/core';
import { useState, type ReactNode } from 'react';
import { __ } from '@wordpress/i18n';
import { statusLabel } from '../../utils/labels';

export function ConfirmPopover({
  label,
  message,
  confirmLabel,
  color = 'red',
  onConfirm,
  children,
}: {
  label?: string;
  message: string;
  confirmLabel?: string;
  color?: string;
  onConfirm: () => void;
  children: ReactNode;
}) {
  const [opened, setOpened] = useState(false);

  return (
    <Popover opened={opened} onChange={setOpened} position="bottom" withArrow shadow="md" width={280}>
      <Popover.Target>
        <span onClick={() => setOpened((o) => !o)} onKeyDown={() => undefined} role="presentation">
          {children}
        </span>
      </Popover.Target>
      <Popover.Dropdown>
        <Stack gap="sm">
          {label ? (
            <Text fw={500} size="sm">
              {label}
            </Text>
          ) : null}
          <Text size="sm">{message}</Text>
          <Group justify="flex-end" gap="xs">
            <Button size="xs" variant="default" onClick={() => setOpened(false)}>
              {__('Cancel', 'kelune-smtp')}
            </Button>
            <Button
              size="xs"
              color={color}
              onClick={() => {
                setOpened(false);
                onConfirm();
              }}
            >
              {confirmLabel ?? __('Confirm', 'kelune-smtp')}
            </Button>
          </Group>
        </Stack>
      </Popover.Dropdown>
    </Popover>
  );
}

export function StatusBadge({ status }: { status: string }) {
  const color = status === 'sent' || status === 'active' || status === 'healthy' ? 'teal' : status === 'failed' || status === 'unhealthy' ? 'red' : 'gray';
  return (
    <Badge color={color} variant="light">
      {statusLabel(status)}
    </Badge>
  );
}

const PER_PAGE_OPTIONS = ['20', '50', '100'];

export const DEFAULT_PER_PAGE = 20;

/** List footer, always rendered: with no rows it reads as page 1 of 1, arrows off. */
export function TablePagination({
  page,
  perPage,
  total,
  onPageChange,
  onPerPageChange,
}: {
  page: number;
  perPage: number;
  total: number;
  onPageChange: (page: number) => void;
  onPerPageChange: (perPage: number) => void;
}) {
  const pages = Math.max(1, Math.ceil(total / perPage));

  return (
    <Group justify="space-between" wrap="wrap" gap="sm" className="kelune-smtp-cc-table-footer">
      <Select
        w={110}
        aria-label={__('Rows per page', 'kelune-smtp')}
        data={PER_PAGE_OPTIONS}
        value={String(perPage)}
        onChange={(v) => onPerPageChange(Number(v) || DEFAULT_PER_PAGE)}
        allowDeselect={false}
      />
      <Group gap="sm">
        <Button size="xs" variant="default" disabled={page <= 1} onClick={() => onPageChange(page - 1)}>
          {__('Previous', 'kelune-smtp')}
        </Button>
        <Text size="sm">
          {page} / {pages}
        </Text>
        <Button size="xs" variant="default" disabled={page >= pages} onClick={() => onPageChange(page + 1)}>
          {__('Next', 'kelune-smtp')}
        </Button>
      </Group>
    </Group>
  );
}

export function PageHeader({ title, description, actions }: { title: string; description?: string; actions?: ReactNode }) {
  return (
    <Group justify="space-between" align="flex-end" mb="md" wrap="wrap">
      <div>
        <Text component="h2" size="xl" fw={700} mb={4}>
          {title}
        </Text>
        {description ? (
          <Text c="dimmed" size="sm">
            {description}
          </Text>
        ) : null}
      </div>
      {actions}
    </Group>
  );
}

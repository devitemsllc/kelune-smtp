import { Button, Checkbox, Group, Modal, Select, Stack, TextInput, Textarea } from '@mantine/core';
import { useForm } from '@mantine/form';
import { notifySuccess, notifyError } from '../../utils/notify';
import { useQuery } from '@tanstack/react-query';
import { useEffect } from 'react';
import { fetchConnections, sendTestEmail } from '../../api/queries';
import { getErrorMessage } from '../../api/client';
import { __ } from '@wordpress/i18n';

export function TestEmailModal({ opened, onClose, connectionId }: { opened: boolean; onClose: () => void; connectionId?: number | null }) {
  const connections = useQuery({
    queryKey: ['connections', 'active'],
    queryFn: () => fetchConnections({ status: 'active', per_page: 100 }),
    enabled: opened,
  });

  const form = useForm({
    initialValues: {
      connection_id: String(connectionId || window.keluneSmtp.default_connection_id || ''),
      to: '',
      subject: __('Kelune SMTP Test Email', 'kelune-smtp'),
      body: __('<p>This is a test email from <strong>Kelune SMTP</strong>.</p>', 'kelune-smtp'),
      is_html: true,
    },
  });

  useEffect(() => {
    if (connectionId) {
      form.setFieldValue('connection_id', String(connectionId));
    }
    // Mantine's form object is a new reference on every render; adding it to the
    // dependency list would re-run this effect in a loop.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [connectionId]);

  return (
    <Modal
      opened={opened}
      onClose={onClose}
      title={__('Email Test', 'kelune-smtp')}
      size="lg"
      styles={{
        // Only the field list scrolls, so the header and footer stay put.
        content: { display: 'flex', flexDirection: 'column', overflow: 'hidden' },
        body: { flex: 1, minHeight: 0, display: 'flex', flexDirection: 'column', padding: 0 },
      }}
    >
      <form
        className="kelune-smtp-cc-dialog-form"
        onSubmit={form.onSubmit(async (values) => {
          try {
            await sendTestEmail({
              connection_id: Number(values.connection_id),
              to: values.to,
              subject: values.subject,
              body: values.body,
              is_html: values.is_html,
            });
            notifySuccess(__('Test email sent successfully.', 'kelune-smtp'));
            onClose();
          } catch (e) {
            notifyError(getErrorMessage(e, __('Test email failed.', 'kelune-smtp')));
          }
        })}
      >
        <Stack gap="lg" className="kelune-smtp-cc-dialog-form__fields">
          <Select
            label={__('Connection', 'kelune-smtp')}
            data={(connections.data?.items || []).map((c) => ({
              value: String(c.id),
              label: `${c.title} (${c.sender_email})`,
            }))}
            required
            searchable
            allowDeselect={false}
            nothingFoundMessage={__('No connections found', 'kelune-smtp')}
            {...form.getInputProps('connection_id')}
          />
          <TextInput label={__('To', 'kelune-smtp')} required type="email" {...form.getInputProps('to')} />
          <TextInput label={__('Subject', 'kelune-smtp')} required {...form.getInputProps('subject')} />
          <Textarea label={__('Body', 'kelune-smtp')} autosize minRows={5} maxRows={12} {...form.getInputProps('body')} />
          <Checkbox label={__('Send as HTML', 'kelune-smtp')} {...form.getInputProps('is_html', { type: 'checkbox' })} />
        </Stack>
        <Group justify="flex-end" className="kelune-smtp-cc-dialog-footer">
          <Button variant="default" onClick={onClose}>
            {__('Cancel', 'kelune-smtp')}
          </Button>
          <Button type="submit">{__('Send test', 'kelune-smtp')}</Button>
        </Group>
      </form>
    </Modal>
  );
}

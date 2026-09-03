import { notifications } from '@mantine/notifications';
import { IconAlertTriangle, IconCheck, IconX } from '@tabler/icons-react';
import { __ } from '@wordpress/i18n';

/** Mantine only paints the round icon with `icon`, and dims the message under a `title`. */

const ICON_SIZE = 20;

/** Confirmation of something the user just did. */
export function notifySuccess(message: string, title?: string): void {
  notifications.show({
    color: 'teal',
    icon: <IconCheck size={ICON_SIZE} />,
    title: title ?? __('All good!', 'kelune-smtp'),
    message,
  });
}

/** A failed request or action; the message carries the server's reason. */
export function notifyError(message: string, title?: string): void {
  notifications.show({
    color: 'red',
    icon: <IconX size={ICON_SIZE} />,
    title: title ?? __('Something went wrong', 'kelune-smtp'),
    message,
  });
}

/** Nothing broke, but the action could not do what was asked. */
export function notifyWarning(message: string, title?: string): void {
  notifications.show({
    color: 'orange',
    icon: <IconAlertTriangle size={ICON_SIZE} />,
    title: title ?? __('Heads up', 'kelune-smtp'),
    message,
  });
}

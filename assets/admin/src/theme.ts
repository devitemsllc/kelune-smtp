import type { MantineThemeOverride } from '@mantine/core';
import type { CSSProperties } from 'react';
import { __ } from '@wordpress/i18n';

// Mantine's CloseButton renders no aria-label of its own; defaultProps covers
// every dialog and toast, including ones added later.
const closeButtonProps = { 'aria-label': __('Close', 'kelune-smtp') };

/** Above the WordPress admin chrome: the admin bar sits at z-index 99999. */
export const Z_INDEX = {
  overlay: 100000,
  dropdown: 100010,
  notifications: 100020,
} as const;

const overlayProps = {
  backgroundOpacity: 0.55,
  blur: 3,
};

/** Shared chrome so modals and drawers read as the same dialog family. */
const dialogStyles = {
  title: { fontWeight: 500 },
  // Mantine gives the header a 60px min-height; drop it for a tighter bar.
  header: {
    minHeight: 0,
    padding: 'var(--mantine-spacing-sm) var(--mantine-spacing-md)',
    borderBottom: '1px solid var(--mantine-color-gray-3)',
  },
};

export const theme: MantineThemeOverride = {
  primaryColor: 'kelune',
  // System-UI stack: resolves to the platform's own interface face rather than a
  // webfont the plugin does not ship.
  fontFamily: "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, 'Noto Sans', sans-serif, 'Apple Color Emoji', 'Segoe UI Emoji', 'Segoe UI Symbol', 'Noto Color Emoji'",
  headings: {
    fontFamily: "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, 'Noto Sans', sans-serif, 'Apple Color Emoji', 'Segoe UI Emoji', 'Segoe UI Symbol', 'Noto Color Emoji'",
    fontWeight: '500',
  },
  defaultRadius: 'md',
  colors: {
    kelune: [
      '#eef6f2',
      '#d5e8df',
      '#a9d0c0',
      '#7ab79f',
      '#54a184',
      '#3d8f70',
      '#1b4d3e',
      '#163f33',
      '#113228',
      '#0b241c',
    ],
  },
  components: {
    Notification: {
      defaultProps: {
        closeButtonProps: { 'aria-label': __('Close notification', 'kelune-smtp') },
      },
    },
    Button: {
      defaultProps: {
        radius: 'md',
      },
    },
    Paper: {
      defaultProps: {
        radius: 'md',
      },
    },
    Modal: {
      defaultProps: {
        centered: true,
        overlayProps,
        zIndex: Z_INDEX.overlay,
        closeButtonProps,
      },
      styles: dialogStyles,
    },
    Drawer: {
      defaultProps: {
        overlayProps,
        zIndex: Z_INDEX.overlay,
        closeButtonProps,
      },
      styles: dialogStyles,
    },
    Checkbox: {
      defaultProps: {
        // The md default reads as a circle on a 20px box.
        radius: 'sm',
      },
    },
    Switch: {
      defaultProps: {
        size: 'xs',
      },
      styles: {
        // Centering only looks right on a one-line label; pin to the top and nudge
        // the track down so it stays optically centred on the first line.
        body: { alignItems: 'flex-start' },
        // --label-lh-sm, not --label-lh: Mantine sets the latter to the xs value on
        // the root, and the label below is pinned back to the sm scale.
        track: {
          marginTop: 'max(0px, calc((var(--label-lh-sm) - var(--switch-height)) / 2))',
        },
        // xs shrinks the label type along with the track; keep the label and
        // description at the default (sm) scale.
        labelWrapper: {
          '--label-fz': 'var(--mantine-font-size-sm)',
          '--label-lh': 'var(--label-lh-sm)',
        } as CSSProperties,
        description: { fontSize: 'var(--mantine-font-size-xs)' },
      },
    },
    Popover: {
      defaultProps: {
        zIndex: Z_INDEX.dropdown,
      },
    },
    Menu: {
      defaultProps: {
        zIndex: Z_INDEX.dropdown,
      },
    },
    Tooltip: {
      defaultProps: {
        zIndex: Z_INDEX.dropdown,
      },
    },
    Select: {
      defaultProps: {
        comboboxProps: { zIndex: Z_INDEX.dropdown },
      },
    },
    DatePickerInput: {
      defaultProps: {
        popoverProps: { zIndex: Z_INDEX.dropdown },
      },
    },
  },
};

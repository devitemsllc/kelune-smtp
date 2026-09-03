import { ActionIcon, Alert, Button, Drawer, Group } from '@mantine/core';
import { IconAlertTriangle, IconMenu2 } from '@tabler/icons-react';
import { useState } from 'react';
import { Link, NavLink as RouterNavLink } from 'react-router-dom';
import { __ } from '@wordpress/i18n';
import { BrandMark } from '../common/BrandMark';

/** The plugin's one notice; App decides which situation is showing. */
export function AppNotice({ message, actionLabel, actionTo }: { message: string; actionLabel: string; actionTo: string }) {
  return (
    <Alert color="orange" mb="md">
      <Group justify="space-between" align="center" wrap="wrap" gap={8}>
        {/* In the message flow, not Alert's icon slot: the slot tracks the body
            height, not the first line of a wrapping message. */}
        <Group gap={8} align="flex-start" wrap="nowrap">
          <IconAlertTriangle
            size={18}
            // --alert-color tracks the alert's own colour.
            style={{ marginTop: 2, flexShrink: 0, color: 'var(--alert-color)' }}
          />
          <span>{message}</span>
        </Group>
        <Button component={Link} to={actionTo} size="xs" variant="white">
          {actionLabel}
        </Button>
      </Group>
    </Alert>
  );
}

/** One source for the nav, rendered inline on wide screens and in the drawer below 992px. */
function navLinks(): { to: string; label: string }[] {
  return [
    { to: '/', label: __('Dashboard', 'kelune-smtp') },
    { to: '/connections', label: __('Connections', 'kelune-smtp') },
    { to: '/logs', label: __('Email Logs', 'kelune-smtp') },
    { to: '/settings', label: __('Settings', 'kelune-smtp') },
  ];
}

export function AppHeader({ onTestEmail }: { onTestEmail: () => void }) {
  const [navOpen, setNavOpen] = useState(false);
  const links = navLinks();

  return (
    <header className="kelune-smtp-cc-header">
      <div className="kelune-smtp-cc-header__inner">
        <Link to="/" className="kelune-smtp-cc-brand">
          {/* Decorative: the adjacent wordmark already names the link. */}
          <BrandMark size={30} variant="tile" />
          <span>Kelune SMTP</span>
        </Link>
        <nav className="kelune-smtp-cc-nav">
          {links.map((link) => (
            <NavLink key={link.to} to={link.to}>
              {link.label}
            </NavLink>
          ))}
        </nav>
        <Group gap="sm" wrap="nowrap" className="kelune-smtp-cc-header__actions">
          <Button className="kelune-smtp-cc-header__test" onClick={onTestEmail}>
            {__('Email Test', 'kelune-smtp')}
          </Button>
          <ActionIcon
            className="kelune-smtp-cc-nav-toggle"
            variant="default"
            size={36}
            aria-label={__('Navigation', 'kelune-smtp')}
            onClick={() => setNavOpen(true)}
          >
            <IconMenu2 size={18} />
          </ActionIcon>
        </Group>
      </div>

      <Drawer
        opened={navOpen}
        onClose={() => setNavOpen(false)}
        title={__('Navigation', 'kelune-smtp')}
        position="right"
        size={260}
        styles={{
          // Only the link list scrolls; the footer stays pinned to the bottom.
          content: { display: 'flex', flexDirection: 'column', overflow: 'hidden' },
          body: { flex: 1, minHeight: 0, display: 'flex', flexDirection: 'column', padding: 0 },
        }}
      >
        <nav className="kelune-smtp-cc-drawer-nav">
          {links.map((link) => (
            <NavLink key={link.to} to={link.to} onClick={() => setNavOpen(false)}>
              {link.label}
            </NavLink>
          ))}
        </nav>
        <div className="kelune-smtp-cc-dialog-footer">
          <Button
            fullWidth
            onClick={() => {
              setNavOpen(false);
              onTestEmail();
            }}
          >
            {__('Email Test', 'kelune-smtp')}
          </Button>
        </div>
      </Drawer>
    </header>
  );
}

function NavLink({ to, children, onClick }: { to: string; children: string; onClick?: () => void }) {
  return (
    <RouterNavLink
      to={to}
      className={({ isActive }) => (isActive ? 'kelune-smtp-cc-nav-active' : undefined)}
      end={to === '/'}
      onClick={onClick}
    >
      {children}
    </RouterNavLink>
  );
}

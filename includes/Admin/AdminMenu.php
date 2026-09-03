<?php
/**
 * Admin menu and page shell.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Admin;

use KeluneSmtp\Core\Capabilities;
use KeluneSmtp\Support\BrandMark;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Registers the Kelune SMTP admin menu.
 */
final class AdminMenu {

	public const SLUG = 'kelune-smtp';

	/** @var string|null Hook suffix. */
	private $hookSuffix;

	/**
	 * Register menus.
	 */
	public function register(): void {
		$cap = Capabilities::manage();

		$this->hookSuffix = add_menu_page(
			__('Kelune SMTP', 'kelune-smtp'),
			__('Kelune SMTP', 'kelune-smtp'),
			$cap,
			self::SLUG,
			array( $this, 'render' ),
			// 'none' leaves the icon slot empty; menuIconCss() paints the brand
			// mark into it as a mask, so it takes the admin colour scheme's own
			// icon colour instead of a fixed fill.
			'none',
			58
		);
	}

	/**
	 * Paint the brand mark into the admin menu's icon slot.
	 *
	 * The mark is a mask rather than an image, filled with `currentColor`, so it
	 * follows whatever colour the active admin colour scheme gives the icon —
	 * including its hover and current-menu states, and the light schemes where a
	 * fixed white icon would vanish.
	 */
	public function enqueueMenuIcon(): void {
		wp_register_style('kelune-smtp-admin-menu', false, array(), KELUNE_SMTP_VERSION);
		wp_enqueue_style('kelune-smtp-admin-menu');
		wp_add_inline_style('kelune-smtp-admin-menu', $this->menuIconCss());
	}

	/**
	 * Mask rules for the sidebar icon slot. The data URI is generated from
	 * first-party geometry, so nothing external is fetched.
	 */
	private function menuIconCss(): string {
		$selector = '#adminmenu #toplevel_page_' . self::SLUG . ' div.wp-menu-image';
		$mask = 'url("' . BrandMark::tileMaskUri() . '") no-repeat center/18px 18px;';

		return '@supports ((-webkit-mask-image:url("")) or (mask-image:url(""))){'
			. $selector . '::before{'
			// content-box is not the default here: the dashboard stylesheet, loaded on
			// this plugin's own screens, carries an unscoped `*{box-sizing:border-box}`
			// reset that reaches this pseudo-element and would fold the 8px padding
			// into the 18px box, squashing the badge to a 2px sliver.
			. 'content:"";box-sizing:content-box;width:18px;height:18px;padding:8px 0;'
			. 'background-color:currentColor;'
			. '-webkit-mask:' . $mask . 'mask:' . $mask
			. '}}';
	}

	/**
	 * Page shell. The SPA owns navigation, so every section is a hash route here.
	 */
	public function render(): void {
		if (!Capabilities::currentUserCanManage()) {
			wp_die(esc_html__('You do not have permission to access this page.', 'kelune-smtp'));
		}

		echo '<div class="kelune-smtp-cc-wrap">';
		echo '<div id="kelune-smtp-admin-app">';
		$this->printBootSpinner();
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Full-screen spinner shown until the React app mounts.
	 */
	private function printBootSpinner(): void {
		printf(
			'<div class="kelune-smtp-cc-boot" role="status" aria-live="polite"><span class="kelune-smtp-cc-spinner" aria-hidden="true"></span><span class="screen-reader-text">%s</span></div>',
			esc_html__('Loading Kelune SMTP…', 'kelune-smtp')
		);
	}

	/**
	 * Whether the current screen is our admin page.
	 *
	 * @param string $hook Hook.
	 */
	public function isPluginScreen(string $hook): bool {
		return '' !== $hook && $hook === $this->hookSuffix;
	}
}

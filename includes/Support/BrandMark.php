<?php
/**
 * The Kelune SMTP brand mark.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Support;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * A paper plane mid-flight, set on a rounded tile.
 *
 * Drawn on a 100x100 grid: one dart, plus a fold that catches the accent
 * colour. The dashboard draws the same figure in React (see
 * assets/admin/src/components/common/BrandMark.tsx); the two are mirrors, so a
 * change to the geometry belongs in both.
 */
final class BrandMark {

	/**
	 * The dart. The accent fold the dashboard draws on top of it,
	 * `M48 60 L94 8 L30 39 Z`, lies entirely inside this path, so the mask below
	 * has no use for it — see BrandMark.tsx, which draws both.
	 */
	private const BODY_PATH = 'M6 45 L94 8 L66 94 L48 60 Z';

	/** Tile corner radius, and how much of the tile the mark occupies. */
	private const TILE_RADIUS = '22.5';
	private const MARK_SCALE = '0.84';

	/**
	 * The mark knocked out of the brand tile, as a base64 data URI for use as a
	 * CSS `mask` source.
	 *
	 * A mask reads the alpha channel, so the tile is opaque and the plane is
	 * punched through it. Painted with `currentColor` that gives a tile in the
	 * admin colour scheme's own icon colour, with the mark showing as the menu
	 * background — so the badge follows every scheme instead of being a fixed
	 * colour that disappears on the light ones.
	 *
	 * Only the dart is cut: the fold lies inside it, so in one colour the two
	 * shapes are the same silhouette.
	 */
	public static function tileMaskUri(): string {
		$hole = '<path d="' . self::BODY_PATH . '" fill="#000"/>';

		$tile = '<rect width="100" height="100" rx="' . self::TILE_RADIUS . '" fill="#fff"/>';
		$inner = '<g transform="translate(50 50) scale(' . self::MARK_SCALE . ') translate(-50 -50)">' . $hole . '</g>';

		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100">'
			. '<mask id="m">' . $tile . $inner . '</mask>'
			. '<rect width="100" height="100" rx="' . self::TILE_RADIUS . '" fill="#000" mask="url(#m)"/>'
			. '</svg>';

		return 'data:image/svg+xml;base64,' . base64_encode($svg);
	}
}

interface BrandMarkProps {
  size?: number;
  /** Any CSS colour. Applies to the `plain` variant only. */
  color?: string;
  /**
   * `plain` draws the bare dart in one colour, for surfaces that set their own.
   * `tile` sets it on a rounded brand tile, matching the lockup on the
   * WordPress.org banner and the admin menu badge.
   */
  variant?: 'plain' | 'tile';
}

// Paper plane geometry on a 100x100 grid: one dart, plus a fold that catches
// the accent colour and lies entirely inside it. Mirrors Support\BrandMark on
// the PHP side, which draws the same figure for the admin menu icon — a change
// to the geometry belongs in both.
const BODY_PATH = 'M6 45 L94 8 L66 94 L48 60 Z';
const FOLD_PATH = 'M48 60 L94 8 L30 39 Z';

const TILE_RADIUS = 22.5;
// The mark occupies this much of the tile, leaving the surrounding margin.
const MARK_SCALE = 0.84;

const TILE_FROM = '#55d3a6';
const TILE_MID = '#2c9673';
const TILE_TO = '#114a39';
const BODY_ON_TILE = '#ffffff';
const FOLD_ON_TILE = '#7be0c3';

export function BrandMark({ size = 24, color = 'currentColor', variant = 'plain' }: BrandMarkProps) {
  const onTile = variant === 'tile';
  const body = onTile ? BODY_ON_TILE : color;
  const fold = onTile ? FOLD_ON_TILE : color;
  // Unique per instance so two marks on one page cannot share a gradient id.
  const gradientId = `kelune-smtp-brand-${size}`;

  const mark = (
    <>
      <path d={BODY_PATH} fill={body} />
      <path d={FOLD_PATH} fill={fold} />
    </>
  );

  return (
    <svg
      viewBox="0 0 100 100"
      width={size}
      height={size}
      aria-hidden="true"
      focusable="false"
      style={{ display: 'block', flexShrink: 0 }}
    >
      {onTile ? (
        <>
          <defs>
            <linearGradient id={gradientId} x1="0" y1="0" x2="1" y2="1">
              <stop offset="0" stopColor={TILE_FROM} />
              <stop offset="0.4" stopColor={TILE_MID} />
              <stop offset="1" stopColor={TILE_TO} />
            </linearGradient>
          </defs>
          <rect width="100" height="100" rx={TILE_RADIUS} fill={`url(#${gradientId})`} />
          <g transform={`translate(50 50) scale(${MARK_SCALE}) translate(-50 -50)`}>{mark}</g>
        </>
      ) : (
        mark
      )}
    </svg>
  );
}

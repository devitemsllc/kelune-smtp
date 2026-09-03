export function formatDate(utc: string | null | undefined): string {
  if (!utc) {
    return '—';
  }
  const hasZone = /Z|[+-]\d{2}:?\d{2}$/.test(utc);
  const d = new Date(hasZone ? utc : `${utc.replace(' ', 'T')}Z`);
  if (Number.isNaN(d.getTime())) {
    return utc;
  }
  return d.toLocaleString(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

export function formatNumber(n: number): string {
  return new Intl.NumberFormat().format(n);
}

export function deltaLabel(n: number): string {
  if (n > 0) {
    return `+${formatNumber(n)}`;
  }
  return formatNumber(n);
}

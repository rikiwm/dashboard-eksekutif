export function formatCurrencyIdr(value: number): string {
  if (value >= 1_000_000_000) {
    return `Rp ${(value / 1_000_000_000).toFixed(2)} M`;
  }
  if (value >= 1_000_000) {
    return `Rp ${(value / 1_000_000).toFixed(1)} Jt`;
  }
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(value);
}

export function formatPercent(value: number | null | undefined): string {
  if (value === null || value === undefined || Number.isNaN(value)) {
    return '—';
  }
  return `${Number(value).toFixed(1)}%`;
}

export function formatDateId(iso: string | null | undefined): string {
  if (!iso) {
    return '—';
  }
  return new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  }).format(new Date(iso));
}

export function formatIssueSource(source: string): string {
  switch (source) {
    case 'sp4n_lapor':
      return 'SP4N-LAPOR!';
    case 'social_media':
      return 'Media Sosial';
    case 'opd_channel':
      return 'Kanal OPD';
    default:
      return source;
  }
}

export function formatLayerName(layer: string): string {
  const labels: Record<string, string> = {
    batas_wilayah: 'Batas Wilayah',
    zona_nilai_tanah: 'Zona Nilai Tanah (ZNT)',
    aset_tanah: 'Sebaran Aset Tanah',
    objek_pajak: 'Objek Pajak',
    kantong_parkir: 'Kantong Parkir',
    potensi_pad: 'Potensi PAD',
    potensi_bencana: 'Potensi Bencana',
  };
  return labels[layer] ?? layer;
}

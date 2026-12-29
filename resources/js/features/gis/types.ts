import type { Component } from 'vue';
import {
  AlertTriangleIcon,
  BuildingIcon,
  CarIcon,
  CoinsIcon,
  LandmarkIcon,
  MapPinIcon,
  ReceiptIcon,
} from '@lucide/vue';
import type { VerificationStatus } from '@/types/domain';

export type StrategicLayerKey =
  | 'potensi_pad'
  | 'kantong_parkir'
  | 'aset_tanah'
  | 'objek_pajak'
  | 'zona_nilai_tanah'
  | 'potensi_bencana'
  | 'batas_wilayah';

export type BasemapStyle = 'osm' | 'topo' | 'satellite' | 'dark';

export interface GeoJsonGeometry {
  type: 'Point' | 'Polygon' | 'MultiPolygon' | 'LineString';
  coordinates: unknown;
}

export interface GisFeatureItem {
  id: string;
  layer: StrategicLayerKey;
  code: string | null;
  name: string;
  district: string | null;
  subdistrict: string | null;
  latitude: number | null;
  longitude: number | null;
  properties: Record<string, unknown>;
  data_updated_at: string | null;
  input_channel: string;
  geometry: GeoJsonGeometry | null;
}

export interface GisProgulPoint {
  id: string;
  flagship_program_id: string;
  program_code: string | null;
  program_name: string | null;
  agency: string | null;
  budget_ceiling: number;
  title: string;
  location_name: string | null;
  latitude: number;
  longitude: number;
  reported_progress_pct: number;
  verified_progress_pct: number;
  verification_gap_pct: number;
  verification_status: VerificationStatus;
  due_date: string | null;
}

export interface GisIssuePoint {
  id: string;
  source: 'sp4n_lapor' | 'social_media' | 'opd_channel';
  title: string;
  description: string;
  category: string;
  sentiment: 'positive' | 'neutral' | 'negative';
  status: string;
  district: string | null;
  agency: string | null;
  program_code: string | null;
  latitude: number;
  longitude: number;
  reported_at: string | null;
}

export interface GisEvidencePoint {
  id: string;
  evidenceable_type: string;
  evidenceable_id: string;
  category: string;
  title: string;
  verification_status: 'pending' | 'valid' | 'needs_clarification' | 'rejected';
  latitude: number;
  longitude: number;
  captured_at: string | null;
  geotag_check: {
    passed: boolean;
    detail?: {
      distance_meters?: number;
      max_radius_meters?: number;
      message?: string;
    };
  } | null;
}

export interface GisSpatialAnomaly {
  action_plan_id: string;
  flagship_program_id: string;
  program_code: string | null;
  title: string;
  agency: string | null;
  latitude: number;
  longitude: number;
  reported_progress_pct: number;
  verified_progress_pct: number;
  verification_status: VerificationStatus;
  nearby_negative_issues: number;
  nearby_issue_titles: string[];
}

export interface GisSummary {
  total_features: number;
  total_pad_potential_idr: number;
  total_pad_realized_idr: number;
  pad_gap_pct: number;
  progul_total: number;
  progul_verified: number;
  progul_attention: number;
  issues_total: number;
  issues_near_progul: number;
  evidence_geotagged: number;
  districts: string[];
  layer_counts: Record<string, number>;
  last_updated_at: string | null;
}

export interface DistrictBoundaryItem {
  district: string;
  geometry: GeoJsonGeometry | null;
}

export interface GisPayload {
  summary: GisSummary;
  layers: GisFeatureItem[];
  district_boundaries?: DistrictBoundaryItem[];
  progul_points: GisProgulPoint[];
  issue_points: GisIssuePoint[];
  evidence_points: GisEvidencePoint[];
  spatial_anomalies: GisSpatialAnomaly[];
}

export type GisSelection =
  | { kind: 'feature'; item: GisFeatureItem }
  | { kind: 'progul'; item: GisProgulPoint }
  | { kind: 'issue'; item: GisIssuePoint }
  | { kind: 'evidence'; item: GisEvidencePoint };

export interface LayerMetaItem {
  key: StrategicLayerKey;
  label: string;
  color: string;
  icon: Component;
}

export const LAYER_META: LayerMetaItem[] = [
  { key: 'potensi_pad', label: 'Potensi PAD', color: '#0ea5e9', icon: CoinsIcon },
  { key: 'kantong_parkir', label: 'Kantong Parkir', color: '#f59e0b', icon: CarIcon },
  { key: 'aset_tanah', label: 'Sebaran Aset Tanah', color: '#8b5cf6', icon: BuildingIcon },
  { key: 'objek_pajak', label: 'Objek Pajak', color: '#10b981', icon: ReceiptIcon },
  { key: 'zona_nilai_tanah', label: 'Zona Nilai Tanah (ZNT)', color: '#6366f1', icon: LandmarkIcon },
  { key: 'potensi_bencana', label: 'Potensi Bencana', color: '#ef4444', icon: AlertTriangleIcon },
  { key: 'batas_wilayah', label: 'Batas Wilayah Kecamatan', color: '#64748b', icon: MapPinIcon },
];

export const DISTRICT_COLORS: Record<string, string> = {
  'Bungus Teluk Kabung': '#0ea5e9',
  'Koto Tangah': '#10b981',
  Kuranji: '#8b5cf6',
  'Lubuk Begalung': '#f59e0b',
  'Lubuk Kilangan': '#ef4444',
  Nanggalo: '#ec4899',
  'Padang Barat': '#06b6d4',
  'Padang Selatan': '#f97316',
  'Padang Timur': '#6366f1',
  'Padang Utara': '#14b8a6',
  Pauh: '#84cc16',
};

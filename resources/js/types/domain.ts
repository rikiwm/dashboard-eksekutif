export type VerificationStatus =
  | 'verified_field'
  | 'verified_doc'
  | 'reported'
  | 'needs_clarification'
  | 'mismatch';

export type Severity = 'low' | 'medium' | 'high' | 'critical';

export interface ApiEnvelope<T> {
  success: boolean;
  data: T;
  meta?: Record<string, unknown>;
}

export interface AgencySummary {
  id: string;
  code: string;
  name: string;
  short_name: string;
  type?: string;
}

export interface AuthUser {
  id: number;
  name: string;
  email: string;
  agency: AgencySummary | null;
  roles: string[];
  permissions: string[];
}

export interface PolicyDocument {
  id: string;
  document_type: 'perwako' | 'sk' | 'juknis' | 'se';
  number: string;
  title: string;
  issued_date: string;
  effective_until: string | null;
  status: 'active' | 'expired' | 'revoked';
  summary: string | null;
  flagship_programs?: Array<{ id: string; code: string; name: string }>;
}

export interface EvidenceCheck {
  id: string;
  check_type: 'geotag' | 'timestamp' | 'duplicate' | 'completeness';
  passed: boolean;
  severity: 'info' | 'warning' | 'critical';
  detail: Record<string, unknown>;
}

export interface EvidenceItem {
  id: string;
  evidenceable_type: string;
  evidenceable_id: string;
  category: string;
  title: string;
  description: string | null;
  sha256_hash: string | null;
  latitude: number | null;
  longitude: number | null;
  captured_at: string | null;
  verification_status: 'pending' | 'valid' | 'needs_clarification' | 'rejected';
  review_note: string | null;
  media_url?: string | null;
  thumb_url?: string | null;
  uploader?: { id: number; name: string } | null;
  reviewer?: { id: number; name: string } | null;
  checks?: EvidenceCheck[];
  media?: Array<{ id: number; file_name: string; original_url?: string }>;
}

export interface ProgramActivation {
  id: string;
  flagship_program_id: string;
  agency_id: string | null;
  code: string;
  name: string;
  description: string | null;
  sort_order: number;
  is_active: boolean;
  action_plans_count?: number;
  agency?: AgencySummary | null;
  agencies?: Array<AgencySummary & { pivot?: { role?: string } }>;
}

export interface ActionPlan {
  id: string;
  flagship_program_id: string;
  program_activation_id?: string | null;
  agency_id?: string | null;
  sub_activity_id: string | null;
  title: string;
  description: string | null;
  is_physical: boolean;
  location_name: string | null;
  latitude: number | null;
  longitude: number | null;
  weight_pct: number;
  start_date: string;
  due_date: string;
  reported_progress_pct: number;
  verified_progress_pct: number;
  status: string;
  verification_status: VerificationStatus;
  last_reported_at: string | null;
  activation?: {
    id: string;
    code: string;
    name: string;
  } | null;
  agency?: AgencySummary | null;
  sub_activity?: {
    id: string;
    code: string;
    name: string;
    financial_pct: number;
    physical_pct: number;
    verified_physical_pct: number | null;
  } | null;
  sub_activities?: TaggedSubActivity[];
  evidences?: EvidenceItem[];
  field_visits?: Array<{
    id: string;
    result: string;
    verified_value: number | null;
    notes: string | null;
  }>;
}

export interface IndicatorTarget {
  id: string;
  program_indicator_id: string;
  fiscal_year: number;
  version: number;
  period: 'Q1' | 'Q2' | 'Q3' | 'Q4' | 'ANNUAL';
  target_value: number;
  is_locked: boolean;
  revision_reason: string | null;
}

export interface IndicatorAchievement {
  id: string;
  program_indicator_id: string;
  indicator_target_id: string;
  fiscal_year: number;
  period: string;
  reported_value: number;
  verified_value: number | null;
  reported_performance_pct: number;
  verified_performance_pct: number | null;
  survey_metadata: {
    survey_name?: string;
    institution?: string;
    sample_size?: number;
    survey_date?: string;
  } | null;
  approval_status: string;
  notes: string | null;
  target?: {
    id: string;
    version: number;
    period: string;
    target_value: number;
  } | null;
  submitter?: { id: number; name: string } | null;
  evidences?: EvidenceItem[];
  field_visits?: Array<{
    id: string;
    result: string;
    verified_value: number | null;
    notes: string | null;
  }>;
}

export interface ProgramIndicator {
  id: string;
  flagship_program_id: string;
  level: 'output' | 'outcome' | 'impact';
  code: string;
  name: string;
  operational_definition: string | null;
  measurement_method?: string | null;
  unit: string;
  direction: 'higher_better' | 'lower_better';
  aggregation_method: 'cumulative' | 'average' | 'last';
  targets?: IndicatorTarget[];
  achievements?: IndicatorAchievement[];
}

export interface LevelPerformanceBucket {
  count: number;
  reported_pct: number | null;
  verified_pct: number | null;
}

export interface ProgulLevelPerformance {
  output: LevelPerformanceBucket;
  outcome: LevelPerformanceBucket;
  impact: LevelPerformanceBucket;
}

export interface ProgulFundingSummary {
  funding_source: string;
  count: number;
  ceiling: number;
  realized: number;
}

export interface ProgulSipdBudget {
  linked_count: number;
  ceiling: number;
  realized: number;
  absorption_pct: number;
  by_funding_source?: ProgulFundingSummary[];
}

export interface ProgulPlanningCompliance {
  has_output: boolean;
  has_outcome: boolean;
  weight_total: number;
  has_policy: boolean;
}

export interface CrossConsistencyAlert {
  code: string;
  severity: 'warning' | 'destructive';
  message: string;
}

export interface SubActivityOption {
  id: string;
  agency_id: string;
  code: string;
  name: string;
  budget_ceiling?: number;
  budget_realized?: number;
  financial_pct: number;
  physical_pct: number;
  agency?: { id: string; short_name: string } | null;
}

export interface TaggedSubActivity {
  id: string;
  agency_id: string;
  code: string;
  name: string;
  budget_ceiling: number;
  budget_realized: number;
  financial_pct: number;
  physical_pct: number;
  agency?: { id: string; short_name: string } | null;
  pivot?: {
    funding_source: string;
    allocated_budget: number | null;
    notes: string | null;
  };
}

export interface FlagshipProgram {
  id: string;
  code: string;
  fiscal_year: number;
  start_year?: number;
  end_year?: number;
  sort_order?: number;
  name: string;
  description: string | null;
  lead_agency_id: string;
  status: 'draft' | 'submitted' | 'active' | 'suspended' | 'completed';
  budget_ceiling: number;
  reported_progress_pct: number;
  verified_progress_pct: number;
  verification_gap?: number;
  rag_status?: 'green' | 'amber' | 'red';
  confidence_score: number;
  verification_status: VerificationStatus;
  activated_at: string | null;
  is_public_published: boolean;
  lead_agency?: AgencySummary;
  agencies?: Array<AgencySummary & { pivot?: { role?: string } }>;
  all_agencies?: AgencySummary[];
  pic_position?: {
    id: string;
    title: string;
    active_official?: { id: string; name: string } | null;
  } | null;
  policies?: PolicyDocument[];
  activations_count?: number;
  action_plans_count?: number;
  indicators_count?: number;
  activations?: ProgramActivation[];
  action_plans?: ActionPlan[];
  indicators?: ProgramIndicator[];
  public_issues?: PublicIssue[];
  findings?: FindingItem[];
  level_performance?: ProgulLevelPerformance;
  sipd_budget?: ProgulSipdBudget;
  planning_compliance?: ProgulPlanningCompliance;
  cross_consistency_checks?: CrossConsistencyAlert[];
  available_sub_activities?: SubActivityOption[];
}

export interface PublicIssue {
  id: string;
  source: 'sp4n_lapor' | 'social_media' | 'opd_channel';
  external_ref: string | null;
  title: string;
  description: string;
  category: string;
  sentiment: 'positive' | 'neutral' | 'negative';
  district: string | null;
  status: 'open' | 'in_progress' | 'resolved' | 'reopened';
  reported_at: string;
  sla_due_at: string | null;
  agency?: { id: string; short_name: string } | null;
  flagship_program?: { id: string; code: string; name: string } | null;
  public_service?: { id: string; name: string } | null;
}

export interface VerificationCycle {
  id: string;
  fiscal_year: number;
  period: string;
  input_deadline: string;
  desk_review_deadline: string;
  field_visit_deadline: string;
  quota_progul: number;
  quota_opd_activity: number;
  quota_public_service: number;
  risk_ratio_pct: number;
  status: string;
  field_visits_count?: number;
}

export interface FieldVisit {
  id: string;
  visit_mode: 'quarterly' | 'dynamic';
  target_type: 'action_plan' | 'indicator_achievement' | 'sub_activity' | 'public_service';
  target_id: string;
  selection_reason: string;
  risk_score: number;
  scheduled_date: string | null;
  visited_at: string | null;
  geofence_valid: boolean | null;
  result: 'pending' | 'sesuai' | 'sebagian' | 'tidak_sesuai';
  verified_value: number | null;
  notes: string | null;
  verifier?: { id: number; name: string } | null;
  requester?: { id: number; name: string } | null;
  target?: { id: string; title?: string; name?: string } | null;
}

export interface RuleDefinition {
  id: string;
  code: string;
  module: string;
  name: string;
  description: string;
  severity: Severity;
  is_active: boolean;
  is_shadow_mode: boolean;
  thresholds: Record<string, unknown>;
  recommendation_template: string;
  findings_count?: number;
}

export interface FindingItem {
  id: string;
  severity: Severity;
  status: 'open' | 'clarified' | 'validated' | 'escalated' | 'closed' | 'shadow';
  title: string;
  recommendation: string;
  impact_score: number;
  due_at: string | null;
  rule_definition?: { id: string; code: string; name: string; module: string } | null;
  agency?: { id: string; short_name: string } | null;
  responses?: Array<{
    id: string;
    action_type: string;
    message: string;
    created_at: string;
    user?: { id: number; name: string };
  }>;
}

export interface DashboardSummary {
  fiscal_year: number;
  generated_at?: string;
  city_kpis: {
    total_progul: number;
    active_progul: number;
    avg_reported_progress_pct: number;
    avg_verified_progress_pct: number;
    verification_gap_pct: number;
    apbd_budget_ceiling: number;
    apbd_budget_realized: number;
    apbd_absorption_pct: number;
    city_confidence_score: number;
    open_findings_critical: number;
    open_findings_high: number;
    open_findings_total: number;
    services_total: number;
  };
  progul_comparison: Array<{
    id: string;
    code: string;
    name: string;
    agency: string | null;
    status: string;
    reported_progress_pct: number;
    verified_progress_pct: number;
    verification_gap_pct: number;
    confidence_score: number;
    verification_status: VerificationStatus;
    budget_ceiling: number;
  }>;
  attention_findings: Array<{
    id: string;
    rule_code: string | null;
    module: string | null;
    agency: string | null;
    severity: Severity;
    status: string;
    title: string;
    recommendation: string;
    impact_score: number;
    due_at: string | null;
  }>;
  agency_ranking: Array<{
    id: string;
    code: string;
    name: string;
    short_name: string;
    progul_count: number;
    budget_ceiling: number;
    budget_realized: number;
    financial_pct: number;
    physical_pct: number;
    verified_physical_pct: number | null;
    services_count: number;
  }>;
  public_issues_summary: {
    by_source: { sp4n_lapor: number; social_media: number; opd_channel: number };
    by_status: { open: number; in_progress: number; resolved: number; reopened: number };
  };
  gis_pad_summary: Array<{
    id: string;
    name: string;
    district: string | null;
    potential_idr: number;
    realized_idr: number;
    latitude: number | null;
    longitude: number | null;
  }>;
  map_points?: Array<{
    kind: 'progul' | 'pad' | 'issue';
    label: string;
    lat: number;
    lng: number;
  }>;
  field_visit_stats: {
    total: number;
    completed: number;
    sesuai: number;
    sebagian: number;
    tidak_sesuai: number;
    dynamic_count: number;
  };
  data_freshness: Array<{
    id: string;
    code: string;
    name: string;
    module: string;
    active_channel: string;
    freshness_sla_hours: number;
    last_synced_at: string | null;
    is_stale: boolean;
  }>;
}

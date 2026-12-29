export interface AgencyRef {
    id: string;
    code: string;
    name: string;
    short_name: string;
    type?: string;
}

export interface FieldVisitBrief {
    id: string;
    visit_mode: 'quarterly' | 'dynamic';
    result: 'pending' | 'sesuai' | 'sebagian' | 'tidak_sesuai';
    verified_value: number | null;
    scheduled_date: string | null;
    completed_at: string | null;
    notes: string | null;
    verifier?: {
        id: string;
        name: string;
    } | null;
}

export interface FieldVisitSummary {
    total: number;
    sesuai: number;
    sebagian: number;
    tidak_sesuai: number;
    pending: number;
}

export interface LinkedActionPlanRef {
    id: string;
    flagship_program_id: string;
    sub_activity_id: string | null;
    title: string;
    reported_progress_pct: number;
    verified_progress_pct: number | null;
    flagship_program?: {
        id: string;
        code: string;
        name: string;
    } | null;
}

export interface AgencyFindingBrief {
    id: string;
    title: string;
    severity: 'low' | 'medium' | 'high' | 'critical';
    status: 'open' | 'acknowledged' | 'in_progress' | 'resolved' | 'escalated';
    recommendation: string | null;
    created_at: string;
    rule_definition?: {
        id: string;
        code: string;
        name: string;
        module: string;
    } | null;
    agency?: {
        id: string;
        short_name: string;
    } | null;
}

export interface SubActivityItem {
    id: string;
    activity_id: string;
    agency_id: string;
    code: string;
    name: string;
    budget_ceiling: number;
    budget_realized: number;
    financial_pct: number;
    physical_pct: number;
    verified_physical_pct: number | null;
    planned_pct: number;
    verification_status: string;
    input_channel: string;
    external_ref: string | null;
    fin_phys_gap: number;
    is_fin_phys_anomaly: boolean;
    plan_deviation: number;
    comparison_mode: 'progul_linked' | 'scurve';
    linked_progul_verified_pct: number | null;
    curve_lag_pct: number;
    is_curve_lag_anomaly: boolean;
    nomenclature?: {
        id: string;
        code: string;
        name: string;
        performance_desc: string | null;
        indicator_name: string | null;
        unit: string | null;
    } | null;
    agency?: AgencyRef | null;
    activity?: {
        id: string;
        agency_program_id: string;
        code: string;
        name: string;
        agency_program?: {
            id: string;
            code: string;
            name: string;
        } | null;
    } | null;
    linked_action_plans?: LinkedActionPlanRef[];
    field_visits?: FieldVisitBrief[];
}

export interface PublicServiceItem {
    id: string;
    agency_id: string;
    code: string;
    name: string;
    sla_minutes: number;
    avg_completion_minutes: number;
    monthly_volume: number;
    complaint_count: number;
    satisfaction_score: number | null;
    verified_sla_minutes: number | null;
    verification_status: string;
    input_channel: string;
    public_issues_count?: number;
    effective_sla_minutes: number;
    sla_breached: boolean;
    sla_gap_minutes: number;
    agency?: AgencyRef | null;
    field_visits?: FieldVisitBrief[];
}

export interface AgencyIndicatorItem {
    id: string;
    agency_id: string;
    sub_activity_id: string | null;
    fiscal_year: number;
    code: string;
    name: string;
    unit: string;
    target_value: number;
    realized_value: number;
    achievement_pct: number;
    input_channel: string;
    external_ref: string | null;
    is_r_opd_03_anomaly: boolean;
    agency?: AgencyRef | null;
    sub_activity?: {
        id: string;
        code: string;
        name: string;
        verification_status: string;
        physical_pct: number;
        verified_physical_pct: number | null;
    } | null;
}

export interface SCurvePoint {
    period: string;
    planned_pct: number;
    financial_pct: number;
    physical_pct: number;
    verified_physical_pct: number;
}

export interface AgencyScorecard {
    rank: number;
    agency_id: string;
    code: string;
    name: string;
    short_name: string;
    type: string;
    has_activity: boolean;
    sub_activities_count: number;
    total_budget_ceiling: number;
    total_budget_realized: number;
    financial_pct: number;
    avg_physical_pct: number;
    avg_verified_physical_pct: number | null;
    avg_planned_pct: number;
    fin_phys_gap: number;
    fin_phys_anomaly_count: number;
    services_count: number;
    sla_compliant_count: number;
    sla_breached_count: number;
    avg_satisfaction_score: number | null;
    ekinerja_count: number;
    ekinerja_avg_pct: number | null;
    r_opd_03_count: number;
    open_findings_count: number;
    verified_samples_count: number;
    field_visit_summary: FieldVisitSummary;
    confidence_score: number;
    composite_score: number;
}

export interface AgencyPerformanceSummary {
    total_agencies: number;
    total_sub_activities: number;
    total_budget_ceiling: number;
    total_budget_realized: number;
    overall_financial_pct: number;
    avg_physical_pct: number;
    avg_verified_physical_pct: number | null;
    avg_planned_pct: number;
    fin_phys_anomaly_count: number;
    r_opd_01_count: number;
    total_ekinerja_indicators: number;
    avg_ekinerja_pct: number | null;
    r_opd_03_count: number;
    total_services: number;
    sla_compliant_count: number;
    sla_breached_count: number;
    avg_satisfaction_score: number | null;
    verified_samples_count: number;
    total_sampleable_count: number;
    open_findings_count: number;
    avg_confidence_score: number | null;
}

export interface AgencyPerformancePayload {
    summary: AgencyPerformanceSummary;
    agencies: AgencyRef[];
    agency_scorecards: AgencyScorecard[];
    sub_activities: SubActivityItem[];
    public_services: PublicServiceItem[];
    agency_indicators: AgencyIndicatorItem[];
    s_curve: SCurvePoint[];
    findings: AgencyFindingBrief[];
}

export type InspectorSelection =
    | { kind: 'sub_activity'; item: SubActivityItem }
    | { kind: 'public_service'; item: PublicServiceItem }
    | null;

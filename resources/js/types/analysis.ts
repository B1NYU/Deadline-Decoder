export type RequirementKind = 'requirement' | 'deliverable' | 'constraint';

export type RequirementStatus = 'not_started' | 'in_progress' | 'completed';

export type DataOrigin = 'document' | 'user' | 'ai_suggestion';

export type AnalysisStatus = 'pending' | 'running' | 'succeeded' | 'failed';

export type RequirementItem = {
    id: number;
    description: string;
    kind: RequirementKind;
    status: RequirementStatus;
    origin: DataOrigin;
    document_id: number | null;
    document_chunk_id: number | null;
    source_page: number | null;
    source_section: string | null;
    evidence_quote: string | null;
    evidence_verified: boolean;
    confidence: 'high' | 'medium' | 'low' | null;
};

export type DeadlineItem = {
    id: number;
    label: string;
    date_text: string | null;
    due_date: string | null;
    is_ambiguous: boolean;
    origin: DataOrigin;
    document_id: number | null;
    document_chunk_id: number | null;
    source_page: number | null;
    evidence_quote: string | null;
    evidence_verified: boolean;
};

export type AnalysisRunItem = {
    id: number;
    status: AnalysisStatus;
    error_message: string | null;
    suggested_title: string | null;
    summary: string | null;
    uncertainties: string[];
    warnings_count: number;
    model: string | null;
    prompt_version: string;
    input_tokens: number;
    output_tokens: number;
    thinking_tokens: number;
    latency_ms: number;
    repair_attempts: number;
    created_at: string | null;
};

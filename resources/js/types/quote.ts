export type QuoteOption = { value: string; label: string };

export type QuoteExpiry = 'expired' | 'expiring' | null;

export type QuoteSummary = {
    id: number;
    project_id: number;
    title: string;
    status: string;
    status_label: string;
    requested_on: string | null;
    amount: string | null;
    currency: string | null;
    version: number | null;
    received_on: string | null;
    expires_on: string | null;
    expiry: QuoteExpiry;
    contractor: { id: number; name: string; archived: boolean };
    project: { id: number; title: string; archived: boolean };
};

export type QuoteEstimateItem = {
    id: number;
    description: string | null;
    quantity: string | null;
    unit_cost: string | null;
    amount: string | null;
    amount_calculated: boolean;
};

export type QuoteItemTotals = {
    sum: string | null;
    difference: string | null;
    sum_exceeds_total: boolean;
    lines_without_amount: number;
};

/** Whether an estimate covers a standard cost; Unknown is never treated as included. */
export type QuoteCoverage = {
    cost: QuoteCoverageCost;
    label: string;
    value: string;
    value_label: string;
};

export type QuoteCoverageCost = 'materials' | 'permits' | 'disposal';

export type QuoteEstimate = {
    id: number;
    version: number;
    current: boolean;
    amount: string;
    currency: string;
    received_on: string;
    expires_on: string | null;
    estimated_duration: string | null;
    estimated_start_on: string | null;
    deposit_terms: string | null;
    payment_terms: string | null;
    warranty: string | null;
    scope: string | null;
    exclusions: string | null;
    coverage: QuoteCoverage[];
    recorded_at: string | null;
    items: QuoteEstimateItem[];
    item_totals: QuoteItemTotals | null;
};

export type QuoteVersionSummary = Pick<
    QuoteEstimate,
    | 'id'
    | 'version'
    | 'current'
    | 'amount'
    | 'currency'
    | 'received_on'
    | 'expires_on'
    | 'recorded_at'
>;

export type QuoteDetail = QuoteSummary & {
    notes: string | null;
    estimate: QuoteEstimate | null;
    versions: QuoteVersionSummary[];
};

export type QuoteEstimateFields = {
    amount: string;
    currency: string;
    received_on: string;
    expires_on: string;
    estimated_duration: string;
    estimated_start_on: string;
    deposit_terms: string;
    payment_terms: string;
    warranty: string;
    scope: string;
    exclusions: string;
    materials: string;
    permits: string;
    disposal: string;
    lines: QuoteLineInput[];
};

/** One editable itemized line; blank values are optional. */
export type QuoteLineInput = {
    description: string;
    quantity: string;
    unit_cost: string;
    amount: string;
};

export type QuoteFilterKey =
    | 'search'
    | 'status'
    | 'contractor'
    | 'project'
    | 'sort';

export type QuoteListData = {
    quotes: {
        data: QuoteSummary[];
        total: number;
        current_page: number;
        last_page: number;
        next_page_url: string | null;
        prev_page_url: string | null;
    };
    filters: Record<QuoteFilterKey, string>;
    statuses: QuoteOption[];
    contractors: QuoteOption[];
    projects: QuoteOption[];
};

export type RelatedProject = {
    id: number;
    title: string;
    status_label: string;
    archived: boolean;
    quote_count: number;
};

export type ContractorRelated = {
    quote_count: number;
    quotes: QuoteSummary[];
    projects: RelatedProject[];
};

export type CommitmentQuote = { id: number; title: string; contractor: string };

export type CommitmentVersion = {
    id: number;
    version: number;
    amount: string;
    currency: string;
};

/** A work package's current commitment: its latest acceptance. */
export type Commitment = {
    acceptance_id: number;
    accepted_at: string;
    quote: CommitmentQuote;
    version: CommitmentVersion;
};

export type WorkPackageSummary = {
    id: number;
    name: string;
    commitment: Commitment | null;
};

/** One recorded acceptance of a specific quote version, kept after replacement. */
export type AcceptanceEntry = {
    id: number;
    accepted_at: string;
    current: boolean;
    replaced_at: string | null;
    work_package: { id: number; name: string };
    quote: CommitmentQuote;
    version: CommitmentVersion;
};

export type CommitmentTotal = {
    currency: string;
    amount: string;
    packages: number;
};

export type ProjectCommitments = {
    totals: CommitmentTotal[];
    packages: WorkPackageSummary[];
    acceptances: AcceptanceEntry[];
};

export type QuoteAcceptances = {
    packages: WorkPackageSummary[];
    acceptances: AcceptanceEntry[];
    expired: boolean;
};

export type ComparisonOption = {
    quote: {
        id: number;
        title: string;
        status_label: string;
        contractor: string;
    };
    versions: {
        id: number;
        version: number;
        current: boolean;
        amount: string;
        currency: string;
        received_on: string;
    }[];
};

export type ComparisonCriterionType = 'text' | 'coverage';

/** A project-specific question asked of every contractor, in display order. */
export type ComparisonCriterion = {
    id: number;
    label: string;
    type: ComparisonCriterionType;
    type_label: string;
};

/** One version's answer to a criterion; an unset value reads Unknown. */
export type ComparisonAnswer = {
    criterion_id: number;
    value: string | null;
    label: string;
};

export type ComparisonCriterionLimits = {
    label: number;
    text: number;
    count: number;
};

/** One selected version, shown as a column of the comparison. */
export type ComparisonColumn = Pick<
    QuoteEstimate,
    | 'id'
    | 'version'
    | 'current'
    | 'amount'
    | 'currency'
    | 'received_on'
    | 'expires_on'
    | 'estimated_duration'
    | 'estimated_start_on'
    | 'deposit_terms'
    | 'payment_terms'
    | 'warranty'
    | 'scope'
    | 'exclusions'
    | 'coverage'
> & {
    lowest: boolean;
    criteria: ComparisonAnswer[];
    quote: {
        id: number;
        title: string;
        status_label: string;
        notes: string | null;
    };
    contractor: string;
};

export type QuoteComparison = {
    currency: string;
    columns: ComparisonColumn[];
};

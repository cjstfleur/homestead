export type ContractorSummary = {
    id: number;
    business_name: string;
    contact_name: string | null;
    trade: string | null;
    archived_at: string | null;
};

export type ContractorDetail = ContractorSummary & {
    phone: string | null;
    email: string | null;
    website: string | null;
    notes: string | null;
    rating: number | null;
    license_details: string | null;
    license_verified_on: string | null;
    insurance_details: string | null;
    insurance_verified_on: string | null;
};

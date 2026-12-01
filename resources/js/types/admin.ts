import type { PaymentStatus, ReportReason } from '@/types/discovery';

export type AdminStats = {
    total_users: number;
    active_users: number;
    suspended_users: number;
    opted_in_users: number;
    photos_processed: number;
    photos_failed: number;
    photos_in_progress: number;
    matches: number;
    unlocks: number;
    revenue: string[];
    payment_failures: number;
    refunds: number;
    open_reports: number;
    reported_accounts: number;
};

export type UserStatus = 'active' | 'suspended';

export type UserRole = 'user' | 'administrator';

export type PhotoStatus =
    | 'pending'
    | 'processing'
    | 'processed'
    | 'rejected'
    | 'failed';

export type ReportStatus = 'open' | 'reviewing' | 'resolved' | 'dismissed';

export type ReportType = 'profile' | 'message';

export type UnlockStatus = 'active' | 'revoked' | 'refunded';

export type AdminUserRow = {
    id: string;
    name: string;
    email: string;
    username: string | null;
    country: string | null;
    role: UserRole;
    status: UserStatus;
    email_verified: boolean;
    photos_count: number;
    unlocks_count: number;
    last_active_at: string | null;
    created_at: string | null;
};

export type AdminPhotoStatus = {
    id: string;
    status: PhotoStatus;
    failure_code: string | null;
    created_at: string | null;
};

export type AdminUserDetail = AdminUserRow & {
    suspension_reason: string | null;
    suspended_at: string | null;
    has_biometric_consent: boolean;
    payments_count: number;
    photo_statuses: AdminPhotoStatus[];
    reports_received: number;
};

export type AdminUserFilters = {
    search: string;
    status: UserStatus | '';
};

export type AdminPerson = {
    id: string;
    name: string;
    email: string;
};

export type AdminPersonName = {
    id: string;
    name: string;
};

export type AdminReport = {
    id: string;
    type: ReportType;
    reason: ReportReason;
    details: string | null;
    status: ReportStatus;
    reporter: AdminPerson | null;
    reported_user: AdminPerson & { status: UserStatus };
    message_body: string | null;
    resolution_note: string | null;
    created_at: string | null;
    resolved_at: string | null;
};

export type AdminReportFilters = {
    status: ReportStatus | '';
    type: ReportType | '';
};

export type AdminPayment = {
    id: string;
    buyer: AdminPerson | null;
    target: AdminPersonName | null;
    provider: string;
    provider_reference: string | null;
    amount: string;
    status: PaymentStatus;
    failure_reason: string | null;
    refund_reason: string | null;
    created_at: string | null;
    paid_at: string | null;
    refunded_at: string | null;
    can_refund: boolean;
};

export type AdminPaymentFilters = {
    status: PaymentStatus | '';
};

export type AdminUnlock = {
    id: string;
    buyer: AdminPerson;
    target: AdminPersonName;
    payment_id: string | null;
    amount: string;
    status: UnlockStatus;
    created_at: string | null;
    revoked_at: string | null;
};

export type AdminProcessingJob = {
    photo_id: string;
    user: AdminPerson;
    status: PhotoStatus;
    failure_code: string | null;
    attempts: number;
    uploaded_at: string | null;
    processed_at: string | null;
    can_retry: boolean;
};

export type AdminProcessingFilters = {
    status: PhotoStatus | '';
};

export type AdminFailedJob = {
    uuid: string;
    queue: string;
    job: string;
    error: string;
    failed_at: string;
};

export type AdminSettings = {
    unlock_price_minor: number;
    unlock_currency: string;
    supported_currencies: string[];
    terms_version: string;
    privacy_version: string;
    consent_policy_version: string;
};

/**
 * Shapes of the member-facing discovery, unlock, payment and messaging props.
 * They mirror what the controllers pass to Inertia; the server never sends
 * locked data, so anything absent here simply is not available to the viewer.
 */

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
    next_page_url: string | null;
    prev_page_url: string | null;
};

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type SimilarityLevel = 'very_similar' | 'similar' | 'moderate';

export type Similarity = {
    level: SimilarityLevel;
    label: string;
};

export type MatchCard = {
    user_id: string;
    label: string;
    photo_url: string | null;
    similarity: Similarity;
    country: string | null;
    city: string | null;
    age: number | null;
    profile_completion: number;
    is_unlocked: boolean;
    is_viewed: boolean;
};

export type ContactMethod =
    | 'email'
    | 'phone'
    | 'instagram'
    | 'telegram'
    | 'other';

export type ProfileContact = {
    method: ContactMethod;
    value: string;
};

/**
 * Only the fields the owner allows at the viewer's access level are present.
 */
export type ProfileFields = {
    display_name?: string;
    age?: number;
    gender?: string;
    country?: string;
    city?: string;
    bio?: string;
    interests?: string[];
    languages?: string[];
    contact?: ProfileContact;
};

export type ProfileDetails = {
    user_id: string;
    label: string;
    photo_url: string | null;
    similarity: Similarity | null;
    fields: ProfileFields;
    locked_fields: string[];
    profile_completion: number;
    is_unlocked: boolean;
    accepts_messages: boolean;
};

export type MatchSort = 'similarity' | 'newest';

export type MatchFilters = {
    country: string | null;
    min_age: number | null;
    max_age: number | null;
    hide_viewed: boolean;
    sort: MatchSort;
};

export type CountryOption = {
    code: string;
    name: string;
};

export type MatchSummary = {
    count: number;
    countries: CountryOption[];
};

export type MatchState = {
    is_searchable: boolean;
    has_consent: boolean;
    is_discoverable: boolean;
    has_photos: boolean;
};

export type UnlockPrice = {
    amount_minor: number;
    currency: string;
    formatted: string;
};

export type UnlockedProfile = {
    unlocked_at: string | null;
    profile: ProfileDetails;
};

export type PaymentStatus =
    | 'pending'
    | 'processing'
    | 'succeeded'
    | 'failed'
    | 'refunded';

export type PaymentSummary = {
    id: string;
    status: PaymentStatus;
    amount: string;
    provider: string;
    failure_reason: string | null;
    target_user_id: string | null;
    created_at: string | null;
    paid_at: string | null;
    refunded_at: string | null;
};

export type SandboxPayment = {
    id: string;
    amount: string;
};

export type ReportReason =
    | 'fake_profile'
    | 'harassment'
    | 'spam'
    | 'inappropriate_content'
    | 'impersonation'
    | 'underage'
    | 'other';

export type ConversationParticipant = {
    user_id: string | null;
    label: string;
};

export type ConversationPreview = {
    preview: string;
    is_mine: boolean;
    sent_at: string;
};

export type ConversationSummary = {
    id: string;
    other: ConversationParticipant;
    last_message: ConversationPreview | null;
    unread_count: number;
};

export type ChatMessage = {
    id: string;
    body: string;
    is_mine: boolean;
    sent_at: string;
};

export type ActiveConversation = {
    id: string;
    other: ConversationParticipant;
    can_send: boolean;
    messages: ChatMessage[];
    other_last_read_at: string | null;
};

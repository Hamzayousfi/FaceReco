/**
 * Page prop types for the account area: dashboard, discovery profile,
 * privacy, consent and photos. Shapes mirror the controllers exactly.
 */

export type SelectOption = {
    value: string;
    label: string;
};

export type CountryOption = {
    code: string;
    name: string;
};

export type VisibilityFieldOption = {
    key: string;
    label: string;
};

/** App\Enums\FieldVisibility */
export type FieldVisibility = 'public' | 'unlocked' | 'hidden';

/** App\Enums\PhotoVisibility */
export type PhotoVisibility = 'matches' | 'unlocked' | 'private';

/** App\Enums\ContactMethod */
export type ContactMethod =
    | 'in_app'
    | 'email'
    | 'phone'
    | 'instagram'
    | 'telegram'
    | 'other';

/** App\Enums\PhotoStatus */
export type PhotoStatus =
    | 'pending'
    | 'processing'
    | 'processed'
    | 'rejected'
    | 'failed';

export type FieldVisibilityMap = Record<string, FieldVisibility>;

/** DashboardController */
export type DashboardOnboarding = {
    email_verified: boolean;
    profile_complete: boolean;
    consent_granted: boolean;
    has_matching_photo: boolean;
    latest_photo_status: PhotoStatus | null;
};

export type DashboardStats = {
    matches: number;
    unlocked: number;
    unread_messages: number;
};

export type DashboardPageProps = {
    onboarding: DashboardOnboarding;
    stats: DashboardStats;
    unlock_price: string;
};

/** DiscoveryProfileController@setup / @edit */
export type DiscoveryProfile = {
    display_name: string;
    username: string;
    date_of_birth: string | null;
    gender: string | null;
    country: string | null;
    city: string | null;
    bio: string | null;
    interests: string[];
    languages: string[];
    contact_method: ContactMethod | null;
    contact_value: string | null;
    accepts_messages: boolean;
    photo_visibility: PhotoVisibility;
    field_visibility: FieldVisibilityMap;
};

export type DiscoveryProfileOptions = {
    countries: CountryOption[];
    contact_methods: SelectOption[];
    visibility_fields: VisibilityFieldOption[];
    field_visibility_options: SelectOption[];
    photo_visibility_options: SelectOption[];
};

export type DiscoveryProfilePageProps = {
    profile: DiscoveryProfile;
    options: DiscoveryProfileOptions;
};

/** The payload validated by DiscoveryProfileRequest. */
export type DiscoveryProfileFormData = {
    display_name: string;
    username: string;
    date_of_birth: string;
    gender: string;
    country: string;
    city: string;
    bio: string;
    interests: string[];
    languages: string[];
    contact_method: ContactMethod | null;
    contact_value: string;
    accepts_messages: boolean;
    photo_visibility: PhotoVisibility;
    field_visibility: FieldVisibilityMap;
};

/** Settings\PrivacyController */
export type PrivacySettings = {
    is_discoverable: boolean;
    hide_viewed: boolean;
    accepts_messages: boolean;
    photo_visibility: PhotoVisibility | null;
    field_visibility: FieldVisibilityMap;
};

export type PrivacyOptions = Pick<
    DiscoveryProfileOptions,
    | 'visibility_fields'
    | 'field_visibility_options'
    | 'photo_visibility_options'
>;

export type BlockedUser = {
    user_id: string;
    label: string;
    blocked_at: string | null;
};

export type PrivacyPageProps = {
    settings: PrivacySettings;
    options: PrivacyOptions;
    blocked_users: BlockedUser[];
};

/** The payload validated by PrivacySettingsRequest. */
export type PrivacyFormData = {
    is_discoverable: boolean;
    hide_viewed: boolean;
    accepts_messages: boolean;
    photo_visibility: PhotoVisibility;
    field_visibility: FieldVisibilityMap;
};

/** ConsentController@show */
export type ConsentState = {
    granted: boolean;
    granted_at: string | null;
    policy_version: string | null;
    current_policy_version: string;
    last_withdrawn_at: string | null;
    biometric_data_deleted_at: string | null;
};

export type ConsentPageProps = {
    consent: ConsentState;
    has_photos: boolean;
};

/** PhotoController@index */
export type MemberPhoto = {
    id: string;
    url: string | null;
    status: PhotoStatus;
    failure_message: string | null;
    is_primary: boolean;
    created_at: string | null;
};

export type PhotoLimits = {
    max_photos: number;
    max_kilobytes: number;
    min_dimension: number;
};

export type PhotosPageProps = {
    photos: MemberPhoto[];
    consent_granted: boolean;
    limits: PhotoLimits;
};

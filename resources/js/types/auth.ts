/**
 * The authenticated member as shared by HandleInertiaRequests.
 * `id` is a UUID string.
 */
export type User = {
    id: string;
    name: string;
    email: string;
    email_verified_at: string | null;
    is_admin: boolean;
    created_at: string;
    updated_at: string;
};

/**
 * `user` is null on public pages (landing page, legal pages) when signed out.
 */
export type Auth = {
    user: User | null;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};

import type { InertiaForm } from '@inertiajs/vue3';
import { useForm } from '@inertiajs/vue3';
import type { InjectionKey } from 'vue';
import { inject, provide } from 'vue';
import type {
    DiscoveryProfile,
    DiscoveryProfileFormData,
    DiscoveryProfileOptions,
} from '@/types/account';

export type DiscoveryProfileForm = InertiaForm<DiscoveryProfileFormData>;

type DiscoveryProfileFormContext = {
    form: DiscoveryProfileForm;
    options: DiscoveryProfileOptions;
};

const contextKey: InjectionKey<DiscoveryProfileFormContext> = Symbol(
    'discovery-profile-form',
);

export const INTERESTS_LIMIT = 12;
export const LANGUAGES_LIMIT = 8;
export const TAG_MAX_LENGTH = 30;
export const BIO_MAX_LENGTH = 500;

/**
 * Which wizard step owns each field of DiscoveryProfileRequest. Server
 * validation errors are routed to a step with this map.
 */
export const PROFILE_STEP_FIELDS = [
    ['display_name', 'username', 'date_of_birth', 'gender', 'country', 'city'],
    ['bio', 'interests', 'languages'],
    [
        'contact_method',
        'contact_value',
        'accepts_messages',
        'photo_visibility',
        'field_visibility',
    ],
] as const satisfies ReadonlyArray<
    ReadonlyArray<keyof DiscoveryProfileFormData>
>;

/**
 * Create the single form holding every discovery-profile field and make it
 * available to the field-group components under `components/profile`.
 */
export function provideDiscoveryProfileForm(
    profile: DiscoveryProfile,
    options: DiscoveryProfileOptions,
): DiscoveryProfileForm {
    const form = useForm<DiscoveryProfileFormData>({
        display_name: profile.display_name ?? '',
        username: profile.username ?? '',
        date_of_birth: profile.date_of_birth ?? '',
        gender: profile.gender ?? '',
        country: profile.country ?? '',
        city: profile.city ?? '',
        bio: profile.bio ?? '',
        interests: [...(profile.interests ?? [])],
        languages: [...(profile.languages ?? [])],
        contact_method: profile.contact_method,
        contact_value: profile.contact_value ?? '',
        accepts_messages: profile.accepts_messages,
        photo_visibility: profile.photo_visibility,
        field_visibility: { ...profile.field_visibility },
    });

    provide(contextKey, { form, options });

    return form;
}

export function useDiscoveryProfileFormContext(): DiscoveryProfileFormContext {
    const context = inject(contextKey);

    if (!context) {
        throw new Error(
            'Discovery profile fields must be rendered inside a page that calls provideDiscoveryProfileForm().',
        );
    }

    return context;
}

/**
 * Whether the chosen contact method needs a value (an address, handle, …).
 */
export function contactMethodNeedsValue(
    method: DiscoveryProfileFormData['contact_method'],
): boolean {
    return method !== null && method !== 'in_app';
}

/**
 * Read an error by its exact key, including nested keys such as
 * `interests.2` or `field_visibility.age` that Laravel reports for arrays.
 */
export function errorFor(
    errors: Partial<Record<string, string>>,
    key: string,
): string | undefined {
    return errors[key];
}

/**
 * The first error for a field or any of its nested keys.
 */
export function firstErrorFor(
    errors: Partial<Record<string, string>>,
    field: string,
): string | undefined {
    if (errors[field]) {
        return errors[field];
    }

    const nestedKey = Object.keys(errors).find((key) =>
        key.startsWith(`${field}.`),
    );

    return nestedKey ? errors[nestedKey] : undefined;
}

/**
 * Index of the first wizard step containing a validation error, or null.
 */
export function firstStepWithError(
    errors: Partial<Record<string, string>>,
): number | null {
    const keys = Object.keys(errors);

    const index = PROFILE_STEP_FIELDS.findIndex((fields) =>
        fields.some((field) =>
            keys.some((key) => key === field || key.startsWith(`${field}.`)),
        ),
    );

    return index === -1 ? null : index;
}

export function stepHasError(
    errors: Partial<Record<string, string>>,
    step: number,
): boolean {
    const fields: ReadonlyArray<string> | undefined = PROFILE_STEP_FIELDS[step];

    if (!fields) {
        return false;
    }

    return Object.keys(errors).some((key) =>
        fields.some((field) => key === field || key.startsWith(`${field}.`)),
    );
}

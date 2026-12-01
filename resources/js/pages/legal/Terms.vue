<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import LegalDocument from '@/components/legal/LegalDocument.vue';
import type { LegalSectionLink } from '@/components/legal/LegalDocument.vue';
import LegalSection from '@/components/legal/LegalSection.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { privacy } from '@/routes/legal';

defineOptions({
    layout: PublicLayout,
});

const sections: LegalSectionLink[] = [
    { id: 'about', title: 'About FaceMatch' },
    { id: 'eligibility', title: 'Who may use FaceMatch' },
    { id: 'account', title: 'Your account' },
    { id: 'consent', title: 'Biometric consent' },
    { id: 'photos', title: 'Photos you upload' },
    { id: 'matching', title: 'Matches and similarity' },
    { id: 'payments', title: 'Unlocking, payments and refunds' },
    { id: 'messaging', title: 'Messaging' },
    { id: 'conduct', title: 'Acceptable use' },
    { id: 'safety', title: 'Blocking, reporting and moderation' },
    { id: 'ending', title: 'Suspension and closing your account' },
    { id: 'liability', title: 'Disclaimers and liability' },
    { id: 'changes', title: 'Changes to these terms' },
    { id: 'contact', title: 'Contact' },
];
</script>

<template>
    <div>
        <Head title="Terms of service" />

        <LegalDocument
            title="Terms of service"
            summary="The rules for using FaceMatch, written to match how the service actually works."
            :sections="sections"
        >
            <LegalSection id="about" :number="1" title="About FaceMatch">
                <p>
                    FaceMatch is a service for registered adults who want to
                    find other members who look similar to them. A member
                    uploads a photo of themselves; an automated face-analysis
                    service converts the face in that photo into a numerical
                    representation (a &ldquo;facial embedding&rdquo;), and
                    FaceMatch compares it with the embeddings of other members
                    who have opted in.
                </p>
                <p>
                    By creating an account you agree to these terms. If you do
                    not agree, please do not use the service.
                </p>
            </LegalSection>

            <LegalSection
                id="eligibility"
                :number="2"
                title="Who may use FaceMatch"
            >
                <ul>
                    <li>
                        You must be <strong>at least 18 years old</strong>. We
                        ask for your date of birth to check this. Accounts that
                        appear to belong to someone under 18 may be suspended or
                        removed.
                    </li>
                    <li>
                        You must be legally able to enter into these terms and
                        to consent to the processing of your own biometric data
                        where you live.
                    </li>
                    <li>
                        You may hold one account, for your own personal use.
                    </li>
                </ul>
            </LegalSection>

            <LegalSection id="account" :number="3" title="Your account">
                <ul>
                    <li>
                        You need a verified email address before you can use
                        matching, photos, payments or messaging.
                    </li>
                    <li>
                        Keep your sign-in details secret and tell us if you
                        think someone else has accessed your account. You can
                        add two-factor authentication or a passkey in your
                        security settings.
                    </li>
                    <li>
                        The information in your discovery profile must be about
                        you and must not be misleading.
                    </li>
                </ul>
            </LegalSection>

            <LegalSection id="consent" :number="4" title="Biometric consent">
                <p>
                    Face matching is optional and is
                    <strong>off until you explicitly switch it on</strong>.
                    Before any photo is analysed we show you a separate consent
                    notice explaining what a facial embedding is, why your photo
                    is analysed, what other members can see and how long the
                    data is kept. Your photos are only analysed after you agree.
                </p>
                <p>
                    You can withdraw your consent at any time from the
                    &ldquo;Consent &amp; data&rdquo; page. When you do, your
                    facial embeddings and your match results are deleted
                    immediately and you no longer appear in anyone&rsquo;s
                    matches. Withdrawing consent does not close your account.
                    More detail is in our
                    <Link :href="privacy()">privacy policy</Link>.
                </p>
            </LegalSection>

            <LegalSection id="photos" :number="5" title="Photos you upload">
                <ul>
                    <li>
                        Upload only photos of <strong>yourself</strong>. Do not
                        upload photos of other people, of children, of public
                        figures, or photos taken from the internet.
                    </li>
                    <li>
                        A photo must show exactly one face, clearly and from the
                        front. Photos with no face, several faces or poor
                        quality are rejected automatically and are not used for
                        matching.
                    </li>
                    <li>
                        You keep ownership of your photos. You give us
                        permission to store them, to analyse them for matching
                        and to show them to other members strictly according to
                        your visibility settings.
                    </li>
                    <li>
                        You can delete any photo at any time. Deleting a photo
                        also deletes the facial embedding created from it.
                    </li>
                </ul>
            </LegalSection>

            <LegalSection
                id="matching"
                :number="6"
                title="Matches and similarity"
            >
                <ul>
                    <li>
                        You are compared only with other registered members who
                        have given biometric consent and are discoverable.
                        FaceMatch does not search the internet, social networks
                        or any outside photo collection.
                    </li>
                    <li>
                        Similarity is shown as a plain-language level, such as
                        &ldquo;Very similar&rdquo;, &ldquo;Similar&rdquo; or
                        &ldquo;Moderate similarity&rdquo;. It is an automated
                        estimate of visual resemblance between two photos. It is
                        not a probability, not proof of identity and not
                        evidence of any family relationship.
                    </li>
                    <li>
                        FaceMatch does not infer or display sensitive attributes
                        such as ethnicity, health, emotion, sexual orientation
                        or beliefs.
                    </li>
                    <li>
                        You must not use FaceMatch to identify, locate or track
                        a person.
                    </li>
                </ul>
            </LegalSection>

            <LegalSection
                id="payments"
                :number="7"
                title="Unlocking, payments and refunds"
            >
                <ul>
                    <li>
                        Creating an account, uploading photos and browsing your
                        matches are free. A match&rsquo;s photo is visible for
                        free only if that member allows it.
                    </li>
                    <li>
                        You can pay a
                        <strong>one-time fee to unlock a single profile</strong
                        >. The price and currency are shown before you pay.
                        There is no subscription and no automatic renewal.
                    </li>
                    <li>
                        Unlocking reveals only the details that member has
                        chosen to share with people who unlock their profile.
                        Details they have set to &ldquo;never shown&rdquo; stay
                        hidden, and a member may change their visibility
                        settings later.
                    </li>
                    <li>
                        Payments are handled by our payment provider. A profile
                        is unlocked only after the provider confirms that the
                        payment succeeded. FaceMatch does not store your card
                        details.
                    </li>
                    <li>
                        If a payment is refunded, the unlock it paid for is
                        removed. If you are charged for a profile you had
                        already unlocked, the duplicate payment is refunded.
                    </li>
                    <li>
                        [Refund policy to be completed by legal counsel:
                        circumstances in which refunds are offered, time limits,
                        statutory withdrawal rights and how to ask.]
                    </li>
                </ul>
            </LegalSection>

            <LegalSection id="messaging" :number="8" title="Messaging">
                <ul>
                    <li>
                        You can start a conversation with a member only after
                        unlocking their profile, and only if they accept
                        messages. Members can turn messages off at any time.
                    </li>
                    <li>
                        Limits apply to how many messages and new conversations
                        you can start, to protect members from spam.
                    </li>
                    <li>
                        Messages that are reported may be reviewed by our
                        moderation team.
                    </li>
                </ul>
            </LegalSection>

            <LegalSection id="conduct" :number="9" title="Acceptable use">
                <p>You agree not to:</p>
                <ul>
                    <li>
                        upload a photo of anyone other than yourself, or pretend
                        to be someone else;
                    </li>
                    <li>
                        harass, threaten, stalk or pressure other members, or
                        send spam or unwanted commercial messages;
                    </li>
                    <li>
                        post unlawful, hateful, sexually explicit or otherwise
                        inappropriate content;
                    </li>
                    <li>
                        copy, scrape or collect other members&rsquo; photos or
                        details, or use them outside FaceMatch without their
                        permission;
                    </li>
                    <li>
                        attempt to bypass visibility settings, payment, rate
                        limits or other safeguards, or probe the service for
                        weaknesses without our permission.
                    </li>
                </ul>
            </LegalSection>

            <LegalSection
                id="safety"
                :number="10"
                title="Blocking, reporting and moderation"
            >
                <ul>
                    <li>
                        You can block any member. A blocked member no longer
                        appears in your matches, you no longer appear in theirs,
                        and neither of you can start a new conversation with the
                        other. You can remove a block in your privacy settings.
                    </li>
                    <li>
                        You can report a member or a message for reasons such as
                        a fake profile, impersonation, harassment, spam,
                        inappropriate content or a suspected under-age user.
                        Reports are reviewed by our moderation team.
                    </li>
                    <li>
                        We may remove content and suspend or close accounts that
                        break these terms.
                    </li>
                </ul>
            </LegalSection>

            <LegalSection
                id="ending"
                :number="11"
                title="Suspension and closing your account"
            >
                <ul>
                    <li>
                        You can delete your account at any time from your
                        profile settings. This permanently deletes your profile,
                        photos, facial embeddings, match results and
                        conversations. Payment records are kept, without a link
                        to your account, where the law requires us to keep
                        accounting records.
                    </li>
                    <li>
                        While an account is suspended it cannot use matching or
                        messaging and does not appear in other members&rsquo;
                        matches.
                    </li>
                </ul>
            </LegalSection>

            <LegalSection
                id="liability"
                :number="12"
                title="Disclaimers and liability"
            >
                <p>
                    FaceMatch shows visual resemblance only. We do not verify
                    members&rsquo; identities and make no promise about who a
                    member is, about the accuracy of any match or about the
                    outcome of any contact between members. Take the same care
                    you would when meeting anyone online.
                </p>
                <p>
                    [Warranty disclaimer, limitation of liability, governing law
                    and dispute resolution to be completed by legal counsel for
                    the jurisdictions in which the service is offered.]
                </p>
            </LegalSection>

            <LegalSection
                id="changes"
                :number="13"
                title="Changes to these terms"
            >
                <p>
                    We may update these terms. If a change is significant we
                    will tell you before it takes effect. If the biometric
                    consent notice changes, we will ask you to review it again.
                </p>
            </LegalSection>

            <LegalSection id="contact" :number="14" title="Contact">
                <p>
                    [Operator legal name, registered address and contact email
                    to be completed before launch.]
                </p>
            </LegalSection>
        </LegalDocument>
    </div>
</template>

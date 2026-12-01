<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import LegalDocument from '@/components/legal/LegalDocument.vue';
import type { LegalSectionLink } from '@/components/legal/LegalDocument.vue';
import LegalSection from '@/components/legal/LegalSection.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { terms } from '@/routes/legal';

defineOptions({
    layout: PublicLayout,
});

const sections: LegalSectionLink[] = [
    { id: 'summary', title: 'The short version' },
    { id: 'data', title: 'Information we collect' },
    { id: 'biometric', title: 'Biometric data' },
    { id: 'use', title: 'How we use your information' },
    { id: 'visibility', title: 'What other members can see' },
    { id: 'storage', title: 'Storage and security' },
    { id: 'sharing', title: 'Who we share data with' },
    { id: 'retention', title: 'How long we keep data' },
    { id: 'choices', title: 'Your choices and rights' },
    { id: 'payments', title: 'Payments' },
    { id: 'safety', title: 'Blocking, reporting and moderation' },
    { id: 'age', title: 'Adults only' },
    { id: 'changes', title: 'Changes to this policy' },
    { id: 'contact', title: 'Contact' },
];
</script>

<template>
    <div>
        <Head title="Privacy policy" />

        <LegalDocument
            title="Privacy policy"
            summary="What FaceMatch collects, why, who can see it, and how you stay in control, including your face data."
            :sections="sections"
        >
            <LegalSection id="summary" :number="1" title="The short version">
                <ul>
                    <li>
                        Face matching is <strong>opt-in</strong>. Nothing is
                        analysed until you give explicit consent on a separate
                        screen.
                    </li>
                    <li>
                        You are compared only with other registered members who
                        also opted in. We do not collect photos from the
                        internet and we do not identify strangers.
                    </li>
                    <li>
                        You can <strong>withdraw consent at any time</strong>;
                        your facial embeddings and match results are then
                        deleted immediately.
                    </li>
                    <li>
                        Your photos are kept in private storage, and you decide
                        what other members can see.
                    </li>
                    <li>
                        We do not infer sensitive attributes from your face, and
                        we do not sell your personal data.
                    </li>
                </ul>
            </LegalSection>

            <LegalSection id="data" :number="2" title="Information we collect">
                <ul>
                    <li>
                        <strong>Account details:</strong> your name, email
                        address, password (stored only as a hash) and, if you
                        enable them, two-factor authentication and passkey data.
                    </li>
                    <li>
                        <strong>Discovery profile:</strong> display name,
                        username, date of birth, country and, if you choose to
                        provide them, gender, city, a short biography,
                        interests, languages and a contact method.
                    </li>
                    <li>
                        <strong>Photos</strong> that you upload of yourself.
                    </li>
                    <li>
                        <strong>Biometric data:</strong> a facial embedding
                        calculated from each accepted photo, and a quality score
                        for that photo. See section 3.
                    </li>
                    <li>
                        <strong>Consent records:</strong> when you gave or
                        withdrew biometric consent and which version of the
                        notice you agreed to.
                    </li>
                    <li>
                        <strong>Activity on the service:</strong> your match
                        results, profiles you unlocked, payments, messages you
                        send and receive, people you blocked and reports you
                        submitted.
                    </li>
                    <li>
                        <strong>Technical data:</strong> session and security
                        information needed to keep you signed in and to protect
                        the service from abuse, and a record of important
                        account events (for example granting or withdrawing
                        consent).
                    </li>
                </ul>
            </LegalSection>

            <LegalSection id="biometric" :number="3" title="Biometric data">
                <p>
                    A <strong>facial embedding</strong> is a list of numbers
                    that an automated face-analysis model calculates from the
                    face in your photo. It describes the geometry of a face in a
                    way that lets two faces be compared for similarity. It is
                    not a picture and cannot be viewed as one, but because it is
                    derived from your face we treat it as biometric data.
                </p>
                <ul>
                    <li>
                        <strong>Why we create it:</strong> solely to find other
                        consenting members who look similar to you, and to let
                        them find you.
                    </li>
                    <li>
                        <strong>Legal basis:</strong> your explicit consent,
                        given separately from these documents. Without it no
                        photo is analysed.
                    </li>
                    <li>
                        <strong>How matching works:</strong> the embedding of
                        your chosen matching photo is compared with the
                        embeddings of other discoverable members. Results are
                        shown as a qualitative level (&ldquo;Very
                        similar&rdquo;, &ldquo;Similar&rdquo;, &ldquo;Moderate
                        similarity&rdquo;), never as a probability.
                    </li>
                    <li>
                        <strong>What we do not do:</strong> we do not use
                        embeddings to identify people outside FaceMatch, to
                        infer ethnicity, health, emotions or any other sensitive
                        attribute, or for advertising. Embeddings are never
                        shown to other members.
                    </li>
                    <li>
                        <strong>How long we keep it:</strong> until you withdraw
                        your consent, delete the photo it came from, or delete
                        your account. In each case it is deleted immediately.
                    </li>
                </ul>
            </LegalSection>

            <LegalSection
                id="use"
                :number="4"
                title="How we use your information"
            >
                <ul>
                    <li>To create and secure your account.</li>
                    <li>
                        To check that you are at least 18. Your date of birth is
                        used for this and to calculate your age; the date itself
                        is never shown to other members.
                    </li>
                    <li>
                        To analyse your photos and produce your matches, once
                        you have consented.
                    </li>
                    <li>
                        To show your profile to your matches according to your
                        visibility settings.
                    </li>
                    <li>To process payments and unlock profiles.</li>
                    <li>To deliver messages between members.</li>
                    <li>
                        To prevent abuse, handle reports and enforce our
                        <Link :href="terms()">terms of service</Link>.
                    </li>
                </ul>
            </LegalSection>

            <LegalSection
                id="visibility"
                :number="5"
                title="What other members can see"
            >
                <p>
                    Only members who appear in your matches can see anything
                    about you. For your matching photo and for each profile
                    detail you choose one of three settings:
                </p>
                <ul>
                    <li>
                        <strong>Visible to my matches:</strong> shown for free
                        to members you match with.
                    </li>
                    <li>
                        <strong>Only after unlocking:</strong> shown only to a
                        match who has paid to unlock your profile.
                    </li>
                    <li><strong>Never shown:</strong> not shown to anyone.</li>
                </ul>
                <p>
                    Other members never see your account email address, your
                    date of birth or your facial embedding. You can also turn
                    off being discoverable altogether, which removes you from
                    other members&rsquo; matches, and you can turn off incoming
                    messages.
                </p>
            </LegalSection>

            <LegalSection id="storage" :number="6" title="Storage and security">
                <ul>
                    <li>
                        Photos are kept in private storage. They have no public
                        address; they are served only to signed-in members who
                        are allowed to see them, through links that expire after
                        a short time.
                    </li>
                    <li>
                        Uploaded images are checked, decoded and re-encoded
                        before they are stored.
                    </li>
                    <li>
                        Details that a member is not allowed to see are not sent
                        to that member&rsquo;s browser at all.
                    </li>
                    <li>
                        [Hosting location, encryption, access controls and
                        international transfer safeguards to be completed by the
                        operator and legal counsel.]
                    </li>
                </ul>
            </LegalSection>

            <LegalSection
                id="sharing"
                :number="7"
                title="Who we share data with"
            >
                <ul>
                    <li>
                        <strong>Other members</strong>, strictly as described in
                        section 5.
                    </li>
                    <li>
                        <strong>Our payment provider</strong>, to take payments.
                        We receive confirmation of the payment, not your card
                        details.
                    </li>
                    <li>
                        <strong>Service providers</strong> that host and operate
                        the service on our behalf. [List of processors,
                        including the face-analysis service and its hosting, to
                        be completed before launch.]
                    </li>
                    <li>
                        <strong>Authorities</strong>, where we are legally
                        required to.
                    </li>
                </ul>
                <p>We do not sell personal data.</p>
            </LegalSection>

            <LegalSection
                id="retention"
                :number="8"
                title="How long we keep data"
            >
                <ul>
                    <li>
                        <strong>Facial embeddings and match results:</strong>
                        until you withdraw consent or delete your account, then
                        deleted immediately.
                    </li>
                    <li>
                        <strong>Photos:</strong> until you delete them or delete
                        your account. Withdrawing consent stops your photos
                        being analysed but does not delete the photos
                        themselves; you can delete them on the &ldquo;My
                        photos&rdquo; page.
                    </li>
                    <li>
                        <strong>Profile, messages, blocks and unlocks:</strong>
                        until you delete your account.
                    </li>
                    <li>
                        <strong>Payment records:</strong> kept after account
                        deletion, without a link to your account, for as long as
                        accounting and tax rules require.
                    </li>
                    <li>
                        <strong>Consent and security records:</strong> a record
                        that consent was given or withdrawn, and of important
                        account events, kept as evidence that we acted on your
                        instructions. [Retention periods to be confirmed by
                        legal counsel.]
                    </li>
                </ul>
            </LegalSection>

            <LegalSection
                id="choices"
                :number="9"
                title="Your choices and rights"
            >
                <ul>
                    <li>
                        <strong>Withdraw biometric consent</strong> on the
                        &ldquo;Consent &amp; data&rdquo; page. This takes effect
                        immediately.
                    </li>
                    <li>
                        <strong>Change what is visible</strong> and whether you
                        are discoverable in your privacy settings.
                    </li>
                    <li>
                        <strong>Delete a photo</strong> on the &ldquo;My
                        photos&rdquo; page.
                    </li>
                    <li>
                        <strong
                            >Delete your account and all of your data</strong
                        >
                        from your profile settings.
                    </li>
                    <li>
                        Depending on where you live, you may also have the right
                        to access, correct, export or restrict the use of your
                        data and to complain to a data protection authority.
                        [Jurisdiction-specific rights and how to exercise them
                        to be completed by legal counsel.]
                    </li>
                </ul>
            </LegalSection>

            <LegalSection id="payments" :number="10" title="Payments">
                <p>
                    Unlocking a profile is a one-time payment handled by our
                    payment provider. We keep a record of each payment (the
                    amount, currency, status and which profile it unlocked) so
                    that we can grant access, handle refunds and meet our
                    accounting obligations. If a payment is refunded, the access
                    it paid for is removed.
                </p>
            </LegalSection>

            <LegalSection
                id="safety"
                :number="11"
                title="Blocking, reporting and moderation"
            >
                <p>
                    When you block someone we store that block so that the two
                    of you no longer see each other. When you report a member or
                    a message we store the report, including the reason and any
                    details you provide, and our moderation team reviews it. A
                    reported message may be read by moderators.
                </p>
            </LegalSection>

            <LegalSection id="age" :number="12" title="Adults only">
                <p>
                    FaceMatch is only for people aged 18 or over. We do not
                    knowingly collect data from anyone younger. If you believe a
                    member is under 18, please report the profile so that we can
                    review and remove it.
                </p>
            </LegalSection>

            <LegalSection
                id="changes"
                :number="13"
                title="Changes to this policy"
            >
                <p>
                    If we change how we handle your data we will update this
                    policy and tell you about significant changes. If the way we
                    process biometric data changes, we will ask for your consent
                    again before relying on the new notice.
                </p>
            </LegalSection>

            <LegalSection id="contact" :number="14" title="Contact">
                <p>
                    [Data controller legal name, address, privacy contact and,
                    where applicable, data protection officer and representative
                    details to be completed before launch.]
                </p>
            </LegalSection>
        </LegalDocument>
    </div>
</template>

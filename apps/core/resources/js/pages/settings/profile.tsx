import { Head, Link, router, useHttp, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/profile';
import { store as confirmPassword } from '@/routes/password/confirm';
import { send } from '@/routes/verification';
import type { Auth } from '@/types';

type ProfileData = {
    name: string;
    first_name: string | null;
    email: string;
    address_street: string | null;
    address_number: string | null;
    address_postal_code: string | null;
    address_city: string | null;
    address_country: string | null;
    phone: string | null;
    profile_incomplete: boolean;
};

type ProfileFields = Record<
    keyof Omit<ProfileData, 'profile_incomplete'>,
    string
>;
type ProfileResponse = { data: ProfileData; meta: { email_verified: boolean } };

function profileFields(profile: ProfileData): ProfileFields {
    return {
        name: profile.name,
        first_name: profile.first_name ?? '',
        email: profile.email,
        phone: profile.phone ?? '',
        address_street: profile.address_street ?? '',
        address_number: profile.address_number ?? '',
        address_postal_code: profile.address_postal_code ?? '',
        address_city: profile.address_city ?? '',
        address_country: profile.address_country ?? '',
    };
}

type Field = {
    key: keyof Omit<ProfileData, 'profile_incomplete'>;
    label: string;
    autoComplete: string;
    max: number;
    type?: 'email' | 'tel';
};
const identityFields: Field[] = [
    {
        key: 'first_name',
        label: 'Voornaam',
        autoComplete: 'given-name',
        max: 120,
    },
    { key: 'name', label: 'Achternaam', autoComplete: 'family-name', max: 120 },
    {
        key: 'email',
        label: 'E-mailadres',
        autoComplete: 'email',
        max: 255,
        type: 'email',
    },
    {
        key: 'phone',
        label: 'Telefoonnummer',
        autoComplete: 'tel',
        max: 40,
        type: 'tel',
    },
];
const addressFields: Field[] = [
    {
        key: 'address_street',
        label: 'Straat',
        autoComplete: 'address-line1',
        max: 160,
    },
    {
        key: 'address_number',
        label: 'Huisnummer en bus',
        autoComplete: 'address-line2',
        max: 30,
    },
    {
        key: 'address_postal_code',
        label: 'Postcode',
        autoComplete: 'postal-code',
        max: 30,
    },
    {
        key: 'address_city',
        label: 'Plaats',
        autoComplete: 'address-level2',
        max: 120,
    },
    {
        key: 'address_country',
        label: 'Land',
        autoComplete: 'country-name',
        max: 80,
    },
];

export default function Profile({
    mustVerifyEmail,
    status,
    profile,
}: {
    mustVerifyEmail: boolean;
    status?: string;
    profile: ProfileData;
}) {
    const { auth } = usePage<{ auth: Auth }>().props;
    // No remember key: drafts and confirmation credentials stay in this mounted page.
    const form = useHttp<ProfileFields, ProfileResponse>(
        profileFields(profile),
    );
    const confirmation = useHttp({ password: '' });
    const pending = useRef<ProfileFields | null>(null);
    const saveButton = useRef<HTMLButtonElement>(null);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [saved, setSaved] = useState(false);
    const [failure, setFailure] = useState('');
    const [emailVerified, setEmailVerified] = useState(
        auth.user.email_verified_at !== null,
    );
    const [incomplete, setIncomplete] = useState(profile.profile_incomplete);
    const { errors } = form;
    const busy = form.processing || confirmation.processing;

    function clearPassword() {
        // useHttp normally makes successful request data its defaults, including passwords.
        confirmation.setDefaults({ password: '' });
        confirmation.setData('password', '');
    }

    async function writePending() {
        if (!pending.current) return;
        setFailure('');
        form.transform(() => ({ ...pending.current! }));
        let handled = false;
        try {
            await form.patch(ProfileController.update.url(), {
                onSuccess: ({ data, meta }) => {
                    pending.current = null;
                    form.setData(profileFields(data));
                    form.setDefaults(profileFields(data));
                    setIncomplete(data.profile_incomplete);
                    setEmailVerified(meta.email_verified);
                    setSaved(true);
                    router.reload({ only: ['auth'] });
                },
                onError: () => {
                    pending.current = null;
                    setFailure(
                        'Je gegevens zijn nog niet opgeslagen. Controleer de aangegeven velden.',
                    );
                },
                onHttpException: ({ status }) => {
                    handled = true;
                    if (status === 423) {
                        confirmation.clearErrors();
                        clearPassword();
                        setConfirmOpen(true);
                        return;
                    }
                    pending.current = null;
                    setFailure(
                        status === 401 || status === 419
                            ? 'Je sessie is verlopen. Je invoer staat nog hier; bewaar die voordat je opnieuw aanmeldt.'
                            : 'De opslag is niet bevestigd. Je invoer staat nog hier. Probeer opnieuw.',
                    );
                },
            });
        } catch {
            if (!handled) {
                pending.current = null;
                setFailure(
                    'De opslag is niet bevestigd. Je invoer staat nog hier. Controleer je verbinding en probeer opnieuw.',
                );
            }
        }
    }

    function saveProfile(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (busy || confirmOpen) return;
        setSaved(false);
        pending.current = { ...form.data };
        void writePending();
    }

    async function confirmAndSave(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (busy || !pending.current) return;
        let confirmed = false;
        let handled = false;
        try {
            await confirmation.post(confirmPassword.url(), {
                onSuccess: () => {
                    confirmed = true;
                },
                onError: () =>
                    confirmation.setError(
                        'password',
                        'Het wachtwoord klopt niet. Probeer opnieuw.',
                    ),
                onHttpException: ({ status }) => {
                    handled = true;
                    confirmation.setError(
                        'password',
                        status === 429
                            ? 'Te veel pogingen. Wacht een minuut en probeer opnieuw.'
                            : 'Bevestigen is niet gelukt. Je profielgegevens zijn nog niet opgeslagen.',
                    );
                },
            });
        } catch {
            if (!handled)
                confirmation.setError(
                    'password',
                    'Geen verbinding. Je profielgegevens zijn nog niet opgeslagen. Probeer opnieuw.',
                );
        } finally {
            clearPassword();
        }
        if (confirmed) {
            setConfirmOpen(false);
            await writePending();
        }
    }

    function closeConfirmation(open: boolean) {
        if (busy) return;
        setConfirmOpen(open);
        if (!open) {
            pending.current = null;
            clearPassword();
            confirmation.clearErrors();
            setFailure(
                'Opslaan geannuleerd. Je invoer staat nog in het formulier.',
            );
        }
    }

    return (
        <>
            <Head title="Mijn profiel" />
            <h1 className="sr-only">Mijn profiel</h1>
            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Mijn gegevens"
                    description="Je eigen contactgegevens, netjes op één plek. Alle velden zijn verplicht."
                />
                {incomplete && (
                    <div
                        role="status"
                        className="rounded-xl border border-primary/30 bg-primary/5 p-4 text-sm leading-relaxed"
                    >
                        <p className="font-semibold">
                            Maak je profiel compleet
                        </p>
                        <p className="mt-1">
                            Je bestaande account mist nog gegevens. Vul je
                            voornaam, achternaam, adres en telefoon in. We
                            hebben ontbrekende gegevens niet voor je ingevuld.
                        </p>
                    </div>
                )}
                <form onSubmit={saveProfile} className="space-y-8">
                    {[
                        {
                            title: 'Naam en contact',
                            fields: identityFields,
                        },
                        { title: 'Adres', fields: addressFields },
                    ].map((section) => (
                        <fieldset key={section.title} className="space-y-4">
                            <legend className="mb-4 text-base font-semibold">
                                {section.title}
                            </legend>
                            <div className="grid gap-5 sm:grid-cols-2">
                                {section.fields.map((field) => (
                                    <div key={field.key} className="grid gap-2">
                                        <Label htmlFor={field.key}>
                                            {field.label}
                                            <span
                                                className="text-destructive"
                                                aria-hidden="true"
                                            >
                                                *
                                            </span>
                                        </Label>
                                        <Input
                                            id={field.key}
                                            type={field.type ?? 'text'}
                                            value={form.data[field.key]}
                                            onChange={(event) => {
                                                form.setData(
                                                    field.key,
                                                    event.target.value,
                                                );
                                                setSaved(false);
                                            }}
                                            disabled={busy || confirmOpen}
                                            name={field.key}
                                            required
                                            maxLength={field.max}
                                            autoComplete={field.autoComplete}
                                            aria-invalid={!!errors[field.key]}
                                            aria-describedby={
                                                field.key + '-error'
                                            }
                                            className="min-h-11"
                                        />
                                        <div id={field.key + '-error'}>
                                            <InputError
                                                message={errors[field.key]}
                                            />
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </fieldset>
                    ))}
                    {mustVerifyEmail && !emailVerified && (
                        <div className="rounded-xl border border-border bg-muted/40 p-4 text-sm">
                            <p>
                                Je e-mailadres is nog niet bevestigd.{' '}
                                <Link
                                    href={send()}
                                    as="button"
                                    className="font-medium underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-4"
                                >
                                    Verstuur de bevestigingsmail opnieuw.
                                </Link>
                            </p>
                            {status === 'verification-link-sent' && (
                                <p role="status" className="mt-2">
                                    Er is een nieuwe bevestigingslink verstuurd.
                                </p>
                            )}
                        </div>
                    )}
                    {(errors as Record<string, string | undefined>).profile && (
                        <InputError
                            message={
                                (errors as Record<string, string | undefined>)
                                    .profile
                            }
                        />
                    )}
                    <div className="flex flex-wrap items-center gap-4 border-t border-border pt-6">
                        <Button
                            disabled={busy || confirmOpen}
                            ref={saveButton}
                            data-test="update-profile-button"
                            className="min-h-11"
                        >
                            {busy
                                ? 'Gegevens opslaan…'
                                : 'Mijn gegevens opslaan'}
                        </Button>
                        <p className="text-sm text-muted-foreground">
                            Adres en telefoon verschijnen alleen in je eigen
                            profiel.
                        </p>
                    </div>
                    {saved && (
                        <p
                            role="status"
                            className="rounded-xl border border-border bg-accent p-4 text-sm font-medium text-accent-foreground"
                        >
                            Mijn gegevens zijn opgeslagen.
                        </p>
                    )}
                    {failure && (
                        <p role="alert" className="text-sm text-destructive">
                            {failure}
                        </p>
                    )}
                </form>
                <Dialog open={confirmOpen} onOpenChange={closeConfirmation}>
                    <DialogContent
                        onCloseAutoFocus={(event) => {
                            event.preventDefault();
                            saveButton.current?.focus();
                        }}
                        onEscapeKeyDown={(event) => {
                            if (busy) event.preventDefault();
                        }}
                        onPointerDownOutside={(event) => {
                            if (busy) event.preventDefault();
                        }}
                    >
                        <DialogHeader>
                            <DialogTitle>Bevestig je wachtwoord</DialogTitle>
                            <DialogDescription>
                                Bevestig dat jij je profiel wijzigt. Je
                                ingevulde gegevens blijven hier staan en worden
                                na bevestiging opgeslagen.
                            </DialogDescription>
                        </DialogHeader>
                        <form
                            onSubmit={(event) => void confirmAndSave(event)}
                            className="space-y-5"
                        >
                            <div className="grid gap-2">
                                <Label htmlFor="profile-confirm-password">
                                    Huidig wachtwoord
                                </Label>
                                <PasswordInput
                                    id="profile-confirm-password"
                                    name="password"
                                    autoComplete="current-password"
                                    value={confirmation.data.password}
                                    onChange={(event) =>
                                        confirmation.setData(
                                            'password',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    disabled={busy}
                                    aria-invalid={
                                        !!confirmation.errors.password
                                    }
                                    aria-describedby="profile-confirm-password-error"
                                    className="min-h-11"
                                />
                                <div id="profile-confirm-password-error">
                                    <InputError
                                        message={confirmation.errors.password}
                                    />
                                </div>
                            </div>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => closeConfirmation(false)}
                                    disabled={busy}
                                >
                                    Annuleren
                                </Button>
                                <Button type="submit" disabled={busy}>
                                    {busy
                                        ? 'Bevestigen…'
                                        : 'Bevestigen en opslaan'}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

Profile.layout = { breadcrumbs: [{ title: 'Mijn profiel', href: edit() }] };

import { Head, Link, router, useHttp } from '@inertiajs/react';
import { SectionHeading } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { Label } from '@kampilo/ui/components/label';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { panel } from '@/components/access/common';
import type { Contact, Organisation } from '@/components/access/types';
import { ContactFields } from '@/components/contacts/form';
import type { ContactInput } from '@/components/contacts/form';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { store as confirmPassword } from '@/routes/password/confirm';

type OwnInput = ContactInput & { membershipVersion: number };
export function OwnContactForm({
    contact,
    membershipVersion,
    submitUrl,
    onSaved,
}: {
    contact: Contact;
    membershipVersion: number;
    submitUrl: string;
    onSaved: () => void;
}) {
    const form = useHttp<
        OwnInput,
        { contact: Contact; membershipVersion: number }
    >({
        firstName: contact.firstName,
        lastName: contact.lastName,
        email: contact.email ?? '',
        phone: contact.phone ?? '',
        addressStreet: contact.address.street ?? '',
        addressNumber: contact.address.number ?? '',
        addressPostalCode: contact.address.postalCode ?? '',
        addressCity: contact.address.city ?? '',
        addressCountry: contact.address.country ?? '',
        locale: contact.locale,
        version: contact.version,
        membershipVersion,
        idempotencyKey: crypto.randomUUID(),
    });
    const confirmation = useHttp({ password: '' });
    const pending = useRef<OwnInput | null>(null);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [failure, setFailure] = useState('');
    const busy = form.processing || confirmation.processing;
    function clearPassword() {
        confirmation.setDefaults({ password: '' });
        confirmation.setData('password', '');
    }
    async function writePending() {
        if (!pending.current) return;
        setFailure('');
        form.transform(() => ({ ...pending.current! }));
        let handled = false;
        try {
            await form.patch(submitUrl, {
                onSuccess: ({
                    contact: savedContact,
                    membershipVersion: savedMembershipVersion,
                }) => {
                    pending.current = null;
                    const refreshed = {
                        ...form.data,
                        version: savedContact.version,
                        membershipVersion: savedMembershipVersion,
                        idempotencyKey: crypto.randomUUID(),
                    };
                    form.setData(refreshed);
                    form.setDefaults(refreshed);
                    onSaved();
                    router.reload({ only: ['contact', 'membershipVersion'] });
                },
                onError: () => {
                    pending.current = null;
                    setFailure(
                        'Je contactgegevens zijn nog niet opgeslagen. Controleer de aangegeven velden.',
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
                            : 'De opslag is niet bevestigd. Je invoer staat nog hier. Vernieuw de pagina als de contactgegevens inmiddels zijn gewijzigd.',
                    );
                },
            });
        } catch {
            if (!handled) {
                pending.current = null;
                setFailure(
                    'De opslag is niet bevestigd. Controleer je verbinding en probeer opnieuw. Je invoer staat nog hier.',
                );
            }
        }
    }
    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (busy || confirmOpen) return;
        pending.current = { ...form.data };
        void writePending();
    }
    async function confirm(event: FormEvent<HTMLFormElement>) {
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
                            ? 'Te veel pogingen. Wacht even en probeer opnieuw.'
                            : 'Bevestigen is niet gelukt. Je contactgegevens zijn nog niet opgeslagen.',
                    );
                },
            });
        } catch {
            if (!handled)
                confirmation.setError(
                    'password',
                    'Geen verbinding. Je contactgegevens zijn nog niet opgeslagen. Probeer opnieuw.',
                );
        } finally {
            clearPassword();
        }
        if (confirmed) {
            setConfirmOpen(false);
            await writePending();
        }
    }
    return (
        <>
            <form onSubmit={save} className={panel}>
                <ContactFields
                    data={form.data}
                    errors={form.errors}
                    setData={(field, value) => form.setData(field, value)}
                />
                <p className="text-sm text-muted-foreground">
                    Opslaan kan vragen om bevestiging van je eigen wachtwoord.
                </p>
                {failure && (
                    <p role="alert" className="text-sm text-destructive">
                        {failure}
                    </p>
                )}
                <Button type="submit" disabled={busy || confirmOpen}>
                    {busy ? 'Opslaan…' : 'Mijn contactgegevens opslaan'}
                </Button>
            </form>
            <Dialog
                open={confirmOpen}
                onOpenChange={(open) => {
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
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Bevestig je eigen wachtwoord</DialogTitle>
                        <DialogDescription>
                            Je contactgegevens blijven in het formulier staan.
                            Na bevestiging worden alleen je contactgegevens
                            binnen deze organisatie opgeslagen.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={confirm} className="space-y-4">
                        <Label htmlFor="contact-confirm-password">
                            Huidig wachtwoord
                        </Label>
                        <PasswordInput
                            id="contact-confirm-password"
                            name="password"
                            autoComplete="current-password"
                            required
                            value={confirmation.data.password}
                            onChange={(event) =>
                                confirmation.setData(
                                    'password',
                                    event.target.value,
                                )
                            }
                        />
                        <InputError message={confirmation.errors.password} />
                        <DialogFooter>
                            <Button type="submit" disabled={busy}>
                                {busy ? 'Bevestigen…' : 'Bevestigen en opslaan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
export default function OwnContactProfile({
    organisation,
    contact,
    membershipVersion,
    submitUrl,
}: {
    organisation: Organisation;
    contact: Contact;
    membershipVersion: number;
    submitUrl: string;
}) {
    const [saved, setSaved] = useState(false);
    return (
        <>
            <Head title={'Mijn contactgegevens · ' + organisation.name} />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 sm:p-8">
                <SectionHeading
                    eyebrow={organisation.name}
                    title="Mijn contactgegevens in deze organisatie"
                >
                    Deze gegevens worden gedeeld binnen deze organisatie en
                    kunnen door haar apps worden gebruikt. Ze veranderen je
                    persoonlijke aanmeldaccount, wachtwoord of MFA niet.
                </SectionHeading>
                {!contact.profileComplete && (
                    <p
                        role="status"
                        className="rounded-lg border border-border p-4 text-sm"
                    >
                        Vul je voornaam, naam, volledige adres, e-mailadres en
                        telefoon in om je contactgegevens compleet te maken.
                        Ontbrekende gegevens zijn niet vanuit je persoonlijke
                        account overgenomen.
                    </p>
                )}
                {saved && (
                    <p role="status">Mijn contactgegevens zijn opgeslagen.</p>
                )}
                <OwnContactForm
                    key={contact.version}
                    contact={contact}
                    membershipVersion={membershipVersion}
                    submitUrl={submitUrl}
                    onSaved={() => setSaved(true)}
                />
                <Button asChild variant="outline">
                    <Link href={'/organisations/' + organisation.id}>
                        Terug naar mijn werkruimte
                    </Link>
                </Button>
            </div>
        </>
    );
}

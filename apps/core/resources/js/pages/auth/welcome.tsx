import { Head, Link, useForm, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import PasswordRequirements from '@/components/password-requirements';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
export function contactInvitationReturnUrl(
    submitUrl: string | undefined,
    activationId: string,
    origin: string,
): string {
    try {
        if (!submitUrl) return '/login';
        const target = new URL(submitUrl, origin);
        return target.origin === origin &&
            target.pathname === '/contact-invitations/' + activationId
            ? target.href
            : '/login';
    } catch {
        return '/login';
    }
}

export default function WelcomeAccount({
    activationId,
    token,
    organisation,
    organisations = [organisation],
    email,
    accountMode,
    passwordRules,
    passwordRequirements = [],
    submitUrl,
    invitationKind = 'responsible',
}: {
    activationId: string;
    token: string;
    organisation: { id: string; name: string };
    organisations?: { id: string; name: string }[];
    email: string;
    accountMode: 'new' | 'existing';
    passwordRules: string;
    passwordRequirements?: string[];
    submitUrl?: string;
    invitationKind?: 'responsible' | 'employee' | 'contact';
}) {
    const { auth } = usePage<{
        auth?: { user: { email: string; identityConfirmed?: boolean } | null };
    }>().props;
    const ownConfirmedAccount =
        auth?.user?.identityConfirmed === true &&
        auth.user.email.trim().toLowerCase() === email.trim().toLowerCase();
    const mode =
        invitationKind === 'contact'
            ? auth?.user
                ? ownConfirmedAccount
                    ? 'existing'
                    : 'switch'
                : 'new'
            : accountMode;
    const form = useForm({ token, password: '', password_confirmation: '' });
    const errors = form.errors as Record<string, string>;
    return (
        <>
            <Head title="Welkom bij Kampilo" />
            <form
                className="space-y-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (mode === 'switch') return;
                    form.transform((data) =>
                        mode === 'existing' ? { token: data.token } : data,
                    );
                    form.post(submitUrl ?? '/welcome/' + activationId, {
                        onSuccess: () =>
                            form.reset(
                                'token',
                                'password',
                                'password_confirmation',
                            ),
                    });
                }}
            >
                <div className="space-y-3">
                    <h2 className="text-xl font-bold break-words">
                        {organisation.name}
                    </h2>
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        {invitationKind === 'contact'
                            ? 'Je bent uitgenodigd om je account aan het contact in deze organisatie te koppelen. Bevestig de uitnodiging met je eigen account. Je beheerder bepaalt je toegang via de ingestelde groepen en apprechten.'
                            : invitationKind === 'employee'
                              ? 'Je bent uitgenodigd om mee te werken in deze organisatie. Bevestig je account; je beheerder bepaalt je toegang via groepen.'
                              : 'Je bent uitgenodigd als verantwoordelijke. Bevestig je account en stel daarna MFA in. Control regelt de licentie; je hoeft niets te uploaden.'}
                    </p>
                    <p className="text-sm break-words">Account: {email}</p>
                    {organisations.length > 1 && (
                        <div className="space-y-2 rounded-xl border border-border bg-muted/40 p-4">
                            <p className="text-sm font-semibold">
                                Je huidige uitnodigingen
                            </p>
                            <ul className="list-inside list-disc text-sm">
                                {organisations.map((item) => (
                                    <li key={item.id}>{item.name}</li>
                                ))}
                            </ul>
                            <p className="text-sm text-muted-foreground">
                                Na bevestiging kies je de organisatie in je
                                werkruimte. Alleen actuele uitnodigingen met een
                                geldige licentie worden actief.
                            </p>
                        </div>
                    )}
                </div>
                {invitationKind === 'contact' && (
                    <section className="space-y-3 rounded-xl border border-border bg-muted/40 p-4">
                        <h3 className="font-semibold">Bestaand account</h3>
                        <p className="text-sm text-muted-foreground">
                            Heb je al een Kampilo-account voor dit aanmeldadres?
                            Meld dan eerst aan en accepteer daarna deze
                            uitnodiging. Je bestaande wachtwoord en MFA blijven
                            behouden.
                        </p>
                        {mode === 'switch' ? (
                            <>
                                <p className="text-sm text-muted-foreground">
                                    Je bent aangemeld met een ander of nog niet
                                    bevestigd account. Bevestig eerst dat
                                    account of meld af om met het juiste account
                                    verder te gaan. De uitnodiging blijft
                                    bewaard.
                                </p>
                                <Button
                                    asChild
                                    variant="outline"
                                    className="min-h-11"
                                >
                                    <Link
                                        href="/logout"
                                        method="post"
                                        as="button"
                                        type="button"
                                        onSuccess={() =>
                                            window.location.assign(
                                                contactInvitationReturnUrl(
                                                    submitUrl,
                                                    activationId,
                                                    window.location.origin,
                                                ),
                                            )
                                        }
                                    >
                                        Afmelden en met het juiste account
                                        verdergaan
                                    </Link>
                                </Button>
                            </>
                        ) : (
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-11"
                            >
                                <Link href="/login">
                                    Aanmelden met bestaand account
                                </Link>
                            </Button>
                        )}
                    </section>
                )}
                {mode === 'new' ? (
                    <>
                        {invitationKind === 'contact' && (
                            <div className="space-y-2">
                                <h3 className="font-semibold">Nieuw account</h3>
                                <p className="text-sm text-muted-foreground">
                                    Heb je nog geen account voor dit adres? Kies
                                    hieronder je eigen wachtwoord om een nieuw
                                    account aan te maken en deze uitnodiging te
                                    accepteren.
                                </p>
                            </div>
                        )}
                        <div className="grid gap-2">
                            <Label htmlFor="password">
                                Kies je wachtwoord *
                            </Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                value={form.data.password}
                                onChange={(e) =>
                                    form.setData('password', e.target.value)
                                }
                                autoComplete="new-password"
                                passwordrules={passwordRules}
                                required
                                aria-invalid={!!errors.password}
                                aria-describedby={
                                    [
                                        passwordRequirements.length > 0
                                            ? 'password-requirements'
                                            : null,
                                        errors.password
                                            ? 'password-error'
                                            : null,
                                    ]
                                        .filter(Boolean)
                                        .join(' ') || undefined
                                }
                            />
                            <PasswordRequirements
                                requirements={passwordRequirements}
                            />
                            <InputError
                                id="password-error"
                                message={errors.password}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">
                                Herhaal je wachtwoord *
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                value={form.data.password_confirmation}
                                onChange={(e) =>
                                    form.setData(
                                        'password_confirmation',
                                        e.target.value,
                                    )
                                }
                                autoComplete="new-password"
                                passwordrules={passwordRules}
                                required
                                aria-invalid={!!errors.password_confirmation}
                                aria-describedby={
                                    errors.password_confirmation
                                        ? 'password-confirmation-error'
                                        : undefined
                                }
                            />
                            <InputError
                                id="password-confirmation-error"
                                message={errors.password_confirmation}
                            />
                        </div>
                    </>
                ) : mode === 'existing' ? (
                    <p className="rounded-xl border border-border bg-muted/40 p-4 text-sm">
                        Gebruik je bestaande account. Deze uitnodiging wijzigt
                        het wachtwoord en de gegevens van dat account niet.
                    </p>
                ) : null}
                <InputError message={errors.token} />
                <InputError message={errors.activation} />
                <InputError message={errors.email} />
                {mode !== 'switch' && (
                    <Button
                        type="submit"
                        disabled={form.processing}
                        className="min-h-11 w-full"
                    >
                        {form.processing
                            ? 'Bevestigen…'
                            : mode === 'new'
                              ? invitationKind === 'contact'
                                  ? 'Nieuw account aanmaken en accepteren'
                                  : 'Account activeren'
                              : 'Uitnodiging accepteren'}
                    </Button>
                )}
                <p className="text-xs leading-relaxed text-muted-foreground">
                    Je account hoort bij jou. Organisatiegegevens blijven binnen
                    de organisatie waarvoor je rechten hebt. Een handmatig
                    bezorgde uitnodiging is geen bewijs van e-mailverificatie.
                </p>
            </form>
        </>
    );
}
WelcomeAccount.layout = {
    title: 'Welkom bij Kampilo',
    description: 'Een veilige start voor jouw organisatie.',
};

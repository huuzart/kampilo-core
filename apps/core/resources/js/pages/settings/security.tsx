import { Form, Head, Link } from '@inertiajs/react';
import { useRef } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import PasswordRequirements from '@/components/password-requirements';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/security';
import type { Props as ManageTwoFactorProps } from '@/components/manage-two-factor';
import ManageTwoFactor from '@/components/manage-two-factor';

// oxfmt-ignore
type Props = {
    passwordRules: string;
    passwordRequirements?: string[];
    status?: string;
    appAccessReturn?: string | null;
} &
    ManageTwoFactorProps;

export function securityStatusMessage(status?: string): string | null {
    const messages: Record<string, string> = {
        'recent-mfa-required':
            'Voor deze wijziging is een actuele MFA-controle nodig. Stel eerst tweestapsverificatie in als dat nog niet is gebeurd. Is je MFA-controle verlopen? Meld je opnieuw aan met je MFA-code en voer de wijziging opnieuw uit.',
        'two-factor-authentication-enabled':
            'De MFA-instelling is voorbereid. Rond het scannen en de codebevestiging af.',
        'two-factor-authentication-confirmed':
            'Tweestapsverificatie is bevestigd voor je eigen account.',
        'two-factor-authentication-disabled':
            'Tweestapsverificatie is uitgeschakeld voor je eigen account.',
        'recovery-codes-generated':
            'Nieuwe herstelcodes zijn aangemaakt. Bewaar ze op een veilige plek.',
    };
    return status && Object.hasOwn(messages, status) ? messages[status] : null;
}

export default function Security(props: Props) {
    const statusMessage = securityStatusMessage(props.status);
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);

    return (
        <>
            <Head title="Beveiligingsinstellingen" />

            <h1 className="sr-only">Beveiligingsinstellingen</h1>

            {statusMessage && (
                <p
                    role="status"
                    className="rounded-lg border bg-primary-subtle p-4 text-sm text-primary-text"
                >
                    {statusMessage}
                </p>
            )}
            {props.appAccessReturn && (
                <Link
                    className="text-sm underline"
                    href={props.appAccessReturn}
                >
                    Terug naar de geselecteerde app-toegang
                </Link>
            )}
            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Wachtwoord wijzigen"
                    description="Gebruik een lang, willekeurig wachtwoord om je account te beveiligen"
                />

                <Form
                    {...SecurityController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    resetOnError={[
                        'password',
                        'password_confirmation',
                        'current_password',
                    ]}
                    resetOnSuccess
                    onError={(errors) => {
                        if (errors.password) {
                            passwordInput.current?.focus();
                        }

                        if (errors.current_password) {
                            currentPasswordInput.current?.focus();
                        }
                    }}
                    className="space-y-6"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="current_password">
                                    Huidig wachtwoord
                                </Label>

                                <PasswordInput
                                    id="current_password"
                                    ref={currentPasswordInput}
                                    name="current_password"
                                    className="mt-1 block w-full"
                                    autoComplete="current-password"
                                    placeholder="Huidig wachtwoord"
                                />

                                <InputError message={errors.current_password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">
                                    Nieuw wachtwoord
                                </Label>

                                <PasswordInput
                                    id="password"
                                    ref={passwordInput}
                                    name="password"
                                    className="mt-1 block w-full"
                                    autoComplete="new-password"
                                    placeholder="Nieuw wachtwoord"
                                    aria-invalid={!!errors.password}
                                    aria-describedby={
                                        [
                                            (props.passwordRequirements
                                                ?.length ?? 0) > 0
                                                ? 'password-requirements'
                                                : null,
                                            errors.password
                                                ? 'password-error'
                                                : null,
                                        ]
                                            .filter(Boolean)
                                            .join(' ') || undefined
                                    }
                                    passwordrules={props.passwordRules}
                                />

                                <PasswordRequirements
                                    requirements={props.passwordRequirements}
                                />
                                <InputError
                                    id="password-error"
                                    message={errors.password}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    Nieuw wachtwoord herhalen
                                </Label>

                                <PasswordInput
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    className="mt-1 block w-full"
                                    autoComplete="new-password"
                                    placeholder="Nieuw wachtwoord herhalen"
                                    aria-invalid={
                                        !!errors.password_confirmation
                                    }
                                    aria-describedby={
                                        errors.password_confirmation
                                            ? 'password-confirmation-error'
                                            : undefined
                                    }
                                    passwordrules={props.passwordRules}
                                />

                                <InputError
                                    id="password-confirmation-error"
                                    message={errors.password_confirmation}
                                />
                            </div>

                            <div className="flex items-center gap-4">
                                <Button
                                    disabled={processing}
                                    data-test="update-password-button"
                                >
                                    Opslaan
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>

            <ManageTwoFactor
                canManageTwoFactor={props.canManageTwoFactor}
                requiresConfirmation={props.requiresConfirmation}
                twoFactorEnabled={props.twoFactorEnabled}
            />
        </>
    );
}

Security.layout = {
    breadcrumbs: [
        {
            title: 'Beveiligingsinstellingen',
            href: edit(),
        },
    ],
};

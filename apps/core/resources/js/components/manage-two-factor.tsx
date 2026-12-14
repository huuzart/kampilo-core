import { Form } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import Heading from '@/components/heading';
import TwoFactorRecoveryCodes from '@/components/two-factor-recovery-codes';
import TwoFactorSetupModal from '@/components/two-factor-setup-modal';
import { Button } from '@/components/ui/button';
import { useTwoFactorAuth } from '@/hooks/use-two-factor-auth';
import { disable, enable } from '@/routes/two-factor';

export type Props = {
    canManageTwoFactor?: boolean;
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
};

export default function ManageTwoFactor(props: Props) {
    const requiresConfirmation = props.requiresConfirmation ?? false;
    const twoFactorEnabled = props.twoFactorEnabled ?? false;

    const {
        qrCodeSvg,
        hasSetupData,
        manualSetupKey,
        clearSetupData,
        clearTwoFactorAuthData,
        fetchSetupData,
        recoveryCodesList,
        fetchRecoveryCodes,
        errors,
    } = useTwoFactorAuth();
    const [showSetupModal, setShowSetupModal] = useState<boolean>(false);
    const prevTwoFactorEnabled = useRef(twoFactorEnabled);
    const requestFinished = useRef(false);
    const [failure, setFailure] = useState<string | null>(null);
    const [status, setStatus] = useState<string | null>(null);
    const startRequest = () => {
        requestFinished.current = false;
        setFailure(null);
        setStatus(null);
    };
    const failRequest = (errors?: Record<string, string>) => {
        requestFinished.current = true;
        setFailure(
            errors?.account_security ??
                'De MFA-wijziging kon niet worden voltooid. Vernieuw deze beveiligingspagina en bevestig je wachtwoord als daarom wordt gevraagd. Probeer daarna opnieuw.',
        );
    };
    const finishRequest = () => {
        if (!requestFinished.current) failRequest();
    };

    useEffect(() => {
        if (prevTwoFactorEnabled.current && !twoFactorEnabled) {
            clearTwoFactorAuthData();
        }

        if (!prevTwoFactorEnabled.current && twoFactorEnabled) {
            setFailure(null);
            setStatus(
                'Tweestapsverificatie is ingeschakeld voor je eigen account.',
            );
        }
        prevTwoFactorEnabled.current = twoFactorEnabled;
    }, [twoFactorEnabled, clearTwoFactorAuthData]);

    if (!(props.canManageTwoFactor ?? false)) {
        return null;
    }

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title="Tweestapsverificatie (MFA)"
                description="Beveilig je eigen account met een authenticator-app."
            />
            {failure && (
                <p
                    role="alert"
                    className="rounded-lg border border-destructive p-4 text-sm text-destructive"
                >
                    {failure}
                </p>
            )}
            {status && (
                <p
                    role="status"
                    className="rounded-lg border border-border p-4 text-sm"
                >
                    {status}
                </p>
            )}
            {twoFactorEnabled ? (
                <div className="flex flex-col items-start justify-start space-y-4">
                    <p className="text-sm text-muted-foreground">
                        Bij het aanmelden gebruik je naast je wachtwoord een
                        code uit je authenticator-app.
                    </p>

                    <div className="relative inline">
                        <Form
                            {...disable.form()}
                            onStart={startRequest}
                            onError={failRequest}
                            onCancel={failRequest}
                            onFinish={finishRequest}
                            onSuccess={() => {
                                requestFinished.current = true;
                                setStatus(
                                    'Tweestapsverificatie is uitgeschakeld voor je eigen account.',
                                );
                            }}
                        >
                            {({ processing }) => (
                                <Button
                                    variant="destructive"
                                    type="submit"
                                    disabled={processing}
                                >
                                    MFA uitschakelen
                                </Button>
                            )}
                        </Form>
                    </div>

                    <TwoFactorRecoveryCodes
                        recoveryCodesList={recoveryCodesList}
                        fetchRecoveryCodes={fetchRecoveryCodes}
                        errors={errors}
                    />
                </div>
            ) : (
                <div className="flex flex-col items-start justify-start space-y-4">
                    <p className="text-sm text-muted-foreground">
                        Kies MFA inschakelen, scan de QR-code met je
                        authenticator-app en bevestig de actuele code. MFA is
                        pas actief na die bevestiging.
                    </p>

                    <div>
                        {hasSetupData ? (
                            <Button onClick={() => setShowSetupModal(true)}>
                                <ShieldCheck />
                                Instellen hervatten
                            </Button>
                        ) : (
                            <Form
                                {...enable.form()}
                                onStart={startRequest}
                                onError={failRequest}
                                onCancel={failRequest}
                                onFinish={finishRequest}
                                onSuccess={() => {
                                    requestFinished.current = true;
                                    setStatus(
                                        'De MFA-instelling is voorbereid. Rond het scannen en de codebevestiging af om MFA in te schakelen.',
                                    );
                                    setShowSetupModal(true);
                                }}
                            >
                                {({ processing }) => (
                                    <Button type="submit" disabled={processing}>
                                        MFA inschakelen
                                    </Button>
                                )}
                            </Form>
                        )}
                    </div>
                </div>
            )}

            <TwoFactorSetupModal
                isOpen={showSetupModal}
                onClose={() => setShowSetupModal(false)}
                requiresConfirmation={requiresConfirmation}
                twoFactorEnabled={twoFactorEnabled}
                qrCodeSvg={qrCodeSvg}
                manualSetupKey={manualSetupKey}
                clearSetupData={clearSetupData}
                fetchSetupData={fetchSetupData}
                errors={errors}
            />
        </div>
    );
}

// Components
import { Form, Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { status?: string }) {
    return (
        <>
            <Head title="Je accountadres bevestigen" />

            {status === 'verification-link-sent' && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    Controleer je mailbox en spammap voor de bevestigingslink.
                </div>
            )}

            <Form {...send.form()} className="space-y-6 text-center">
                {({ processing, errors }) => (
                    <>
                        <InputError message={errors.verification} />
                        <Button disabled={processing} variant="secondary">
                            {processing && <Spinner />}
                            Bevestigingsmail voor mijn account aanvragen
                        </Button>

                        <TextLink
                            href={logout()}
                            className="mx-auto block text-sm"
                        >
                            Afmelden
                        </TextLink>
                    </>
                )}
            </Form>
        </>
    );
}

VerifyEmail.layout = {
    title: 'Je accountadres bevestigen',
    description:
        'Bevestig het e-mailadres van je account. Dit geldt voor je account bij alle organisaties; een onboardingmail voor een organisatie wordt vanuit Control aangevraagd.',
};

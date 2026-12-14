import { Head, Link, useForm } from '@inertiajs/react';
import { Button } from '@kampilo/ui/components/button';
import { Input } from '@kampilo/ui/components/input';
import { Label } from '@kampilo/ui/components/label';
import { useState } from 'react';
import InputError from '@/components/input-error';

export default function PrivilegedMfaChallenge({
    returnPath,
    submitUrl,
}: {
    returnPath: string;
    submitUrl: string;
}) {
    const form = useForm({ code: '' });
    const [failure, setFailure] = useState<string | null>(null);
    return (
        <>
            <Head title="MFA opnieuw bevestigen" />
            <div className="space-y-5">
                <h1 className="text-2xl font-bold">MFA opnieuw bevestigen</h1>
                <p className="text-sm leading-relaxed text-muted-foreground">
                    Vul de huidige code uit je authenticator in om verder te
                    gaan. Je blijft aangemeld. Daarna keer je terug en kun je je
                    aanvraag opnieuw versturen.
                </p>
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (form.processing) return;
                        setFailure(null);
                        form.post(submitUrl, {
                            onError: () => form.reset('code'),
                            onHttpException: () => {
                                setFailure(
                                    'De bevestiging is niet gelukt. Vernieuw de pagina en probeer opnieuw.',
                                );
                                return false;
                            },
                            onNetworkError: () => {
                                setFailure(
                                    'De verbinding is onderbroken. Probeer opnieuw zodra je verbinding hebt.',
                                );
                                return false;
                            },
                            onFinish: () => form.reset('code'),
                        });
                    }}
                >
                    <div className="space-y-2">
                        <Label htmlFor="mfa-code">Authenticatiecode</Label>
                        <Input
                            id="mfa-code"
                            name="code"
                            type="text"
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            pattern="[0-9]{6}"
                            minLength={6}
                            maxLength={6}
                            value={form.data.code}
                            onChange={(event) =>
                                form.setData('code', event.target.value)
                            }
                            required
                            autoFocus
                            aria-invalid={!!form.errors.code}
                            aria-describedby={
                                form.errors.code ? 'mfa-code-error' : undefined
                            }
                        />
                        <InputError
                            id="mfa-code-error"
                            message={form.errors.code}
                        />
                    </div>
                    {failure && (
                        <p role="alert" className="text-sm text-destructive">
                            {failure}
                        </p>
                    )}
                    <Button type="submit" disabled={form.processing}>
                        {form.processing ? 'Bevestigen…' : 'MFA bevestigen'}
                    </Button>
                </form>
                <Link
                    href={returnPath}
                    className="inline-flex min-h-11 items-center text-sm underline"
                >
                    Terug zonder bevestigen
                </Link>
            </div>
        </>
    );
}

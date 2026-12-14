import { useForm } from '@inertiajs/react';
import { Button } from '@kampilo/ui/components/button';
import { Switch } from '@kampilo/ui/components/switch';
import { useState } from 'react';
import { panel, SecurityNote } from '@/components/access/common';
import { CatalogVersion } from '@/components/contacts/catalog-fields';
import { useContactRequestKey } from '@/components/contacts/use-contact-request-key';
import { useCatalogRecheck } from '@/components/contacts/catalog-recheck';
import type { Contact, ContactAccess } from '@/components/access/types';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

export function ContactAccountStatus({
    contact,
    access,
    canSuspend,
    canReactivate,
    base,
}: {
    contact: Contact;
    access: ContactAccess;
    canSuspend: boolean;
    canReactivate: boolean;
    base: string;
}) {
    const active = access.status === 'active';
    const accepted = active || access.status === 'suspended';
    const available =
        accepted &&
        typeof access.membershipId === 'string' &&
        typeof access.membershipVersion === 'number' &&
        (active ? canSuspend : canReactivate);
    const [open, setOpen] = useState(false);
    const { blocked, confirmedRead } = useCatalogRecheck();
    const [openedRead, setOpenedRead] = useState(confirmedRead);
    const [desired, setDesired] = useState<'active' | 'suspended'>(
        active ? 'active' : 'suspended',
    );
    const [failure, setFailure] = useState<string | null>(null);
    const [saved, setSaved] = useState(false);
    const requestKey = useContactRequestKey();
    const [baseline, setBaseline] = useState({
        version: contact.version,
        membershipVersion: access.membershipVersion,
        status: access.status,
    });
    const changed =
        baseline.membershipVersion !== access.membershipVersion ||
        baseline.status !== access.status;
    const stale = baseline.version !== contact.version || changed;
    const form = useForm({
        status: desired,
        version: contact.version,
        membershipVersion: access.membershipVersion,
        idempotencyKey: crypto.randomUUID(),
    });
    return (
        <section className={panel}>
            <h2 className="text-xl font-bold">
                Aanmeldtoegang tot deze organisatie
            </h2>
            <p className="text-sm text-muted-foreground">
                Blokkeer of heractiveer de toegang tot deze organisatie. De
                gekozen groepen blijven bewaard. Heractiveren herstelt alleen de
                toegang die volgens de actuele rechten, licentie en
                beveiligingsregels is toegestaan.
            </p>
            {accepted ? (
                <label className="flex min-h-11 items-center gap-3 rounded-lg border border-border p-3">
                    <Switch
                        checked={active}
                        disabled={blocked || !available || form.processing}
                        onCheckedChange={(enabled) => {
                            if (blocked || !available || form.processing)
                                return;
                            setOpenedRead(confirmedRead);
                            setDesired(enabled ? 'active' : 'suspended');
                            setBaseline({
                                version: contact.version,
                                membershipVersion: access.membershipVersion,
                                status: access.status,
                            });
                            setFailure(null);
                            setSaved(false);
                            setOpen(true);
                        }}
                    />
                    <span>
                        {active
                            ? 'Aanmeldtoegang actief'
                            : 'Aanmeldtoegang geblokkeerd'}
                    </span>
                </label>
            ) : (
                <p className="text-sm text-muted-foreground">
                    Aanmeldtoegang kan pas worden beheerd na een geaccepteerde
                    accountkoppeling.
                </p>
            )}
            <p className="text-sm text-muted-foreground">
                De laatste bruikbare SuperAdmin blijft beschermd. Zorg eerst
                voor een andere actieve, bevestigde beheerder met MFA.
            </p>
            {accepted && !available && (
                <p className="text-sm text-muted-foreground">
                    Je kunt de huidige status bekijken. Deze wijziging is op dit
                    moment niet toegestaan.
                </p>
            )}
            {saved && (
                <p role="status">
                    De aanmeldtoegang tot deze organisatie is bijgewerkt.
                </p>
            )}
            <Dialog
                open={
                    open &&
                    available &&
                    !blocked &&
                    openedRead === confirmedRead
                }
                onOpenChange={(value) => {
                    if (!form.processing) setOpen(value);
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {desired === 'active'
                                ? 'Aanmeldtoegang heractiveren?'
                                : 'Aanmeldtoegang blokkeren?'}
                        </DialogTitle>
                        <DialogDescription>
                            {desired === 'active'
                                ? `${contact.firstName} ${contact.lastName} kan deze organisatie weer openen voor zover de actuele rechten dit toestaan.`
                                : `${contact.firstName} ${contact.lastName} kan zich daarna niet meer aanmelden voor deze organisatie. De groepsinstellingen blijven bewaard.`}
                        </DialogDescription>
                    </DialogHeader>
                    <SecurityNote />
                    <CatalogVersion
                        expected={baseline.version}
                        current={contact.version}
                        changed={changed}
                        errors={form.errors}
                        latest={{
                            Aanmeldtoegang: active ? 'Actief' : 'Geblokkeerd',
                        }}
                        onUseCurrent={() => {
                            setBaseline({
                                version: contact.version,
                                membershipVersion: access.membershipVersion,
                                status: access.status,
                            });
                            form.setData('idempotencyKey', crypto.randomUUID());
                            form.clearErrors();
                            setFailure(null);
                        }}
                    />
                    {failure && (
                        <p role="alert" className="text-sm text-destructive">
                            {failure}
                        </p>
                    )}
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.processing}
                            onClick={() => setOpen(false)}
                        >
                            Annuleren
                        </Button>
                        <Button
                            type="button"
                            variant={
                                desired === 'active' ? 'default' : 'destructive'
                            }
                            disabled={
                                blocked ||
                                !available ||
                                form.processing ||
                                stale ||
                                openedRead !== confirmedRead
                            }
                            onClick={() => {
                                if (
                                    blocked ||
                                    !available ||
                                    form.processing ||
                                    stale ||
                                    openedRead !== confirmedRead
                                )
                                    return;
                                setFailure(null);
                                const payload = {
                                    status: desired,
                                    version: baseline.version,
                                    membershipVersion:
                                        baseline.membershipVersion,
                                };
                                const idempotencyKey = requestKey(
                                    [base, payload],
                                    form.data.idempotencyKey,
                                );
                                form.setData('idempotencyKey', idempotencyKey);
                                form.transform(() => ({
                                    ...payload,
                                    idempotencyKey,
                                }));
                                form.post(base + '/account-status', {
                                    preserveScroll: true,
                                    onSuccess: () => {
                                        setOpen(false);
                                        setSaved(true);
                                        form.setData(
                                            'idempotencyKey',
                                            crypto.randomUUID(),
                                        );
                                    },
                                    onError: () =>
                                        setFailure(
                                            'De wijziging kon niet worden opgeslagen. Controleer je MFA en de actuele toegang. De laatste bruikbare SuperAdmin blijft beschermd.',
                                        ),
                                    onHttpException: (response) => {
                                        const message =
                                            response.status === 409 ||
                                            response.status === 412
                                                ? 'De gegevens zijn intussen gewijzigd. Je keuze is bewaard. Haal de huidige gegevens op en vergelijk voordat je opnieuw bevestigt.'
                                                : 'De wijziging is niet bevestigd. Controleer je actuele toegang en MFA. Je keuze is bewaard.';
                                        setFailure(message);
                                        if (
                                            response.status === 409 ||
                                            response.status === 412
                                        )
                                            form.setError('version', message);
                                        return false;
                                    },
                                    onNetworkError: () => {
                                        setFailure(
                                            'De verbinding is onderbroken. De wijziging is niet bevestigd. Je keuze is bewaard; een ongewijzigde herhaling gebruikt dezelfde aanvraag.',
                                        );
                                        return false;
                                    },
                                });
                            }}
                        >
                            {form.processing ? 'Opslaan…' : 'Bevestigen'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </section>
    );
}

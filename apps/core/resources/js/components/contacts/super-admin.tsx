import { useForm } from '@inertiajs/react';
import { Button } from '@kampilo/ui/components/button';
import { Switch } from '@kampilo/ui/components/switch';
import { useRef, useState } from 'react';
import { panel, SecurityNote } from '@/components/access/common';
import { CatalogVersion } from '@/components/contacts/catalog-fields';
import { useContactRequestKey } from '@/components/contacts/use-contact-request-key';
import { useCatalogRecheck } from '@/components/contacts/catalog-recheck';
import type {
    Contact,
    ContactAccess,
    CoreAccount,
    SuperAdminRemoval,
} from '@/components/access/types';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

export function ContactSuperAdmin({
    contact,
    account,
    access,
    assigned,
    targetMfaEnabled,
    canManage,
    base,
    removal = null,
}: {
    contact: Contact;
    account: CoreAccount | null;
    access: ContactAccess;
    assigned: boolean | null;
    targetMfaEnabled: boolean | null;
    canManage: boolean;
    base: string;
    removal?: SuperAdminRemoval | null;
}) {
    const [open, setOpen] = useState(false);
    const { blocked, confirmedRead } = useCatalogRecheck();
    const [openedRead, setOpenedRead] = useState(confirmedRead);
    const latestConfirmedRead = useRef(confirmedRead);
    latestConfirmedRead.current = confirmedRead;
    const [desired, setDesired] = useState(assigned === true);
    const [failure, setFailure] = useState<string | null>(null);
    const [protectedAt, setProtectedAt] = useState<number | null>(null);
    const requestKey = useContactRequestKey();
    const [baseline, setBaseline] = useState({
        version: contact.version,
        assigned,
    });
    const stale =
        baseline.version !== contact.version || baseline.assigned !== assigned;
    const form = useForm({
        enabled: assigned === true,
        version: contact.version,
        idempotencyKey: crypto.randomUUID(),
    });
    const removalAllowed =
        removal?.allowed === true && removal.reason === 'available';
    const protectedByResponse =
        protectedAt !== null &&
        (confirmedRead <= protectedAt || !removalAllowed);
    const lastProtected =
        assigned === true &&
        (protectedByResponse ||
            (removal?.allowed === false &&
                removal.reason === 'last_super_admin_protected'));
    const removalExplanation =
        assigned !== true || !canManage
            ? null
            : lastProtected
              ? 'Deze gebruiker is de laatste bruikbare SuperAdmin. Stel eerst een andere actieve, bevestigde SuperAdmin met MFA in. Daarna kun je deze toekenning intrekken. Ververs de contactfiche na die wijziging.'
              : !removalAllowed
                ? 'De controle voor het intrekken van SuperAdmin is niet beschikbaar. Ververs de contactfiche. Tot de actuele controle bekend is, kun je deze toekenning niet intrekken.'
                : null;
    const available =
        typeof assigned === 'boolean' &&
        canManage &&
        account !== null &&
        access.status === 'active' &&
        (assigned || (contact.profileComplete && targetMfaEnabled === true)) &&
        (!assigned || (removalAllowed && !protectedByResponse));
    const readiness =
        'Om SuperAdmin te worden stelt deze contactpersoon eerst MFA in via het eigen Mijn account, Beveiliging. Alleen de account-eigenaar kan die MFA instellen. Een bestaande SuperAdmin-toekenning kan worden ingetrokken; de laatste bruikbare beheerder blijft beschermd.';
    return (
        <section className={panel}>
            <h2 className="text-xl font-bold">
                SuperAdmin van deze organisatie
            </h2>
            <p className="text-sm text-muted-foreground">
                Een SuperAdmin beheert de instellingen en toegang binnen deze
                organisatie. Meerdere contacten kunnen deze rol hebben. Deze rol
                geeft geen toegang tot Control of andere organisaties.
            </p>
            <label className="flex min-h-11 items-center gap-3 rounded-lg border border-border p-3">
                <Switch
                    checked={assigned === true}
                    title={removalExplanation ?? readiness}
                    aria-describedby={[
                        'super-admin-readiness-' + contact.id,
                        removalExplanation
                            ? 'super-admin-removal-' + contact.id
                            : null,
                    ]
                        .filter(Boolean)
                        .join(' ')}
                    disabled={blocked || !available || form.processing}
                    onCheckedChange={(enabled) => {
                        if (
                            blocked ||
                            !available ||
                            form.processing ||
                            enabled === assigned
                        )
                            return;
                        setDesired(enabled);
                        setOpenedRead(confirmedRead);
                        setBaseline({ version: contact.version, assigned });
                        setFailure(null);
                        setOpen(true);
                    }}
                />
                <span>
                    SuperAdmin{' '}
                    {assigned === null
                        ? 'status niet beschikbaar'
                        : assigned
                          ? 'toegewezen'
                          : 'niet toegewezen'}
                </span>
            </label>
            {removalExplanation && (
                <p
                    id={'super-admin-removal-' + contact.id}
                    role={protectedByResponse ? 'alert' : undefined}
                    className="rounded-xl border border-border bg-accent p-4 text-sm text-accent-foreground"
                >
                    {removalExplanation}
                </p>
            )}
            <p className="text-sm text-muted-foreground">
                Herkomst: beschermde groep Tenant SuperAdmin. Het laatste
                bruikbare beheerdersaccount kan niet worden verwijderd. Zorg
                eerst voor een andere actieve, bevestigde SuperAdmin die MFA kan
                gebruiken.
            </p>
            <p
                id={'super-admin-readiness-' + contact.id}
                className="text-sm text-muted-foreground"
            >
                {readiness}
            </p>
            {!available && !removalExplanation && (
                <p className="text-sm text-muted-foreground">
                    {!account || access.status !== 'active'
                        ? 'SuperAdmin toekennen kan pas na een geaccepteerde accountkoppeling.'
                        : !assigned && !contact.profileComplete
                          ? 'Vul eerst de verplichte contactgegevens aan.'
                          : !assigned && targetMfaEnabled !== true
                            ? 'Deze contactpersoon moet eerst MFA op het eigen account instellen voordat SuperAdmin kan worden toegekend.'
                            : 'Je kunt deze toekenning bekijken. Wijzigen is op dit moment niet toegestaan.'}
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
                            {desired
                                ? 'SuperAdmin toekennen?'
                                : 'SuperAdmin intrekken?'}
                        </DialogTitle>
                        <DialogDescription>
                            {desired
                                ? `${contact.firstName} ${contact.lastName} kan daarna de instellingen en toegang van deze organisatie beheren.`
                                : `De beschermde SuperAdmin-toekenning voor ${contact.firstName} ${contact.lastName} wordt verwijderd. Andere toegekende groepen blijven gelden.`}
                        </DialogDescription>
                    </DialogHeader>
                    <SecurityNote />
                    <CatalogVersion
                        expected={baseline.version}
                        current={contact.version}
                        changed={baseline.assigned !== assigned}
                        errors={form.errors}
                        latest={{
                            SuperAdmin:
                                assigned === true
                                    ? 'Toegewezen'
                                    : assigned === false
                                      ? 'Niet toegewezen'
                                      : 'Niet beschikbaar',
                        }}
                        onUseCurrent={() => {
                            setBaseline({ version: contact.version, assigned });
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
                            variant={desired ? 'default' : 'destructive'}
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
                                    enabled: desired,
                                    version: baseline.version,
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
                                form.post(base + '/super-admin', {
                                    preserveScroll: true,
                                    onSuccess: () => {
                                        setOpen(false);
                                        form.setData(
                                            'idempotencyKey',
                                            crypto.randomUUID(),
                                        );
                                    },
                                    onError: (errors) => {
                                        if (
                                            errors.superAdmin ===
                                            'last_super_admin_protected'
                                        ) {
                                            setProtectedAt(
                                                latestConfirmedRead.current,
                                            );
                                            setOpen(false);
                                            setFailure(null);
                                        } else {
                                            setFailure(
                                                'De wijziging kon niet worden opgeslagen. Controleer je MFA en de actuele beheerders. De laatste bruikbare SuperAdmin blijft beschermd.',
                                            );
                                        }
                                    },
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

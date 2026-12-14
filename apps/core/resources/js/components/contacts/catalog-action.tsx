import { useForm } from '@inertiajs/react';
import { Button } from '@kampilo/ui/components/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@kampilo/ui/components/dialog';
import { useRef, useState } from 'react';
import { CatalogFeedback } from './catalog-fields';
import { useCatalogRecheck } from './catalog-recheck';
import { useContactRequestKey } from './use-contact-request-key';

export function CatalogAction({
    label,
    description,
    url,
    version,
    method = 'post',
    destructive = false,
}: {
    label: string;
    description: string;
    url: string;
    version: number;
    method?: 'post' | 'delete';
    destructive?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const { blocked, confirmedRead } = useCatalogRecheck();
    const [openedRead, setOpenedRead] = useState(confirmedRead);
    const trigger = useRef<HTMLButtonElement>(null);
    const form = useForm({ version, idempotencyKey: crypto.randomUUID() });
    const requestKey = useContactRequestKey();
    return (
        <>
            <Button
                ref={trigger}
                type="button"
                variant="outline"
                className="min-h-11"
                disabled={blocked || form.processing}
                onClick={() => {
                    if (blocked || form.processing) return;
                    setOpenedRead(confirmedRead);
                    form.setData('version', version);
                    form.clearErrors();
                    setOpen(true);
                }}
            >
                {label}
            </Button>
            <Dialog
                open={open && !blocked && openedRead === confirmedRead}
                onOpenChange={(value) => {
                    if (!form.processing) setOpen(value);
                }}
            >
                <DialogContent
                    onCloseAutoFocus={(event) => {
                        event.preventDefault();
                        trigger.current?.focus();
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>{label}</DialogTitle>
                        <DialogDescription>{description}</DialogDescription>
                    </DialogHeader>
                    <CatalogFeedback errors={form.errors} />
                    <p className="text-sm text-muted-foreground">
                        Deze wijziging vraagt een actuele MFA-controle.
                    </p>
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
                            variant={destructive ? 'destructive' : 'default'}
                            disabled={
                                blocked ||
                                form.processing ||
                                openedRead !== confirmedRead
                            }
                            onClick={() => {
                                if (
                                    blocked ||
                                    form.processing ||
                                    openedRead !== confirmedRead
                                )
                                    return;
                                const payload = { version: form.data.version };
                                const idempotencyKey = requestKey(
                                    [method, url, payload],
                                    form.data.idempotencyKey,
                                );
                                form.setData('idempotencyKey', idempotencyKey);
                                form.transform(() => ({
                                    ...payload,
                                    idempotencyKey,
                                }));
                                form.submit(method, url, {
                                    preserveScroll: true,
                                    onSuccess: () => {
                                        setOpen(false);
                                        form.setData(
                                            'idempotencyKey',
                                            crypto.randomUUID(),
                                        );
                                    },
                                });
                            }}
                        >
                            {form.processing ? 'Opslaan…' : label}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

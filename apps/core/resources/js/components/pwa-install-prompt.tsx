import { Download, MonitorSmartphone } from 'lucide-react';
import { useEffect, useState, useSyncExternalStore } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { allowsPreferences, subscribeCookieChoice } from '@/lib/cookie-preferences';
import { Label } from '@/components/ui/label';
import {
    deferPwaPrompt,
    markPwaPromptShown,
    requestPwaInstallation,
    suppressPwaPrompt,
    usePwaInstall,
} from '@/pwa/install';

export default function PwaInstallPrompt() {
    const state = usePwaInstall();
    const enabled = useSyncExternalStore(subscribeCookieChoice, allowsPreferences, () => false);
    const [open, setOpen] = useState(false);
    const [neverShow, setNeverShow] = useState(false);
    const [savingFailed, setSavingFailed] = useState(false);
    const [installing, setInstalling] = useState(false);

    useEffect(() => {
        if (!enabled) {
            setOpen(false);
            setNeverShow(false);
            return;
        }
        if (
            state.platform === 'installed' ||
            state.platform === 'unsupported' ||
            state.suppressed ||
            state.coolingDown ||
            state.shownThisSession
        ) {
            return;
        }
        const timer = window.setTimeout(() => {
            if (!allowsPreferences()) return;
            markPwaPromptShown();
            setOpen(true);
        }, 15000);
        return () => window.clearTimeout(timer);
    }, [enabled, state]);

    const rememberClose = () => {
        if (neverShow) {
            setSavingFailed(!suppressPwaPrompt());
        } else {
            deferPwaPrompt();
        }
    };

    const install = async () => {
        if (state.platform !== 'prompt') return;
        setInstalling(true);
        try {
            if (neverShow && !suppressPwaPrompt()) setSavingFailed(true);
            await requestPwaInstallation();
            setOpen(false);
        } finally {
            setInstalling(false);
        }
    };

    return (
        <Dialog
            open={enabled && open}
            onOpenChange={(next) => {
                if (!next && open && !installing) rememberClose();
                setOpen(next);
            }}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <MonitorSmartphone aria-hidden="true" />
                        Kampilo op je apparaat zetten?
                    </DialogTitle>
                    <DialogDescription>
                        Open Kampilo sneller vanaf je beginscherm, Windows
                        Startmenu of bureaublad. Je gebruikt dezelfde veilige
                        account- en organisatierechten.
                    </DialogDescription>
                </DialogHeader>

                {state.platform === 'ios' && (
                    <ol className="list-decimal space-y-2 pl-5 text-sm">
                        <li>Open Kampilo in Safari.</li>
                        <li>Tik op Deel.</li>
                        <li>Kies Zet op beginscherm.</li>
                        <li>Schakel Open als web-app in en tik op Voeg toe.</li>
                    </ol>
                )}

                <div className="flex items-start gap-3 rounded-lg bg-muted/50 p-3">
                    <Checkbox
                        id="pwa-never-show"
                        checked={neverShow}
                        onCheckedChange={(checked) =>
                            setNeverShow(checked === true)
                        }
                    />
                    <Label htmlFor="pwa-never-show" className="leading-5">
                        Niet meer tonen op dit apparaat
                    </Label>
                </div>
                {savingFailed && (
                    <p role="alert" className="text-sm text-destructive">
                        Je browser kon deze keuze niet blijvend bewaren. Deze
                        sessie blijft verder werken.
                    </p>
                )}

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => {
                            rememberClose();
                            setOpen(false);
                        }}
                    >
                        Nu niet
                    </Button>
                    {state.platform === 'prompt' ? (
                        <Button
                            type="button"
                            disabled={installing}
                            onClick={() => void install()}
                        >
                            <Download aria-hidden="true" />
                            {installing
                                ? 'Installatievenster openen…'
                                : 'Kampilo installeren'}
                        </Button>
                    ) : (
                        <Button
                            type="button"
                            onClick={() => {
                                rememberClose();
                                setOpen(false);
                            }}
                        >
                            Ik heb de stappen bekeken
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

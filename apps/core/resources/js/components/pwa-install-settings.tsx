import { Download, RotateCcw } from 'lucide-react';
import { useState, useSyncExternalStore } from 'react';
import { allowsPreferences, subscribeCookieChoice } from '@/lib/cookie-preferences';
import { Button } from '@/components/ui/button';
import {
    requestPwaInstallation,
    resetPwaPromptPreference,
    usePwaInstall,
} from '@/pwa/install';

export default function PwaInstallSettings() {
    const state = usePwaInstall();
    const enabled = useSyncExternalStore(subscribeCookieChoice, allowsPreferences, () => false);
    const [message, setMessage] = useState<string | null>(null);
    const [installing, setInstalling] = useState(false);

    const install = async () => {
        setInstalling(true);
        try {
            const result = await requestPwaInstallation();
            setMessage(
                result?.outcome === 'accepted'
                    ? 'Kampilo is aan je apparaat toegevoegd.'
                    : 'De installatie is niet voltooid. Je kunt later opnieuw proberen.',
            );
        } finally {
            setInstalling(false);
        }
    };

    return (
        <section aria-labelledby="pwa-install-heading" className="space-y-4">
            <div className="space-y-2">
                <h2 id="pwa-install-heading" className="text-xl font-semibold">
                    Kampilo installeren
                </h2>
                <p className="text-sm leading-relaxed text-muted-foreground">
                    Gebruik Kampilo als app op Android, iPhone, iPad, Windows of
                    een ondersteunde desktopbrowser. Privégegevens worden niet
                    offline bewaard.
                </p>
            </div>

            {state.platform === 'installed' && (
                <p className="text-sm">
                    Kampilo is op dit apparaat als app geopend.
                </p>
            )}
            {state.platform === 'ios' && (
                <ol className="list-decimal space-y-2 pl-5 text-sm">
                    <li>Open Kampilo in Safari en tik op Deel.</li>
                    <li>Kies Zet op beginscherm.</li>
                    <li>Schakel Open als web-app in en tik op Voeg toe.</li>
                </ol>
            )}
            {state.platform === 'unsupported' && (
                <p className="text-sm text-muted-foreground">
                    Op Windows kun je Kampilo installeren vanuit Microsoft Edge
                    of Chrome zodra het installatie-icoon in de adresbalk
                    verschijnt. Open anders het browsermenu en kies Apps of
                    Kampilo installeren.
                </p>
            )}

            <div className="flex flex-wrap gap-3">
                {state.platform === 'prompt' && (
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
                )}
                {enabled && (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => {
                            resetPwaPromptPreference();
                            setMessage(
                                'De installatiehulp mag opnieuw worden getoond.',
                            );
                        }}
                    >
                        <RotateCcw aria-hidden="true" />
                        Installatiehulp opnieuw tonen
                    </Button>
                )}
            </div>
            {message && (
                <p role="status" className="text-sm">
                    {message}
                </p>
            )}
        </section>
    );
}

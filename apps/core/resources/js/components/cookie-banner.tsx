import { Cookie } from 'lucide-react';
import { useState, useSyncExternalStore } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog, DialogContent, DialogDescription, DialogTitle, DialogTrigger,
} from '@/components/ui/dialog';
import {
    getCookieChoice, includesPurpose, isTemporary, selectedChoice, setCookieChoice, subscribeCookieChoice, type CookieChoice,
} from '@/lib/cookie-preferences';

const linkClass = 'inline-flex min-h-11 items-center rounded-sm font-medium text-primary-text underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

function DetailsLinks() {
    return (
        <span className="inline-flex flex-wrap gap-x-4 text-sm">
            <a href="/cookies" className={linkClass}>Cookies en opslag</a>
            <a href="/privacy" className={linkClass}>Privacy en rechten</a>
        </span>
    );
}

function Choices({ onChoice }: { onChoice: (choice: CookieChoice) => void }) {
    return (
        <div className="grid min-w-0 gap-2 sm:grid-cols-2">
            {(['essential', 'preferences'] as const).map(choice => (
                <Button
                    type="button"
                    key={choice}
                    variant="outline"
                    className="h-auto min-h-11 min-w-0 border-border-strong px-3 py-2 whitespace-normal"
                    onClick={() => onChoice(choice)}
                >
                    {choice === 'essential' ? 'Alleen noodzakelijk' : 'Voorkeuren toestaan'}
                </Button>
            ))}
        </div>
    );
}

const explanation = 'Kampilo gebruikt noodzakelijke cookies om veilig aan te melden en formulieren te beveiligen. Met jouw toestemming onthouden we ook je weergave, eerdere stappen en keuzes voor installatiehulp op dit toestel.';
const temporary = 'Je browser kon de keuze niet opslaan. We gebruiken nu alleen noodzakelijke opslag. Bij een volgend bezoek krijg je de vraag opnieuw.';

function PurposeOptions({ initial, save }: { initial: CookieChoice | null; save: (choice: CookieChoice) => void }) {
    const [display, setDisplay] = useState(includesPurpose(initial, 'd'));
    const [trail, setTrail] = useState(includesPurpose(initial, 'n'));
    const [install, setInstall] = useState(includesPurpose(initial, 'i'));
    return (
        <details className="min-w-0 text-sm">
            <summary className="cursor-pointer rounded-sm py-3 font-semibold text-primary-text underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-ring">Per doel kiezen</summary>
            <fieldset className="mb-2 rounded-lg border p-3">
                <legend className="px-1 font-semibold">Wat mag Kampilo onthouden?</legend>
                {([
                    ['Weergave en zijbalk', display, setDisplay],
                    ['Eerdere stappen in dit tabblad', trail, setTrail],
                    ['Voorkeuren voor installatiehulp', install, setInstall],
                ] as const).map(([label, checked, onChange]) => (
                    <label className="flex min-h-11 cursor-pointer items-center gap-3" key={label}>
                        <input type="checkbox" className="size-5 shrink-0 accent-primary" checked={checked} onChange={event => onChange(event.target.checked)} />
                        {label}
                    </label>
                ))}
                <Button type="button" className="mt-1 min-h-11" onClick={() => save(selectedChoice(display, trail, install))}>Selectie bewaren</Button>
            </fieldset>
        </details>
    );
}

export function CookieBanner() {
    const choice = useSyncExternalStore(subscribeCookieChoice, getCookieChoice, () => null);
    const [feedback, setFeedback] = useState('');
    const [blocked, setBlocked] = useState(false);

    function choose(next: CookieChoice) {
        const saved = setCookieChoice(next);
        setBlocked(!saved);
        setFeedback(saved ? 'Je cookiekeuze is bewaard.' : temporary);
    }

    return (
        <>
            {choice === null && (
                <section aria-label="Cookiekeuze" className="border-b border-border bg-card text-card-foreground">
                    <div className="mx-auto grid max-w-5xl items-center gap-2 px-4 py-4 sm:px-6 lg:grid-cols-[1fr_auto] lg:gap-6">
                        <div className="min-w-0 space-y-1">
                            <h2 className="flex items-center gap-2 text-base font-semibold">
                                <Cookie className="size-5 shrink-0 text-primary-text" aria-hidden="true" />
                                Cookies op dit toestel
                            </h2>
                            <p className="text-sm leading-relaxed">{explanation}</p>
                            <p className="text-sm text-muted-foreground">
                                Je keuze geldt 180 dagen. Je kunt die altijd wijzigen.
                            </p>
                            <DetailsLinks />
                            <PurposeOptions initial={null} save={choose} />
                        </div>
                        <Choices onChoice={choose} />
                    </div>
                </section>
            )}
            <p role="status" className={blocked ? 'mx-auto max-w-5xl px-4 py-3 text-sm' : 'sr-only'}>
                {feedback}
            </p>
        </>
    );
}

export function CookieSettingsButton() {
    const choice = useSyncExternalStore(subscribeCookieChoice, getCookieChoice, () => null);
    const [open, setOpen] = useState(false);
    const [blocked, setBlocked] = useState(false);
    const [message, setMessage] = useState('');

    function change(next: CookieChoice) {
        if (!setCookieChoice(next)) {
            setBlocked(true);
            return;
        }
        setMessage(next === 'essential'
            ? 'Alleen noodzakelijke opslag is actief. Kampilo gebruikt de opgeslagen voorkeuren niet meer.'
            : 'De gekozen voorkeuren mogen op dit toestel worden bewaard.');
        setOpen(false);
    }

    return (
        <Dialog open={open} onOpenChange={next => {
            setBlocked(false);
            setMessage('');
            setOpen(next);
        }}>
            <DialogTrigger asChild>
                <button type="button" className={linkClass}>Cookiekeuze wijzigen</button>
            </DialogTrigger>
            <span className="sr-only" role="status">{message}</span>
            <DialogContent className="max-h-[90dvh] min-w-0 overflow-y-auto p-4 sm:p-6">
                <DialogTitle className="pr-8">Cookiekeuze wijzigen</DialogTitle>
                <DialogDescription className="leading-relaxed">{explanation}</DialogDescription>
                <p className="text-sm">
                    {choice !== null && choice !== 'essential' && !isTemporary() && !blocked
                        ? 'Je hebt voorkeuren toegestaan. Kies Alleen noodzakelijk om ze te wissen. Je blijft aangemeld.'
                        : 'Nu is alleen noodzakelijke opslag actief. Je kunt Kampilo zo blijven gebruiken.'}
                </p>
                <p className="text-sm text-muted-foreground">We bewaren je keuze 180 dagen in deze browser.</p>
                <DetailsLinks />
                <PurposeOptions key={choice ?? 'empty'} initial={choice} save={change} />
                <Choices onChoice={change} />
                {blocked && <p role="alert" className="text-sm">{temporary}</p>}
            </DialogContent>
        </Dialog>
    );
}

export function PrivacyLinks() {
    return (
        <nav aria-label="Privacy en cookies" className="flex flex-wrap items-center gap-x-4 text-sm">
            <DetailsLinks />
            <CookieSettingsButton />
        </nav>
    );
}

import { BellOff } from 'lucide-react';
import { useId } from 'react';

/** Availability only: no permission prompt, subscription, API or channel write exists. */
export function WebPushAvailability() {
    const id = useId();
    return (
        <section
            aria-labelledby={id + '-title'}
            className="space-y-4 rounded-lg border border-border p-5"
        >
            <div className="flex items-start justify-between gap-4">
                <div className="flex items-start gap-3">
                    <BellOff
                        className="mt-1 size-5 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <div>
                        <h2
                            id={id + '-title'}
                            className="text-lg font-semibold"
                        >
                            Web Push
                        </h2>
                        <p className="mt-1 text-sm font-medium text-muted-foreground">
                            Uit — nog niet beschikbaar
                        </p>
                    </div>
                </div>
                <input
                    id={id}
                    type="checkbox"
                    role="switch"
                    checked={false}
                    disabled
                    aria-labelledby={id + '-title'}
                    aria-describedby={id + '-help'}
                    className="relative mt-1 h-6 w-11 shrink-0 appearance-none rounded-full border border-input bg-muted before:absolute before:top-0.5 before:left-0.5 before:size-4 before:rounded-full before:bg-muted-foreground disabled:cursor-not-allowed"
                />
            </div>
            <p
                id={id + '-help'}
                className="max-w-2xl text-sm leading-relaxed text-muted-foreground"
            >
                De browser- en apparaatproef is nog open. Je kunt pushmeldingen
                daarom nog niet inschakelen. Deze pagina vraagt geen
                browsertoestemming en maakt geen apparaatkoppeling aan.
            </p>
        </section>
    );
}

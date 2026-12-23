import { ModulePanel } from '@kampilo/ui/components/module-overview';
import { useSyncExternalStore } from 'react';
import { CookieSettingsButton } from '@/components/cookie-banner';
import { LegalPage, LegalRow, type LegalProps } from '@/components/legal/legal-page';
import {
    includesPurpose,
    isTemporary,
    getCookieChoice,
    subscribeCookieChoice,
} from '@/lib/cookie-preferences';

function displayChoice() {
    const choice = getCookieChoice();
    return isTemporary() ? 'blocked' : choice;
}

function CurrentChoice() {
    const choice = useSyncExternalStore(subscribeCookieChoice, displayChoice, () => null);

    if (choice === 'blocked') {
        return 'Je browser kon je keuze niet bewaren. Kampilo bewaart nu geen extra voorkeuren.';
    }

    if (choice === 'preferences') {
        return 'Je staat toe dat Kampilo je voorkeuren op dit toestel onthoudt.';
    }

    if (choice && choice !== 'essential') {
        return 'Je geeft toestemming voor ' + [
            includesPurpose(choice, 'd') && 'weergave en zijbalk',
            includesPurpose(choice, 'n') && 'eerdere stappen',
            includesPurpose(choice, 'i') && 'installatiehulp',
        ].filter(Boolean).join(', ') + '.';
    }

    return choice === 'essential'
        ? 'Je koos voor alleen noodzakelijke opslag.'
        : 'Je hebt nog geen keuze gemaakt. Alleen noodzakelijke opslag is actief.';
}

export default function Cookies({ legal }: LegalProps) {
    return (
        <LegalPage
            title="Cookies en browseropslag"
            topic={{
                title: 'Je cookiekeuze aanpassen',
                description: 'Je kunt je keuze op elk moment wijzigen.',
                steps: [
                    'Open Cookiekeuze wijzigen.',
                    'Via Per doel kiezen kun je afzonderlijke voorkeuren selecteren en bewaren.',
                    'Kies Alleen noodzakelijk om extra opslag te weigeren of je eerdere toestemming in te trekken.',
                    'Kies Voorkeuren toestaan als je wilt dat Kampilo je instellingen onthoudt.',
                ],
                access: 'Iedereen, ook zonder aanmelding.',
            }}
        >
            <ModulePanel title="Je keuze" actions={<CookieSettingsButton />}>
                <LegalRow title="In deze browser">
                    <p role="status" className="font-semibold text-primary-text">
                        <CurrentChoice />
                    </p>
                    <p>
                        {legal.operator} gebruikt cookies om Kampilo te laten
                        werken. Je keuze geldt op dit webadres, ook als iemand
                        anders dezelfde browser gebruikt. Je kunt je zonder
                        extra voorkeuren aanmelden en Kampilo gebruiken.
                    </p>
                    <p>
                        Kies <strong>Alleen noodzakelijk</strong> om de
                        opgeslagen voorkeuren hieronder te verwijderen.
                        Deze keuze meldt je niet af.
                    </p>
                </LegalRow>
            </ModulePanel>

            <ModulePanel title="Noodzakelijke opslag">
                <LegalRow title="Sessie en beveiliging">
                    <p>
                        Met de cookie <code>{legal.sessionCookie}</code> herkent
                        Kampilo je sessie. De cookie <code>XSRF-TOKEN</code>{' '}
                        helpt voorkomen dat een andere website namens jou een
                        formulier indient.
                    </p>
                    <p>
                        {legal.closeOnExit
                            ? 'Dit zijn sessiecookies. De browser verwijdert ze normaal bij het afsluiten.'
                            : 'De termijn van deze cookies begint bij gebruik opnieuw.'}{' '}
                        Je sessie verloopt na {legal.sessionMinutes}{' '}
                        {legal.sessionMinutes === 1 ? 'minuut' : 'minuten'} zonder activiteit.
                    </p>
                </LegalRow>
                <LegalRow title="Je cookiekeuze">
                    <p>
                        De cookie <code>kampilo_choice</code> onthoudt je
                        antwoord 180 dagen. Dat geldt ook als je alleen
                        noodzakelijke opslag kiest. Als je browser deze cookie
                        blokkeert, kan de vraag opnieuw verschijnen.
                    </p>
                </LegalRow>
                <LegalRow title="Aangemeld blijven">
                    <p>
                        Alleen als je bij het aanmelden dit vakje aanvinkt,
                        kan Kampilo je ook na je sessie herkennen. Daarvoor
                        gebruikt het een extra cookie waarvan de naam begint
                        met <code>remember_web_</code>. De ingestelde duur is{' '}
                        {legal.rememberDays} {legal.rememberDays === 1 ? 'dag' : 'dagen'}.
                        Meld je af om dit te stoppen.
                    </p>
                </LegalRow>
            </ModulePanel>

            <ModulePanel title="Alleen voor de gekozen doelen">
                <LegalRow title="Kleuren en zijbalk">
                    <p>
                        De cookie <code>appearance</code> onthoudt je keuze
                        voor licht, donker of systeem 365 dagen. De cookie{' '}
                        <code>sidebar_state</code> onthoudt zeven dagen of je
                        de zijbalk open of dicht liet.
                    </p>
                    <p>
                        Je browser bewaart je thema en kleurenpalet ook lokaal
                        zonder vaste einddatum. Als je cookiekeuze verloopt,
                        gebruikt Kampilo deze voorkeuren pas weer als je ze
                        opnieuw toestaat.
                    </p>
                </LegalRow>
                <LegalRow title="Eerdere stappen">
                    <p>
                        Kampilo kan tot 48 eerdere stappen in het tabblad
                        onthouden, inclusief paginatitels en bepaalde filters.
                        Zo kun je terugkeren naar een eerdere stap.
                    </p>
                </LegalRow>
                <LegalRow title="Installatiehulp">
                    <p>
                        Het tabblad onthoudt of je de installatievraag al
                        hebt gezien. Met <strong>Nu niet</strong> stel je de
                        vraag 30 dagen uit. Als je de vraag blijvend verbergt,
                        bewaart de browser die keuze tot je ze herstelt of de
                        websitegegevens wist.
                    </p>
                </LegalRow>
            </ModulePanel>

            <ModulePanel title="Op een gedeeld toestel">
                <LegalRow title="Na je bezoek">
                    <p>
                        Meld je af en sluit je tabbladen. Je browser kan in
                        de geschiedenis nog links met zoektermen of filters
                        bewaren. Je cookiekeuze wist die geschiedenis niet.
                    </p>
                    <p>
                        Om alles voor dit webadres op te ruimen, wis je in de
                        instellingen van je browser de cookies, de
                        websitegegevens en de bijbehorende geschiedenis.
                    </p>
                </LegalRow>
            </ModulePanel>
        </LegalPage>
    );
}

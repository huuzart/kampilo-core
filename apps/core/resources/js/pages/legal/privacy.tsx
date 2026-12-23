import { ModulePanel } from '@kampilo/ui/components/module-overview';
import { LegalPage, LegalRow, legalLink, type LegalProps } from '@/components/legal/legal-page';

export default function Privacy({ legal }: LegalProps) {
    return (
        <LegalPage
            title="Privacy en je rechten"
            topic={{
                title: 'Een vraag over je gegevens',
                description: 'Je kunt ook zonder account om uitleg vragen.',
                steps: [
                    'Neem voor een inschrijving of activiteit contact op met je vereniging.',
                    'Vermeld om welke activiteit het gaat en wat je wilt weten of aanpassen.',
                    'Stuur geen wachtwoorden, aanmeldcodes of medische verslagen mee.',
                ],
                access: 'Iedereen, ook wie alleen een uitnodiging heeft ontvangen.',
            }}
        >
            <ModulePanel title="Wie gebruikt je gegevens?">
                <LegalRow title="Je vereniging">
                    <p>
                        Je vereniging gebruikt Kampilo om bijvoorbeeld leden te
                        bereiken en activiteiten of maaltijden te plannen.
                        Daarvoor kan ze je naam, contactgegevens en deelname
                        bijhouden. Die gegevens kunnen van jou, een ouder of je
                        vereniging komen. Vraag je vereniging wie voor welke
                        taak toegang krijgt en hoelang de gegevens bewaard blijven.
                    </p>
                </LegalRow>
                <LegalRow title="Kinderen en ouders">
                    <p>
                        Klopt er iets niet aan je inschrijving? Vraag je
                        begeleider om samen te kijken. Je kunt ook een ouder
                        of iemand die je vertrouwt om hulp vragen.
                    </p>
                    <p>
                        Heeft de keuken informatie nodig over een allergie?
                        Vraag je begeleider hoe je dat veilig doorgeeft.
                        Zet medische gegevens niet in een gedeelde notitie.
                    </p>
                </LegalRow>
                <LegalRow title="Kampilo">
                    <p>
                        {legal.operator} biedt Kampilo aan en verzorgt de hosting
                        voor verenigingen. Kampilo gebruikt je e-mailadres voor
                        je account, bijvoorbeeld om je aan te melden of je
                        wachtwoord te herstellen.
                    </p>
                </LegalRow>
                <LegalRow title="Beveiliging en controle">
                    <p>
                        Om misbruik op te sporen registreert Kampilo ook toegang, wijzigingen en weigeringen.
                        Alleen de tenantbeheerder van je eigen vereniging kan na extra verificatie haar auditlog raadplegen.
                        Het technische aanmeldlog blijft daarvan gescheiden.
                    </p>
                    {legal.retention && <p>Op deze testomgeving bewaren we aanmeldpogingen 30 dagen na de laatste poging en toegangs- en wijzigingslogs 90 dagen. Afzonderlijke incidentdossiers worden apart beoordeeld.</p>}
                </LegalRow>
                <LegalRow title="Veilig aanmelden">
                    <p>
                        Kampilo registreert wanneer een aanmelding lukt,
                        mislukt of wordt tegengehouden. Bij een geslaagde
                        aanmelding staat ook je accountnummer in het log.
                        Om herhaalde pogingen te herkennen gebruikt Kampilo
                        codes voor de bron en het ingevulde adres.
                    </p>
                    <p>
                        Bij veel mislukte of geblokkeerde pogingen kan de
                        beheerder een samenvatting met aantallen krijgen.
                        Het aanmeldlog bevat geen wachtwoorden of aanmeldcodes.
                    </p>
                </LegalRow>
            </ModulePanel>

            <ModulePanel title="Wat kun je zelf doen?">
                <LegalRow title="Je gegevens opvragen">
                    <p>
                        Je mag vragen welke gegevens over jou worden gebruikt,
                        waarom en met wie ze worden gedeeld. Je kunt een kopie
                        vragen en fouten laten verbeteren.
                    </p>
                </LegalRow>
                <LegalRow title="Gebruik beperken">
                    <p>
                        Afhankelijk van je situatie kun je bezwaar maken of
                        vragen om gegevens te wissen, over te dragen of het
                        gebruik te beperken. Heb je toestemming gegeven? Dan
                        kun je die op elk moment intrekken.
                    </p>
                </LegalRow>
                <LegalRow title="Contact">
                    {legal.address && <p>Schrijf voor privacyvragen aan {legal.operator}, {legal.address}.</p>}
                    <p>
                        Neem voor vragen over je lidmaatschap of een activiteit
                        contact op met je vereniging, bijvoorbeeld via de
                        contactpersoon op je uitnodiging.
                    </p>
                    <p>
                        {legal.contact ? (
                            <>
                                Voor vragen over Kampilo kun je {legal.operator} bereiken op{' '}
                                <a className={legalLink} href={`mailto:${encodeURIComponent(legal.contact).replace('%40', '@')}`}>
                                    {legal.contact}
                                </a>.
                            </>
                        ) : (
                            <>
                                Het e-mailadres voor privacyvragen van {legal.operator} is nog niet
                                bevestigd. Vraag je vereniging om je vraag door te geven.
                            </>
                        )}
                    </p>
                </LegalRow>
                <LegalRow title="Meer hulp">
                    <p>
                        Bij de Belgische Gegevensbeschermingsautoriteit kun je{' '}
                        <a className={legalLink} rel="noreferrer" href="https://www.gegevensbeschermingsautoriteit.be/burger/privacy/wat-zijn-mijn-rechten">
                            je rechten nalezen
                        </a>{' '}
                        en informatie vinden over{' '}
                        <a className={legalLink} rel="noreferrer" href="https://www.gegevensbeschermingsautoriteit.be/burger/acties/klacht-indienen">
                            een klacht indienen
                        </a>.
                    </p>
                </LegalRow>
            </ModulePanel>
            <p className="max-w-prose text-sm leading-relaxed text-muted-foreground">
                Deze uitleg wordt nog aangevuld met de officiële gegevens van
                de uitbater, de rechtsgrond en bewaartermijn per doel en de
                betrokken dienstverleners.
            </p>
        </LegalPage>
    );
}

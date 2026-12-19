import type { HelpTopic } from '@kampilo/ui';

export const helpTopics: Record<string, HelpTopic> = {
    'project-role-definitions': {
        title: 'Rollen beheren',
        description:
            'Maak een herbruikbare rol voor deze vereniging door de projectrechten van de app te kiezen.',
        steps: [
            'Kies Nieuwe rol of open een bestaande rol in het overzicht.',
            'Geef de rol een naam en selecteer de projectrechten die erbij horen.',
            'Sla de definitie op en wijs de rol toe vanuit het gewenste project.',
        ],
        access: 'Bevoegde rechtenbeheerders met app-beheer, projectoverstijgende delegatie en recente MFA bij het opslaan.',
        limitations: [
            'Een wijziging van de rol werkt door op haar bestaande toewijzingen in deze vereniging.',
            'App-toegang en expliciete weigeringen blijven meetellen bij elke projecthandeling.',
        ],
    },
    'organisation-app-access': {
        title: 'Centrale app-toegang',
        description:
            'Bepaal welke gebruikers en groepen een app binnen deze organisatie mogen openen.',
        steps: [
            'Kies de app waarvoor je toegang wilt beheren.',
            'Kies Gebruikers of Groepen en controleer de rechtstreekse toelating.',
            'Geef toegang of trek de rechtstreekse toekenning in.',
        ],
        access: 'Beheerrecht voor groepsrechten en recente MFA bij een wijziging.',
        limitations: [
            'Een groepslid kan toegang behouden via een andere geldige toekenning. Projectrollen wijs je toe bij het project. De rol zelf beheer je in Core.',
        ],
    },
    'auth/privileged-mfa-challenge': {
        title: 'MFA opnieuw bevestigen',
        description:
            'Bevestig je eigen account met een actuele code uit je authenticator om een beheerhandeling verder te zetten.',
        steps: [
            'Open je authenticator en neem de huidige zescijferige Kampilo-code over.',
            'Kies MFA bevestigen. Je keert terug naar je webadresaanvraag; controleer je bewaarde invoer en verstuur de aanvraag opnieuw.',
        ],
        access: 'Een aangemeld, bevestigd account met ingeschakelde tweestapsverificatie.',
        limitations: [
            'Een code kan maar één keer worden gebruikt. Wacht op de volgende code als die al gebruikt is.',
            'Bij te veel pogingen moet je even wachten. De bevestiging geldt voor je eigen huidige sessie.',
        ],
    },
    'contacts/catalog-index': {
        title: 'Alle contacten op één plek',
        description:
            'Zoek personen, bedrijven en vestigingen binnen je organisatie. Elk contact heeft één eigen fiche; een contact aanmaken geeft geen aanmeldtoegang.',
        steps: [
            'Zoek op contactgegevens of adres en beperk het overzicht eventueel tot personen, bedrijven of vestigingen. Een adresresultaat opent het adres op de fiche van het bijbehorende contact.',
            'Kies Actief, Gearchiveerd of Alles om de gewenste contacten te zien. Gebruik de volgende pagina wanneer er meer resultaten zijn.',
            'Kies Contact toevoegen en selecteer het juiste type. Vul de gevraagde gegevens in; een vestiging hoort bij een bestaand bedrijf.',
            'Open de fiche om gegevens, adressen en relaties te bekijken. Aanmeldtoegang en rechten worden afzonderlijk beheerd.',
        ],
        access: 'Alleen contacten uit de huidige organisatie waarvoor je leesrechten hebt. Toevoegen en andere beheerhandelingen vragen afzonderlijke bevoegdheden en actuele MFA.',
        limitations: [
            'Een extra adres is een onderdeel van een contactfiche. Een medewerker of vestiging heeft een eigen fiche en wordt via een relatie gekoppeld.',
            'Archiveren verwijdert geen gegevens. Herstellen maakt het contact opnieuw actief en verleent geen aanmeldtoegang.',
            'Een gelijk e-mailadres koppelt contacten en accounts niet automatisch.',
        ],
    },
    'contacts/catalog-show': {
        title: 'Contactgegevens, relaties en toegang',
        description:
            'Bekijk de gedeelde fiche van een persoon, bedrijf of vestiging. Adressen, relaties en toegestane appgegevens staan samen bij dit contact.',
        steps: [
            'Gebruik Overzicht voor de algemene gegevens. De tellers Relaties en Adressen openen het bijbehorende onderdeel; op een klein scherm kies je een onderdeel in de keuzelijst.',
            'Kies bij Relaties Bestaand koppelen of Nieuw en koppelen. De andere persoon, het bedrijf of de vestiging blijft ook afzonderlijk vindbaar in het contactenoverzicht. Meerdere rollen staan bij dezelfde relatiepartner.',
            'Beëindig een relatie wanneer die stopt en gebruik Ook beëindigde relaties tonen voor de geschiedenis. Het bedrijf van een vestiging wijzig je via Bedrijf wijzigen; de vorige koppeling blijft bewaard.',
            'Beheer extra adressen bij Adressen en wijs bewust een hoofdadres aan. Een hoofdadres kun je pas verwijderen nadat een ander adres hoofdadres is geworden.',
            'Open Toegang en rechten bij een actieve persoon als je daarvoor bevoegd bent. Beheer daar accountuitnodigingen, groepen, effectieve rechten en beveiliging; een contact heeft niet automatisch een account.',
            'Vergelijk bij een versieconflict je bewaarde invoer met de nieuwste gegevens. Kies bewust de nieuwe versie en controleer het formulier voordat je opnieuw opslaat.',
            'Archiveer een contact pas nadat actieve aanmeldtoegang en open uitnodigingen zijn beëindigd. Een bedrijf met actieve vestigingen kan nog niet worden gearchiveerd. Herstellen schakelt eerdere aanmeldtoegang niet opnieuw in.',
        ],
        access: 'Elke beheerhandeling vraagt de passende actuele rechten binnen deze organisatie en actuele MFA. Toegang en rechten is alleen beschikbaar voor bevoegde beheerders van actieve personen.',
        limitations: [
            'Een relatie beëindigen verandert geen aanmeldtoegang en verwijdert geen contactfiche. Archiveren bewaart gegevens en relaties.',
            'Apponderdelen verschijnen alleen wanneer een geïnstalleerde, beschikbare app die aanbiedt en je de vereiste rechten hebt. Boekhouding of projecten verschijnen niet als voorbeeldfunctie.',
            'Appgegevens worden apart geladen. Een laadfout betekent geen aantal nul; probeer opnieuw of vernieuw de fiche. Ingetrokken toegang maakt het apponderdeel niet meer beschikbaar.',
            'Contactgegevens zijn organisatiegebonden. Persoonlijke wachtwoorden en MFA blijven bij het eigen account.',
        ],
    },
    'contacts/index': {
        title: 'Contacten van je organisatie',
        description:
            'Contactgegevens zijn de gedeelde basis voor de apps van deze organisatie. Een contact kan zonder account bestaan.',
        steps: [
            'Open Connect en zoek op naam of e-mailadres.',
            'Voeg een contact toe met voornaam, naam, volledig adres, e-mail en telefoon. Dit geeft geen aanmeldtoegang.',
            'Open het contact voor gegevens, groepen, effectieve rechten en een eventuele accountuitnodiging.',
        ],
        access: 'Bevoegde contactbeheerders binnen deze organisatie. Wijzigingen vragen actuele MFA.',
        limitations: [
            'Contactgegevens uit andere organisaties zijn hier niet beschikbaar.',
            'Bestaande lege gegevens moeten worden aangevuld; persoonlijke accountgegevens worden niet automatisch overgenomen.',
        ],
    },
    'contacts/show': {
        title: 'Contactgegevens en toegang',
        description:
            'Beheer het contact en bepaal afzonderlijk of iemand zich mag aanmelden en welke appfuncties beschikbaar zijn.',
        steps: [
            'Gebruik Algemene gegevens voor de gedeelde gegevens van het contact.',
            'Kies Groepen om dit contact in bestaande groepen te plaatsen. Nieuwe groepen en hun rechten beheer je bij Instellingen → Groepen, met schuivers per app en functie.',
            'Bekijk bij Rechten de werkelijke toegang en de toekennende en blokkerende groepen. Een brongroep opent bij Instellingen, waar je haar rechten kunt bekijken of wijzigen.',
            'Open Beveiliging, kies bewust het aanmeldadres en vraag een accountuitnodiging aan. De ontvanger accepteert de koppeling aan dit contact en deze organisatie.',
            'Kies bij Groepen de SuperAdmin-schakelaar om een bevoegde, gekoppelde contactpersoon het beheer van uitsluitend deze organisatie te geven. Een nieuwe toekenning vraagt volledige contactgegevens, een geaccepteerd actief account en bevestigde eigen MFA.',
            'Is dit de laatste bruikbare SuperAdmin, dan blijft de schuiver aangevinkt en uitgeschakeld. Stel eerst een andere bruikbare beheerder in en ververs daarna de contactfiche. Een beschikbare wijziging vraagt expliciete bevestiging.',
            'Gebruik Beveiliging om de aanmeldtoegang binnen deze organisatie te blokkeren of te heractiveren. De laatste bruikbare SuperAdmin blijft beschermd.',
            'Gebruik Mijn gegevens aanpassen voor je eigen gedeelde gegevens in deze organisatie. Alleen bij je eigen gekoppelde account kun je je persoonlijke accountgegevens, wachtwoord en MFA openen.',
        ],
        access: 'Bevoegde contact-, groeps- en rechtenbeheerders. Beheerwijzigingen vragen actuele MFA; je eigen contactgegevens aanpassen vraagt recente wachtwoordbevestiging.',
        limitations: [
            'Voorbereide rechten geven nog geen aanmeldtoegang. Bij geschorste gebruikers blijft de configuratie bewaard, maar is zij niet bruikbaar.',
            'Een gelijk e-mailadres koppelt geen account automatisch. Een bestaand account behoudt wachtwoord en MFA.',
            'Niet-beschikbare apprechten blijven bewaard maar geven geen toegang. Beschermde groepsrechten wijzigen niet via het gewone groepsformulier; de afzonderlijke SuperAdmin-route bewaakt de laatste bruikbare beheerder.',
            'Een bruikbare beheerder heeft actieve gekoppelde tenanttoegang, een via gecontroleerde uitnodiging of e-mail bevestigde identiteit, bevestigde MFA en actuele contact-, groeps- en rechtenbeheerbevoegdheden zonder blokkerende DENY.',
            'Als een bevoegde beheerder de actuele intrekkingscontrole niet kan laden, blijft wijzigen geblokkeerd tot verversen. Iemand met alleen kijkrechten kan niet wijzigen. Ook bij opslaan wordt opnieuw gecontroleerd of een bruikbare beheerder overblijft.',
            'Bankgegevens en contactvoorkeuren zijn nog niet beschikbaar.',
        ],
    },
    'contacts/profile': {
        title: 'Je eigen contactgegevens aanpassen',
        description:
            'Pas je eigen gedeelde contactgegevens binnen deze organisatie aan. Je persoonlijke accountprofiel blijft apart.',
        steps: [
            'Controleer de organisatienaam en vul voornaam, naam, volledig adres, e-mail en telefoon in.',
            'Kies Mijn contactgegevens opslaan. Bevestig je eigen wachtwoord wanneer daarom wordt gevraagd; je invoer blijft tijdens die bevestiging bewaard.',
            'Keer terug naar je werkruimte nadat de opslag is bevestigd.',
        ],
        access: 'De eigenaar van een bewezen, actieve accountkoppeling aan het eigen contact binnen deze organisatie.',
        limitations: [
            'Dit formulier verandert geen wachtwoord, MFA, groepen, accountkoppeling of rechten.',
            'De gegevens worden gedeeld binnen deze organisatie. Persoonlijke accountgegevens worden niet automatisch overgenomen.',
        ],
    },
    'permission-catalogue': {
        title: 'Rechten beheren met groepen',
        description:
            'Core verzamelt de functies van je Apps. Je verdeelt toegang via groepen binnen de geselecteerde organisatie.',
        steps: [
            'Zoek een functie of kies een App, groep of beschikbaarheid.',
            'Open Instellingen en kies Groepen om een groep aan te maken of het tabblad Rechten te bekijken. Een nieuwe groep begint zonder rechten.',
            'Schakel de bedoelde rechten aan en bevestig de wijziging. Aan kent toe via die groep; Uit verwijdert alleen die toekenning.',
            'Open een gebruiker en kies Effectieve rechten om te zien welke groepen toegang geven of blokkeren.',
        ],
        access: 'Rechten bekijken vraagt toegang tot het rechtenoverzicht. Groepen en wijzigen vragen afzonderlijke bevoegdheden; wijzigingen vereisen actuele MFA.',
        limitations: [
            'Uit is geen blokkade voor rechten uit andere groepen. Een bestaande expliciete blokkade wint wel.',
            'Een niet-beschikbare App of een inactief recht geeft geen toegang. Bestaande toekenningen blijven behouden.',
            'Een App registreert functies, maar verleent geen rechten aan gebruikers. Nieuwe rechten verschijnen zonder automatische toekenning.',
        ],
    },
    'employees/index': {
        title: 'Je gebruikers beheren',
        description:
            'Nodig gebruikers uit voor deze organisatie en bekijk hun status en groepen op één plek.',
        steps: [
            'Open Gebruikers en zoek op naam of e-mailadres. Kies Uitnodigingen voor toegang die nog niet is bevestigd.',
            'Voeg een gebruiker toe met naam, e-mailadres en passende groepen.',
            'Open de gebruiker om toegang, uitnodiging en effectieve rechten te bekijken.',
        ],
        access: 'Bevoegde gebruikersbeheerders binnen de geselecteerde organisatie; wijzigingen vragen actuele MFA.',
        limitations: [
            'Een gebruiker krijgt rechten via groepen. Zonder groepsrecht is een functie niet toegankelijk.',
            'Een bestaand account behoudt het eigen wachtwoord, profiel en MFA.',
        ],
    },
    'employees/show': {
        title: 'Profiel en toegang van een gebruiker',
        description:
            'Beheer de organisatiegebonden contactgegevens en groepen en bekijk hoe de toegang tot stand komt.',
        steps: [
            'Controleer bovenaan het Core-aanmeldadres. Gebruik Algemene gegevens voor de gegevens binnen deze organisatie; Mijn accountgegevens verwijst alleen naar je eigen persoonlijke account.',
            'Kies Groepen om toegestane lidmaatschappen aan te passen.',
            'Bekijk Effectieve rechten voor alle brongroepen; gebruik Beveiliging voor een uitnodiging of toegangsstatus.',
        ],
        access: 'Bevoegde beheerders van deze organisatie; alleen actuele toegestane handelingen zijn beschikbaar.',
        limitations: [
            'Persoonlijke wachtwoorden en MFA worden door de account-eigenaar beheerd.',
            'Een schorsing stopt toegang tot deze organisatie. De laatste actieve beheerder blijft beschermd.',
        ],
    },
    'groups/index': {
        title: 'Groepen voor je team',
        description:
            'Bundel rechten voor gebruikers die dezelfde taken uitvoeren binnen deze organisatie.',
        steps: [
            'Open Instellingen en kies Groepen. Zoek een bestaande groep of maak een herkenbare nieuwe groep.',
            'Gebruik Uitgebreide omschrijving voor opgemaakte taken en afspraken. De korte Omschrijving blijft gewone tekst.',
            'Kies Rechten instellen bij de groep. Het tabblad Rechten opent meteen; Gebruikers toont de gekoppelde accounts en Gegevens de groepsnaam.',
        ],
        access: 'Bevoegde groepsbeheerders binnen deze organisatie; aanmaken en aanpassen vragen actuele MFA.',
        limitations: [
            'Een nieuwe groep begint zonder rechten.',
            'Beschermde groepen houden een veilige beheerroute beschikbaar.',
        ],
    },
    'groups/show': {
        title: 'Leden en rechten van een groep',
        description:
            'Kies welke gebruikers in de groep zitten en welke functies de groep mag gebruiken.',
        steps: [
            'Je begint bij Rechten. Zet beschikbare functies aan of uit per app en categorie.',
            'Open Gebruikers voor de accounts in deze groep, of Gegevens voor de naam en omschrijving.',
            'Bij Gegevens kun je de uitgebreide omschrijving opmaken met titels, lijsten, links en tabellen. Een link gebruikt een volledig web- of e-mailadres.',
            'Controleer gevoelige wijzigingen en bevestig het opslaan.',
        ],
        access: 'Bevoegde beheerders met toekenningsrechten binnen deze organisatie en actuele MFA.',
        limitations: [
            'Uit betekent geen toekenning via deze groep. Een recht uit een andere groep blijft geldig.',
            'Geblokkeerd door deze groep is een expliciete blokkering. Die wint van andere toekenningen en wordt niet gewijzigd met een gewone schuiver.',
            'Het groepsaantal telt gebruikers met een account. Contacten waarvoor toegang alleen is voorbereid, vallen niet in dit aantal.',
            'Niet-actieve apprechten blijven bewaard maar geven geen toegang.',
            'Beschermde groepen kunnen niet worden verwijderd of van hun beheerrechten worden ontdaan. SuperAdmin-toekenningen beheer je afzonderlijk op de contactfiche. De laatste bruikbare beheerder blijft beschermd.',
        ],
    },

    'organisations/domains': {
        title: 'Een eigen webadres instellen',
        description:
            'Vraag een herkenbaar webadres aan voor deze organisatie. Je bestaande toegang blijft beschikbaar terwijl de aanvraag wordt gecontroleerd.',
        steps: [
            'Vul een vrij subdomein in, bijvoorbeeld portal.jouworganisatie.be, zonder https:// of paginapad. Kies Webadres aanvragen: pas daarna verschijnen jouw exacte DNS-records bij Je webadressen. De aanvraag activeert het adres nog niet.',
            'Open het DNS-beheer bij de provider van jouw actieve DNS-zone. Voeg een CNAME toe voor het webadres en een TXT voor de getoonde _kampilo-naam. Kopieer Type, Naam en Waarde uit jouw aanvraag. De CNAME stuurt verkeer naar Kampilo; de TXT-code bewijst domeinbeheer.',
            'Voegt je provider de zone zelf toe? Vul de DNS-zone uit dat paneel in op de aanvraagkaart: daar verschijnt het korte Naam / Host-veld. Voorbeeld in de zone jouworganisatie.be: portal voor CNAME en _kampilo.portal voor TXT. Gebruik altijd jouw eigen getoonde bestemming en TXT-code. Laat TTL op standaard of automatisch staan; vul indien nodig 3600 seconden (1 uur) in.',
            'Sla beide records op en kies Controle aanvragen. De achtergrondtaak controleert de TXT-code en probeert bij uitgestelde DNS opnieuw. Ververs de pagina voor de status. Een verlopen code vernieuw je met Nieuwe DNS-code aanvragen; vervang daarna de oude Kampilo-code op die TXT-naam en vraag opnieuw controle aan.',
            'Na bevestigd domeineigendom zijn de CNAME, hostingkoppeling en HTTPS nog afzonderlijke controles. Kampilo rondt deze stap voorlopig handmatig af; neem daarvoor contact op met Kampilo. Gebruik het nieuwe adres pas na bevestigde activering.',
            'Een nog niet ingericht webadres verwijder je met Webadres verwijderen. Controleer het exacte adres en bevestig met actuele MFA. De aanvraag en DNS-controle stoppen; verwijder eventuele DNS-records zelf bij je provider. Je standaardadres blijft bereikbaar.',
            'Verwijderde webadressen staan in een ingeklapt overzicht. Opnieuw aanvragen vult alleen het formulier in: kies daarna zelf Webadres aanvragen. Na bevestigde opslag krijg je een nieuwe TXT-code; gebruik nooit de oude code.',
        ],
        access: 'Bevoegde beheerders van deze organisatie met actuele MFA.',
        limitations: [
            'Een aanvraag of aangevraagde controle betekent nog niet dat het adres actief is. Hosting en het beveiligingscertificaat worden afzonderlijk gecontroleerd.',
            'Je webadres verandert geen gebruikersrechten. Een beheerder met meerdere organisaties behoudt afzonderlijke toegang tot elke organisatie.',
            'De aanvraag wordt met Kampilo Control gedeeld. Een nog niet bevestigde overdracht wordt als wachtend getoond.',
            'DNS-records worden niet automatisch bij je DNS-provider aangemaakt. Pas geen bestaande website- of mailrecords zomaar aan; gebruik een vrij subdomein. Zet de TXT-code niet op het hoofddomein.',
            'Voeg de zone niet dubbel toe aan Naam / Host. Gebruik de getoonde volledige naam óf het korte providerinvulveld. De voorbeeldnamen zijn uitleg, geen DNS-waarden van jouw aanvraag.',
        ],
    },
    'demo/request': {
        title: 'Een demo aanvragen',
        description:
            'Laat je contactgegevens achter voor een kennismaking en demo rond jullie werking en noden.',
        steps: [
            'Vul je naam, organisatie, e-mailadres en telefoonnummer in.',
            'Kies Demo aanvragen en wacht op de bevestiging dat de aanvraag is opgeslagen.',
        ],
        access: 'Iedere bezoeker kan een demo aanvragen zonder account.',
        limitations: [
            'Je vraagt een gesprek en demo aan. Er wordt nog geen account aangemaakt.',
            'Je gegevens worden alleen gebruikt om deze aanvraag op te volgen.',
            'Kampilo is in ontwikkeling. Tijdens de demo bespreken we wat al beschikbaar is en welke noden nog openstaan.',
            'Lukt het versturen niet? Je invoer blijft staan, zodat je opnieuw kunt proberen.',
        ],
    },
    'installation/licenses': {
        title: 'Ondertekende licenties importeren',
        description:
            'Core controleert de Control-bundel en bewaart de laatst geldige rechten in de eigen database.',
        steps: [
            'Neem de getoonde installatie-ID en omgeving over bij registratie in Control.',
            'Kies de ondertekende JSON-bundel of plak de volledige JSON in het formulier.',
            'Keur een eventuele organisatieopdracht afzonderlijk goed en kies Verifiëren en importeren.',
            'Controleer de geverifieerde organisatie, revisie, geldigheid en apprechten. Importeer ook een intrekking als nieuwe revisie.',
        ],
        access: 'De installatiebeheerder met geverifieerd account en actuele MFA.',
        limitations: [
            'Een ongeldige bundel vervangt geen geldige cache. Een verkeerde installatie, omgeving of oudere revisie wordt geweigerd.',
            'Licenties geven geen membership, appactivatie of gebruikersrechten. Nieuwe organisatieaanmaak vraagt een afzonderlijke opdracht en lokale goedkeuring.',
            'Control-uitval blokkeert bestaande geldige gecachte rechten niet. Uitgifte in Control is geen bewijs van lokale import.',
        ],
    },
    'auth/login': {
        title: 'Aanmelden',
        description:
            'Meld je aan met je eigen account. Daarna kies je de organisatie waarin je wilt werken.',
        steps: [
            'Vul het bedoelde aanmeldadres en je eigen wachtwoord in.',
            'Bevestig je MFA-code als je account die vraagt.',
            'Kies na aanmelden je organisatie. Gebruik Wachtwoord vergeten als je niet kunt aanmelden.',
        ],
        access: 'Iedereen met een bestaand account in deze omgeving.',
        limitations: [
            'Controleer bij een geweigerde aanmelding je e-mailadres en wachtwoord. Kies Wachtwoord vergeten als je je wachtwoord wilt herstellen.',
            'Controleer in je wachtwoordmanager of je de gegevens voor deze omgeving kiest.',
        ],
    },
    'auth/forgot-password': {
        title: 'Wachtwoord herstellen',
        description: 'Vraag een herstelbericht aan voor je eigen account.',
        steps: [
            'Vul je eigen e-mailadres in.',
            'Bij een geactiveerd account: open de tijdelijke herstelkoppeling uit je e-mail. Een niet-geactiveerd account verwijst naar Kampilo; een onbekend adres krijgt Niet gekend.',
            'Kies een nieuw wachtwoord en meld opnieuw aan.',
        ],
        access: 'De eigenaar van het account en het bijbehorende e-mailadres.',
        limitations: [
            'De ontvangst hangt af van het ingestelde mailtransport. Niet geactiveerde accounts worden naar Kampilo verwezen; onbekende adressen worden als niet gekend gemeld.',
        ],
    },
    'auth/reset-password': {
        title: 'Nieuw wachtwoord kiezen',
        description:
            'Gebruik een geldige herstelkoppeling om je wachtwoord te vervangen.',
        steps: [
            'Controleer het e-mailadres.',
            'Lees de getoonde wachtwoordeisen en vul het nieuwe wachtwoord twee keer in. Pas bij een veldmelding de genoemde invoer aan.',
            'Sla op en meld opnieuw aan.',
        ],
        access: 'De eigenaar met een geldige, tijdelijke herstelkoppeling.',
        limitations: [
            'Een verlopen of al gebruikte koppeling vraagt een nieuwe herstelmail. Een afgewezen reset verandert je bestaande wachtwoord niet en schakelt MFA niet uit.',
        ],
    },
    'auth/verify-email': {
        title: 'E-mailadres bevestigen',
        description:
            'Bevestig dat je toegang hebt tot het e-mailadres van je account.',
        steps: [
            'Open de bevestigingsmail in je eigen mailbox.',
            'Ontbreekt de mail? Controleer je spammap en gebruik Bevestigingsmail voor mijn account aanvragen.',
            'Volg de bevestigingskoppeling.',
        ],
        access: 'De aangemelde eigenaar van het account.',
        limitations: [
            'De link is één uur geldig en geldt voor je account bij alle organisaties.',
            'Als verzending niet bevestigd kan worden, verschijnt een foutmelding. Neem contact op met Kampilo als die aanhoudt.',
        ],
    },
    'auth/confirm-password': {
        title: 'Je identiteit opnieuw bevestigen',
        description:
            'Voor een gevoelige actie vraagt Kampilo opnieuw om je wachtwoord.',
        steps: [
            'Vul het wachtwoord van je eigen account in.',
            'Bevestig om terug te gaan naar de aangevraagde actie.',
        ],
        access: 'De aangemelde eigenaar van het account.',
        limitations: [
            'Deze bevestiging verleent geen extra rol of organisatietoegang. Bij Je wachtwoord klopt niet gebruik je het bestaande wachtwoord van je eigen account. Een afgewezen bevestiging wijzigt dat wachtwoord niet.',
        ],
    },
    'auth/two-factor-challenge': {
        title: 'MFA bij aanmelden',
        description:
            'Een tweede factor beschermt je account naast je wachtwoord.',
        steps: [
            'Vul bij Authenticatiecode de huidige code uit je authenticator-app in en kies Doorgaan.',
            'Kun je je apparaat niet gebruiken? Kies Aanmelden met een herstelcode, vul een nog niet gebruikte Herstelcode in en kies Doorgaan.',
        ],
        access: 'De eigenaar van het account met ingestelde MFA.',
        limitations: [
            'Bewaar herstelcodes privé. Een herstelcode is eenmalig bruikbaar.',
        ],
    },
    'settings/profile': {
        title: 'Je accountgegevens',
        description:
            'Beheer je eigen contactgegevens. Dit account kan toegang hebben tot meer dan één organisatie.',
        steps: [
            'Vul voornaam, achternaam, volledig adres, e-mailadres en telefoonnummer in.',
            'Pas de benodigde velden aan en kies Mijn gegevens opslaan. Bevestig zo nodig je wachtwoord in het venster; je invoer blijft staan.',
            'Controleer de melding Mijn gegevens zijn opgeslagen. Bij fouten blijft je invoer in het formulier.',
            'Bevestig een gewijzigd e-mailadres wanneer Kampilo daarom vraagt.',
        ],
        access: 'De aangemelde eigenaar van het account.',
        limitations: [
            'Je profiel wijzigt geen organisatierollen. Gegevens uit andere organisaties zijn hier niet beschikbaar.',
        ],
    },
    'settings/security': {
        title: 'Wachtwoord en MFA',
        description:
            'Beveilig je account met een eigen wachtwoord en een authenticator-app.',
        steps: [
            'Bevestig je wachtwoord voor gevoelige wijzigingen. Bij een nieuw wachtwoord staan de eisen en eventuele foutmeldingen onder het veld.',
            'Kies MFA inschakelen, scan de QR-code met je authenticator-app en kies Doorgaan. Vul de Authenticatiecode in en kies Bevestigen. MFA is pas actief na die bevestiging.',
            'Kies Herstelcodes bekijken en bewaar de codes privé buiten je apparaat. Nieuwe herstelcodes maken vervangt de oude codes.',
        ],
        access: 'De aangemelde eigenaar van het account.',
        limitations: [
            'MFA is vereist voor verhoogde beheeracties. Een gewone wachtwoordwijziging kent geen extra rechten toe. Een afgewezen wachtwoordbevestiging verandert je wachtwoord, MFA of rechten niet.',
        ],
    },
    'settings/appearance': {
        title: 'Het kleurthema kiezen',
        description: 'Kies een kleurenpalet en een lichte of donkere weergave.',
        steps: [
            'Kies Licht, Donker of Systeem.',
            'Systeem volgt de kleurinstelling van je apparaat.',
            'Kies Warm aards, Bosgroen of Kustblauw. Je ziet het resultaat meteen.',
        ],
        access: 'Iedere aangemelde gebruiker voor het eigen scherm.',
        limitations: [
            'Je keuze blijft in deze browser op dit toestel.',
        ],
    },
    dashboard: {
        title: 'Mijn organisaties',
        description:
            'Elke organisatie heeft haar eigen werkruimte, gegevens en rechten.',
        steps: [
            'Kies de kaart van de organisatie waarin je wilt werken.',
            'Controleer de organisatienaam bovenaan voordat je iets wijzigt.',
            'Gebruik Wisselen om naar je andere toegankelijke organisaties te gaan.',
        ],
        access: 'Gebruikers met een actieve toegang tot de betreffende organisatie.',
        limitations: [
            'Je ziet alleen je eigen toegankelijke organisaties. Een open formulier blijft aan zijn oorspronkelijke organisatie gebonden.',
        ],
    },
    'app-launcher': {
        title: 'Je apps openen',
        description:
            'Open de beschikbare apps van de geselecteerde organisatie vanuit één overzicht.',
        steps: [
            'Controleer de organisatienaam bovenaan voordat je een app opent.',
            'Kies een appkaart om naar de betreffende app te gaan. Voor activering en beheer gebruikt een bevoegde beheerder Instellingen.',
        ],
        access: 'Gebruikers met actieve organisatietoegang en de vereiste actuele apprechten.',
        limitations: [
            'Alleen daadwerkelijk toegankelijke apps verschijnen hier. Een lege lijst betekent niet dat je extra rechten hebt.',
            'Nieuwe appcode wordt uitsluitend via gecontroleerde samengestelde releases geplaatst.',
        ],
    },
    'organisation-settings': {
        title: 'Organisatie-instellingen vinden',
        description:
            'Vind de toegestane beheeronderdelen van de geselecteerde organisatie en zie duidelijk welke geplande onderdelen nog niet beschikbaar zijn.',
        steps: [
            'Controleer de organisatienaam en zoek op een onderwerp zoals apps, groepen, domeinen, landen of valuta.',
            'Open een beschikbare actie om het bestaande beheeronderdeel te gebruiken. Een kaart met OPEN is alleen een zichtbare ontwerprichting en voert geen wijziging uit.',
        ],
        access: 'Alleen gebruikers met minstens één actueel beheerleesrecht binnen de geselecteerde organisatie.',
        limitations: [
            'Het overzicht verleent geen rechten en toont uitsluitend acties die je binnen deze organisatie werkelijk mag openen.',
            'Basislijsten, organisatie-uitstraling, communicatie en audit zijn nog OPEN; deze pagina maakt daarvoor geen verborgen gegevens of schrijfacties aan.',
            'Persoonlijke profiel-, wachtwoord- en MFA-instellingen blijven afzonderlijk onder Mijn account.',
        ],
    },
    'access-rights': {
        title: 'Rechten in deze organisatie',
        description:
            'Bekijk welke functies je zelf mag gebruiken en welke groepen die toegang bepalen.',
        steps: [
            'Open Mijn account, kies Rechten en daarna Mijn effectieve rechten bekijken bij je organisatie.',
            'Een bevoegde beheerder opent Instellingen en kiest Groepen om groepsrechten te beheren. Kies daar de bedoelde groep en het onderdeel Rechten.',
        ],
        access: 'Aangemelde gebruikers zien uitsluitend hun eigen rechten in de geselecteerde organisatie.',
        limitations: [
            'Dit overzicht kent geen rechten toe. Activering van een app en verdeling van gebruikersrechten blijven afzonderlijke handelingen.',
            'Groepsbeheer wordt alleen aangeboden wanneer je dat in deze organisatie mag uitvoeren.',
        ],
    },
    workspace: {
        title: 'Het organisatiedashboard',
        description:
            'Van hieruit open je beschikbare apps en de platformfuncties van deze organisatie.',
        steps: [
            'Controleer de organisatie bovenaan.',
            'Open een beschikbare app op het Dashboard of via Apps. Gebruik de bel voor je meldingen.',
            'Open Mijn account via je profielmenu. Organisatiebeheer staat bij Connect en Instellingen.',
        ],
        access: 'Gebruikers met een actieve toegang; zichtbare acties volgen hun actuele rechten.',
        limitations: [
            'Een app verschijnt pas als de software aanwezig is, je organisatie actief is, de app geactiveerd is en je eigen rechten toegang toelaten.',
        ],
    },
    apps: {
        title: 'Apps beheren',
        description:
            'Software op de installatie, het gebruiksrecht en activering voor jouw organisatie zijn afzonderlijke keuzes.',
        steps: [
            'Open Instellingen en kies Apps beheren. Bekijk de aanwezige versie en beschikbaarheid van de app.',
            'Een bevoegde beheerder kan aanwezige apps voor deze organisatie activeren of uitschakelen.',
            'Ken gebruikersrechten afzonderlijk toe; activeren geeft niemand automatisch extra toegang.',
        ],
        access: 'Lezers met toegang tot appbeheer; wijzigen vereist een beheerecht binnen deze organisatie.',
        limitations: [
            'Nieuwe appcode en upgrades worden uitsluitend via een gecontroleerde samengestelde release geplaatst. Code installeren via de website wordt niet ondersteund.',
            'Een wijziging in deze organisatie activeert de app niet in andere organisaties.',
        ],
    },
    inbox: {
        title: 'Je meldingen',
        description:
            'Bekijk alleen meldingen die nog rechtmatig zichtbaar zijn binnen deze organisatie.',
        steps: [
            'Open een melding om naar de beveiligde bijbehorende pagina te gaan.',
            'Markeer een melding gelezen of ongelezen. Een volle ongelezen inbox houdt nieuwe meldingen vast tot er ruimte is.',
            'Open Archief voor eerder gelezen meldingen die plaats hebben gemaakt. Het archief blijft beveiligd met je actuele rechten.',
            'Gebruik Voorkeuren om optionele e-mailmeldingen te kiezen.',
        ],
        access: 'De bedoelde ontvanger met actuele organisatie-, app- en resourcetoegang.',
        limitations: [
            'De teller betreft deze organisatie. Een gelezen inboxitem bewijst geen e-mailbezorging.',
            'Na intrekking kunnen eerder zichtbare meldingen en links verdwijnen.',
        ],
    },
    'notification-preferences': {
        title: 'Notificatievoorkeuren',
        description:
            'Kies voor de beschikbare categorieën of je optionele e-mail wilt ontvangen.',
        steps: [
            'Controleer de huidige organisatie.',
            'Wijzig de e-mailvoorkeur bij de gewenste categorie.',
            'Sla de voorkeuren op.',
        ],
        access: 'De aangemelde gebruiker voor diens eigen voorkeuren binnen deze organisatie.',
        limitations: [
            'Web Push, samenvattingen en stille uren zijn nog niet beschikbaar.',
            'Een e-mailintentie is geen bewijs van externe aflevering; live mail moet apart ingesteld en getest zijn.',
        ],
    },
    'organisations/create': {
        title: 'Een organisatie toevoegen',
        description:
            'De installatiebeheerder kan een afzonderlijke organisatiewerkruimte aanmaken.',
        steps: [
            'Bevestig eerst je e-mailadres en stel MFA in.',
            'Bevestig recent je identiteit wanneer daarom gevraagd wordt.',
            'Vul de organisatienaam in en maak de werkruimte aan.',
        ],
        access: 'De geverifieerde installatiebeheerder met actuele MFA en recente bevestiging.',
        limitations: [
            'Je nieuwe organisatie krijgt beperkte basisrollen. Apps en commerciële rechten worden niet automatisch toegekend.',
        ],
    },
    'invitations/index': {
        title: 'Gebruikers uitnodigen',
        description:
            'Nodig een gebruiker uit voor deze organisatie met een begrensde rol.',
        steps: [
            'Kies de toegestane rol en het bedoelde e-mailadres.',
            'Controleer de geldigheid en maak de uitnodiging aan.',
            'Een nog niet geaccepteerde uitnodiging kun je intrekken.',
        ],
        access: 'Een bevoegde uitnodigingsbeheerder binnen het eigen delegatiebereik.',
        limitations: [
            'Deze proef ondersteunt bestaande, geverifieerde accounts. Activatie van een volledig nieuw account is nog open.',
            'Bezorgen wordt lokaal met een fake mailtransport getest; live uitnodigingsmail is nog niet bewezen.',
        ],
    },
    'invitations/accept': {
        title: 'Een uitnodiging accepteren',
        description:
            'Een uitnodiging geeft toegang tot één organisatie met de aangegeven rol.',
        steps: [
            'Meld aan met het account voor het bedoelde e-mailadres.',
            'Controleer de organisatie en rol.',
            'Accepteer de geldige uitnodiging.',
        ],
        access: 'De geverifieerde eigenaar van het uitgenodigde e-mailadres.',
        limitations: [
            'De uitnodiging is eenmalig en kan verlopen of worden ingetrokken. Actuele rechten worden bij acceptatie opnieuw gecontroleerd.',
        ],
    },
    'install/index': {
        title: 'Core voor het eerst installeren',
        description:
            'De beschermde installer richt een lege, afzonderlijke installatie in.',
        steps: [
            'Bereid lokaal een eenmalig bootstrapgeheim voor.',
            'Vul dat geheim en de gegevens van de eerste beheerder in.',
            'Na installatie: bevestig het e-mailadres, stel MFA in en richt de eerste organisatie in.',
        ],
        access: 'De installatie-eigenaar die het vooraf lokaal aangemaakte bootstrapgeheim bezit.',
        limitations: [
            'Een bestaande of onderbroken installatie kan niet opnieuw worden geclaimd.',
            'Dit is de basisinstallatie. Appcode wordt via samengestelde releases geplaatst; upgrades en consistent herstel vragen afzonderlijk bewijs.',
        ],
    },
    'settings/bank': {
        title: 'Bankgegevens en organisatiecontext',
        description:
            'Bankrekeningbeheer is een afzonderlijke financiële functie met organisatiegebonden rechten.',
        steps: [
            'Bekijk hier de beschikbaarheid van de bankfunctie.',
            'Gebruik voorlopig Algemene gegevens voor je contactgegevens en Beveiliging voor je accountbescherming.',
        ],
        access: 'De eigenaar van het aangemelde account kan deze beschikbaarheidsinformatie lezen.',
        limitations: [
            'Bankrekeningbeheer is nog niet gebouwd. Er is geen invoer- of opslagfunctie voor rekeningnummers.',
            'Een toekomstige bankfunctie krijgt een expliciete organisatiecontext; ze wordt geen globaal accountregister.',
        ],
    },
    'settings/rights': {
        title: 'Je rechten per organisatie',
        description:
            'Bekijk je eigen organisatietoegang en groepen. Open het detail voor de actuele rechten en hun herkomst.',
        steps: [
            'Controleer de organisatienaam bij ieder overzicht.',
            'Kies Mijn effectieve rechten bekijken bij een actieve organisatie. Je ziet per functie de toekennende en blokkerende groepen.',
            'Vraag een bevoegde beheerder om een wijziging; je kunt jezelf hier geen extra rechten geven.',
        ],
        access: 'De eigenaar van het aangemelde account voor diens eigen actieve memberships.',
        limitations: [
            'Dit is een leesoverzicht. Rollen of rechten toekennen en wijzigen gebeurt niet via deze pagina.',
            'Een rolgrant alleen is onvoldoende: appinstallatie, activering, licentie en de actuele resource- en veldrechten blijven gelden.',
        ],
    },
    'settings/preferences': {
        title: 'Je persoonlijke voorkeuren',
        description:
            'Kies het kleurthema en open je organisatiegebonden meldingsvoorkeuren.',
        steps: [
            'Kies Licht, Donker of Systeem voor deze browser.',
            'Kies je kleurenpalet. Warm aards is de standaard.',
            'Open de bedoelde organisatie om de beschikbare categorie- en e-mailvoorkeuren te bekijken.',
            'Web Push blijft uit zolang de browser- en apparaatproef niet is uitgevoerd.',
        ],
        access: 'De eigenaar van het aangemelde account; organisatielinks vragen actieve toegang en meldingsrechten.',
        limitations: [
            'Het kleurthema verandert geen rollen of rechten.',
            'Inbox en e-mailvoorkeuren gelden per organisatie. Een e-mailintentie is geen bewijs van externe bezorging.',
            'Push is nog niet beschikbaar: de uitgeschakelde schakelaar vraagt geen browsertoestemming en slaat niets op.',
        ],
    },
    'auth/welcome': {
        title: 'Je eerste toegang tot Kampilo',
        description:
            'Activeer uitsluitend het account en de organisatie waarvoor je bent uitgenodigd.',
        steps: [
            'Kies een eigen wachtwoord volgens de getoonde eisen, of meld je aan met je bestaande account. Een melding onder het veld vertelt welke invoer je moet aanpassen.',
            'Bevestig de uitnodiging.',
            'Stel MFA in en controleer de status van je organisatie. In de gehoste omgeving verzorgt Kampilo Control de licentie automatisch.',
        ],
        access: 'De bedoelde ontvanger met een geldige, eenmalige uitnodiging.',
        limitations: [
            'Een verlopen of gebruikte uitnodiging geeft geen nieuwe toegang.',
            'Een bestaande identiteit krijgt geen nieuw wachtwoord via een uitnodiging.',
        ],
    },
    'organisations/onboarding': {
        title: 'Je organisatie starten',
        description:
            'Beveilig je account en bekijk de actuele status van je organisatie en licentie.',
        steps: [
            'Open Accountbeveiliging en stel MFA in.',
            'In de gehoste omgeving beheert Kampilo Control de licentie automatisch. De pagina toont de laatst ontvangen status.',
            'Open je werkruimte zodra de organisatie actief is en beheer de toegestane apps.',
        ],
        access: 'De eigen verantwoordelijke binnen de eigen organisatie. Beheeracties vragen actuele MFA.',
        limitations: [
            'Een wijziging in Control is pas lokaal bevestigd wanneer Core die heeft ontvangen en gecontroleerd.',
            'Appcode, appactivatie en gebruikersrechten blijven afzonderlijke voorwaarden.',
            'Ingetrokken of verlopen apprechten wissen geen gegevens.',
        ],
    },
};

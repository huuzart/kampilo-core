# Kampilo Core

[Gebruikershandleiding](https://github.com/huuzart/kampilo-core/wiki) · [Kompas, Memo en Proviand](https://github.com/huuzart/kampilo-core-apps)

Deze repository bevat de Laravel-applicatie, de gedeelde interface, de contracten voor apps en de client voor de koppeling met Control. Core kan apart worden gebouwd en getest. De apps gebruiken een vaste, geteste versie van Core.

## Serverconfiguratie voor een beheerde installatie

- Laat KAMPILO_ORGANISATION_MANAGEMENT op control staan. Zonder vertrouwde sleutel blijven beheerde organisaties en apps gesloten.
- Stel APP_URL en KAMPILO_CONTROL_CORE_URL in op dezelfde HTTPS-basis-URL van deze Core-installatie, zonder afsluitende slash. KAMPILO_CONTROL_URL wijst naar de bijbehorende Control-server. Demoaanvragen volgen geen redirects. Controleer de combinatie per omgeving. Zet KAMPILO_PUBLIC_LIVE alleen op true voor de live website.
- Configureer KAMPILO_CONTROL_LICENSE_KEY_ID en KAMPILO_CONTROL_LICENSE_PUBLIC_KEY_PATH. Het bestand bevat de ruwe openbare Ed25519-sleutel van Control. De ondertekeningssleutel blijft uitsluitend bij de uitgever. Core controleert onder meer handtekening, installatie, omgeving en geldigheid.
- Bewaar alle instellingswaarden, sleutels en klantgegevens buiten de repository en de webroot. De webserver verwijst alleen naar de public-map van de installatie.

## Databaseverbinding op Core DEV

TLS blijft verplicht. De centrale instelling `verify_server_certificate` bepaalt of Core ook de certificaatketen en hostnaam controleert. In de beheerde stand wordt de identiteit van de databaseserver niet via het certificaat bevestigd. De keuze heeft geen einddatum.

Een geregistreerde Combell-proxy op Core DEV kan een lege `Ssl_cipher` doorgeven. Alleen voor een nieuwe, niet-persistente verbinding die Core zelf met de gecontroleerde mysqlnd-driver en verplichte TLS heeft geopend, accepteert Core die lege tekenreeks in de beheerde stand. Core controleert daarna nog steeds de database en gebruiker. Bij strikte verificatie, op een live profiel of op een andere verbinding blijft een lege status een fout.

De tests gebruiken fictieve gegevens, tijdelijke sleutels en een geïsoleerde database. De voorwaarden voor externe componenten staan in de NOTICE-bestanden en in packages/ui/licenses.

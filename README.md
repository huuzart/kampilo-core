# Kampilo Core

[Gebruikershandleiding](https://github.com/huuzart/kampilo-core/wiki) · [Kompas, Memo en Proviand](https://github.com/huuzart/kampilo-core-apps)

Deze repository bevat de Laravel-applicatie, de gedeelde interface, de contracten voor apps en de client voor de koppeling met Control. Core kan apart worden gebouwd en getest. De apps gebruiken een vaste, geteste versie van Core.

## Serverconfiguratie voor een beheerde installatie

- Laat KAMPILO_ORGANISATION_MANAGEMENT op control staan. Zonder vertrouwde sleutel blijven beheerde organisaties en apps gesloten.
- Stel APP_URL en KAMPILO_CONTROL_CORE_URL in op dezelfde HTTPS-basis-URL van deze Core-installatie, zonder afsluitende slash. KAMPILO_CONTROL_URL wijst naar de bijbehorende Control-server. Demoaanvragen volgen geen redirects. Controleer de combinatie per omgeving. Zet KAMPILO_PUBLIC_LIVE alleen op true voor de live website.
- Configureer KAMPILO_CONTROL_LICENSE_KEY_ID en KAMPILO_CONTROL_LICENSE_PUBLIC_KEY_PATH. Het bestand bevat de ruwe openbare Ed25519-sleutel van Control. De ondertekeningssleutel blijft uitsluitend bij de uitgever. Core controleert onder meer handtekening, installatie, omgeving en geldigheid.
- Bewaar alle instellingswaarden, sleutels en klantgegevens buiten de repository en de webroot. De webserver verwijst alleen naar de public-map van de installatie.

De tests gebruiken fictieve gegevens, tijdelijke sleutels en een geïsoleerde database. De voorwaarden voor externe componenten staan in de NOTICE-bestanden en in packages/ui/licenses.

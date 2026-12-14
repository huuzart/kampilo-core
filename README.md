# Kampilo Core

[Gebruikershandleiding](https://github.com/huuzart/kampilo-core/wiki)

Deze publieke selectie bevat de werkruimte, het appoverzicht, de inbox, meldingsvoorkeuren, de UI-componenten en de verwerking van opgemaakte tekst. De onderdelen zijn afzonderlijk te testen. Voor een volledige installatie zijn aanvullende diensten nodig.

## Lokaal controleren

Gebruik Node.js 24.19.0 en pnpm 11.19.0.

```sh
pnpm install --frozen-lockfile
pnpm --filter @kampilo/ui types:check
pnpm --filter @kampilo/core types:check
pnpm --filter @kampilo/ui test
```

De licentievoorwaarden voor de gebruikte externe componenten staan in de NOTICE-bestanden en in packages/ui/licenses.

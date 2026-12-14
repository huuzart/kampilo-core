import { Button } from '@kampilo/ui/components/button';
import { Input } from '@kampilo/ui/components/input';
import { Label } from '@kampilo/ui/components/label';
import { Check, Copy } from 'lucide-react';
import { useState } from 'react';
import { copyDnsValue, relativeDnsName } from '@/lib/domain-dns';

type RecordValue = { name: string; value: string };

export function CopyDnsValue({
    value,
    label,
}: {
    value: string;
    label: string;
}) {
    const [status, setStatus] = useState<
        'idle' | 'copying' | 'copied' | 'failed'
    >('idle');
    return (
        <div className="space-y-1">
            <Button
                type="button"
                variant="outline"
                size="sm"
                className="h-auto min-h-11 max-w-full py-2 text-left whitespace-normal"
                aria-label={label}
                disabled={status === 'copying'}
                onClick={async () => {
                    setStatus('copying');
                    try {
                        await copyDnsValue(value);
                        setStatus('copied');
                    } catch {
                        setStatus('failed');
                    }
                }}
            >
                {status === 'copied' ? (
                    <Check className="size-4" aria-hidden="true" />
                ) : (
                    <Copy className="size-4" aria-hidden="true" />
                )}
                {status === 'copied'
                    ? 'Gekopieerd'
                    : label.includes('-waarde')
                      ? 'Kopieer waarde'
                      : label.includes('-host')
                        ? 'Kopieer host'
                        : 'Kopieer naam'}
            </Button>
            <p role="status" className="text-xs text-muted-foreground">
                {status === 'copied'
                    ? `${label}: gekopieerd.`
                    : status === 'failed'
                      ? 'Kopiëren lukt niet. Selecteer de getoonde tekst en kopieer die zelf.'
                      : ''}
            </p>
        </div>
    );
}

export function DnsInstructions({
    id,
    hostname,
    cname,
    txt,
    challengeExpiresAt,
}: {
    id: string;
    hostname: string;
    cname: RecordValue;
    txt: RecordValue;
    challengeExpiresAt: string;
}) {
    const [zone, setZone] = useState('');
    const relativeName = relativeDnsName(cname.name, zone);
    const relativeTxt = relativeDnsName(txt.name, zone);
    const invalidZone = zone.trim() !== '' && relativeName === null;
    const expires = new Date(challengeExpiresAt);
    const expiry = Number.isNaN(expires.valueOf())
        ? null
        : new Intl.DateTimeFormat('nl-BE', {
              dateStyle: 'long',
              timeStyle: 'short',
              timeZone: 'Europe/Brussels',
          }).format(expires);

    return (
        <section
            aria-labelledby={`dns-${id}`}
            className="space-y-5 rounded-lg bg-muted/50 p-4"
        >
            <h4 id={`dns-${id}`} className="font-semibold">
                DNS instellen voor {hostname}
            </h4>
            <p className="text-sm leading-relaxed">
                Open het DNS-beheer bij de provider die de DNS van jouw domein
                beheert. Voeg de twee records hieronder toe. De CNAME stuurt
                bezoekers naar Kampilo; de TXT-code bewijst dat jij dit webadres
                beheert. Gebruik de exacte waarden van deze aanvraag.
            </p>
            <div className="space-y-2 text-sm">
                <Label htmlFor={`dns-zone-${id}`}>
                    DNS-zone in jouw beheerpaneel (optioneel)
                </Label>
                <Input
                    id={`dns-zone-${id}`}
                    name={`dns-zone-${id}`}
                    value={zone}
                    onChange={(event) => setZone(event.target.value)}
                    placeholder="Bijvoorbeeld jouworganisatie.be"
                    autoComplete="off"
                    autoCapitalize="none"
                    spellCheck={false}
                    aria-invalid={invalidZone}
                    aria-describedby={`dns-zone-hint-${id}${invalidZone ? ` dns-zone-error-${id}` : ''}`}
                />
                <p id={`dns-zone-hint-${id}`} className="text-muted-foreground">
                    Voegt je provider de domeinnaam zelf toe achter Naam of
                    Host? Vul hier de zone uit dat paneel in. We tonen dan ook
                    het korte invulveld. Anders gebruik je de volledige
                    recordnaam. Dit veld verandert je aanvraag niet.
                </p>
                {invalidZone && (
                    <p id={`dns-zone-error-${id}`} role="alert">
                        Deze zone hoort niet bij {hostname}. Neem de DNS-zone
                        exact over uit je beheerpaneel, zonder https:// of pad.
                    </p>
                )}
            </div>
            <div className="grid gap-4 lg:grid-cols-2">
                {[
                    {
                        type: 'CNAME',
                        purpose: 'Verkeer naar Kampilo',
                        record: cname,
                        relative: relativeName,
                    },
                    {
                        type: 'TXT',
                        purpose: 'Bewijs van domeinbeheer',
                        record: txt,
                        relative: relativeTxt,
                    },
                ].map(({ type, purpose, record, relative }) => (
                    <div
                        key={type}
                        className="min-w-0 space-y-3 rounded-lg border border-border bg-card p-4"
                    >
                        <h5 className="font-semibold">
                            {type} · {purpose}
                        </h5>
                        <table className="w-full table-fixed text-left text-sm">
                            <caption className="sr-only">
                                {type}-record voor {hostname}
                            </caption>
                            <tbody>
                                <tr className="border-b border-border">
                                    <th
                                        scope="row"
                                        className="w-1/3 py-3 pr-3 align-top font-medium"
                                    >
                                        Type
                                    </th>
                                    <td className="py-3">{type}</td>
                                </tr>
                                <tr className="border-b border-border">
                                    <th
                                        scope="row"
                                        className="py-3 pr-3 align-top font-medium"
                                    >
                                        Volledige naam
                                    </th>
                                    <td className="space-y-2 py-3">
                                        <p className="font-mono break-all select-all">
                                            {record.name}
                                        </p>
                                        <CopyDnsValue
                                            value={record.name}
                                            label={`${type}-naam kopiëren`}
                                        />
                                    </td>
                                </tr>
                                {relative !== null && (
                                    <tr className="border-b border-border">
                                        <th
                                            scope="row"
                                            className="py-3 pr-3 align-top font-medium"
                                        >
                                            Naam / Host als je provider{' '}
                                            {zone.trim()} toevoegt
                                        </th>
                                        <td className="space-y-2 py-3">
                                            <p className="font-mono break-all select-all">
                                                {relative}
                                            </p>
                                            <CopyDnsValue
                                                key={relative}
                                                value={relative}
                                                label={`${type}-host kopiëren`}
                                            />
                                        </td>
                                    </tr>
                                )}
                                <tr className="border-b border-border">
                                    <th
                                        scope="row"
                                        className="py-3 pr-3 align-top font-medium"
                                    >
                                        {type === 'CNAME'
                                            ? 'Waarde / Bestemming'
                                            : 'Waarde / Inhoud'}
                                    </th>
                                    <td className="space-y-2 py-3">
                                        <p className="font-mono break-all select-all">
                                            {record.value}
                                        </p>
                                        <CopyDnsValue
                                            value={record.value}
                                            label={`${type}-waarde kopiëren`}
                                        />
                                    </td>
                                </tr>
                                <tr>
                                    <th
                                        scope="row"
                                        className="py-3 pr-3 align-top font-medium"
                                    >
                                        TTL
                                    </th>
                                    <td className="py-3">
                                        Kies standaard of automatisch. Moet je
                                        een getal invullen? Gebruik 3600
                                        seconden (1 uur).
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                ))}
            </div>
            {expiry && (
                <p className="text-sm text-muted-foreground">
                    TXT-code geldig tot{' '}
                    <time dateTime={challengeExpiresAt}>{expiry}</time>{' '}
                    (Belgische tijd). Is de code verlopen? Vraag een nieuwe
                    DNS-code aan, vervang alleen de oude Kampilo-code op de
                    getoonde TXT-naam en vraag daarna opnieuw controle aan.
                </p>
            )}
            <details className="rounded-lg border border-border bg-card p-4 text-sm">
                <summary className="cursor-pointer font-medium">
                    Invulvoorbeeld voor je DNS-provider
                </summary>
                <div className="mt-3 space-y-3 leading-relaxed">
                    <p>
                        Voorbeeld: bij portal.jouworganisatie.be in de zone
                        jouworganisatie.be vul je bij CNAME Naam of Host{' '}
                        <strong>portal</strong> in en bij TXT{' '}
                        <strong>_kampilo.portal</strong>. Verwacht je provider
                        volledige namen, gebruik dan portal.jouworganisatie.be
                        en _kampilo.portal.jouworganisatie.be. Kopieer de
                        bestemming en TXT-code altijd uit jouw aanvraag
                        hierboven.
                    </p>
                    <p>
                        Zoek bij de provider van je actieve DNS-zone naar
                        DNS-beheer of DNS-records. Kies Record toevoegen,
                        selecteer CNAME of TXT en kopieer de naam en waarde uit
                        jouw aanvraag. De benamingen van de velden verschillen
                        per provider.
                    </p>
                    <p>
                        Gebruik een vrij subdomein. Staat er al een A-, AAAA- of
                        ander record op exact de CNAME-naam? Overleg met je
                        domeinbeheerder; overschrijf het niet zomaar. Laat de
                        records van je bestaande website en e-mail staan. Vul
                        geen https:// of paginapad in bij de CNAME-bestemming en
                        zet de TXT-code niet op je hoofddomein.
                    </p>
                </div>
            </details>
        </section>
    );
}

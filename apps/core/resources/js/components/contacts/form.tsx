import { useForm } from '@inertiajs/react';
import { Button } from '@kampilo/ui/components/button';
import { Input } from '@kampilo/ui/components/input';
import { Label } from '@kampilo/ui/components/label';
import { useId, useState } from 'react';
import { Errors, panel } from '@/components/access/common';
import type { Contact } from '@/components/access/types';
import InputError from '@/components/input-error';

export type ContactInput = {
    firstName: string;
    lastName: string;
    email: string;
    phone: string;
    addressStreet: string;
    addressNumber: string;
    addressPostalCode: string;
    addressCity: string;
    addressCountry: string;
    locale: string;
    idempotencyKey: string;
    version?: number;
};
const fields = [
    { key: 'firstName', label: 'Voornaam', complete: 'given-name', max: 100 },
    { key: 'lastName', label: 'Naam', complete: 'family-name', max: 100 },
    {
        key: 'email',
        label: 'E-mailadres',
        complete: 'email',
        max: 254,
        type: 'email',
    },
    { key: 'phone', label: 'Telefoon', complete: 'tel', max: 40, type: 'tel' },
    {
        key: 'addressStreet',
        label: 'Straat',
        complete: 'address-line1',
        max: 255,
    },
    {
        key: 'addressNumber',
        label: 'Huisnummer en bus',
        complete: 'address-line2',
        max: 40,
    },
    {
        key: 'addressPostalCode',
        label: 'Postcode',
        complete: 'postal-code',
        max: 32,
    },
    {
        key: 'addressCity',
        label: 'Plaats',
        complete: 'address-level2',
        max: 100,
    },
    {
        key: 'addressCountry',
        label: 'Land',
        complete: 'country-name',
        max: 100,
    },
] as const;
export function ContactForm({
    contact,
    url,
}: {
    contact?: Contact;
    url: string;
}) {
    const [saved, setSaved] = useState(false);
    const form = useForm<ContactInput>({
        firstName: contact?.firstName ?? '',
        lastName: contact?.lastName ?? '',
        email: contact?.email ?? '',
        phone: contact?.phone ?? '',
        addressStreet: contact?.address.street ?? '',
        addressNumber: contact?.address.number ?? '',
        addressPostalCode: contact?.address.postalCode ?? '',
        addressCity: contact?.address.city ?? '',
        addressCountry: contact?.address.country ?? '',
        locale: contact?.locale ?? 'nl',
        idempotencyKey: crypto.randomUUID(),
        ...(contact ? { version: contact.version } : {}),
    });
    return (
        <form
            className={panel}
            onSubmit={(event) => {
                event.preventDefault();
                setSaved(false);
                form.submit(contact ? 'patch' : 'post', url, {
                    preserveScroll: true,
                    onSuccess: () => {
                        setSaved(true);
                        form.setData('idempotencyKey', crypto.randomUUID());
                    },
                });
            }}
        >
            <h2 className="text-xl font-bold">
                {contact
                    ? 'Contactgegevens aanpassen'
                    : 'Een contact toevoegen'}
            </h2>
            <p className="text-sm text-muted-foreground">
                Deze gegevens horen bij het contact binnen deze organisatie en
                kunnen door haar apps worden gebruikt. Een contact toevoegen
                maakt geen account aan en geeft geen toegang om aan te melden.
            </p>
            <ContactFields
                data={form.data}
                errors={form.errors}
                setData={(field, value) => form.setData(field, value)}
            />
            <p className="text-sm text-muted-foreground">
                Wijzigingen opslaan vraagt actuele MFA.
            </p>
            <Errors errors={form.errors} />
            {saved && (
                <p role="status" className="text-sm">
                    De contactgegevens zijn opgeslagen.
                </p>
            )}
            <Button
                type="submit"
                disabled={form.processing}
                className="min-h-11"
            >
                {form.processing
                    ? 'Opslaan…'
                    : contact
                      ? 'Contact opslaan'
                      : 'Contact toevoegen'}
            </Button>
        </form>
    );
}

export function ContactFields({
    data,
    errors,
    setData,
}: {
    data: ContactInput;
    errors: Partial<Record<keyof ContactInput, string>>;
    setData: (
        field: keyof Omit<ContactInput, 'version'>,
        value: string,
    ) => void;
}) {
    const id = useId();
    return (
        <div className="grid gap-5 sm:grid-cols-2">
            {fields.map((field) => (
                <div key={field.key} className="space-y-2">
                    <Label htmlFor={id + field.key}>{field.label} *</Label>
                    <Input
                        id={id + field.key}
                        name={field.key}
                        type={'type' in field ? field.type : 'text'}
                        autoComplete={field.complete}
                        required
                        maxLength={field.max}
                        value={data[field.key]}
                        onChange={(event) =>
                            setData(field.key, event.target.value)
                        }
                        aria-invalid={Boolean(errors[field.key])}
                        aria-describedby={id + field.key + '-error'}
                    />
                    <InputError
                        id={id + field.key + '-error'}
                        message={errors[field.key]}
                    />
                </div>
            ))}
            <div className="space-y-2">
                <Label htmlFor={id + 'locale'}>Taal *</Label>
                <select
                    id={id + 'locale'}
                    value={data.locale}
                    onChange={(event) => setData('locale', event.target.value)}
                    className="min-h-11 w-full rounded-lg border border-input bg-background px-3"
                >
                    <option value="nl">Nederlands</option>
                    <option value="fr">Frans</option>
                    <option value="en">Engels</option>
                </select>
            </div>
        </div>
    );
}

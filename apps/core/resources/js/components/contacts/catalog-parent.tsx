import { Link, useForm } from '@inertiajs/react';
import { Button } from '@kampilo/ui/components/button';
import { useState } from 'react';
import {
    CatalogFeedback,
    catalogLocationHeaders,
    CatalogVersion,
    catalogPanel,
} from './catalog-fields';
import { CatalogPicker } from './catalog-picker';
import type { CatalogParentRelation, ContactReference } from './catalog-types';

export function CatalogParent({
    parent,
    base,
    lookupBase,
    readBase,
    canChange,
}: {
    parent: CatalogParentRelation;
    base: string;
    lookupBase: string;
    readBase: string;
    canChange: boolean;
}) {
    const [editing, setEditing] = useState(false);
    const [selected, setSelected] = useState<ContactReference | null>(null);
    const form = useForm({
        targetContactId: '',
        parentRelationId: parent.id,
        version: parent.version,
        idempotencyKey: crypto.randomUUID(),
    });
    return (
        <section className={`${catalogPanel} space-y-4`}>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="max-w-full min-w-0">
                    <h3 className="font-bold">Bedrijf van deze vestiging</h3>
                    <Link
                        href={`${readBase}/${parent.otherContact.id}`}
                        className="mt-1 inline-block max-w-full text-sm break-words text-primary-text underline underline-offset-4"
                    >
                        {parent.otherContact.displayName}
                    </Link>
                </div>
                {canChange && !editing && (
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        onClick={() => {
                            form.setData((data) => ({
                                ...data,
                                parentRelationId: parent.id,
                                version: parent.version,
                            }));
                            setEditing(true);
                        }}
                    >
                        Bedrijf wijzigen
                    </Button>
                )}
            </div>
            {canChange && editing && (
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(`${base}/parent`, {
                            headers: catalogLocationHeaders(),
                            preserveScroll: true,
                            onSuccess: () => {
                                setEditing(false);
                                setSelected(null);
                                form.setData({
                                    targetContactId: '',
                                    parentRelationId: parent.id,
                                    version: parent.version,
                                    idempotencyKey: crypto.randomUUID(),
                                });
                            },
                        });
                    }}
                >
                    <p className="text-sm text-muted-foreground">
                        De vestiging blijft gekoppeld aan het huidige bedrijf
                        tot de wijziging is opgeslagen. De vorige relatie blijft
                        in de geschiedenis staan.
                    </p>
                    <CatalogPicker
                        base={lookupBase}
                        kind="company"
                        label="Nieuw bedrijf"
                        excludeId={parent.otherContact.id}
                        value={selected}
                        onSelect={(value) => {
                            setSelected(value);
                            form.setData('targetContactId', value?.id ?? '');
                        }}
                        disabled={form.processing}
                    />
                    <CatalogFeedback errors={form.errors} />
                    <CatalogVersion
                        expected={form.data.version}
                        current={parent.version}
                        changed={form.data.parentRelationId !== parent.id}
                        errors={form.errors}
                        latest={{ Bedrijf: parent.otherContact.displayName }}
                        onUseCurrent={() => {
                            form.setData((data) => ({
                                ...data,
                                parentRelationId: parent.id,
                                version: parent.version,
                                idempotencyKey: crypto.randomUUID(),
                            }));
                            form.clearErrors();
                        }}
                    />
                    <div className="flex flex-wrap gap-3">
                        <Button
                            type="submit"
                            className="min-h-11"
                            disabled={form.processing || !selected}
                        >
                            {form.processing ? 'Opslaan…' : 'Bedrijf wijzigen'}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11"
                            disabled={form.processing}
                            onClick={() => setEditing(false)}
                        >
                            Annuleren
                        </Button>
                    </div>
                </form>
            )}
        </section>
    );
}

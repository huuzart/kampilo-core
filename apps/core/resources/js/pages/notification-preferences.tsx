import { Head, Link, useForm } from '@inertiajs/react';
import { EmptyState, SectionHeading } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { Checkbox } from '@kampilo/ui/components/checkbox';
import { Label } from '@kampilo/ui/components/label';
import { ArrowLeft, Mail } from 'lucide-react';

type Category = { id: string; label: string; emailEnabled: boolean };

function CategoryPreference({
    category,
    url,
}: {
    category: Category;
    url: string;
}) {
    const form = useForm({
        category: category.id,
        emailEnabled: category.emailEnabled,
    });

    return (
        <form
            className="rounded-xl border border-border bg-card p-4 sm:p-6"
            onSubmit={(event) => {
                event.preventDefault();
                form.patch(url, { preserveScroll: true });
            }}
        >
            <h2 className="text-lg font-semibold">{category.label}</h2>
            <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
                Meldingen blijven beschikbaar in je inbox zolang je toegang
                hebt. Kies of je daarnaast een e-mail wilt.
            </p>
            <div className="mt-5 flex items-center gap-3">
                <Checkbox
                    id={`email-${category.id}`}
                    checked={form.data.emailEnabled}
                    onCheckedChange={(value) =>
                        form.setData('emailEnabled', value === true)
                    }
                    disabled={form.processing}
                />
                <Label
                    htmlFor={`email-${category.id}`}
                    className="min-h-10 cursor-pointer py-2"
                >
                    <Mail className="size-4 shrink-0" aria-hidden="true" />
                    Ook per e-mail ontvangen
                </Label>
            </div>
            {form.errors.emailEnabled && (
                <p role="alert" className="mt-2 text-sm text-destructive">
                    {form.errors.emailEnabled}
                </p>
            )}
            {form.errors.category && (
                <p role="alert" className="mt-2 text-sm text-destructive">
                    {form.errors.category}
                </p>
            )}
            <div className="mt-4 flex flex-wrap items-center gap-3">
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? 'Opslaan…' : 'Voorkeur opslaan'}
                </Button>
                {form.recentlySuccessful && (
                    <p role="status" className="text-sm text-muted-foreground">
                        Voorkeur opgeslagen.
                    </p>
                )}
            </div>
        </form>
    );
}

export default function NotificationPreferences({
    organisation,
    categories,
}: {
    organisation: { id: string; name: string };
    categories: Category[];
}) {
    const base = `/organisations/${organisation.id}`;

    return (
        <>
            <Head title={`Meldingsvoorkeuren · ${organisation.name}`} />
            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-3 sm:p-5">
                <div>
                    <Button variant="ghost" asChild>
                        <Link href={`${base}/notifications`}>
                            <ArrowLeft className="size-4" aria-hidden="true" />
                            Naar meldingen
                        </Link>
                    </Button>
                </div>
                <SectionHeading
                    eyebrow={organisation.name}
                    title="Meldingsvoorkeuren"
                >
                    Stel je eigen e-mailvoorkeuren in voor deze organisatie. Een
                    aangevraagde e-mail heeft een afzonderlijke bezorgstatus.
                </SectionHeading>
                {categories.length === 0 ? (
                    <EmptyState title="Nog geen meldingscategorieën">
                        <p>
                            Actieve apps kunnen hier hun beschikbare
                            meldingscategorieën toevoegen.
                        </p>
                    </EmptyState>
                ) : (
                    categories.map((category) => (
                        <CategoryPreference
                            key={category.id}
                            category={category}
                            url={`${base}/notification-preferences`}
                        />
                    ))
                )}
            </div>
        </>
    );
}

NotificationPreferences.layout = {
    breadcrumbs: [{ title: 'Organisaties', href: '/dashboard' }],
};

import { PrivacyLinks } from '@/components/cookie-banner';
import { PageHelp } from '@/components/page-help';
import { KampiloBrand } from '@kampilo/ui';
import type { AuthLayoutProps } from '@/types';
import AppearanceToggleTab from '@/components/appearance-tabs';
export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="min-h-svh bg-background px-5 py-10 text-foreground sm:py-16">
            <div className="mx-auto w-full max-w-md">
                <div className="mb-10">
                    <KampiloBrand detail="Jouw verenigingsruimte" />
                </div>
                <div className="mb-5">
                    <AppearanceToggleTab aria-label="Kleurthema" />
                </div>
                <main className="rounded-lg border border-border bg-card p-6 sm:p-8">
                    <div className="mb-8 space-y-3">
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {title}
                        </h1>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            {description}
                        </p>
                    </div>
                    {children}
                </main>
                <div className="mt-6">
                    <PageHelp />
                </div>
                <p className="mt-6 text-sm text-muted-foreground">
                    Besloten omgeving. Toegang via een bestaand account.
                </p>
                <PrivacyLinks />
            </div>
        </div>
    );
}

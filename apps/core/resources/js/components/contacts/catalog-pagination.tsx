import { Link } from '@inertiajs/react';
import { Button } from '@kampilo/ui/components/button';

export function CatalogPagination({
    base,
    kind,
    nextCursor,
}: {
    base: string;
    kind: 'addresses' | 'relations';
    nextCursor: string | null;
}) {
    const key = kind === 'addresses' ? 'addressCursor' : 'relationCursor';
    const params = new URLSearchParams(
        typeof window === 'undefined' ? '' : window.location.search,
    );
    const paged = params.has(key);
    const next = new URLSearchParams({ section: kind });
    const returnTo = params.get('returnTo');
    if (returnTo) next.set('returnTo', returnTo);
    const first = next.toString();
    if (nextCursor) next.set(key, nextCursor);
    if (!paged && !nextCursor) return null;
    return (
        <div className="space-y-3 border-t border-border pt-4">
            <p className="text-sm text-muted-foreground">
                Je bekijkt een pagina met{' '}
                {kind === 'addresses' ? 'adressen' : 'relaties'}. Bekijk de
                volgende pagina voor meer resultaten.
            </p>
            <nav
                aria-label={
                    kind === 'addresses' ? 'Adrespagina’s' : 'Relatiepagina’s'
                }
                className="flex flex-wrap gap-3"
            >
                {paged && (
                    <Button asChild variant="outline">
                        <Link
                            href={`${base}${first ? `?${first}` : ''}#${kind}`}
                            preserveState
                            preserveScroll
                        >
                            Eerste pagina
                        </Link>
                    </Button>
                )}
                {nextCursor && (
                    <Button asChild variant="outline">
                        <Link
                            href={`${base}?${next}#${kind}`}
                            preserveState
                            preserveScroll
                        >
                            Volgende pagina
                        </Link>
                    </Button>
                )}
            </nav>
        </div>
    );
}

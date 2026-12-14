import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '../lib/utils';
export type AccountTab = { label: string; href: string; icon: LucideIcon };
type AccountLinkProps = {
    href: string;
    className: string;
    'aria-current'?: 'page';
    children: ReactNode;
};
/** These tabs navigate between real pages; ordinary links keep native keyboard behavior. */
export function AccountTabs({
    items,
    currentPath,
    renderLink,
}: {
    items: readonly AccountTab[];
    currentPath: string;
    renderLink?: (props: AccountLinkProps) => ReactNode;
}) {
    return (
        <nav aria-label="Accountonderdelen">
            <ul className="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
                {items.map(({ label, href, icon: Icon }) => {
                    const selected = currentPath === href;
                    const props: AccountLinkProps = {
                        href,
                        'aria-current': selected ? 'page' : undefined,
                        className: cn(
                            'flex min-h-11 items-center justify-center gap-2 rounded-md border px-3 py-2 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:justify-start sm:px-4',
                            selected
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-card text-muted-foreground hover:border-primary hover:text-primary-text',
                        ),
                        children: (
                            <>
                                <Icon
                                    className="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>{label}</span>
                            </>
                        ),
                    };
                    return (
                        <li key={href} className="min-w-0">
                            {renderLink ? renderLink(props) : <a {...props} />}
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}

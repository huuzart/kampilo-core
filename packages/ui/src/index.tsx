import type { ImgHTMLAttributes, ReactNode } from 'react';
import { cn } from './lib/utils';
import kampiloLogo from './assets/kampilo-logo.svg';
export function KampiloLogo(props: ImgHTMLAttributes<HTMLImageElement>) {
    return (
        <img
            {...props}
            src={kampiloLogo}
            alt={props.alt ?? 'Kampilo'}
            width={40}
            height={40}
        />
    );
}
export function KampiloBrand({ detail = 'Core' }: { detail?: string }) {
    return (
        <span className="flex min-w-0 items-center gap-3">
            <KampiloLogo
                alt=""
                aria-hidden="true"
                className="size-11 shrink-0"
            />
            <span className="flex min-w-0 flex-col text-left">
                <span className="text-base font-bold tracking-tight">
                    Kampilo
                </span>
                <span className="text-xs text-muted-foreground">{detail}</span>
            </span>
        </span>
    );
}
export function SectionHeading({
    eyebrow,
    title,
    children,
}: {
    eyebrow: string;
    title: string;
    children?: ReactNode;
}) {
    return (
        <header className="min-w-0 space-y-1.5">
            <p className="text-xs font-semibold tracking-widest text-primary-text uppercase">
                {eyebrow}
            </p>
            <h1 className="break-words text-2xl leading-tight font-extrabold tracking-tight sm:text-3xl">
                {title}
            </h1>
            {children && (
                <div className="max-w-2xl text-sm leading-normal text-muted-foreground sm:text-base">
                    {children}
                </div>
            )}
        </header>
    );
}
export function EmptyState({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <section className="rounded-lg border border-dashed border-border bg-card p-6 sm:p-8">
            <h2 className="mb-2 text-lg font-semibold">{title}</h2>
            <div className="max-w-xl text-sm leading-relaxed text-muted-foreground">
                {children}
            </div>
        </section>
    );
}
export function StatusPill({
    children,
    tone = 'neutral',
}: {
    children: ReactNode;
    tone?: 'neutral' | 'success' | 'warning';
}) {
    return (
        <span
            className={cn(
                'inline-flex rounded-md border border-border px-3 py-1 text-xs font-semibold',
                tone === 'success'
                    ? 'bg-accent text-success-text'
                    : tone === 'warning'
                      ? 'bg-ochre-subtle text-warning-text'
                      : 'bg-muted text-muted-foreground',
            )}
        >
            {children}
        </span>
    );
}

export type ReleaseMetadata = {
    application: 'core' | 'control';
    version: string;
    commit: string | null;
};

export function ReleaseVersion({ release }: { release: ReleaseMetadata }) {
    const application = release.application === 'control' ? 'Control' : 'Core';

    return (
        <div className="space-y-1 text-xs leading-relaxed text-muted-foreground">
            <p className="break-words">
                Kampilo {application} · v{release.version}
            </p>
            <p className="font-mono">
                {release.commit
                    ? `Build ${release.commit.slice(0, 12)}`
                    : 'Lokale build'}
            </p>
        </div>
    );
}

export { ContextHelp } from './components/context-help';
export type { HelpTopic } from './components/context-help';

export { ThemeSwitch } from './components/theme-switch';

export { FieldError } from './components/field-error';

export { AccountTabs } from './components/account-tabs';
export type { AccountTab } from './components/account-tabs';

export { WebPushAvailability } from './components/web-push-availability';

export { RichTextEditor } from './components/rich-text-editor';
export type { RichTextEditorProps } from './components/rich-text-editor';
export { RichTextViewer } from './components/rich-text-viewer';
export type { RichTextViewerProps } from './components/rich-text-viewer';
export { MultilineField } from './components/multiline-field';
export type { MultilineFieldProps } from './components/multiline-field';
export { SinglelineField } from './components/singleline-field';
export type { SinglelineFieldProps } from './components/singleline-field';
export {
    emptyRichText,
    plainTextToRichText,
    richTextToPlainText,
    validateRichText,
    richTextFeatures,
    RICH_TEXT_SCHEMA_VERSION,
    RICH_TEXT_PROFILES,
    RICH_TEXT_LIMITS,
} from './lib/rich-text';
export type {
    RichTextValue,
    RichTextDocument,
    RichTextNode,
    RichTextMark,
    RichTextProfile,
    RichTextFeature,
} from './lib/rich-text';

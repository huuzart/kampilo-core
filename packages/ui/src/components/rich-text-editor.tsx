import { lazy, Suspense } from 'react';
import type { RichTextEditorProps } from './rich-text-editor-implementation';
export type { RichTextEditorProps } from './rich-text-editor-implementation';

const Editor = lazy(async () => {
    const implementation = await import('./rich-text-editor-implementation');
    return { default: implementation.RichTextEditor };
});

/** Keep the editor engine out of pages using only plain fields or viewers. */
export function RichTextEditor(props: RichTextEditorProps) {
    return (
        <Suspense
            fallback={
                <div
                    data-slot="rich-text-editor"
                    data-profile={props.profile ?? 'basic'}
                    role="status"
                    aria-live="polite"
                    className="rounded-md border border-input bg-background p-3 text-sm text-muted-foreground"
                    style={{ minHeight: props.minHeight ?? 140 }}
                >
                    Teksteditor laden…
                </div>
            }
        >
            <Editor {...props} />
        </Suspense>
    );
}

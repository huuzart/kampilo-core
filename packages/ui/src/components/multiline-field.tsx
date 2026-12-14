import { useEffect, useId, useRef } from 'react';
import type { ComponentProps } from 'react';
import { Textarea } from './textarea';
import { Label } from './label';
import { FieldError } from './field-error';
import { RichTextEditor } from './rich-text-editor';
import type { RichTextEditorProps } from './rich-text-editor';
import type { RichTextProfile } from '../lib/rich-text';

type FieldProps = { label?: string; description?: string; error?: string };
type PlainProps = FieldProps &
    Omit<ComponentProps<'textarea'>, 'value' | 'defaultValue'> & {
        richText: false;
        value?: string;
        defaultValue?: string;
    };
type RichProps = FieldProps &
    RichTextEditorProps & {
        richText?: true | RichTextProfile;
    };
export type MultilineFieldProps = PlainProps | RichProps;

export function MultilineField(props: MultilineFieldProps) {
    const generatedId = useId();
    const container = useRef<HTMLDivElement>(null);
    const {
        label,
        description,
        error,
        richText,
        id = generatedId,
        ...input
    } = props;
    const invalidPlain =
        richText === false &&
        ((props.value !== undefined && typeof props.value !== 'string') ||
            (props.defaultValue !== undefined &&
                typeof props.defaultValue !== 'string'));
    const fieldError = invalidPlain
        ? 'Dit platte-tekstveld vereist een tekenreeks. Rich-text-JSON is niet toegelaten.'
        : error;
    useEffect(() => {
        if (!invalidPlain) return;
        const form = container.current?.closest('form');
        if (!form) return;
        const blockInvalidSubmission = (event: SubmitEvent) => {
            event.preventDefault();
            event.stopImmediatePropagation();
            container.current
                ?.querySelector<HTMLElement>('[role="alert"]')
                ?.focus();
        };
        form.addEventListener('submit', blockInvalidSubmission, true);
        return () =>
            form.removeEventListener('submit', blockInvalidSubmission, true);
    }, [invalidPlain]);
    const describedBy =
        [
            description && `${id}-help`,
            fieldError && `${id}-error`,
            richText === false ? props['aria-describedby'] : props.describedBy,
        ]
            .filter(Boolean)
            .join(' ') || undefined;
    return (
        <div
            ref={container}
            data-slot="multiline-field"
            className="min-w-0 space-y-2"
        >
            {label && <Label htmlFor={id}>{label}</Label>}
            {invalidPlain ? (
                <Textarea
                    id={id}
                    value=""
                    readOnly
                    disabled
                    aria-invalid="true"
                    aria-describedby={describedBy}
                />
            ) : richText === false ? (
                <Textarea
                    {...(input as Omit<PlainProps, 'richText'>)}
                    id={id}
                    aria-invalid={!!error || props['aria-invalid']}
                    aria-describedby={describedBy}
                />
            ) : (
                <RichTextEditor
                    {...(input as RichTextEditorProps)}
                    id={id}
                    label={label}
                    profile={
                        typeof richText === 'string'
                            ? richText
                            : (props.profile ?? 'basic')
                    }
                    error={error}
                    describedBy={describedBy}
                />
            )}
            {description && (
                <p id={`${id}-help`} className="text-sm text-muted-foreground">
                    {description}
                </p>
            )}
            <FieldError
                id={`${id}-error`}
                message={fieldError}
                tabIndex={invalidPlain ? -1 : undefined}
            />
        </div>
    );
}

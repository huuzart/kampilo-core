import { EditorContent, useEditor, useEditorState } from '@tiptap/react';
import {
    AlignCenter,
    AlignJustify,
    AlignLeft,
    AlignRight,
    BetweenHorizontalEnd,
    BetweenVerticalEnd,
    Bold,
    Columns3,
    Heading2,
    Heading3,
    Italic,
    Link2,
    List,
    ListOrdered,
    Minus,
    Pilcrow,
    Redo2,
    Rows3,
    Table2,
    TableCellsMerge,
    TableCellsSplit,
    TableProperties,
    TextQuote,
    Trash2,
    Underline,
    Undo2,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from './button';
import { Input } from './input';
import { Label } from './label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from './select';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from './tooltip';
import { cn } from '../lib/utils';
import {
    cleanRichTextPaste,
    richTextExtensions,
} from '../lib/rich-text-extensions';
import {
    canonicalizeEditorDocument,
    assertRichTextFeatures,
    emptyRichText,
    isSafeRichTextHref,
    richTextFeatures,
    sameRichText,
    validateRichText,
} from '../lib/rich-text';
import type {
    RichTextFeature,
    RichTextProfile,
    RichTextValue,
} from '../lib/rich-text';

type RibbonTab = 'start' | 'insert' | 'table';

function RibbonGroup({
    label,
    children,
    className,
}: {
    label: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div
            role="group"
            aria-label={label}
            className={cn(
                'flex min-w-0 max-w-full flex-col gap-1 border-r border-border/70 px-3 first:pl-0 last:border-r-0 last:pr-0',
                className,
            )}
        >
            <div className="flex min-h-20 flex-1 flex-col justify-center gap-1">
                {children}
            </div>
            <span className="text-center text-[11px] leading-4 text-muted-foreground">
                {label}
            </span>
        </div>
    );
}

export type RichTextEditorProps = {
    value?: RichTextValue;
    defaultValue?: RichTextValue;
    onChange?: (value: RichTextValue) => void;
    profile?: RichTextProfile;
    features?: readonly RichTextFeature[];
    id?: string;
    name?: string;
    label?: string;
    placeholder?: string;
    disabled?: boolean;
    readOnly?: boolean;
    error?: string;
    describedBy?: string;
    minHeight?: number;
    maxHeight?: number;
    className?: string;
    /** Change for an intentional replacement/reset, never for an autosave response. */
    resetKey?: string | number;
    onValidityChange?: (valid: boolean) => void;
};

export function RichTextEditor({
    value,
    defaultValue,
    onChange,
    profile = 'basic',
    features,
    id,
    name,
    label = 'Tekst met opmaak',
    placeholder = 'Schrijf hier…',
    disabled = false,
    readOnly = false,
    error,
    describedBy,
    minHeight = 140,
    maxHeight = 480,
    className,
    resetKey,
    onValidityChange,
}: RichTextEditorProps) {
    const generatedId = useId();
    const fieldId = id ?? generatedId;
    const selected = richTextFeatures(profile, features);
    const signature = selected.join(',');
    const extensions = useMemo(
        () => richTextExtensions(profile, placeholder, features),
        [profile, placeholder, signature],
    );
    const initial = useMemo(() => {
        try {
            const content = validateRichText(
                value ?? defaultValue ?? emptyRichText(),
                profile,
            );
            assertRichTextFeatures(content, selected);
            return {
                content,
                invalid: false,
            };
        } catch {
            return { content: emptyRichText(), invalid: true };
        }
    }, [value, defaultValue, profile, signature]);
    const [problem, setProblem] = useState('');
    const [liveValue, setLiveValue] = useState(initial.content);
    const [linkOpen, setLinkOpen] = useState(false);
    const [href, setHref] = useState('');
    const [activeRibbon, setActiveRibbon] = useState<RibbonTab>('start');
    const callback = useRef(onChange);
    const localEdits = useRef(false);
    const previousReset = useRef(resetKey);
    const container = useRef<HTMLDivElement>(null);
    const linkInput = useRef<HTMLInputElement>(null);
    const ribbonButtons = useRef<Partial<Record<RibbonTab, HTMLButtonElement>>>(
        {},
    );
    const blocked = disabled || readOnly || initial.invalid;
    const editor = useEditor(
        {
            extensions,
            content: initial.content.content,
            immediatelyRender: false,
            shouldRerenderOnTransaction: false,
            editable: !blocked,
            editorProps: {
                attributes: {
                    id: fieldId,
                    role: 'textbox',
                    'aria-multiline': 'true',
                    'aria-label': label,
                    'aria-invalid': String(Boolean(error || initial.invalid)),
                    'aria-readonly': String(readOnly),
                    'aria-disabled': String(disabled),
                    ...(describedBy ? { 'aria-describedby': describedBy } : {}),
                    class: 'kampilo-rich-text p-3 outline-none',
                },
                transformPastedHTML: cleanRichTextPaste,
            },
            onUpdate({ editor: updated }) {
                localEdits.current = true;
                try {
                    const next = canonicalizeEditorDocument(updated.getJSON());
                    validateRichText(next, profile);
                    setProblem('');
                    setLiveValue(next);
                    callback.current?.(next);
                } catch {
                    setProblem(
                        'De inhoud is te groot of bevat niet-ondersteunde opmaak. Verkort of verwijder de laatste toevoeging.',
                    );
                }
            },
        },
        [profile, signature],
    );

    useEffect(() => {
        callback.current = onChange;
    }, [onChange]);
    useEffect(() => {
        if (linkOpen) linkInput.current?.focus();
    }, [linkOpen]);
    useEffect(() => {
        onValidityChange?.(!initial.invalid && !problem);
    }, [onValidityChange, initial.invalid, problem]);
    useEffect(() => {
        const form = container.current?.closest('form');
        if (!form || !editor) return;
        const validateSubmission = (event: SubmitEvent) => {
            try {
                if (initial.invalid) throw new Error('invalid');
                validateRichText(
                    canonicalizeEditorDocument(editor.getJSON()),
                    profile,
                );
            } catch {
                event.preventDefault();
                event.stopImmediatePropagation();
                setProblem(
                    'De inhoud kan niet worden opgeslagen. Herstel de gemelde validatiefout.',
                );
                editor.commands.focus();
            }
        };
        form.addEventListener('submit', validateSubmission, true);
        return () =>
            form.removeEventListener('submit', validateSubmission, true);
    }, [editor, initial.invalid, profile]);
    useEffect(() => {
        if (!editor) return;
        editor.setEditable(!blocked, false);
        editor.setOptions({
            editorProps: {
                ...editor.options.editorProps,
                attributes: {
                    id: fieldId,
                    role: 'textbox',
                    'aria-multiline': 'true',
                    'aria-label': label,
                    'aria-invalid': String(
                        Boolean(error || initial.invalid || problem),
                    ),
                    'aria-readonly': String(readOnly),
                    'aria-disabled': String(disabled),
                    ...(describedBy ? { 'aria-describedby': describedBy } : {}),
                    class: 'kampilo-rich-text p-3 outline-none',
                },
            },
        });
    }, [
        editor,
        blocked,
        fieldId,
        label,
        error,
        initial.invalid,
        problem,
        readOnly,
        disabled,
        describedBy,
    ]);
    useEffect(() => {
        if (!editor || initial.invalid) return;
        const reset = previousReset.current !== resetKey;
        previousReset.current = resetKey;
        if (reset) localEdits.current = false;
        if (value === undefined && !reset) return;
        const next = initial.content;
        // Parent echoes and late autosave snapshots must not recreate the document/caret.
        if (!reset && localEdits.current) return;
        if (!reset) {
            try {
                if (
                    sameRichText(
                        canonicalizeEditorDocument(editor.getJSON()),
                        next,
                    )
                )
                    return;
            } catch {
                // Keep invalid local content visible until corrected or explicitly reset.
                return;
            }
        }
        editor.commands.setContent(next.content, { emitUpdate: false });
        setLiveValue(next);
        setProblem('');
    }, [editor, value, initial, resetKey]);

    const state = useEditorState({
        editor,
        selector: ({ editor: active }) =>
            active
                ? {
                      bold: active.isActive('bold'),
                      italic: active.isActive('italic'),
                      underline: active.isActive('underline'),
                      bulletList: active.isActive('bulletList'),
                      orderedList: active.isActive('orderedList'),
                      blockquote: active.isActive('blockquote'),
                      heading2: active.isActive('heading', { level: 2 }),
                      heading3: active.isActive('heading', { level: 3 }),
                      link: active.isActive('link'),
                      table: active.isActive('table'),
                      tableCapabilities: active.isActive('table')
                          ? {
                                addRowAfter: active.can().addRowAfter(),
                                addColumnAfter: active.can().addColumnAfter(),
                                deleteRow: active.can().deleteRow(),
                                deleteColumn: active.can().deleteColumn(),
                                mergeCells: active.can().mergeCells(),
                                splitCell: active.can().splitCell(),
                                toggleHeaderRow: active.can().toggleHeaderRow(),
                                deleteTable: active.can().deleteTable(),
                            }
                          : null,
                      alignLeft:
                          active.isActive({ textAlign: 'left' }) ||
                          active.isActive('paragraph', { textAlign: null }) ||
                          active.isActive('heading', { textAlign: null }),
                      alignCenter: active.isActive({ textAlign: 'center' }),
                      alignRight: active.isActive({ textAlign: 'right' }),
                      alignJustify: active.isActive({ textAlign: 'justify' }),
                      undo: active.can().undo(),
                      redo: active.can().redo(),
                  }
                : null,
    });
    function tool(
        title: string,
        Icon: LucideIcon,
        action: () => void,
        pressed?: boolean,
        unavailable = false,
        tile = false,
    ) {
        return (
            <Tooltip key={title}>
                <TooltipTrigger asChild>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label={title}
                        aria-pressed={pressed}
                        aria-expanded={
                            title === 'Hyperlink' ? linkOpen : undefined
                        }
                        disabled={blocked || unavailable || !editor}
                        onClick={action}
                        className={cn(
                            'shrink-0 rounded-md border border-transparent text-foreground/85 disabled:pointer-events-auto disabled:cursor-not-allowed disabled:opacity-35',
                            tile
                                ? 'h-20 w-auto min-w-20 flex-col gap-2 px-3'
                                : 'size-9 [@media(pointer:coarse)]:size-11',
                            pressed &&
                                'border-primary/30 bg-primary/10 text-primary-text hover:bg-primary/15 hover:text-primary-text',
                        )}
                    >
                        <Icon
                            aria-hidden="true"
                            className={tile ? 'size-6' : 'size-4'}
                            strokeWidth={1.75}
                        />
                        <span
                            className={
                                tile
                                    ? 'max-w-24 text-center text-xs leading-4 whitespace-normal'
                                    : 'sr-only'
                            }
                        >
                            {title}
                        </span>
                    </Button>
                </TooltipTrigger>
                <TooltipContent side="bottom">
                    {title === 'Ongedaan' ? 'Ongedaan maken' : title}
                </TooltipContent>
            </Tooltip>
        );
    }
    const table = (
        title: string,
        Icon: LucideIcon,
        command:
            | 'addRowAfter'
            | 'addColumnAfter'
            | 'deleteRow'
            | 'deleteColumn'
            | 'mergeCells'
            | 'splitCell'
            | 'toggleHeaderRow'
            | 'deleteTable',
    ) =>
        tool(
            title,
            Icon,
            () => {
                editor?.chain().focus()[command]().run();
            },
            undefined,
            !state?.table || !state.tableCapabilities?.[command],
        );

    const historyControls = (
        <>
            {tool(
                'Ongedaan',
                Undo2,
                () => {
                    editor?.chain().focus().undo().run();
                },
                undefined,
                !state?.undo,
            )}
            {tool(
                'Opnieuw',
                Redo2,
                () => {
                    editor?.chain().focus().redo().run();
                },
                undefined,
                !state?.redo,
            )}
        </>
    );
    const textControls = (
        <>
            {selected.includes('bold') &&
                tool(
                    'Vet',
                    Bold,
                    () => {
                        editor?.chain().focus().toggleBold().run();
                    },
                    state?.bold,
                )}
            {selected.includes('italic') &&
                tool(
                    'Cursief',
                    Italic,
                    () => {
                        editor?.chain().focus().toggleItalic().run();
                    },
                    state?.italic,
                )}
            {selected.includes('underline') &&
                tool(
                    'Onderstrepen',
                    Underline,
                    () => {
                        editor?.chain().focus().toggleUnderline().run();
                    },
                    state?.underline,
                )}
        </>
    );
    const listControls = (
        <>
            {selected.includes('lists') &&
                tool(
                    'Opsomming',
                    List,
                    () => {
                        editor?.chain().focus().toggleBulletList().run();
                    },
                    state?.bulletList,
                )}
            {selected.includes('lists') &&
                tool(
                    'Nummering',
                    ListOrdered,
                    () => {
                        editor?.chain().focus().toggleOrderedList().run();
                    },
                    state?.orderedList,
                )}
            {selected.includes('blockquote') &&
                tool(
                    'Citaat',
                    TextQuote,
                    () => {
                        editor?.chain().focus().toggleBlockquote().run();
                    },
                    state?.blockquote,
                )}
        </>
    );
    const alignmentControls = selected.includes('alignment') && (
        <>
            {(
                [
                    ['left', 'Links', AlignLeft, state?.alignLeft],
                    ['center', 'Midden', AlignCenter, state?.alignCenter],
                    ['right', 'Rechts', AlignRight, state?.alignRight],
                    ['justify', 'Uitvullen', AlignJustify, state?.alignJustify],
                ] as const
            ).map(([alignment, title, Icon, pressed]) =>
                tool(
                    title,
                    Icon,
                    () => {
                        editor?.chain().focus().setTextAlign(alignment).run();
                    },
                    pressed,
                ),
            )}
        </>
    );
    const linkControl = (tile = false) =>
        tool(
            'Hyperlink',
            Link2,
            () => {
                setHref(String(editor?.getAttributes('link').href ?? ''));
                setLinkOpen(!linkOpen);
            },
            state?.link,
            false,
            tile,
        );
    const hasText = selected.some((feature) =>
        ['bold', 'italic', 'underline', 'heading'].includes(feature),
    );
    const hasParagraph = selected.some((feature) =>
        ['lists', 'blockquote', 'alignment'].includes(feature),
    );
    const hasInsert = selected.some((feature) =>
        ['link', 'horizontalRule', 'table'].includes(feature),
    );
    const ribbonTabs: { id: RibbonTab; label: string }[] = [
        { id: 'start', label: 'Start' },
        ...(hasInsert ? [{ id: 'insert' as const, label: 'Invoegen' }] : []),
        ...(selected.includes('table') && state?.table
            ? [{ id: 'table' as const, label: 'Tabel' }]
            : []),
    ];
    const ribbonTab = ribbonTabs.some((tab) => tab.id === activeRibbon)
        ? activeRibbon
        : 'start';
    return (
        <div
            ref={container}
            data-slot="rich-text-editor"
            data-profile={profile}
            className={cn('min-w-0 space-y-2', className)}
        >
            <div
                className={cn(
                    'overflow-hidden rounded-md border border-input bg-background focus-within:border-ring focus-within:ring-2 focus-within:ring-ring focus-within:ring-offset-2 focus-within:ring-offset-background',
                    (error || problem || initial.invalid) &&
                        'border-destructive',
                    disabled && 'opacity-50',
                )}
            >
                {!readOnly && (
                    <TooltipProvider delayDuration={350}>
                        <div
                            role="group"
                            aria-label="Tekstopmaak"
                            className="border-b border-border bg-muted/35"
                        >
                            {profile === 'basic' ? (
                                <div className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 p-2">
                                    <div
                                        role="group"
                                        aria-label="Geschiedenis"
                                        className="flex gap-0.5 border-r border-border/70 pr-2"
                                    >
                                        {historyControls}
                                    </div>
                                    {hasText && (
                                        <div
                                            role="group"
                                            aria-label="Tekst"
                                            className="flex flex-wrap gap-0.5"
                                        >
                                            {textControls}
                                        </div>
                                    )}
                                    {hasParagraph && (
                                        <div
                                            role="group"
                                            aria-label="Alinea"
                                            className="flex flex-wrap gap-0.5 border-l border-border/70 pl-2"
                                        >
                                            {listControls}
                                        </div>
                                    )}
                                    {selected.includes('link') && (
                                        <div
                                            role="group"
                                            aria-label="Invoegen"
                                            className="flex border-l border-border/70 pl-2"
                                        >
                                            {linkControl()}
                                        </div>
                                    )}
                                </div>
                            ) : (
                                <>
                                    <div
                                        role="tablist"
                                        aria-label="Editorlint"
                                        className="flex min-w-0 items-end gap-1 overflow-x-auto border-b border-border px-2"
                                        onKeyDown={(event) => {
                                            const current =
                                                ribbonTabs.findIndex(
                                                    (tab) =>
                                                        tab.id === ribbonTab,
                                                );
                                            const next =
                                                event.key === 'ArrowRight'
                                                    ? (current + 1) %
                                                      ribbonTabs.length
                                                    : event.key === 'ArrowLeft'
                                                      ? (current -
                                                            1 +
                                                            ribbonTabs.length) %
                                                        ribbonTabs.length
                                                      : event.key === 'Home'
                                                        ? 0
                                                        : event.key === 'End'
                                                          ? ribbonTabs.length -
                                                            1
                                                          : null;
                                            if (
                                                next === null ||
                                                blocked ||
                                                !editor
                                            )
                                                return;
                                            event.preventDefault();
                                            const tab = ribbonTabs[next];
                                            setActiveRibbon(tab.id);
                                            ribbonButtons.current[
                                                tab.id
                                            ]?.focus();
                                        }}
                                    >
                                        {ribbonTabs.map((tab) => (
                                            <button
                                                key={tab.id}
                                                ref={(node) => {
                                                    ribbonButtons.current[
                                                        tab.id
                                                    ] = node ?? undefined;
                                                }}
                                                id={`${fieldId}-ribbon-${tab.id}`}
                                                type="button"
                                                role="tab"
                                                aria-selected={
                                                    ribbonTab === tab.id
                                                }
                                                aria-controls={`${fieldId}-ribbon-panel`}
                                                tabIndex={
                                                    ribbonTab === tab.id
                                                        ? 0
                                                        : -1
                                                }
                                                disabled={blocked || !editor}
                                                onClick={() =>
                                                    setActiveRibbon(tab.id)
                                                }
                                                className={cn(
                                                    'relative min-h-9 shrink-0 rounded-t-md border-b-2 border-transparent px-3 text-xs font-medium text-muted-foreground transition-colors outline-none hover:bg-background/60 hover:text-foreground focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-40',
                                                    ribbonTab === tab.id &&
                                                        'border-primary bg-background/75 text-foreground',
                                                    tab.id === 'table' &&
                                                        'text-primary-text',
                                                )}
                                            >
                                                {tab.label}
                                            </button>
                                        ))}
                                    </div>
                                    <div
                                        id={`${fieldId}-ribbon-panel`}
                                        role="tabpanel"
                                        aria-labelledby={`${fieldId}-ribbon-${ribbonTab}`}
                                        tabIndex={blocked ? -1 : 0}
                                        className="relative min-w-0 overflow-x-auto outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring"
                                    >
                                        <div className="flex w-max min-w-full items-stretch py-2 pr-3 pl-3">
                                            {ribbonTab === 'start' && (
                                                <>
                                                    <RibbonGroup
                                                        label="Geschiedenis"
                                                        className="order-3 sm:order-1"
                                                    >
                                                        <div className="grid justify-items-center gap-1">
                                                            {historyControls}
                                                        </div>
                                                    </RibbonGroup>
                                                    {hasText && (
                                                        <RibbonGroup
                                                            label="Stijl en tekst"
                                                            className="order-1 w-44 sm:order-2"
                                                        >
                                                            {selected.includes(
                                                                'heading',
                                                            ) && (
                                                                <Select
                                                                    value={
                                                                        state?.heading2
                                                                            ? 'title'
                                                                            : state?.heading3
                                                                              ? 'subtitle'
                                                                              : 'paragraph'
                                                                    }
                                                                    disabled={
                                                                        blocked ||
                                                                        !editor
                                                                    }
                                                                    onValueChange={(
                                                                        style,
                                                                    ) => {
                                                                        if (
                                                                            style ===
                                                                            'paragraph'
                                                                        )
                                                                            editor
                                                                                ?.chain()
                                                                                .focus()
                                                                                .setParagraph()
                                                                                .run();
                                                                        else if (
                                                                            style ===
                                                                            'title'
                                                                        )
                                                                            editor
                                                                                ?.chain()
                                                                                .focus()
                                                                                .setHeading(
                                                                                    {
                                                                                        level: 2,
                                                                                    },
                                                                                )
                                                                                .run();
                                                                        else if (
                                                                            style ===
                                                                            'subtitle'
                                                                        )
                                                                            editor
                                                                                ?.chain()
                                                                                .focus()
                                                                                .setHeading(
                                                                                    {
                                                                                        level: 3,
                                                                                    },
                                                                                )
                                                                                .run();
                                                                    }}
                                                                >
                                                                    <SelectTrigger
                                                                        aria-label="Tekststijl"
                                                                        className="h-9 w-full min-w-0 bg-background text-xs"
                                                                    >
                                                                        <SelectValue />
                                                                    </SelectTrigger>
                                                                    <SelectContent
                                                                        align="start"
                                                                        onCloseAutoFocus={(
                                                                            event,
                                                                        ) => {
                                                                            event.preventDefault();
                                                                            editor?.commands.focus();
                                                                        }}
                                                                    >
                                                                        <SelectItem value="paragraph">
                                                                            <Pilcrow
                                                                                aria-hidden="true"
                                                                                className="size-4"
                                                                            />
                                                                            Normale
                                                                            tekst
                                                                        </SelectItem>
                                                                        <SelectItem value="title">
                                                                            <Heading2
                                                                                aria-hidden="true"
                                                                                className="size-4"
                                                                            />
                                                                            <span className="text-base font-semibold">
                                                                                Titel
                                                                            </span>
                                                                        </SelectItem>
                                                                        <SelectItem value="subtitle">
                                                                            <Heading3
                                                                                aria-hidden="true"
                                                                                className="size-4"
                                                                            />
                                                                            <span className="font-medium">
                                                                                Subtitel
                                                                            </span>
                                                                        </SelectItem>
                                                                    </SelectContent>
                                                                </Select>
                                                            )}
                                                            <div className="flex flex-wrap items-center gap-1">
                                                                {textControls}
                                                            </div>
                                                        </RibbonGroup>
                                                    )}
                                                    {hasParagraph && (
                                                        <RibbonGroup
                                                            label="Alinea"
                                                            className="order-2 sm:order-3"
                                                        >
                                                            <div className="flex items-center gap-1">
                                                                {listControls}
                                                            </div>
                                                            <div className="flex items-center gap-1">
                                                                {
                                                                    alignmentControls
                                                                }
                                                            </div>
                                                        </RibbonGroup>
                                                    )}
                                                </>
                                            )}
                                            {ribbonTab === 'insert' && (
                                                <>
                                                    {selected.includes(
                                                        'table',
                                                    ) && (
                                                        <RibbonGroup label="Tabellen">
                                                            {tool(
                                                                'Tabel',
                                                                Table2,
                                                                () => {
                                                                    editor
                                                                        ?.chain()
                                                                        .focus()
                                                                        .insertTable(
                                                                            {
                                                                                rows: 3,
                                                                                cols: 3,
                                                                                withHeaderRow: true,
                                                                            },
                                                                        )
                                                                        .run();
                                                                },
                                                                undefined,
                                                                !!state?.table,
                                                                true,
                                                            )}
                                                        </RibbonGroup>
                                                    )}
                                                    {selected.includes(
                                                        'link',
                                                    ) && (
                                                        <RibbonGroup label="Koppelingen">
                                                            {linkControl(true)}
                                                        </RibbonGroup>
                                                    )}
                                                    {selected.includes(
                                                        'horizontalRule',
                                                    ) && (
                                                        <RibbonGroup label="Elementen">
                                                            {tool(
                                                                'Scheidingslijn',
                                                                Minus,
                                                                () => {
                                                                    editor
                                                                        ?.chain()
                                                                        .focus()
                                                                        .setHorizontalRule()
                                                                        .run();
                                                                },
                                                                undefined,
                                                                false,
                                                                true,
                                                            )}
                                                        </RibbonGroup>
                                                    )}
                                                </>
                                            )}
                                            {ribbonTab === 'table' &&
                                                state?.table && (
                                                    <>
                                                        <RibbonGroup label="Rijen en kolommen">
                                                            <div className="grid grid-cols-2 gap-1">
                                                                {table(
                                                                    'Rij toevoegen',
                                                                    BetweenHorizontalEnd,
                                                                    'addRowAfter',
                                                                )}
                                                                {table(
                                                                    'Kolom toevoegen',
                                                                    BetweenVerticalEnd,
                                                                    'addColumnAfter',
                                                                )}
                                                                {profile ===
                                                                    'advanced' && (
                                                                    <>
                                                                        {table(
                                                                            'Rij verwijderen',
                                                                            Rows3,
                                                                            'deleteRow',
                                                                        )}
                                                                        {table(
                                                                            'Kolom verwijderen',
                                                                            Columns3,
                                                                            'deleteColumn',
                                                                        )}
                                                                    </>
                                                                )}
                                                            </div>
                                                        </RibbonGroup>
                                                        {profile ===
                                                            'advanced' && (
                                                            <RibbonGroup label="Cellen">
                                                                <div className="flex gap-1">
                                                                    {table(
                                                                        'Cellen samenvoegen',
                                                                        TableCellsMerge,
                                                                        'mergeCells',
                                                                    )}
                                                                    {table(
                                                                        'Cel splitsen',
                                                                        TableCellsSplit,
                                                                        'splitCell',
                                                                    )}
                                                                </div>
                                                                <div className="flex gap-1">
                                                                    {table(
                                                                        'Koprij',
                                                                        TableProperties,
                                                                        'toggleHeaderRow',
                                                                    )}
                                                                </div>
                                                            </RibbonGroup>
                                                        )}
                                                        <RibbonGroup label="Verwijderen">
                                                            {table(
                                                                'Tabel verwijderen',
                                                                Trash2,
                                                                'deleteTable',
                                                            )}
                                                        </RibbonGroup>
                                                    </>
                                                )}
                                        </div>
                                    </div>
                                </>
                            )}
                        </div>
                    </TooltipProvider>
                )}
                {linkOpen && !readOnly && (
                    <div
                        className="space-y-2 border-b border-border p-3"
                        onKeyDown={(event) => {
                            if (event.key === 'Escape') {
                                event.preventDefault();
                                event.stopPropagation();
                                setLinkOpen(false);
                                editor?.commands.focus();
                            }
                        }}
                    >
                        <Label htmlFor={`${fieldId}-href`}>
                            Hyperlink (https, http of mailto)
                        </Label>
                        <Input
                            ref={linkInput}
                            id={`${fieldId}-href`}
                            value={href}
                            onChange={(event) => setHref(event.target.value)}
                            disabled={blocked}
                            aria-invalid={!!href && !isSafeRichTextHref(href)}
                            onKeyDown={(event) => {
                                if (event.key === 'Enter') {
                                    event.preventDefault();
                                    event.stopPropagation();
                                    if (isSafeRichTextHref(href)) {
                                        editor
                                            ?.chain()
                                            .focus()
                                            .extendMarkRange('link')
                                            .setLink({ href })
                                            .run();
                                        setLinkOpen(false);
                                    }
                                }
                            }}
                        />
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                size="sm"
                                disabled={blocked || !isSafeRichTextHref(href)}
                                onClick={() => {
                                    editor
                                        ?.chain()
                                        .focus()
                                        .extendMarkRange('link')
                                        .setLink({ href })
                                        .run();
                                    setLinkOpen(false);
                                }}
                            >
                                Link toepassen
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={blocked}
                                onClick={() => {
                                    editor
                                        ?.chain()
                                        .focus()
                                        .extendMarkRange('link')
                                        .unsetLink()
                                        .run();
                                    setLinkOpen(false);
                                }}
                            >
                                Link verwijderen
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => {
                                    setLinkOpen(false);
                                    editor?.commands.focus();
                                }}
                            >
                                Sluiten
                            </Button>
                        </div>
                    </div>
                )}
                <div
                    style={{
                        minHeight: Number.isFinite(minHeight)
                            ? Math.max(80, Math.min(2000, minHeight))
                            : 140,
                        maxHeight: Number.isFinite(maxHeight)
                            ? Math.max(
                                  80,
                                  Math.min(
                                      4000,
                                      Math.max(minHeight, maxHeight),
                                  ),
                              )
                            : 480,
                        overflowY: 'auto',
                    }}
                    className="min-w-0 [&_.tiptap]:min-h-[inherit]"
                >
                    <EditorContent editor={editor} />
                </div>
            </div>
            {name && (
                <input
                    type="hidden"
                    name={name}
                    value={JSON.stringify(liveValue)}
                    disabled={disabled || initial.invalid || !!problem}
                />
            )}
            {profile === 'advanced' && (
                <p className="text-xs text-muted-foreground">
                    Afbeeldingen: OPEN — wachten op geautoriseerde mediaopslag.
                </p>
            )}
            {(problem || initial.invalid) && (
                <p role="alert" className="text-sm text-destructive">
                    {initial.invalid
                        ? 'De aangeboden inhoud heeft een ongeldig rich-textcontract.'
                        : problem}
                </p>
            )}
        </div>
    );
}

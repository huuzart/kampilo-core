export type RichTextProfile = 'basic' | 'standard' | 'advanced';
export type RichTextFeature =
    | 'bold'
    | 'italic'
    | 'underline'
    | 'link'
    | 'lists'
    | 'heading'
    | 'blockquote'
    | 'alignment'
    | 'horizontalRule'
    | 'table';
export type RichTextMark = {
    type: 'bold' | 'italic' | 'underline' | 'link';
    attrs?: { href: string };
};
export type RichTextAttributes = {
    level?: 2 | 3;
    textAlign?: 'left' | 'center' | 'right' | 'justify';
    start?: number;
    colspan?: number;
    rowspan?: number;
    colwidth?: number[];
};
export type RichTextNodeType =
    | 'doc'
    | 'paragraph'
    | 'text'
    | 'hardBreak'
    | 'bulletList'
    | 'orderedList'
    | 'listItem'
    | 'heading'
    | 'blockquote'
    | 'horizontalRule'
    | 'table'
    | 'tableRow'
    | 'tableCell'
    | 'tableHeader';
export type RichTextNode = {
    type: RichTextNodeType;
    text?: string;
    attrs?: RichTextAttributes;
    marks?: RichTextMark[];
    content?: RichTextNode[];
};
export type RichTextDocument = { type: 'doc'; content: RichTextNode[] };
export type RichTextValue = { content: RichTextDocument; schemaVersion: 1 };
export const RICH_TEXT_SCHEMA_VERSION = 1 as const;
export const RICH_TEXT_LIMITS = {
    bytes: 262144,
    characters: 50000,
    nodes: 5000,
    depth: 20,
    tableRows: 100,
    tableColumns: 20,
} as const;
const basic: RichTextFeature[] = [
    'bold',
    'italic',
    'underline',
    'link',
    'lists',
];
const standard: RichTextFeature[] = [
    ...basic,
    'heading',
    'blockquote',
    'alignment',
    'horizontalRule',
    'table',
];
export const RICH_TEXT_PROFILES: Record<
    RichTextProfile,
    readonly RichTextFeature[]
> = {
    basic,
    standard,
    advanced: standard,
};

/** Apps select supported capabilities; arbitrary extensions cannot enter this registry. */
export function richTextFeatures(
    profile: RichTextProfile,
    features?: readonly RichTextFeature[],
): readonly RichTextFeature[] {
    const allowed = RICH_TEXT_PROFILES[profile];
    if (!allowed || features?.some((feature) => !allowed.includes(feature))) {
        throw new Error('Niet-ondersteunde rich-textfunctie.');
    }
    return features ? [...new Set(features)] : allowed;
}

export function assertRichTextFeatures(
    value: RichTextValue,
    features: readonly RichTextFeature[],
): void {
    function visit(node: RichTextNode) {
        const required: Partial<Record<RichTextNodeType, RichTextFeature>> = {
            bulletList: 'lists',
            orderedList: 'lists',
            listItem: 'lists',
            heading: 'heading',
            blockquote: 'blockquote',
            horizontalRule: 'horizontalRule',
            table: 'table',
            tableRow: 'table',
            tableCell: 'table',
            tableHeader: 'table',
        };
        const feature = required[node.type];
        if (
            (feature && !features.includes(feature)) ||
            (node.attrs?.textAlign && !features.includes('alignment')) ||
            node.marks?.some((mark) => !features.includes(mark.type))
        )
            throw new Error(
                'De inhoud gebruikt een uitgeschakelde editorfunctie.',
            );
        node.content?.forEach(visit);
    }
    visit(value.content);
}

export function emptyRichText(): RichTextValue {
    return {
        content: { type: 'doc', content: [{ type: 'paragraph' }] },
        schemaVersion: 1,
    };
}

export function plainTextToRichText(text: string): RichTextValue {
    return {
        schemaVersion: 1,
        content: {
            type: 'doc',
            content: text
                .replace(/\r\n?/g, '\n')
                .split('\n')
                .map((line) => ({
                    type: 'paragraph',
                    ...(line
                        ? { content: [{ type: 'text', text: line }] }
                        : {}),
                })),
        },
    };
}

export function isSafeRichTextHref(value: unknown): value is string {
    if (
        typeof value !== 'string' ||
        !value ||
        value.length > 2048 ||
        /[\s\\]/u.test(value) ||
        Array.from(value).some(
            (character) =>
                character.charCodeAt(0) < 32 || character.charCodeAt(0) > 126,
        ) ||
        /%(?:0[0-9a-f]|1[0-9a-f]|7f)/i.test(value)
    )
        return false;
    if (
        !/[?#]/.test(value) &&
        /^mailto:[a-z0-9.!#$%&'*+/=?^_`{|}~-]+@[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/i.test(
            value,
        )
    )
        return true;
    if (!/^https?:\/\//i.test(value)) return false;
    try {
        const url = new URL(value);
        return !!url.hostname && !url.username && !url.password;
    } catch {
        return false;
    }
}

const nodes = [
    'doc',
    'paragraph',
    'text',
    'hardBreak',
    'bulletList',
    'orderedList',
    'listItem',
    'heading',
    'blockquote',
    'horizontalRule',
    'table',
    'tableRow',
    'tableCell',
    'tableHeader',
];
const extended = [
    'heading',
    'blockquote',
    'horizontalRule',
    'table',
    'tableRow',
    'tableCell',
    'tableHeader',
];
const alignments = ['left', 'center', 'right', 'justify'];
function object(value: unknown): value is Record<string, unknown> {
    return !!value && typeof value === 'object' && !Array.isArray(value);
}
function keys(value: Record<string, unknown>, allowed: string[]) {
    if (Object.keys(value).some((key) => !allowed.includes(key)))
        throw new Error('Onbekend rich-textattribuut.');
}

/** Validate content before browser rendering. Server validation remains authoritative. */
export function validateRichText(
    value: unknown,
    profile: RichTextProfile = 'standard',
): RichTextValue {
    if (!['basic', 'standard', 'advanced'].includes(profile))
        throw new Error('Niet-ondersteund editorprofiel.');
    if (!object(value)) throw new Error('Ongeldige rich-textinhoud.');
    keys(value, ['content', 'schemaVersion']);
    if (
        value.schemaVersion !== 1 ||
        !object(value.content) ||
        value.content.type !== 'doc'
    )
        throw new Error('Niet-ondersteunde rich-textversie.');
    if (
        new TextEncoder().encode(JSON.stringify(value)).length >
        RICH_TEXT_LIMITS.bytes
    )
        throw new Error('De inhoud is te groot.');
    let count = 0;
    let characters = 0;
    function visit(
        raw: unknown,
        parent: string | null,
        depth: number,
    ): RichTextNode {
        if (
            !object(raw) ||
            typeof raw.type !== 'string' ||
            !nodes.includes(raw.type) ||
            (profile === 'basic' && extended.includes(raw.type))
        )
            throw new Error('Niet-ondersteund rich-textelement.');
        if (++count > RICH_TEXT_LIMITS.nodes || depth > RICH_TEXT_LIMITS.depth)
            throw new Error('De inhoud is te complex.');
        keys(raw, ['type', 'text', 'attrs', 'marks', 'content']);
        const type = raw.type;
        if ((type === 'doc') !== (parent === null))
            throw new Error('Ongeldige documentstructuur.');
        if (type === 'text') {
            if (
                typeof raw.text !== 'string' ||
                !raw.text ||
                raw.content !== undefined ||
                raw.attrs !== undefined ||
                Array.from(raw.text).some((character) => {
                    const point = character.codePointAt(0) ?? 0;
                    return (
                        (point < 32 && ![9, 10, 13].includes(point)) ||
                        point === 127 ||
                        (point >= 0xd800 && point <= 0xdfff)
                    );
                })
            )
                throw new Error('Ongeldige tekst.');
            characters += Array.from(raw.text).length;
        } else if (raw.text !== undefined || raw.marks !== undefined)
            throw new Error('Ongeldige rich-textstructuur.');
        if (characters > RICH_TEXT_LIMITS.characters)
            throw new Error('De inhoud is te groot.');
        const attrs = raw.attrs;
        if (attrs !== undefined) {
            if (!object(attrs))
                throw new Error('Ongeldige rich-textattributen.');
            const allowed =
                type === 'heading'
                    ? ['level', 'textAlign']
                    : type === 'paragraph'
                      ? ['textAlign']
                      : type === 'orderedList'
                        ? ['start']
                        : ['tableCell', 'tableHeader'].includes(type)
                          ? ['colspan', 'rowspan', 'colwidth']
                          : [];
            keys(attrs, allowed);
            if (
                attrs.textAlign !== undefined &&
                (profile === 'basic' ||
                    typeof attrs.textAlign !== 'string' ||
                    !alignments.includes(attrs.textAlign))
            )
                throw new Error('Ongeldige uitlijning.');
            if (type === 'heading' && ![2, 3].includes(attrs.level as number))
                throw new Error('Ongeldige titel.');
            if (
                attrs.start !== undefined &&
                (!Number.isInteger(attrs.start) ||
                    Number(attrs.start) < 1 ||
                    Number(attrs.start) > 1000000)
            )
                throw new Error('Ongeldige lijst.');
            for (const key of ['colspan', 'rowspan']) {
                if (
                    attrs[key] !== undefined &&
                    (!Number.isInteger(attrs[key]) ||
                        Number(attrs[key]) < 1 ||
                        Number(attrs[key]) > (key === 'colspan' ? 20 : 100))
                )
                    throw new Error('Ongeldige tabel.');
            }
            if (
                attrs.colwidth !== undefined &&
                (!Array.isArray(attrs.colwidth) ||
                    attrs.colwidth.length !== (attrs.colspan ?? 1) ||
                    attrs.colwidth.some(
                        (width) =>
                            !Number.isInteger(width) ||
                            width < 1 ||
                            width > 2000,
                    ))
            )
                throw new Error('Ongeldige tabelbreedte.');
        } else if (type === 'heading')
            throw new Error('Ontbrekend titelniveau.');
        if (raw.marks !== undefined) {
            if (!Array.isArray(raw.marks) || raw.marks.length > 4)
                throw new Error('Ongeldige tekstopmaak.');
            const seen = new Set<string>();
            for (const mark of raw.marks) {
                if (
                    !object(mark) ||
                    typeof mark.type !== 'string' ||
                    !['bold', 'italic', 'underline', 'link'].includes(
                        mark.type,
                    ) ||
                    seen.has(mark.type)
                )
                    throw new Error('Ongeldige tekstopmaak.');
                keys(mark, ['type', 'attrs']);
                seen.add(mark.type);
                if (mark.type === 'link') {
                    if (!object(mark.attrs))
                        throw new Error('Ongeldige hyperlink.');
                    keys(mark.attrs, ['href']);
                    if (!isSafeRichTextHref(mark.attrs.href))
                        throw new Error('Onveilige hyperlink.');
                } else if (mark.attrs !== undefined)
                    throw new Error('Onbekend opmaakattribuut.');
            }
        }
        const content = raw.content;
        if (
            ['hardBreak', 'horizontalRule'].includes(type) &&
            content !== undefined
        )
            throw new Error('Ongeldige inhoud van een leeg element.');
        if (content !== undefined && !Array.isArray(content))
            throw new Error('Ongeldige rich-textinhoud.');
        const children =
            (content as unknown[] | undefined)?.map((child) =>
                visit(child, type, depth + 1),
            ) ?? [];
        const inline = ['text', 'hardBreak'];
        const blocks = [
            'paragraph',
            'heading',
            'bulletList',
            'orderedList',
            'blockquote',
            'horizontalRule',
            'table',
        ];
        const allowedChildren = ['paragraph', 'heading'].includes(type)
            ? inline
            : [
                    'doc',
                    'blockquote',
                    'listItem',
                    'tableCell',
                    'tableHeader',
                ].includes(type)
              ? blocks
              : ['bulletList', 'orderedList'].includes(type)
                ? ['listItem']
                : type === 'table'
                  ? ['tableRow']
                  : type === 'tableRow'
                    ? ['tableCell', 'tableHeader']
                    : [];
        if (children.some((child) => !allowedChildren.includes(child.type)))
            throw new Error('Ongeldige nesting.');
        if (
            [
                'doc',
                'bulletList',
                'orderedList',
                'listItem',
                'blockquote',
                'table',
                'tableCell',
                'tableHeader',
            ].includes(type) &&
            !children.length
        )
            throw new Error('Ontbrekende documentinhoud.');
        if (type === 'listItem' && children[0]?.type !== 'paragraph')
            throw new Error('Ongeldig lijstitem.');
        if (type === 'table' && children.length > RICH_TEXT_LIMITS.tableRows)
            throw new Error('Te veel tabelrijen.');
        if (
            type === 'tableRow' &&
            children.reduce(
                (sum, child) => sum + Number(child.attrs?.colspan ?? 1),
                0,
            ) > RICH_TEXT_LIMITS.tableColumns
        )
            throw new Error('Te veel tabelkolommen.');
        if (type === 'table') {
            const grid: boolean[][] = [];
            let width: number | undefined;
            children.forEach((row, y) => {
                let x = 0;
                for (const cell of row.content ?? []) {
                    while (grid[y]?.[x]) x++;
                    const columns = Number(cell.attrs?.colspan ?? 1);
                    const rows = Number(cell.attrs?.rowspan ?? 1);
                    if (
                        x + columns > RICH_TEXT_LIMITS.tableColumns ||
                        y + rows > children.length
                    )
                        throw new Error('Ongeldige tabelomvang.');
                    for (let dy = 0; dy < rows; dy++) {
                        grid[y + dy] ??= [];
                        for (let dx = 0; dx < columns; dx++) {
                            if (grid[y + dy][x + dx])
                                throw new Error('Overlappende tabelcellen.');
                            grid[y + dy][x + dx] = true;
                        }
                    }
                    x += columns;
                }
                width ??= grid[y]?.length;
                if (
                    !width ||
                    grid[y].length !== width ||
                    Array.from(
                        { length: width },
                        (_, index) => grid[y][index],
                    ).some((cell) => !cell)
                )
                    throw new Error('De tabel is niet rechthoekig.');
            });
        }
        return raw as RichTextNode;
    }
    const document = value.content;
    const normalized =
        document.content === undefined ||
        (Array.isArray(document.content) && !document.content.length)
            ? { ...document, content: [{ type: 'paragraph' }] }
            : document;
    visit(normalized, null, 0);
    return { content: normalized, schemaVersion: 1 } as RichTextValue;
}

/** Tiptap has display defaults (rel/target/align/nulls); they are never persisted. */
export function canonicalizeEditorDocument(document: unknown): RichTextValue {
    function visit(node: RichTextNode): RichTextNode {
        const attrs: Record<string, unknown> = {};
        for (const key of node.type === 'heading'
            ? ['level', 'textAlign']
            : node.type === 'paragraph'
              ? ['textAlign']
              : node.type === 'orderedList'
                ? ['start']
                : ['tableCell', 'tableHeader'].includes(node.type)
                  ? ['colspan', 'rowspan', 'colwidth']
                  : []) {
            const inputAttrs = node.attrs as
                | Record<string, unknown>
                | undefined;
            if (inputAttrs?.[key] !== undefined && inputAttrs[key] !== null)
                attrs[key] = inputAttrs[key];
        }
        return {
            type: node.type,
            ...(node.text === undefined
                ? {}
                : { text: node.text.replace(/\r\n?/g, '\n') }),
            ...(Object.keys(attrs).length
                ? { attrs: attrs as RichTextAttributes }
                : {}),
            ...(node.type === 'text' && node.marks?.length
                ? {
                      marks: node.marks.map((mark) => ({
                          type: mark.type,
                          ...(mark.type === 'link'
                              ? {
                                    attrs: {
                                        href: String(mark.attrs?.href ?? ''),
                                    },
                                }
                              : {}),
                      })),
                  }
                : {}),
            ...(node.content?.length
                ? { content: node.content.map(visit) }
                : {}),
        };
    }
    const result = visit(document as RichTextNode);
    if (!result.content?.length) result.content = [{ type: 'paragraph' }];
    return validateRichText({ content: result, schemaVersion: 1 });
}

export function sameRichText(a: RichTextValue, b: RichTextValue): boolean {
    return richTextFingerprint(a) === richTextFingerprint(b);
}

export function richTextFingerprint(value: RichTextValue): string {
    return JSON.stringify(value, (_key, part: unknown) =>
        object(part)
            ? Object.fromEntries(
                  Object.entries(part).sort(([a], [b]) => a.localeCompare(b)),
              )
            : part,
    );
}

export function richTextToPlainText(value: RichTextValue): string {
    validateRichText(value);
    function text(node: RichTextNode): string {
        if (node.type === 'text')
            return node.text?.replace(/\r\n?/g, '\n') ?? '';
        if (node.type === 'hardBreak') return '\n';
        const delimiter = ['paragraph', 'heading'].includes(node.type)
            ? ''
            : node.type === 'tableRow'
              ? '\t'
              : '\n';
        return node.content?.map(text).join(delimiter) ?? '';
    }
    return text(value.content);
}

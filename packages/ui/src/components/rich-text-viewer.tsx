import { createElement, type ReactNode } from 'react';
import { cn } from '../lib/utils';
import { validateRichText } from '../lib/rich-text';
import type {
    RichTextNode,
    RichTextValue,
    RichTextProfile,
} from '../lib/rich-text';

export type RichTextViewerProps = {
    content: RichTextValue;
    profile?: RichTextProfile;
    className?: string;
};

function renderNode(node: RichTextNode, key: string): ReactNode {
    const children = node.content?.map((child, index) =>
        renderNode(child, `${key}-${index}`),
    );
    if (node.type === 'text') {
        let text: ReactNode = node.text;
        for (const mark of node.marks ?? []) {
            text =
                mark.type === 'link' ? (
                    <a
                        key={`${key}-link`}
                        href={mark.attrs?.href}
                        rel="noopener noreferrer"
                    >
                        {text}
                    </a>
                ) : (
                    createElement(
                        mark.type === 'bold'
                            ? 'strong'
                            : mark.type === 'italic'
                              ? 'em'
                              : 'u',
                        { key: `${key}-${mark.type}` },
                        text,
                    )
                );
        }
        return <span key={key}>{text}</span>;
    }
    if (node.type === 'doc') return children;
    if (node.type === 'table')
        return (
            <div key={key} className="overflow-x-auto">
                <table>
                    <tbody>{children}</tbody>
                </table>
            </div>
        );
    const tag =
        (
            {
                paragraph: 'p',
                hardBreak: 'br',
                bulletList: 'ul',
                orderedList: 'ol',
                listItem: 'li',
                blockquote: 'blockquote',
                horizontalRule: 'hr',
                tableRow: 'tr',
                tableCell: 'td',
                tableHeader: 'th',
            } as Record<string, string>
        )[node.type] ?? `h${String(node.attrs?.level)}`;
    const attrs = node.attrs ?? {};
    const props = {
        key,
        ...(['paragraph', 'heading'].includes(node.type) && attrs.textAlign
            ? {
                  style: {
                      textAlign: attrs.textAlign as
                          | 'left'
                          | 'center'
                          | 'right'
                          | 'justify',
                  },
              }
            : {}),
        ...(node.type === 'orderedList' && attrs.start
            ? { start: Number(attrs.start) }
            : {}),
        ...(['tableCell', 'tableHeader'].includes(node.type)
            ? {
                  colSpan: Number(attrs.colspan ?? 1),
                  rowSpan: Number(attrs.rowspan ?? 1),
              }
            : {}),
    };
    return createElement(
        tag,
        props,
        ['br', 'hr'].includes(tag)
            ? undefined
            : !children?.length && ['p', 'h2', 'h3'].includes(tag)
              ? createElement('br')
              : children,
    );
}

export function RichTextViewer({
    content,
    profile = 'standard',
    className,
}: RichTextViewerProps) {
    let normalized: RichTextValue;
    try {
        normalized = validateRichText(content, profile);
    } catch {
        return (
            <p role="alert" className="text-sm text-destructive">
                Deze inhoud kan niet veilig worden weergegeven.
            </p>
        );
    }
    return (
        <div
            data-slot="rich-text-viewer"
            className={cn(
                'kampilo-rich-text min-w-0 whitespace-pre-wrap break-words',
                className,
            )}
        >
            {renderNode(normalized.content, 'content')}
        </div>
    );
}

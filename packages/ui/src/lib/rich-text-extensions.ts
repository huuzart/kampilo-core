import type { Extensions } from '@tiptap/core';
import Document from '@tiptap/extension-document';
import Paragraph from '@tiptap/extension-paragraph';
import Text from '@tiptap/extension-text';
import Bold from '@tiptap/extension-bold';
import Italic from '@tiptap/extension-italic';
import Underline from '@tiptap/extension-underline';
import Link from '@tiptap/extension-link';
import BulletList from '@tiptap/extension-bullet-list';
import OrderedList from '@tiptap/extension-ordered-list';
import ListItem from '@tiptap/extension-list-item';
import HardBreak from '@tiptap/extension-hard-break';
import Heading from '@tiptap/extension-heading';
import Blockquote from '@tiptap/extension-blockquote';
import HorizontalRule from '@tiptap/extension-horizontal-rule';
import TextAlign from '@tiptap/extension-text-align';
import {
    Table,
    TableRow,
    TableCell,
    TableHeader,
} from '@tiptap/extension-table';
import {
    Placeholder,
    UndoRedo,
    Gapcursor,
    Dropcursor,
} from '@tiptap/extensions';
import { isSafeRichTextHref, richTextFeatures } from './rich-text';
import type { RichTextFeature, RichTextProfile } from './rich-text';

export function richTextExtensions(
    profile: RichTextProfile,
    placeholder: string,
    features?: readonly RichTextFeature[],
): Extensions {
    const selected = richTextFeatures(profile, features);
    const extensions: Extensions = [
        Document,
        Paragraph,
        Text,
        HardBreak,
        UndoRedo,
        Gapcursor,
        Dropcursor,
        Placeholder.configure({ placeholder }),
    ];
    if (selected.includes('bold')) extensions.push(Bold);
    if (selected.includes('italic')) extensions.push(Italic);
    if (selected.includes('underline')) extensions.push(Underline);
    if (selected.includes('link'))
        extensions.push(
            Link.configure({
                openOnClick: false,
                autolink: true,
                defaultProtocol: 'https',
                isAllowedUri: isSafeRichTextHref,
                HTMLAttributes: { rel: 'noopener noreferrer', target: null },
            }),
        );
    if (selected.includes('lists'))
        extensions.push(BulletList, OrderedList, ListItem);
    if (selected.includes('heading'))
        extensions.push(Heading.configure({ levels: [2, 3] }));
    if (selected.includes('blockquote')) extensions.push(Blockquote);
    if (selected.includes('horizontalRule')) extensions.push(HorizontalRule);
    if (selected.includes('alignment'))
        extensions.push(
            TextAlign.configure({
                types: ['heading', 'paragraph'],
                alignments: ['left', 'center', 'right', 'justify'],
            }),
        );
    if (selected.includes('table'))
        extensions.push(
            Table.configure({ resizable: false }),
            TableRow,
            TableCell,
            TableHeader,
        );
    return extensions;
}

/** Strip active/external resources before ProseMirror imports allowed formatting. */
export function cleanRichTextPaste(html: string): string {
    // Template contents have no active browsing context: untrusted image/frame URLs
    // cannot load while the fragment is inspected and stripped.
    const template = document.createElement('template');
    template.innerHTML = html;
    const fragment = template.content;
    fragment
        .querySelectorAll(
            'script,style,iframe,object,embed,svg,math,img,video,audio,source,link,meta,base,form,input,button,template',
        )
        .forEach((element) => element.remove());
    fragment.querySelectorAll<HTMLElement>('*').forEach((element) => {
        // Word often expresses BASIC marks only through span styles. Interpret
        // these finite values before discarding every original CSS declaration.
        const weight = element.style.fontWeight;
        const decoration =
            element.style.textDecorationLine || element.style.textDecoration;
        const marks = [
            ['strong', ['bold', '600', '700', '800', '900'].includes(weight)],
            ['em', element.style.fontStyle === 'italic'],
            ['u', decoration.split(/\s+/).includes('underline')],
        ] as const;
        const alignment =
            ['P', 'H2', 'H3'].includes(element.tagName) &&
            ['left', 'center', 'right', 'justify'].includes(
                element.style.textAlign,
            )
                ? element.style.textAlign
                : undefined;
        for (const attribute of Array.from(element.attributes)) {
            const safe =
                (element.tagName === 'A' &&
                    attribute.name === 'href' &&
                    isSafeRichTextHref(attribute.value)) ||
                (['TD', 'TH'].includes(element.tagName) &&
                    ['colspan', 'rowspan'].includes(attribute.name) &&
                    /^\d{1,2}$/.test(attribute.value)) ||
                (element.tagName === 'OL' &&
                    attribute.name === 'start' &&
                    /^\d{1,6}$/.test(attribute.value));
            if (!safe) element.removeAttribute(attribute.name);
        }
        for (const [tag, active] of marks) {
            if (!active || !element.childNodes.length) continue;
            const semantic = element.ownerDocument.createElement(tag);
            semantic.append(...element.childNodes);
            element.append(semantic);
        }
        if (alignment) element.style.textAlign = alignment;
        if (element.tagName === 'A' && !element.hasAttribute('href'))
            element.replaceWith(...element.childNodes);
    });
    return template.innerHTML;
}

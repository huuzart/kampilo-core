import { Check, Ellipsis } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useLayoutEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from './button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from './dropdown-menu';
import { cn } from '../lib/utils';

export type EditorTool = {
    title: string;
    Icon: LucideIcon;
    action: () => void;
    pressed?: boolean;
    disabled: boolean;
};

export const editorButtonSize = 'size-9 [@media(pointer:coarse)]:size-11';

type ToolbarProps = {
    groups: EditorTool[][];
    renderButton: (tool: EditorTool) => ReactNode;
    disabled: boolean;
    stylePicker: ReactNode;
};

export function CompactEditorToolbar({
    groups,
    renderButton,
    disabled,
    stylePicker,
}: ToolbarProps) {
    const row = useRef<HTMLDivElement>(null);
    const sample = useRef<HTMLSpanElement>(null);
    const selected = useRef(false);
    const [capacity, setCapacity] = useState(0);
    const [open, setOpen] = useState(false);

    // Measure the remaining space after the style picker. The probe shares
    // the real button size, including touch targets, even when the row is empty.
    useLayoutEffect(() => {
        const strip = row.current!;
        const probe = sample.current!;
        function measure() {
            const width = strip.getBoundingClientRect().width;
            const size = probe.getBoundingClientRect().width;
            const gap = parseFloat(getComputedStyle(strip).columnGap) || 0;
            if (size > 0) setCapacity(Math.floor((width + gap) / (size + gap)));
        }
        measure();
        if (typeof ResizeObserver === 'undefined') return;
        const observer = new ResizeObserver(measure);
        observer.observe(strip);
        observer.observe(probe);
        return () => observer.disconnect();
    }, []);

    const tools = groups.flat();
    const count =
        capacity >= tools.length ? tools.length : Math.max(0, capacity - 1);
    const overflow = tools.slice(count);
    const startsGroup = (item: EditorTool) =>
        groups.some((group) => group[0] === item);
    useLayoutEffect(() => {
        if (disabled || !overflow.length) setOpen(false);
    }, [disabled, overflow.length]);

    return (
        <div
            data-slot="compact-editor-toolbar"
            className="@container flex min-w-0 flex-nowrap items-center gap-2 p-1.5"
        >
            {stylePicker}
            <div
                ref={row}
                data-slot="editor-actions"
                className="relative flex min-w-0 flex-1 flex-nowrap items-center gap-1"
            >
                <span
                    ref={sample}
                    aria-hidden="true"
                    className={cn('invisible absolute', editorButtonSize)}
                />
                {tools.slice(0, count).map((item, index) => (
                    <div key={item.title} className="relative flex shrink-0">
                        {index > 0 && startsGroup(item) && (
                            <span
                                aria-hidden="true"
                                className="absolute inset-y-2 -left-0.5 border-l border-border"
                            />
                        )}
                        {renderButton(item)}
                    </div>
                ))}
                {overflow.length > 0 && (
                    <DropdownMenu
                        modal={false}
                        open={open && !disabled}
                        onOpenChange={setOpen}
                    >
                        <DropdownMenuTrigger asChild>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label="Meer opmaakopties"
                                title="Meer opmaakopties"
                                disabled={disabled}
                                className={cn(
                                    'ml-auto shrink-0',
                                    editorButtonSize,
                                )}
                            >
                                <Ellipsis aria-hidden="true" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            align="end"
                            collisionPadding={8}
                            aria-label="Meer opmaakopties"
                            className="max-h-[min(24rem,var(--radix-dropdown-menu-content-available-height))] min-w-48 overflow-y-auto"
                            onCloseAutoFocus={(event) => {
                                // Commands restore focus to the editor or the link field.
                                // Escape still returns focus to the ellipsis.
                                if (selected.current) event.preventDefault();
                                selected.current = false;
                            }}
                        >
                            {overflow.map((item, index) => (
                                <div key={item.title} role="presentation">
                                    {index > 0 && startsGroup(item) && (
                                        <DropdownMenuSeparator />
                                    )}
                                    <DropdownMenuItem
                                        disabled={disabled || item.disabled}
                                        className="min-h-9 [@media(pointer:coarse)]:min-h-11"
                                        role={
                                            item.pressed === undefined
                                                ? 'menuitem'
                                                : 'menuitemcheckbox'
                                        }
                                        aria-checked={item.pressed}
                                        onSelect={() => {
                                            selected.current = true;
                                            item.action();
                                        }}
                                    >
                                        <item.Icon aria-hidden="true" />
                                        {item.title}
                                        {item.pressed && (
                                            <Check
                                                aria-hidden="true"
                                                className="ml-auto"
                                            />
                                        )}
                                    </DropdownMenuItem>
                                </div>
                            ))}
                        </DropdownMenuContent>
                    </DropdownMenu>
                )}
            </div>
        </div>
    );
}

import { Moon, Sun } from 'lucide-react';
import { Button } from './button';
import { Tooltip, TooltipContent, TooltipTrigger } from './tooltip';
export function ThemeSwitch({
    dark,
    onToggle,
}: {
    dark: boolean;
    onToggle: () => void;
}) {
    const label = dark ? 'Licht thema inschakelen' : 'Donker thema inschakelen';
    const Icon = dark ? Sun : Moon;
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-11 shrink-0"
                    onClick={onToggle}
                    aria-label={label}
                >
                    <Icon className="size-5" aria-hidden="true" />
                </Button>
            </TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    );
}

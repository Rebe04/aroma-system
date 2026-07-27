import { useRef } from 'react';
import { cn } from '@/lib/utils';

const TONES = {
    primary: { soft: 'bg-primary-soft text-primary', fill: 'var(--primary)', fg: 'var(--primary-foreground)' },
    secondary: { soft: 'bg-secondary-soft text-secondary', fill: 'var(--secondary)', fg: 'var(--secondary-foreground)' },
    success: { soft: 'bg-success-soft text-success', fill: 'var(--success)', fg: 'var(--success-foreground)' },
    warning: { soft: 'bg-warning-soft text-warning', fill: 'var(--warning)', fg: 'var(--warning-foreground)' },
    danger: { soft: 'bg-danger-soft text-danger', fill: 'var(--danger)', fg: 'var(--danger-foreground)' },
    info: { soft: 'bg-info-soft text-info', fill: 'var(--info)', fg: 'var(--info-foreground)' },
};

export default function StatCard({ label, value, icon: Icon, tone = 'primary', progress = null }) {
    const ref = useRef(null);
    const tokens = TONES[tone] ?? TONES.primary;

    // The radial fill grows from wherever the cursor entered the card.
    const setOrigin = (event) => {
        const el = ref.current;
        if (!el) return;
        const rect = el.getBoundingClientRect();
        el.style.setProperty('--x', `${event.clientX - rect.left}px`);
        el.style.setProperty('--y', `${event.clientY - rect.top}px`);
    };

    return (
        <div
            ref={ref}
            onMouseEnter={setOrigin}
            onMouseLeave={setOrigin}
            className="group @container/stat relative isolate flex flex-col overflow-hidden rounded-lg border bg-card text-card-foreground shadow-sm transition-shadow duration-300 hover:shadow-md"
            style={{ '--fill': tokens.fill, '--fg': tokens.fg }}
        >
            <span
                aria-hidden="true"
                className="pointer-events-none absolute -z-10 size-0 -translate-x-1/2 -translate-y-1/2 rounded-full bg-[var(--fill)] transition-[width,height] duration-[400ms] ease-in-out group-hover:size-[720px] motion-reduce:transition-none"
                style={{ left: 'var(--x, 50%)', top: 'var(--y, 50%)' }}
            />

            {/* Sizing follows the card's own width, not the viewport's: these cards sit inside the
                sidebar inset, so a wide window can still leave a narrow card. */}
            <div className="flex flex-1 items-center gap-3 p-4 @min-[17rem]/stat:gap-4 @min-[17rem]/stat:p-5">
                <span
                    className={cn(
                        'grid size-10 shrink-0 place-items-center rounded-full transition-colors duration-300 group-hover:bg-white group-hover:text-[var(--fill)] @min-[17rem]/stat:size-12',
                        tokens.soft,
                    )}
                    aria-hidden="true"
                >
                    <Icon className="size-5 @min-[17rem]/stat:size-6" />
                </span>
                <div className="min-w-0">
                    <p className="truncate text-sm text-muted-foreground transition-colors duration-300 group-hover:text-[var(--fg)] group-hover:opacity-90">
                        {label}
                    </p>
                    {/* truncate is the backstop: an amount too long for its card gets an ellipsis
                        instead of being sliced mid-digit by the card's overflow-hidden. */}
                    <p
                        title={typeof value === 'string' ? value : undefined}
                        className="truncate text-xl font-semibold tabular-nums text-foreground transition-colors duration-300 group-hover:text-[var(--fg)] @min-[17rem]/stat:text-2xl"
                    >
                        {value}
                    </p>
                </div>
            </div>

            {progress !== null && (
                <div className="h-1 w-full bg-muted transition-colors duration-300 group-hover:bg-white/25">
                    <div
                        className="h-full rounded-r-full bg-[var(--fill)] transition-[width,background-color] duration-300 group-hover:bg-white/80"
                        style={{ width: `${Math.max(0, Math.min(100, progress))}%` }}
                    />
                </div>
            )}
        </div>
    );
}

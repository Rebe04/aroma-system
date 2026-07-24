import { cn } from '@/lib/utils';

const TONES = {
    primary: 'bg-primary-soft text-primary',
    secondary: 'bg-secondary-soft text-secondary',
    info: 'bg-info-soft text-info',
};

export default function RoleBadge({ label, tone = 'info' }) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium',
                TONES[tone] ?? TONES.info,
            )}
        >
            {label}
        </span>
    );
}

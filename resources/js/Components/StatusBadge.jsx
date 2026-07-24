import { Ban, CheckCircle2, Trash2 } from 'lucide-react';
import { cn } from '@/lib/utils';

export default function StatusBadge({ isActive, deletedAt = null }) {
    // Colour alone never carries the meaning: every state has an icon.
    const state = deletedAt
        ? { label: 'Eliminado', icon: Trash2, className: 'bg-muted text-muted-foreground' }
        : isActive
          ? { label: 'Activo', icon: CheckCircle2, className: 'bg-success-soft text-success' }
          : { label: 'Inactivo', icon: Ban, className: 'bg-warning-soft text-warning' };

    const Icon = state.icon;

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-medium',
                state.className,
            )}
        >
            <Icon className="size-3.5" aria-hidden="true" />
            {state.label}
        </span>
    );
}

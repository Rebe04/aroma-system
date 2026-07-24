import { Card, CardContent } from '@/Components/ui/card';
import { cn } from '@/lib/utils';

const TONES = {
    primary: 'bg-primary-soft text-primary',
    secondary: 'bg-secondary-soft text-secondary',
    success: 'bg-success-soft text-success',
    warning: 'bg-warning-soft text-warning',
    danger: 'bg-danger-soft text-danger',
    info: 'bg-info-soft text-info',
};

export default function StatCard({ label, value, icon: Icon, tone = 'primary' }) {
    return (
        <Card className="rounded-lg">
            <CardContent className="flex items-center gap-4 p-5">
                <span
                    className={cn('grid size-12 shrink-0 place-items-center rounded-full', TONES[tone])}
                    aria-hidden="true"
                >
                    <Icon className="size-6" />
                </span>
                <div className="min-w-0">
                    <p className="truncate text-sm text-muted-foreground">{label}</p>
                    <p className="text-2xl font-semibold tabular-nums text-foreground">{value}</p>
                </div>
            </CardContent>
        </Card>
    );
}

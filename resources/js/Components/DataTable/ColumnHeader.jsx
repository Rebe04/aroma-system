import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ChevronsUpDown } from 'lucide-react';
import { TableHead } from '@/Components/ui/table';

export default function ColumnHeader({ column, label, filters, className }) {
    const active = filters.sort === column;
    const nextDirection = active && filters.direction === 'asc' ? 'desc' : 'asc';

    const sort = () =>
        router.get(
            route('users.index'),
            { ...filters, sort: column, direction: nextDirection, page: 1 },
            { preserveState: true, preserveScroll: true, only: ['users', 'filters'] },
        );

    const Icon = active ? (filters.direction === 'asc' ? ArrowUp : ArrowDown) : ChevronsUpDown;

    return (
        <TableHead className={className} aria-sort={active ? (filters.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>
            <button
                type="button"
                onClick={sort}
                className="inline-flex items-center gap-1.5 hover:text-foreground"
            >
                {label}
                <Icon className="size-3.5 opacity-60" aria-hidden="true" />
            </button>
        </TableHead>
    );
}

import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Search } from 'lucide-react';
import { Input } from '@/Components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import { Tabs, TabsList, TabsTrigger } from '@/Components/ui/tabs';

const STATUSES = [
    { value: 'activos', label: 'Activos' },
    { value: 'inactivos', label: 'Inactivos' },
    { value: 'eliminados', label: 'Eliminados' },
];

const ROLES = [
    { value: 'todos', label: 'Todos los roles' },
    { value: 'superadmin', label: 'Superadmin' },
    { value: 'admin', label: 'Admin' },
    { value: 'vendedor', label: 'Vendedor' },
];

export default function Toolbar({ filters }) {
    const [search, setSearch] = useState(filters.search ?? '');
    const firstRender = useRef(true);

    const navigate = (overrides) =>
        router.get(
            route('users.index'),
            { ...filters, ...overrides, page: 1 },
            { preserveState: true, preserveScroll: true, replace: true, only: ['users', 'filters'] },
        );

    // Debounced so typing does not fire a request per keystroke.
    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;

            return;
        }

        const timer = setTimeout(() => navigate({ search }), 300);

        return () => clearTimeout(timer);
    }, [search]);

    return (
        <div className="flex flex-wrap items-center gap-3">
            <div className="relative min-w-[14rem] flex-1">
                <Search
                    className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    type="search"
                    value={search}
                    placeholder="Buscar por nombre o correo"
                    aria-label="Buscar usuarios"
                    className="pl-9"
                    onChange={(event) => setSearch(event.target.value)}
                />
            </div>

            <Select
                value={filters.role || 'todos'}
                onValueChange={(value) => navigate({ role: value === 'todos' ? '' : value })}
            >
                <SelectTrigger className="w-44" aria-label="Filtrar por rol">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {ROLES.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>

            <Tabs value={filters.status} onValueChange={(value) => navigate({ status: value })}>
                <TabsList>
                    {STATUSES.map((option) => (
                        <TabsTrigger key={option.value} value={option.value}>
                            {option.label}
                        </TabsTrigger>
                    ))}
                </TabsList>
            </Tabs>
        </div>
    );
}

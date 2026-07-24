import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Search } from 'lucide-react';
import { Input } from '@/Components/ui/input';

export default function ListSearch({ routeName, filters, only, placeholder, label }) {
    const [search, setSearch] = useState(filters.search ?? '');
    const first = useRef(true);

    // Debounced so typing does not fire a request per keystroke.
    useEffect(() => {
        if (first.current) {
            first.current = false;

            return;
        }

        const timer = setTimeout(() => {
            router.get(
                route(routeName),
                { ...filters, search, page: 1 },
                { preserveState: true, preserveScroll: true, replace: true, only },
            );
        }, 300);

        return () => clearTimeout(timer);
    }, [search]);

    return (
        <div className="relative min-w-[14rem] flex-1">
            <Search
                className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <Input
                type="search"
                value={search}
                placeholder={placeholder}
                aria-label={label}
                className="pl-9"
                onChange={(event) => setSearch(event.target.value)}
            />
        </div>
    );
}

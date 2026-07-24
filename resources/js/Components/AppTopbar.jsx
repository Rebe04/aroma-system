import { Link, router, usePage } from '@inertiajs/react';
import { Fragment } from 'react';
import { ChevronRight, LogOut, UserCircle } from 'lucide-react';
import { Avatar, AvatarFallback } from '@/Components/ui/avatar';
import { Button } from '@/Components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { Separator } from '@/Components/ui/separator';
import { SidebarTrigger } from '@/Components/ui/sidebar';
import ThemeToggle from '@/Components/ThemeToggle';

export default function AppTopbar({ title, breadcrumbs = [] }) {
    const { auth } = usePage().props;
    const user = auth.user;

    const logout = () => router.post(route('logout'));

    return (
        <header className="sticky top-0 z-20 flex h-16 shrink-0 items-center gap-3 border-b border-border bg-card px-4">
            <SidebarTrigger aria-label="Alternar menú lateral" />
            <Separator orientation="vertical" className="h-6" />

            <nav aria-label="Ruta de navegación" className="min-w-0 flex-1">
                <ol className="flex items-center gap-1.5 text-sm">
                    {breadcrumbs.map((crumb, index) => (
                        <Fragment key={`${crumb.label}-${index}`}>
                            <li className="hidden sm:block">
                                {crumb.href ? (
                                    <Link
                                        href={crumb.href}
                                        className="text-muted-foreground hover:text-foreground"
                                    >
                                        {crumb.label}
                                    </Link>
                                ) : (
                                    <span className="text-muted-foreground">{crumb.label}</span>
                                )}
                            </li>
                            <li className="hidden sm:block" aria-hidden="true">
                                <ChevronRight className="size-3.5 text-muted-foreground" />
                            </li>
                        </Fragment>
                    ))}
                    <li className="truncate font-semibold text-foreground" aria-current="page">
                        {title}
                    </li>
                </ol>
            </nav>

            <ThemeToggle />

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="ghost" className="h-auto gap-2 px-2 py-1.5">
                        <Avatar className="size-8">
                            <AvatarFallback className="bg-primary-soft text-xs font-semibold text-primary">
                                {user.initials}
                            </AvatarFallback>
                        </Avatar>
                        <span className="hidden text-left leading-tight sm:block">
                            <span className="block text-sm font-medium">{user.name}</span>
                            <span className="block text-xs text-muted-foreground">
                                {user.role_label}
                            </span>
                        </span>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-56">
                    <DropdownMenuLabel className="font-normal">
                        <span className="block text-sm font-medium">{user.name}</span>
                        <span className="block truncate text-xs text-muted-foreground">
                            {user.email}
                        </span>
                    </DropdownMenuLabel>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem asChild>
                        <Link href={route('profile.edit')}>
                            <UserCircle className="size-4" />
                            Mi perfil
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem onSelect={logout} className="text-danger focus:text-danger">
                        <LogOut className="size-4" />
                        Cerrar sesión
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </header>
    );
}

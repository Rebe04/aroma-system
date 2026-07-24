import { Link, usePage } from '@inertiajs/react';
import {
    Boxes,
    LayoutDashboard,
    Package,
    ReceiptText,
    UserCircle,
    Users,
    Wallet,
} from 'lucide-react';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/Components/ui/sidebar';
import { cn } from '@/lib/utils';

const COMING_SOON = [
    { label: 'Productos', icon: Package },
    { label: 'Ventas', icon: ReceiptText },
    { label: 'Stock', icon: Boxes },
    { label: 'Caja', icon: Wallet },
    { label: 'Clientes', icon: UserCircle },
];

function NavLink({ href, icon: Icon, label, active }) {
    return (
        <SidebarMenuItem>
            <SidebarMenuButton asChild isActive={active} tooltip={label}>
                <Link href={href} className="relative">
                    {active && (
                        <span
                            className="absolute inset-y-1 -left-2 w-[3px] rounded-full bg-primary"
                            aria-hidden="true"
                        />
                    )}
                    <Icon className="size-4" />
                    <span>{label}</span>
                </Link>
            </SidebarMenuButton>
        </SidebarMenuItem>
    );
}

export default function AppSidebar() {
    const { props, url: current } = usePage();
    const can = props.auth.user?.can ?? {};

    const isActive = (prefix) => current === prefix || current.startsWith(`${prefix}/`);

    return (
        <Sidebar collapsible="icon">
            <SidebarHeader>
                <Link href={route('dashboard')} className="flex items-center gap-2 px-2 py-1.5">
                    <span
                        className="grid size-9 shrink-0 place-items-center rounded-lg text-sm font-bold text-primary-foreground"
                        style={{ background: 'var(--brand-gradient)' }}
                        aria-hidden="true"
                    >
                        A
                    </span>
                    <span className="text-base font-semibold group-data-[collapsible=icon]:hidden">
                        Aroma<span className="text-primary">.</span>
                    </span>
                </Link>
            </SidebarHeader>

            <SidebarContent>
                <SidebarGroup>
                    <SidebarGroupLabel>Principal</SidebarGroupLabel>
                    <SidebarMenu>
                        <NavLink
                            href={route('dashboard')}
                            icon={LayoutDashboard}
                            label="Dashboard"
                            active={isActive('/dashboard')}
                        />
                    </SidebarMenu>
                </SidebarGroup>

                {can.viewUsers && (
                    <SidebarGroup>
                        <SidebarGroupLabel>Administración</SidebarGroupLabel>
                        <SidebarMenu>
                            <NavLink
                                href={route('users.index')}
                                icon={Users}
                                label="Usuarios"
                                active={isActive('/usuarios')}
                            />
                        </SidebarMenu>
                    </SidebarGroup>
                )}

                <SidebarGroup>
                    <SidebarGroupLabel>Próximamente</SidebarGroupLabel>
                    <SidebarMenu>
                        {COMING_SOON.map(({ label, icon: Icon }) => (
                            <SidebarMenuItem key={label}>
                                <SidebarMenuButton
                                    aria-disabled="true"
                                    className="cursor-not-allowed opacity-60"
                                    tooltip={`${label} — próximamente`}
                                    onClick={(event) => event.preventDefault()}
                                >
                                    <Icon className="size-4" />
                                    <span className="flex-1">{label}</span>
                                    <span className="rounded bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground group-data-[collapsible=icon]:hidden">
                                        Pronto
                                    </span>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        ))}
                    </SidebarMenu>
                </SidebarGroup>
            </SidebarContent>

            <SidebarFooter>
                <SidebarMenu>
                    <NavLink
                        href={route('profile.edit')}
                        icon={UserCircle}
                        label="Mi perfil"
                        active={isActive('/perfil')}
                    />
                </SidebarMenu>
            </SidebarFooter>
        </Sidebar>
    );
}

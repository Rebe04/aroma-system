import { Link, usePage } from '@inertiajs/react';
import {
    Boxes,
    Contact,
    LayoutDashboard,
    ReceiptText,
    ScrollText,
    SprayCan,
    Store,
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

const COMING_SOON = [
    { label: 'Ventas', icon: ReceiptText },
    { label: 'Clientes', icon: Contact },
];

function NavLink({ href, icon: Icon, label, active }) {
    return (
        <SidebarMenuItem>
            <SidebarMenuButton asChild isActive={active} tooltip={label}>
                <Link href={href}>
                    <Icon className="size-5" />
                    <span>{label}</span>
                </Link>
            </SidebarMenuButton>
            {active && (
                <span
                    className="pointer-events-none absolute inset-y-0 right-0 w-1.5 rounded bg-primary group-data-[collapsible=icon]:hidden"
                    aria-hidden="true"
                />
            )}
        </SidebarMenuItem>
    );
}

export default function AppSidebar() {
    const { props, url: current } = usePage();
    const can = props.auth.user?.can ?? {};

    const isActive = (prefix) => current === prefix || current.startsWith(`${prefix}/`);

    return (
        <Sidebar collapsible="icon">
            <SidebarHeader className="group-data-[collapsible=icon]:px-0">
                <Link
                    href={route('dashboard')}
                    className="flex items-center gap-2 px-2 py-1.5 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0"
                >
                    <span
                        className="grid size-10 shrink-0 place-items-center rounded-xl rounded-bl-[4px] text-base font-bold text-primary-foreground"
                        style={{ background: 'var(--brand-gradient)' }}
                        aria-hidden="true"
                    >
                        A
                    </span>
                    <span className="text-lg font-semibold group-data-[collapsible=icon]:hidden">
                        Aroma<span className="text-primary">.</span>
                    </span>
                </Link>
            </SidebarHeader>

            <SidebarContent>
                <SidebarGroup>
                    <SidebarGroupLabel>Principal</SidebarGroupLabel>
                    <SidebarMenu>
                        <NavLink href={route('dashboard')} icon={LayoutDashboard} label="Dashboard" active={isActive('/dashboard')} />
                    </SidebarMenu>
                </SidebarGroup>

                {(can.viewUsers || can.viewBranches) && (
                    <SidebarGroup>
                        <SidebarGroupLabel>Administración</SidebarGroupLabel>
                        <SidebarMenu>
                            {can.viewUsers && (
                                <NavLink href={route('users.index')} icon={Users} label="Usuarios" active={isActive('/usuarios')} />
                            )}
                            {can.viewBranches && (
                                <NavLink href={route('branches.index')} icon={Store} label="Sucursales" active={isActive('/sucursales')} />
                            )}
                        </SidebarMenu>
                    </SidebarGroup>
                )}

                {(can.viewPerfumes || can.viewStock || can.viewInventoryLogs) && (
                    <SidebarGroup>
                        <SidebarGroupLabel>Inventario</SidebarGroupLabel>
                        <SidebarMenu>
                            {can.viewPerfumes && (
                                <NavLink href={route('perfumes.index')} icon={SprayCan} label="Perfumes" active={isActive('/perfumes')} />
                            )}
                            {can.viewStock && route().has('inventory.index') && (
                                <NavLink href={route('inventory.index')} icon={Boxes} label="Stock" active={current === '/stock'} />
                            )}
                            {can.viewInventoryLogs && (
                                <NavLink href={route('inventory-logs.index')} icon={ScrollText} label="Movimientos" active={isActive('/stock/movimientos')} />
                            )}
                        </SidebarMenu>
                    </SidebarGroup>
                )}

                {can.viewExpenses && (
                    <SidebarGroup>
                        <SidebarGroupLabel>Finanzas</SidebarGroupLabel>
                        <SidebarMenu>
                            <NavLink href={route('expenses.index')} icon={Wallet} label="Gastos" active={isActive('/gastos')} />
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
                                    <Icon className="size-5" />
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
                    <NavLink href={route('profile.edit')} icon={UserCircle} label="Mi perfil" active={isActive('/perfil')} />
                </SidebarMenu>
            </SidebarFooter>
        </Sidebar>
    );
}

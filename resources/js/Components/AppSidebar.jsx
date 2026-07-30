import { Link, usePage } from '@inertiajs/react';
import {
    Boxes,
    ClipboardList,
    Contact,
    CreditCard,
    HandCoins,
    LayoutDashboard,
    Layers,
    Package,
    PackagePlus,
    ReceiptText,
    ScrollText,
    Settings,
    ShoppingCart,
    SprayCan,
    Store,
    Tags,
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

                {(can.operatePos || can.viewShifts) && (
                    <SidebarGroup>
                        <SidebarGroupLabel>Ventas</SidebarGroupLabel>
                        <SidebarMenu>
                            {can.operatePos && (
                                <NavLink href={route('pos.index')} icon={ShoppingCart} label="Ventas" active={isActive('/ventas')} />
                            )}
                            {can.viewShifts && (
                                <NavLink href={route('shifts.index')} icon={ClipboardList} label="Turnos" active={isActive('/turnos')} />
                            )}
                        </SidebarMenu>
                    </SidebarGroup>
                )}

                {(can.viewUsers || can.viewBranches || can.managePaymentMethods || can.viewSettings) && (
                    <SidebarGroup>
                        <SidebarGroupLabel>Administración</SidebarGroupLabel>
                        <SidebarMenu>
                            {can.viewUsers && (
                                <NavLink href={route('users.index')} icon={Users} label="Usuarios" active={isActive('/usuarios')} />
                            )}
                            {can.viewBranches && (
                                <NavLink href={route('branches.index')} icon={Store} label="Sucursales" active={isActive('/sucursales')} />
                            )}
                            {can.managePaymentMethods && (
                                <NavLink href={route('payment-methods.index')} icon={CreditCard} label="Medios de pago" active={isActive('/medios-de-pago')} />
                            )}
                            {can.viewSettings && (
                                <NavLink href={route('settings.edit')} icon={Settings} label="Ajustes" active={isActive('/ajustes')} />
                            )}
                        </SidebarMenu>
                    </SidebarGroup>
                )}

                {(can.viewPerfumes || can.manageCategories || can.manageProducts || can.manageSupplies || can.viewStock || can.viewInventoryLogs) && (
                    <SidebarGroup>
                        <SidebarGroupLabel>Inventario</SidebarGroupLabel>
                        <SidebarMenu>
                            {can.viewPerfumes && (
                                <NavLink href={route('perfumes.index')} icon={SprayCan} label="Perfumes" active={isActive('/perfumes')} />
                            )}
                            {can.manageCategories && (
                                <NavLink href={route('categories.index')} icon={Layers} label="Categorías" active={isActive('/categorias')} />
                            )}
                            {can.manageProducts && (
                                <NavLink href={route('products.index')} icon={Package} label="Productos" active={isActive('/productos')} />
                            )}
                            {can.manageProducts && (
                                <NavLink href={route('product-types.index')} icon={Tags} label="Tipos de producto" active={isActive('/tipos-de-producto')} />
                            )}
                            {can.manageSupplies && (
                                <NavLink href={route('supplies.index')} icon={PackagePlus} label="Insumos" active={isActive('/insumos')} />
                            )}
                            {can.viewStock && route().has('inventory.index') && (
                                <NavLink href={route('inventory.index')} icon={Boxes} label="Stock" active={current === '/stock' || current.startsWith('/stock/insumos')} />
                            )}
                            {can.viewInventoryLogs && (
                                <NavLink href={route('inventory-logs.index')} icon={ScrollText} label="Movimientos" active={isActive('/stock/movimientos') || isActive('/stock/insumos/movimientos')} />
                            )}
                        </SidebarMenu>
                    </SidebarGroup>
                )}

                {(can.viewExpenses || can.viewPayroll || can.viewPayrollPayments) && (
                    <SidebarGroup>
                        <SidebarGroupLabel>Finanzas</SidebarGroupLabel>
                        <SidebarMenu>
                            {can.viewExpenses && (
                                <NavLink href={route('expenses.index')} icon={Wallet} label="Gastos" active={isActive('/gastos')} />
                            )}
                            {can.viewPayroll && (
                                <NavLink href={route('payroll.index')} icon={HandCoins} label="Nómina" active={isActive('/nomina')} />
                            )}
                            {can.viewPayrollPayments && (
                                <NavLink
                                    href={route('payroll-payments.index')}
                                    icon={ReceiptText}
                                    label={can.viewPayroll ? 'Pagos' : 'Mis pagos'}
                                    active={isActive('/pagos')}
                                />
                            )}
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

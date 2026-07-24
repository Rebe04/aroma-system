import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    Ban,
    CheckCircle2,
    KeyRound,
    MoreHorizontal,
    Pencil,
    Plus,
    RotateCcw,
    Trash2,
    Users as UsersIcon,
} from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import RoleBadge from '@/Components/RoleBadge';
import StatusBadge from '@/Components/StatusBadge';
import ConfirmDialog from '@/Components/ConfirmDialog';
import ResetPasswordDialog from '@/Components/ResetPasswordDialog';
import Toolbar from '@/Components/DataTable/Toolbar';
import ColumnHeader from '@/Components/DataTable/ColumnHeader';
import Pagination from '@/Components/DataTable/Pagination';
import { Avatar, AvatarFallback } from '@/Components/ui/avatar';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatDate, relativeTime } from '@/lib/format';

export default function Index({ users, filters, roleOptions }) {
    const { auth } = usePage().props;
    const [confirming, setConfirming] = useState(null);
    const [resetting, setResetting] = useState(null);

    const closeConfirm = () => setConfirming(null);

    // The last-active-Superadmin lock (and any other server-side integrity
    // check) comes back as a validation error on the `user` key, not as a
    // flash message — surface it instead of letting it disappear silently.
    const showLockError = (errors) => {
        if (errors.user) {
            toast.error(errors.user);
        }
    };

    const runConfirmed = () => {
        const { action, user } = confirming;

        const requests = {
            delete: () =>
                router.delete(route('users.destroy', user.id), {
                    preserveScroll: true,
                    onError: showLockError,
                }),
            toggle: () =>
                router.patch(
                    route('users.status', user.id),
                    {},
                    { preserveScroll: true, onError: showLockError },
                ),
            restore: () =>
                router.patch(
                    route('users.restore', user.id),
                    {},
                    { preserveScroll: true, onError: showLockError },
                ),
        };

        requests[action]();
        closeConfirm();
    };

    const CONFIRM_COPY = {
        delete: {
            title: '¿Eliminar usuario?',
            description: (user) =>
                `${user.name} sale del listado y no va a poder ingresar. Podés restaurarlo después desde la pestaña Eliminados.`,
            label: 'Eliminar',
            variant: 'danger',
        },
        toggle: {
            title: (user) => (user.is_active ? '¿Deshabilitar usuario?' : '¿Habilitar usuario?'),
            description: (user) =>
                user.is_active
                    ? `${user.name} no va a poder iniciar sesión, pero sigue en el listado y conserva su historial.`
                    : `${user.name} va a poder volver a iniciar sesión.`,
            label: (user) => (user.is_active ? 'Deshabilitar' : 'Habilitar'),
            variant: 'default',
        },
        restore: {
            title: '¿Restaurar usuario?',
            description: (user) => `${user.name} vuelve al listado con el estado que tenía.`,
            label: 'Restaurar',
            variant: 'default',
        },
    };

    const copy = confirming ? CONFIRM_COPY[confirming.action] : null;
    const resolve = (value, user) => (typeof value === 'function' ? value(user) : value);

    return (
        <AppLayout title="Usuarios" breadcrumbs={[{ label: 'Administración' }]}>
            <PageHeader
                title="Usuarios"
                description="Altas, permisos y estado de las cuentas del sistema."
                action={
                    auth.user.can.createUsers && (
                        <Button asChild>
                            <Link href={route('users.create')}>
                                <Plus className="size-4" />
                                Nuevo usuario
                            </Link>
                        </Button>
                    )
                }
            />

            <Card className="rounded-lg">
                <CardContent className="space-y-4 p-6 pb-0">
                    <Toolbar filters={filters} />
                </CardContent>

                {users.data.length === 0 ? (
                    <EmptyState
                        icon={UsersIcon}
                        title="No hay usuarios que coincidan"
                        description="Probá con otro término de búsqueda o cambiá los filtros."
                    />
                ) : (
                    <>
                        <div className="mt-4 overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <ColumnHeader column="name" label="Usuario" filters={filters} />
                                        <ColumnHeader column="role" label="Rol" filters={filters} />
                                        <TableHead>Estado</TableHead>
                                        <ColumnHeader
                                            column="last_login_at"
                                            label="Último acceso"
                                            filters={filters}
                                        />
                                        <ColumnHeader column="created_at" label="Creado" filters={filters} />
                                        <TableHead className="w-12">
                                            <span className="sr-only">Acciones</span>
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {users.data.map((user) => (
                                        <TableRow key={user.id}>
                                            <TableCell>
                                                <div className="flex items-center gap-3">
                                                    <Avatar className="size-9">
                                                        <AvatarFallback className="bg-primary-soft text-xs font-semibold text-primary">
                                                            {user.initials}
                                                        </AvatarFallback>
                                                    </Avatar>
                                                    <div className="min-w-0">
                                                        <p className="flex items-center gap-2 truncate font-medium">
                                                            {user.name}
                                                            {user.is_self && (
                                                                <span className="rounded bg-muted px-1.5 py-0.5 text-[10px] text-muted-foreground">
                                                                    Vos
                                                                </span>
                                                            )}
                                                        </p>
                                                        <p className="truncate text-xs text-muted-foreground">
                                                            {user.email}
                                                        </p>
                                                    </div>
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <RoleBadge label={user.role_label} tone={user.role_tone} />
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    isActive={user.is_active}
                                                    deletedAt={user.deleted_at}
                                                />
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {relativeTime(user.last_login_at) ?? 'Nunca'}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground tabular-nums">
                                                {formatDate(user.created_at)}
                                            </TableCell>
                                            <TableCell>
                                                <RowActions
                                                    user={user}
                                                    onConfirm={setConfirming}
                                                    onReset={setResetting}
                                                />
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>

                        <Pagination meta={users} />
                    </>
                )}
            </Card>

            {confirming && (
                <ConfirmDialog
                    open
                    onOpenChange={closeConfirm}
                    title={resolve(copy.title, confirming.user)}
                    description={resolve(copy.description, confirming.user)}
                    confirmLabel={resolve(copy.label, confirming.user)}
                    variant={copy.variant}
                    onConfirm={runConfirmed}
                />
            )}

            {resetting && (
                <ResetPasswordDialog user={resetting} onClose={() => setResetting(null)} />
            )}
        </AppLayout>
    );
}

function RowActions({ user, onConfirm, onReset }) {
    const { can } = user;
    const hasAny = can.update || can.resetPassword || can.toggleStatus || can.delete || can.restore;

    if (!hasAny) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="ghost" size="icon" aria-label={`Acciones para ${user.name}`}>
                    <MoreHorizontal className="size-4" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-52">
                {user.deleted_at ? (
                    can.restore && (
                        <DropdownMenuItem onSelect={() => onConfirm({ action: 'restore', user })}>
                            <RotateCcw className="size-4" />
                            Restaurar
                        </DropdownMenuItem>
                    )
                ) : (
                    <>
                        {can.update && (
                            <DropdownMenuItem asChild>
                                <Link href={route('users.edit', user.id)}>
                                    <Pencil className="size-4" />
                                    Editar
                                </Link>
                            </DropdownMenuItem>
                        )}

                        {can.resetPassword && (
                            <DropdownMenuItem onSelect={() => onReset(user)}>
                                <KeyRound className="size-4" />
                                Restablecer contraseña
                            </DropdownMenuItem>
                        )}

                        {can.toggleStatus && (
                            <DropdownMenuItem onSelect={() => onConfirm({ action: 'toggle', user })}>
                                {user.is_active ? (
                                    <>
                                        <Ban className="size-4" />
                                        Deshabilitar
                                    </>
                                ) : (
                                    <>
                                        <CheckCircle2 className="size-4" />
                                        Habilitar
                                    </>
                                )}
                            </DropdownMenuItem>
                        )}

                        {can.delete && (
                            <>
                                <DropdownMenuSeparator />
                                <DropdownMenuItem
                                    onSelect={() => onConfirm({ action: 'delete', user })}
                                    className="text-danger focus:text-danger"
                                >
                                    <Trash2 className="size-4" />
                                    Eliminar
                                </DropdownMenuItem>
                            </>
                        )}
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

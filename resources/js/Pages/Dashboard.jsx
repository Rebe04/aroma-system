import { Link, usePage } from '@inertiajs/react';
import { Ban, Clock, ShieldCheck, UserCheck, Users } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import StatCard from '@/Components/StatCard';
import RoleBadge from '@/Components/RoleBadge';
import EmptyState from '@/Components/EmptyState';
import { Avatar, AvatarFallback } from '@/Components/ui/avatar';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { relativeTime } from '@/lib/format';

function RoleDistribution({ distribution }) {
    const total = distribution.reduce((sum, item) => sum + item.count, 0);

    return (
        <Card className="rounded-lg">
            <CardHeader>
                <CardTitle className="text-base">Distribución por rol</CardTitle>
            </CardHeader>
            <CardContent className="space-y-4">
                {distribution.map((item) => {
                    const percent = total === 0 ? 0 : Math.round((item.count / total) * 100);

                    return (
                        <div key={item.role} className="space-y-1.5">
                            <div className="flex items-center justify-between text-sm">
                                <RoleBadge label={item.label} tone={item.tone} />
                                <span className="tabular-nums text-muted-foreground">
                                    {item.count} · {percent}%
                                </span>
                            </div>
                            <div
                                className="h-2 overflow-hidden rounded-full bg-muted"
                                role="img"
                                aria-label={`${item.label}: ${item.count} usuarios, ${percent} por ciento`}
                            >
                                <div
                                    className="h-full rounded-full bg-primary"
                                    style={{ width: `${percent}%` }}
                                />
                            </div>
                        </div>
                    );
                })}
            </CardContent>
        </Card>
    );
}

function RecentLogins({ logins }) {
    return (
        <Card className="rounded-lg">
            <CardHeader>
                <CardTitle className="text-base">Últimos accesos</CardTitle>
            </CardHeader>
            <CardContent className="p-0">
                {logins.length === 0 ? (
                    <EmptyState
                        icon={Clock}
                        title="Todavía nadie ingresó"
                        description="Los accesos van a aparecer aquí cuando los usuarios empiecen a usar el sistema."
                    />
                ) : (
                    <ul className="divide-y divide-border">
                        {logins.map((entry) => (
                            <li key={entry.id} className="flex items-center gap-3 px-6 py-3">
                                <Avatar className="size-9">
                                    <AvatarFallback className="bg-primary-soft text-xs font-semibold text-primary">
                                        {entry.initials}
                                    </AvatarFallback>
                                </Avatar>
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-sm font-medium">{entry.name}</p>
                                    <RoleBadge label={entry.role_label} tone={entry.role_tone} />
                                </div>
                                <time
                                    dateTime={entry.last_login_at}
                                    className="shrink-0 text-xs text-muted-foreground"
                                >
                                    {relativeTime(entry.last_login_at)}
                                </time>
                            </li>
                        ))}
                    </ul>
                )}
            </CardContent>
        </Card>
    );
}

export default function Dashboard({ stats, roleDistribution, recentLogins }) {
    const { auth } = usePage().props;

    // A Vendedor gets null for every metric prop: no partial data to misread.
    if (stats === null) {
        return (
            <AppLayout title="Dashboard">
                <Card className="rounded-lg">
                    <CardContent className="space-y-3 p-8">
                        <h2 className="text-lg font-semibold">Hola, {auth.user.name}</h2>
                        <p className="text-sm text-muted-foreground">
                            Los módulos de ventas y productos todavía no están disponibles.
                            Mientras tanto puedes revisar tus datos y cambiar tu contraseña.
                        </p>
                        <Button asChild variant="outline">
                            <Link href={route('profile.edit')}>Ir a mi perfil</Link>
                        </Button>
                    </CardContent>
                </Card>
            </AppLayout>
        );
    }

    return (
        <AppLayout title="Dashboard">
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard label="Total de usuarios" value={stats.total} icon={Users} tone="primary" progress={100} />
                <StatCard
                    label="Activos"
                    value={stats.active}
                    icon={UserCheck}
                    tone="success"
                    progress={stats.total === 0 ? 0 : Math.round((stats.active / stats.total) * 100)}
                />
                <StatCard
                    label="Inactivos"
                    value={stats.inactive}
                    icon={Ban}
                    tone="warning"
                    progress={stats.total === 0 ? 0 : Math.round((stats.inactive / stats.total) * 100)}
                />
                <StatCard
                    label="Administradores"
                    value={stats.administrators}
                    icon={ShieldCheck}
                    tone="secondary"
                    progress={stats.total === 0 ? 0 : Math.round((stats.administrators / stats.total) * 100)}
                />
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <RoleDistribution distribution={roleDistribution} />
                <RecentLogins logins={recentLogins} />
            </div>
        </AppLayout>
    );
}

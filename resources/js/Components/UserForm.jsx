import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';

function Field({ id, label, error, children, hint = null }) {
    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && !error && <p className="text-xs text-muted-foreground">{hint}</p>}
            {error && (
                <p role="alert" className="text-sm text-danger">
                    {error}
                </p>
            )}
        </div>
    );
}

const SELF_ROLE_STATUS_HINT = 'Gestiona tu rol y estado desde otra cuenta administradora.';

export default function UserForm({
    form,
    roleOptions,
    branchOptions = [],
    mode,
    onSubmit,
    submitLabel,
    footer = null,
    isSelf = false,
}) {
    const { data, setData, processing, errors } = form;

    return (
        <form onSubmit={onSubmit} className="space-y-6">
            <div className="grid gap-6 sm:grid-cols-2">
                <Field id="name" label="Nombre completo" error={errors.name}>
                    <Input
                        id="name"
                        value={data.name}
                        autoComplete="name"
                        required
                        aria-invalid={Boolean(errors.name)}
                        onChange={(event) => setData('name', event.target.value)}
                    />
                </Field>

                <Field id="email" label="Correo electrónico" error={errors.email}>
                    <Input
                        id="email"
                        type="email"
                        value={data.email}
                        autoComplete="email"
                        required
                        aria-invalid={Boolean(errors.email)}
                        onChange={(event) => setData('email', event.target.value)}
                    />
                </Field>

                <Field
                    id="role"
                    label="Rol"
                    error={errors.role}
                    hint={isSelf ? SELF_ROLE_STATUS_HINT : 'Solo se listan los roles que puedes asignar.'}
                >
                    <Select
                        value={data.role}
                        onValueChange={(value) => setData('role', value)}
                        disabled={isSelf}
                    >
                        <SelectTrigger id="role" aria-invalid={Boolean(errors.role)}>
                            <SelectValue placeholder="Elige un rol" />
                        </SelectTrigger>
                        <SelectContent>
                            {roleOptions.map((option) => (
                                <SelectItem key={option.value} value={option.value}>
                                    {option.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </Field>

                <Field id="branch_id" label="Sucursal" hint="Opcional. Define la sucursal por defecto del usuario.">
                    <Select
                        value={data.branch_id ? String(data.branch_id) : 'none'}
                        onValueChange={(value) => setData('branch_id', value === 'none' ? null : Number(value))}
                    >
                        <SelectTrigger id="branch_id">
                            <SelectValue placeholder="Sin sucursal" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="none">Sin sucursal</SelectItem>
                            {branchOptions.map((option) => (
                                <SelectItem key={option.value} value={String(option.value)}>{option.label}</SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </Field>

                <div className="flex items-center gap-3 sm:pt-8">
                    <Switch
                        id="is_active"
                        checked={data.is_active}
                        disabled={isSelf}
                        onCheckedChange={(checked) => setData('is_active', checked)}
                    />
                    <Label htmlFor="is_active" className="font-normal">
                        Cuenta habilitada
                        <span className="block text-xs text-muted-foreground">
                            {isSelf ? SELF_ROLE_STATUS_HINT : 'Si está apagada, no va a poder iniciar sesión.'}
                        </span>
                    </Label>
                </div>

                {mode === 'create' && (
                    <>
                        <Field id="password" label="Contraseña" error={errors.password}>
                            <Input
                                id="password"
                                type="password"
                                value={data.password}
                                autoComplete="new-password"
                                required
                                aria-invalid={Boolean(errors.password)}
                                onChange={(event) => setData('password', event.target.value)}
                            />
                        </Field>

                        <Field id="password_confirmation" label="Repetir contraseña">
                            <Input
                                id="password_confirmation"
                                type="password"
                                value={data.password_confirmation}
                                autoComplete="new-password"
                                required
                                onChange={(event) =>
                                    setData('password_confirmation', event.target.value)
                                }
                            />
                        </Field>
                    </>
                )}
            </div>

            {errors.user && (
                <p role="alert" className="rounded-md bg-danger-soft px-3 py-2 text-sm text-danger">
                    {errors.user}
                </p>
            )}

            <div className="flex flex-wrap items-center gap-3">
                <Button type="submit" disabled={processing}>
                    {processing && <Loader2 className="size-4 animate-spin" />}
                    {submitLabel}
                </Button>
                {footer}
            </div>
        </form>
    );
}

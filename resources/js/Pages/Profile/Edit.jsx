import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm';
import UpdatePasswordForm from './Partials/UpdatePasswordForm';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';

export default function Edit() {
    return (
        <AppLayout title="Mi perfil">
            <PageHeader title="Mi perfil" description="Tus datos y tu contraseña." />

            <div className="grid gap-4 lg:grid-cols-2">
                <Card className="rounded-lg">
                    <CardHeader>
                        <CardTitle className="text-base">Datos personales</CardTitle>
                        <CardDescription>Tu nombre y tu correo de ingreso.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <UpdateProfileInformationForm />
                    </CardContent>
                </Card>

                <Card className="rounded-lg">
                    <CardHeader>
                        <CardTitle className="text-base">Contraseña</CardTitle>
                        <CardDescription>
                            Usa una contraseña larga y que no repitas en otros sitios.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <UpdatePasswordForm />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

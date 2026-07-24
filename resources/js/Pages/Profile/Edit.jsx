import AppLayout from '@/Layouts/AppLayout';
import UpdatePasswordForm from './Partials/UpdatePasswordForm';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm';

export default function Edit() {
    return (
        <AppLayout title="Mi perfil">
            <div className="mx-auto max-w-3xl space-y-6">
                <div className="rounded-lg border border-border bg-card p-4 sm:p-8">
                    <UpdateProfileInformationForm className="max-w-xl" />
                </div>

                <div className="rounded-lg border border-border bg-card p-4 sm:p-8">
                    <UpdatePasswordForm className="max-w-xl" />
                </div>
            </div>
        </AppLayout>
    );
}

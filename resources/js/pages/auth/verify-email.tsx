import { Form, Head } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logoutAndClearQueue } from '@/lib/logout';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { status?: string }) {
    return (
        <>
            <Head title="Verificar correo" />

            {status === 'verification-link-sent' && (
                <div className="mb-4 text-center text-sm font-medium text-primary">
                    Enviamos un nuevo enlace de verificación a tu correo.
                </div>
            )}

            <Form {...send.form()} className="space-y-6 text-center">
                {({ processing }) => (
                    <>
                        <Button
                            disabled={processing}
                            className="h-14 w-full rounded-2xl text-[17px] font-bold"
                            data-test="resend-verification-button"
                        >
                            {processing && <Spinner />}
                            Reenviar correo de verificación
                        </Button>

                        <button
                            type="button"
                            onClick={() => {
                                void logoutAndClearQueue();
                            }}
                            className="mx-auto block cursor-pointer text-sm text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current dark:decoration-neutral-500"
                        >
                            Cerrar sesión
                        </button>
                    </>
                )}
            </Form>
        </>
    );
}

VerifyEmail.layout = {
    title: 'Verifica tu correo',
    description:
        'Haz clic en el enlace que enviamos a tu correo para activar tu cuenta.',
};

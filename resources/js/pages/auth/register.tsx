import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/register';

type Props = {
    passwordRules: string;
    formTimestamp: string;
    closed: boolean;
};

export default function Register({
    passwordRules,
    formTimestamp,
    closed,
}: Props) {
    return (
        <>
            <Head title="Crear cuenta" />

            {closed ? (
                <div
                    className="rounded-2xl border bg-card p-6 text-center"
                    data-test="registration-closed"
                >
                    <p className="text-base font-semibold">Registro cerrado</p>
                    <p className="mt-2 text-sm text-muted-foreground">
                        Por ahora se alcanzó el cupo máximo de cuentas.
                    </p>
                </div>
            ) : (
                <Form
                    {...store.form()}
                    resetOnSuccess={['password', 'password_confirmation']}
                    className="flex flex-col gap-6"
                >
                    {({ processing, errors }) => (
                        <div className="grid gap-6">
                            <input
                                type="hidden"
                                name="form_timestamp"
                                value={formTimestamp}
                            />

                            <div aria-hidden="true" className="sr-only">
                                <label htmlFor="website">Website</label>
                                <input
                                    id="website"
                                    type="text"
                                    name="website"
                                    tabIndex={-1}
                                    autoComplete="off"
                                    defaultValue=""
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label
                                    htmlFor="name"
                                    className="text-sm font-semibold"
                                >
                                    Nombre
                                </Label>
                                <Input
                                    id="name"
                                    type="text"
                                    name="name"
                                    required
                                    autoFocus
                                    tabIndex={1}
                                    autoComplete="name"
                                    placeholder="Tu nombre"
                                    className="h-14 rounded-[14px] bg-card px-4 text-base"
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label
                                    htmlFor="email"
                                    className="text-sm font-semibold"
                                >
                                    Correo
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    name="email"
                                    required
                                    tabIndex={2}
                                    autoComplete="email"
                                    placeholder="correo@ejemplo.com"
                                    className="h-14 rounded-[14px] bg-card px-4 text-base"
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <Label
                                    htmlFor="password"
                                    className="text-sm font-semibold"
                                >
                                    Clave
                                </Label>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    tabIndex={3}
                                    autoComplete="new-password"
                                    placeholder="Clave"
                                    passwordrules={passwordRules}
                                    className="h-14 rounded-[14px] bg-card px-4 text-base"
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="grid gap-2">
                                <Label
                                    htmlFor="password_confirmation"
                                    className="text-sm font-semibold"
                                >
                                    Confirmar clave
                                </Label>
                                <PasswordInput
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    required
                                    tabIndex={4}
                                    autoComplete="new-password"
                                    placeholder="Repite tu clave"
                                    passwordrules={passwordRules}
                                    className="h-14 rounded-[14px] bg-card px-4 text-base"
                                />
                                <InputError
                                    message={errors.password_confirmation}
                                />
                            </div>

                            <InputError message={errors.registration} />

                            <Button
                                type="submit"
                                className="mt-2 h-14 w-full rounded-2xl text-[17px] font-bold"
                                tabIndex={5}
                                disabled={processing}
                                data-test="register-button"
                            >
                                {processing && <Spinner />}
                                Crear cuenta
                            </Button>
                        </div>
                    )}
                </Form>
            )}

            <p className="mt-auto text-center text-sm text-muted-foreground">
                ¿Ya tienes cuenta?{' '}
                <TextLink href={login()} tabIndex={6} data-test="login-link">
                    Entrar
                </TextLink>
            </p>
        </>
    );
}

Register.layout = {
    title: 'Crear cuenta',
    description: 'Lleva tus gastos en Bs y dólares a tasa BCV.',
};

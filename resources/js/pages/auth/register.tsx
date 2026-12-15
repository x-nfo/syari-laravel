import { Form, Head, Link, usePage } from '@inertiajs/react';
import GoogleAuthButton from '@/components/google-auth-button';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { KarimaButton } from '@/components/storefront/karima-button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { StorefrontSharedProps } from '@/layouts/storefront-layout';
import { cn } from '@/lib/utils';
import { login } from '@/routes';
import { store } from '@/routes/register';

type Props = {
    passwordRules: string;
};

const inputClass =
    'block h-auto w-full rounded-sm border-gray-300 bg-white px-4 py-2 text-base text-karima-ink shadow-sm placeholder:text-gray-500 focus-visible:border-karima-brand focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:outline-none sm:text-sm';

const requiredAsterisk = (
    <span className="text-rose-500" aria-hidden="true">
        *
    </span>
);

export default function Register({ passwordRules }: Props) {
    const { locale } = usePage<StorefrontSharedProps>().props;
    const isEn = locale === 'en';

    return (
        <>
            <Head title={isEn ? 'Create Account' : 'Buat Akun'} />

            <div className="mt-34 flex min-h-screen flex-col justify-center bg-white py-12 sm:px-6 lg:px-8">
                <div className="sm:mx-auto sm:w-full sm:max-w-md">
                    <h1 className="mt-6 text-center font-serif text-3xl font-bold text-karima-brand">
                        {isEn ? 'Create Account' : 'Buat Akun'}
                    </h1>
                </div>

                <div className="mt-8 sm:mx-auto sm:w-full sm:max-w-md">
                    <div className="border border-karima-brand/10 bg-white/80 px-4 py-8 shadow-xl backdrop-blur-sm sm:rounded-lg sm:px-10">
                        <div className="mb-6 rounded border border-karima-gold/20 bg-karima-gold/10 p-4 text-center text-sm font-medium text-karima-brand">
                            <p>
                                {isEn
                                    ? 'Please fill in the details below to register.'
                                    : 'Silakan isi detail di bawah ini untuk mendaftar.'}
                            </p>
                        </div>

                        <GoogleAuthButton
                            label={
                                isEn
                                    ? 'Continue with Google'
                                    : 'Daftar dengan Google'
                            }
                            separator={
                                isEn
                                    ? 'Or register with email'
                                    : 'Atau daftar dengan email'
                            }
                        />

                        <Form
                            {...store.form()}
                            resetOnSuccess={[
                                'password',
                                'password_confirmation',
                            ]}
                            disableWhileProcessing
                        >
                            {({ processing, errors }) => (
                                <div className="space-y-6">
                                    <div>
                                        <Label
                                            htmlFor="email"
                                            className="text-sm font-normal text-gray-500"
                                        >
                                            {isEn
                                                ? 'Email Address'
                                                : 'Alamat Email'}
                                            {requiredAsterisk}
                                        </Label>
                                        <div className="mt-1">
                                            <Input
                                                id="email"
                                                type="email"
                                                name="email"
                                                required
                                                autoFocus
                                                tabIndex={1}
                                                autoComplete="email"
                                                placeholder={
                                                    isEn
                                                        ? 'Email Address'
                                                        : 'Alamat Email'
                                                }
                                                aria-invalid={Boolean(
                                                    errors.email,
                                                )}
                                                className={cn(
                                                    inputClass,
                                                    errors.email &&
                                                        'border-rose-500 focus-visible:border-rose-500 focus-visible:ring-rose-500',
                                                )}
                                            />
                                            <InputError
                                                message={errors.email}
                                                className="mt-1 text-xs text-red-700"
                                            />
                                        </div>
                                    </div>

                                    <div>
                                        <Label
                                            htmlFor="first_name"
                                            className="text-sm font-normal text-gray-500"
                                        >
                                            {isEn ? 'First Name' : 'Nama Depan'}
                                        </Label>
                                        <div className="mt-1">
                                            <Input
                                                id="first_name"
                                                type="text"
                                                name="first_name"
                                                tabIndex={2}
                                                autoComplete="given-name"
                                                className={cn(
                                                    inputClass,
                                                    errors.first_name &&
                                                        'border-rose-500 focus-visible:border-rose-500 focus-visible:ring-rose-500',
                                                )}
                                            />
                                            <InputError
                                                message={errors.first_name}
                                                className="mt-1 text-xs text-red-700"
                                            />
                                        </div>
                                    </div>

                                    <div>
                                        <Label
                                            htmlFor="last_name"
                                            className="text-sm font-normal text-gray-500"
                                        >
                                            {isEn
                                                ? 'Last Name'
                                                : 'Nama Belakang'}
                                        </Label>
                                        <div className="mt-1">
                                            <Input
                                                id="last_name"
                                                type="text"
                                                name="last_name"
                                                tabIndex={3}
                                                autoComplete="family-name"
                                                className={cn(
                                                    inputClass,
                                                    errors.last_name &&
                                                        'border-rose-500 focus-visible:border-rose-500 focus-visible:ring-rose-500',
                                                )}
                                            />
                                            <InputError
                                                message={errors.last_name}
                                                className="mt-1 text-xs text-red-700"
                                            />
                                        </div>
                                    </div>

                                    <div>
                                        <Label
                                            htmlFor="password"
                                            className="text-sm font-normal text-gray-500"
                                        >
                                            Password
                                            {requiredAsterisk}
                                        </Label>
                                        <div className="mt-1">
                                            <PasswordInput
                                                id="password"
                                                name="password"
                                                required
                                                tabIndex={4}
                                                autoComplete="new-password"
                                                placeholder="Password"
                                                passwordrules={passwordRules}
                                                aria-invalid={Boolean(
                                                    errors.password,
                                                )}
                                                className={cn(
                                                    inputClass,
                                                    errors.password &&
                                                        'border-rose-500 focus-visible:border-rose-500 focus-visible:ring-rose-500',
                                                )}
                                            />
                                            <InputError
                                                message={errors.password}
                                                className="mt-1 text-xs text-red-700"
                                            />
                                        </div>
                                    </div>

                                    <div>
                                        <Label
                                            htmlFor="password_confirmation"
                                            className="text-sm font-normal text-gray-500"
                                        >
                                            {isEn
                                                ? 'Repeat Password'
                                                : 'Ulangi Password'}
                                            {requiredAsterisk}
                                        </Label>
                                        <div className="mt-1">
                                            <PasswordInput
                                                id="password_confirmation"
                                                name="password_confirmation"
                                                required
                                                tabIndex={5}
                                                autoComplete="new-password"
                                                placeholder={
                                                    isEn
                                                        ? 'Repeat Password'
                                                        : 'Ulangi Password'
                                                }
                                                passwordrules={passwordRules}
                                                className={cn(
                                                    inputClass,
                                                    errors.password_confirmation &&
                                                        'border-rose-500 focus-visible:border-rose-500 focus-visible:ring-rose-500',
                                                )}
                                            />
                                            <InputError
                                                message={
                                                    errors.password_confirmation
                                                }
                                                className="mt-1 text-xs text-red-700"
                                            />
                                        </div>
                                    </div>

                                    <div className="pt-2">
                                        <KarimaButton
                                            type="submit"
                                            variant="primary"
                                            className="w-full shadow-md"
                                            tabIndex={6}
                                            disabled={processing}
                                            data-test="register-user-button"
                                        >
                                            {processing && <Spinner />}
                                            {isEn ? 'Sign Up' : 'Daftar'}
                                        </KarimaButton>
                                    </div>
                                </div>
                            )}
                        </Form>

                        <p className="mt-6 border-t border-karima-brand/10 pt-6 text-center text-sm text-karima-ink/70">
                            {isEn
                                ? 'Already have an account?'
                                : 'Sudah punya akun?'}{' '}
                            <Link
                                href={login()}
                                className="font-semibold text-karima-accent underline-offset-4 transition-colors hover:text-karima-brand hover:underline"
                            >
                                {isEn ? 'Sign in' : 'Masuk'}
                            </Link>
                        </p>
                    </div>
                </div>
            </div>
        </>
    );
}

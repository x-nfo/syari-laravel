import { Form, Head, Link, usePage } from '@inertiajs/react';
import { XCircle } from 'lucide-react';
import PasskeyVerify from '@/components/passkey-verify';
import PasswordInput from '@/components/password-input';
import { KarimaButton } from '@/components/storefront/karima-button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { StorefrontSharedProps } from '@/layouts/storefront-layout';
import { cn } from '@/lib/utils';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

const inputClass =
    'block h-auto w-full rounded-sm border-gray-300 bg-white px-4 py-2 text-base text-karima-ink shadow-sm placeholder:text-gray-500 focus-visible:border-karima-brand focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:outline-none sm:text-sm';

export default function Login({ status, canResetPassword }: Props) {
    const { locale } = usePage<StorefrontSharedProps>().props;
    const isEn = locale === 'en';

    return (
        <>
            <Head title={isEn ? 'Sign In' : 'Masuk'} />

            <div className="flex min-h-screen flex-col justify-center bg-white py-12 sm:px-6 lg:px-8">
                <div className="sm:mx-auto sm:w-full sm:max-w-md">
                    <h1 className="mt-6 text-center font-serif text-3xl font-bold text-karima-brand">
                        {isEn ? 'Sign In' : 'Masuk'}
                    </h1>
                </div>

                <div className="mt-8 sm:mx-auto sm:w-full sm:max-w-md">
                    <div className="border border-karima-brand/10 bg-white/80 px-4 py-8 shadow-xl backdrop-blur-sm sm:rounded-lg sm:px-10">
                        {status && (
                            <div
                                className="mb-6 text-center text-sm font-medium text-green-700"
                                role="status"
                            >
                                {status}
                            </div>
                        )}

                        <div className="mb-6 rounded border border-karima-gold/20 bg-karima-gold/10 p-4 text-center text-sm font-medium text-karima-brand">
                            <p>
                                {isEn
                                    ? 'Sign in to access your account'
                                    : 'Masuk untuk mengakses akun Anda'}
                            </p>
                        </div>

                        <PasskeyVerify
                            label={
                                isEn
                                    ? 'Sign in with a passkey'
                                    : 'Masuk dengan passkey'
                            }
                            loadingLabel={
                                isEn
                                    ? 'Authenticating...'
                                    : 'Mengautentikasi...'
                            }
                            separator={
                                isEn
                                    ? 'Or continue with email'
                                    : 'Atau lanjut dengan email'
                            }
                        />

                        <Form
                            {...store.form()}
                            resetOnSuccess={['password']}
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
                                            <span
                                                className="text-rose-500"
                                                aria-hidden="true"
                                            >
                                                *
                                            </span>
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
                                        </div>
                                    </div>

                                    <div>
                                        <Label
                                            htmlFor="password"
                                            className="text-sm font-normal text-gray-500"
                                        >
                                            Password
                                            <span
                                                className="text-rose-500"
                                                aria-hidden="true"
                                            >
                                                *
                                            </span>
                                        </Label>
                                        <div className="mt-1">
                                            <PasswordInput
                                                id="password"
                                                name="password"
                                                required
                                                tabIndex={2}
                                                autoComplete="current-password"
                                                placeholder="Password"
                                                aria-invalid={Boolean(
                                                    errors.password,
                                                )}
                                                className={cn(
                                                    inputClass,
                                                    errors.password &&
                                                        'border-rose-500 focus-visible:border-rose-500 focus-visible:ring-rose-500',
                                                )}
                                            />
                                        </div>
                                    </div>

                                    <div className="flex items-center justify-between">
                                        <div className="flex items-center">
                                            <Checkbox
                                                id="remember"
                                                name="remember"
                                                tabIndex={3}
                                                className="size-4 rounded-[2px] border-gray-300 data-[state=checked]:border-karima-brand data-[state=checked]:bg-karima-brand data-[state=checked]:text-white"
                                            />
                                            <Label
                                                htmlFor="remember"
                                                className="ml-2 text-sm font-normal text-karima-ink"
                                            >
                                                {isEn
                                                    ? 'Remember me'
                                                    : 'Ingat saya'}
                                            </Label>
                                        </div>

                                        {canResetPassword && (
                                            <Link
                                                href={request()}
                                                className="text-sm font-medium text-karima-accent transition-colors hover:text-karima-brand"
                                                tabIndex={5}
                                            >
                                                {isEn
                                                    ? 'Forgot password?'
                                                    : 'Lupa password?'}
                                            </Link>
                                        )}
                                    </div>

                                    {(errors.email || errors.password) && (
                                        <div
                                            className="rounded-md bg-red-50 p-4"
                                            role="alert"
                                            data-test="login-error-message"
                                        >
                                            <div className="flex">
                                                <XCircle
                                                    className="h-5 w-5 shrink-0 text-red-400"
                                                    aria-hidden="true"
                                                />
                                                <div className="ml-3">
                                                    <p className="text-sm font-medium text-red-800">
                                                        {isEn
                                                            ? 'Sign in error'
                                                            : 'Kesalahan Masuk'}
                                                    </p>
                                                    <p className="mt-2 text-sm text-red-700">
                                                        {[
                                                            errors.email,
                                                            errors.password,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(' ')}
                                                    </p>
                                                </div>
                                            </div>
                                        </div>
                                    )}

                                    <div className="pt-2">
                                        <KarimaButton
                                            type="submit"
                                            variant="primary"
                                            className="w-full shadow-md"
                                            tabIndex={4}
                                            disabled={processing}
                                            data-test="login-button"
                                        >
                                            {processing && <Spinner />}
                                            {isEn ? 'Sign In' : 'Masuk'}
                                        </KarimaButton>
                                    </div>
                                </div>
                            )}
                        </Form>

                        <p className="mt-6 border-t border-karima-brand/10 pt-6 text-center text-sm text-karima-ink/70">
                            {isEn
                                ? "Don't have an account?"
                                : 'Belum punya akun?'}{' '}
                            <Link
                                href={register()}
                                className="font-semibold text-karima-accent underline-offset-4 transition-colors hover:text-karima-brand hover:underline"
                            >
                                {isEn ? 'Sign up' : 'Daftar'}
                            </Link>
                        </p>
                    </div>
                </div>
            </div>
        </>
    );
}

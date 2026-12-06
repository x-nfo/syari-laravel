import { Form, Head, Link, usePage } from '@inertiajs/react';
import {
    authErrorClass,
    authInputClass,
    authLabelClass,
    authRequired,
    KarimaAuthCard,
} from '@/components/karima-auth-card';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { KarimaButton } from '@/components/storefront/karima-button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { StorefrontSharedProps } from '@/layouts/storefront-layout';
import { cn } from '@/lib/utils';
import { login } from '@/routes';
import { update } from '@/routes/password';

type Props = {
    token: string;
    email: string;
    passwordRules: string;
};

export default function ResetPassword({ token, email, passwordRules }: Props) {
    const { locale } = usePage<StorefrontSharedProps>().props;
    const isEn = locale === 'en';

    return (
        <>
            <Head title={isEn ? 'Reset Password' : 'Reset Password'} />

            <KarimaAuthCard
                title={isEn ? 'Reset Password' : 'Reset Password'}
                notice={
                    isEn
                        ? 'Please enter your new password below.'
                        : 'Silakan masukkan password baru Anda di bawah ini.'
                }
            >
                <Form
                    {...update.form()}
                    transform={(data) => ({ ...data, token, email })}
                    resetOnSuccess={['password', 'password_confirmation']}
                    disableWhileProcessing
                >
                    {({ processing, errors }) => (
                        <div className="space-y-6">
                            <div>
                                <Label
                                    htmlFor="email"
                                    className={authLabelClass}
                                >
                                    {isEn ? 'Email Address' : 'Alamat Email'}
                                </Label>
                                <div className="mt-1">
                                    <Input
                                        id="email"
                                        type="email"
                                        name="email"
                                        autoComplete="email"
                                        value={email}
                                        readOnly
                                        tabIndex={1}
                                        className={cn(
                                            authInputClass,
                                            'read-only:bg-karima-base/40 read-only:text-karima-ink/70',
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
                                    htmlFor="password"
                                    className={authLabelClass}
                                >
                                    Password
                                    {authRequired}
                                </Label>
                                <div className="mt-1">
                                    <PasswordInput
                                        id="password"
                                        name="password"
                                        autoComplete="new-password"
                                        autoFocus
                                        tabIndex={2}
                                        placeholder="Password"
                                        passwordrules={passwordRules}
                                        aria-invalid={Boolean(errors.password)}
                                        className={cn(
                                            authInputClass,
                                            errors.password && authErrorClass,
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
                                    className={authLabelClass}
                                >
                                    {isEn
                                        ? 'Repeat Password'
                                        : 'Ulangi Password'}
                                    {authRequired}
                                </Label>
                                <div className="mt-1">
                                    <PasswordInput
                                        id="password_confirmation"
                                        name="password_confirmation"
                                        autoComplete="new-password"
                                        tabIndex={3}
                                        placeholder={
                                            isEn
                                                ? 'Repeat Password'
                                                : 'Ulangi Password'
                                        }
                                        passwordrules={passwordRules}
                                        aria-invalid={Boolean(
                                            errors.password_confirmation,
                                        )}
                                        className={cn(
                                            authInputClass,
                                            errors.password_confirmation &&
                                                authErrorClass,
                                        )}
                                    />
                                    <InputError
                                        message={errors.password_confirmation}
                                        className="mt-1 text-xs text-red-700"
                                    />
                                </div>
                            </div>

                            <div className="pt-2">
                                <KarimaButton
                                    type="submit"
                                    variant="primary"
                                    className="w-full shadow-md"
                                    tabIndex={4}
                                    disabled={processing}
                                    data-test="reset-password-button"
                                >
                                    {processing && <Spinner />}
                                    {isEn ? 'Reset Password' : 'Reset Password'}
                                </KarimaButton>
                            </div>

                            <p className="text-center text-sm text-karima-ink/70">
                                {isEn ? 'Or, return to' : 'Atau, kembali ke'}{' '}
                                <Link
                                    href={login()}
                                    className="font-medium text-karima-accent transition-colors hover:text-karima-brand"
                                >
                                    {isEn ? 'Log In' : 'Masuk'}
                                </Link>
                            </p>
                        </div>
                    )}
                </Form>
            </KarimaAuthCard>
        </>
    );
}

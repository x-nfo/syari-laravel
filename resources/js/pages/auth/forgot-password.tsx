import { Form, Head, Link, usePage } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import {
    authErrorClass,
    authInputClass,
    authLabelClass,
    authRequired,
    KarimaAuthCard,
} from '@/components/karima-auth-card';
import InputError from '@/components/input-error';
import { KarimaButton } from '@/components/storefront/karima-button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { StorefrontSharedProps } from '@/layouts/storefront-layout';
import { cn } from '@/lib/utils';
import { login } from '@/routes';
import { email } from '@/routes/password';

export default function ForgotPassword({ status }: { status?: string }) {
    const { locale } = usePage<StorefrontSharedProps>().props;
    const isEn = locale === 'en';

    return (
        <>
            <Head title={isEn ? 'Forgot Password' : 'Lupa Password'} />

            <KarimaAuthCard
                title={isEn ? 'Forgot Password' : 'Lupa Password'}
                notice={
                    isEn
                        ? 'Enter your email and we will send you a password reset link.'
                        : 'Masukkan email Anda dan kami akan mengirim tautan reset password.'
                }
            >
                {status && (
                    <div
                        className="mb-6 text-center text-sm font-medium text-emerald-700"
                        role="status"
                    >
                        {status}
                    </div>
                )}

                <Form {...email.form()} disableWhileProcessing>
                    {({ processing, errors }) => (
                        <div className="space-y-6">
                            <div>
                                <Label
                                    htmlFor="email"
                                    className={authLabelClass}
                                >
                                    {isEn ? 'Email Address' : 'Alamat Email'}
                                    {authRequired}
                                </Label>
                                <div className="mt-1">
                                    <Input
                                        id="email"
                                        type="email"
                                        name="email"
                                        autoComplete="email"
                                        autoFocus
                                        tabIndex={1}
                                        placeholder={
                                            isEn
                                                ? 'Email Address'
                                                : 'Alamat Email'
                                        }
                                        aria-invalid={Boolean(errors.email)}
                                        className={cn(
                                            authInputClass,
                                            errors.email && authErrorClass,
                                        )}
                                    />
                                    <InputError
                                        message={errors.email}
                                        className="mt-1 text-xs text-red-700"
                                    />
                                </div>
                            </div>

                            <div className="pt-2">
                                <KarimaButton
                                    type="submit"
                                    variant="primary"
                                    className="w-full shadow-md"
                                    tabIndex={2}
                                    disabled={processing}
                                    data-test="email-password-reset-link-button"
                                >
                                    {processing && (
                                        <LoaderCircle className="h-4 w-4 animate-spin" />
                                    )}
                                    {isEn
                                        ? 'Send Reset Link'
                                        : 'Kirim Tautan Reset'}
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

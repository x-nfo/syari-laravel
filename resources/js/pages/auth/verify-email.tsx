import { Form, Head, Link, usePage } from '@inertiajs/react';
import { KarimaAuthCard } from '@/components/karima-auth-card';
import { KarimaButton } from '@/components/storefront/karima-button';
import { Spinner } from '@/components/ui/spinner';
import type { StorefrontSharedProps } from '@/layouts/storefront-layout';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { status?: string }) {
    const { locale } = usePage<StorefrontSharedProps>().props;
    const isEn = locale === 'en';

    return (
        <>
            <Head title={isEn ? 'Email Verification' : 'Verifikasi Email'} />

            <KarimaAuthCard
                title={isEn ? 'Email Verification' : 'Verifikasi Email'}
                notice={
                    isEn
                        ? 'Please verify your email address by clicking on the link we just emailed to you.'
                        : 'Silakan verifikasi alamat email Anda dengan menekan tautan yang baru saja kami kirim.'
                }
            >
                {status === 'verification-link-sent' && (
                    <div
                        className="mb-6 text-center text-sm font-medium text-emerald-700"
                        role="status"
                    >
                        {isEn
                            ? 'A new verification link has been sent to the email address you provided during registration.'
                            : 'Tautan verifikasi baru telah dikirim ke alamat email yang Anda daftarkan.'}
                    </div>
                )}

                <Form
                    {...send.form()}
                    className="space-y-6"
                    disableWhileProcessing
                >
                    {({ processing }) => (
                        <>
                            <KarimaButton
                                type="submit"
                                variant="primary"
                                className="w-full shadow-md"
                                disabled={processing}
                            >
                                {processing && <Spinner />}
                                {isEn
                                    ? 'Resend Verification Email'
                                    : 'Kirim Ulang Email Verifikasi'}
                            </KarimaButton>

                            <p className="text-center text-sm text-karima-ink/70">
                                <Link
                                    href={logout()}
                                    className="font-medium text-karima-accent transition-colors hover:text-karima-brand"
                                >
                                    {isEn ? 'Log Out' : 'Keluar'}
                                </Link>
                            </p>
                        </>
                    )}
                </Form>
            </KarimaAuthCard>
        </>
    );
}

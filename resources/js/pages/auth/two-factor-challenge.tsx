import { Form, Head, usePage } from '@inertiajs/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { useMemo, useState } from 'react';
import { KarimaAuthCard } from '@/components/karima-auth-card';
import InputError from '@/components/input-error';
import { KarimaButton } from '@/components/storefront/karima-button';
import { Input } from '@/components/ui/input';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { OTP_MAX_LENGTH } from '@/hooks/use-two-factor-auth';
import type { StorefrontSharedProps } from '@/layouts/storefront-layout';
import { store } from '@/routes/two-factor/login';

export default function TwoFactorChallenge() {
    const { locale } = usePage<StorefrontSharedProps>().props;
    const isEn = locale === 'en';
    const [showRecoveryInput, setShowRecoveryInput] = useState<boolean>(false);
    const [code, setCode] = useState<string>('');

    const authConfigContent = useMemo<{
        title: string;
        description: string;
        toggleText: string;
    }>(() => {
        if (showRecoveryInput) {
            return {
                title: isEn ? 'Recovery Code' : 'Kode Pemulihan',
                description: isEn
                    ? 'Please confirm access to your account by entering one of your emergency recovery codes.'
                    : 'Konfirmasi akses akun Anda dengan memasukkan salah satu kode pemulihan darurat.',
                toggleText: isEn
                    ? 'login using an authentication code'
                    : 'masuk dengan kode autentikasi',
            };
        }

        return {
            title: isEn ? 'Authentication Code' : 'Kode Autentikasi',
            description: isEn
                ? 'Enter the authentication code provided by your authenticator application.'
                : 'Masukkan kode autentikasi dari aplikasi authenticator Anda.',
            toggleText: isEn
                ? 'login using a recovery code'
                : 'masuk dengan kode pemulihan',
        };
    }, [showRecoveryInput, isEn]);

    const toggleRecoveryMode = (clearErrors: () => void): void => {
        setShowRecoveryInput(!showRecoveryInput);
        clearErrors();
        setCode('');
    };

    return (
        <>
            <Head
                title={
                    isEn
                        ? 'Two-Factor Authentication'
                        : 'Autentikasi Dua Faktor'
                }
            />

            <KarimaAuthCard
                title={authConfigContent.title}
                notice={authConfigContent.description}
            >
                <Form
                    {...store.form()}
                    className="space-y-6"
                    resetOnError
                    resetOnSuccess={!showRecoveryInput}
                >
                    {({ errors, processing, clearErrors }) => (
                        <>
                            {showRecoveryInput ? (
                                <>
                                    <Input
                                        name="recovery_code"
                                        type="text"
                                        placeholder={
                                            isEn
                                                ? 'Enter recovery code'
                                                : 'Masukkan kode pemulihan'
                                        }
                                        autoFocus={showRecoveryInput}
                                        required
                                        aria-invalid={Boolean(
                                            errors.recovery_code,
                                        )}
                                        className="block h-auto w-full rounded-sm border-gray-300 bg-white px-4 py-2 text-base text-karima-ink shadow-sm placeholder:text-gray-500 focus-visible:border-karima-brand focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:outline-none sm:text-sm"
                                    />
                                    <InputError
                                        message={errors.recovery_code}
                                        className="text-xs text-red-700"
                                    />
                                </>
                            ) : (
                                <div className="flex flex-col items-center justify-center space-y-3 text-center">
                                    <div className="flex w-full items-center justify-center">
                                        <InputOTP
                                            name="code"
                                            maxLength={OTP_MAX_LENGTH}
                                            value={code}
                                            onChange={(value) => setCode(value)}
                                            disabled={processing}
                                            pattern={REGEXP_ONLY_DIGITS}
                                            autoFocus
                                        >
                                            <InputOTPGroup>
                                                {Array.from(
                                                    { length: OTP_MAX_LENGTH },
                                                    (_, index) => (
                                                        <InputOTPSlot
                                                            key={index}
                                                            index={index}
                                                            className="h-12 w-12 rounded-sm border-karima-brand/25 bg-white font-serif text-lg text-karima-ink ring-karima-brand first:rounded-sm last:rounded-sm"
                                                        />
                                                    ),
                                                )}
                                            </InputOTPGroup>
                                        </InputOTP>
                                    </div>
                                    <InputError
                                        message={errors.code}
                                        className="text-xs text-red-700"
                                    />
                                </div>
                            )}

                            <KarimaButton
                                type="submit"
                                variant="primary"
                                className="w-full shadow-md"
                                disabled={processing}
                            >
                                {isEn ? 'Continue' : 'Lanjutkan'}
                            </KarimaButton>

                            <p className="text-center text-sm text-karima-ink/70">
                                {isEn ? 'or you can ' : 'atau '}
                                <button
                                    type="button"
                                    className="cursor-pointer font-medium text-karima-accent underline decoration-karima-gold/60 underline-offset-4 transition-colors hover:text-karima-brand"
                                    onClick={() =>
                                        toggleRecoveryMode(clearErrors)
                                    }
                                >
                                    {authConfigContent.toggleText}
                                </button>
                            </p>
                        </>
                    )}
                </Form>
            </KarimaAuthCard>
        </>
    );
}

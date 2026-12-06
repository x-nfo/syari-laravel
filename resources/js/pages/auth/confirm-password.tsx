import { Form, Head, usePage } from '@inertiajs/react';
import {
    authErrorClass,
    authInputClass,
    authLabelClass,
    KarimaAuthCard,
} from '@/components/karima-auth-card';
import PasskeyVerify from '@/components/passkey-verify';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { KarimaButton } from '@/components/storefront/karima-button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { StorefrontSharedProps } from '@/layouts/storefront-layout';
import { cn } from '@/lib/utils';
import { store } from '@/routes/password/confirm';
import {
    index as confirmOptions,
    store as confirmStore,
} from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyConfirmationController';

export default function ConfirmPassword() {
    const { locale } = usePage<StorefrontSharedProps>().props;
    const isEn = locale === 'en';

    return (
        <>
            <Head title={isEn ? 'Confirm Password' : 'Konfirmasi Password'} />

            <KarimaAuthCard
                title={isEn ? 'Confirm Password' : 'Konfirmasi Password'}
                notice={
                    isEn
                        ? 'This is a secure area. Please confirm your password before continuing.'
                        : 'Ini area aman. Silakan konfirmasi password Anda sebelum melanjutkan.'
                }
            >
                <PasskeyVerify
                    routes={{
                        options: confirmOptions(),
                        submit: confirmStore(),
                    }}
                    label={
                        isEn
                            ? 'Confirm with passkey'
                            : 'Konfirmasi dengan passkey'
                    }
                    loadingLabel={isEn ? 'Confirming...' : 'Mengonfirmasi...'}
                    separator={
                        isEn
                            ? 'Or confirm with password'
                            : 'Atau konfirmasi dengan password'
                    }
                />

                <Form {...store.form()} resetOnSuccess={['password']}>
                    {({ processing, errors }) => (
                        <div className="space-y-6">
                            <div>
                                <Label
                                    htmlFor="password"
                                    className={authLabelClass}
                                >
                                    Password
                                </Label>
                                <div className="mt-1">
                                    <PasswordInput
                                        id="password"
                                        name="password"
                                        autoComplete="current-password"
                                        autoFocus
                                        tabIndex={1}
                                        placeholder="Password"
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

                            <div className="pt-2">
                                <KarimaButton
                                    type="submit"
                                    variant="primary"
                                    className="w-full shadow-md"
                                    tabIndex={2}
                                    disabled={processing}
                                    data-test="confirm-password-button"
                                >
                                    {processing && <Spinner />}
                                    {isEn
                                        ? 'Confirm Password'
                                        : 'Konfirmasi Password'}
                                </KarimaButton>
                            </div>
                        </div>
                    )}
                </Form>
            </KarimaAuthCard>
        </>
    );
}

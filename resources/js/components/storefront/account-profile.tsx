import { router, useForm, usePage } from '@inertiajs/react';
import {
    Check,
    CreditCard,
    LoaderCircle,
    Pencil,
    Plus,
    Trash2,
    Truck,
    X,
} from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import DestinationSearch, {
    formatDestinationCity,
} from '@/components/storefront/destination-search';
import { KarimaButton } from '@/components/storefront/karima-button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

export interface AccountAddress {
    id: number;
    full_name: string;
    phone: string | null;
    street_line1: string;
    street_line2: string | null;
    city: string;
    province: string | null;
    postal_code: string | null;
    country_code: string;
    rajaongkir_destination_id: string | null;
    needs_region?: boolean;
    is_default_shipping: boolean;
    is_default_billing: boolean;
}

interface AccountUser {
    id: number;
    name: string;
    email: string;
    first_name?: string | null;
    last_name?: string | null;
    phone?: string | null;
    email_verified_at?: string | null;
    has_password?: boolean;
}

const inputClass =
    'block h-auto w-full rounded-none border border-karima-brand/25 bg-transparent px-4 py-2 text-base text-karima-ink placeholder:text-karima-ink/60 focus-visible:border-karima-brand focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:outline-none sm:text-sm';

const labelClass = 'text-xs font-normal text-gray-500';

const editLinkClass =
    'flex items-center gap-1.5 text-xs font-bold tracking-widest text-karima-accent uppercase underline decoration-karima-accent/30 underline-offset-4 transition-colors duration-300 hover:text-karima-brand hover:decoration-karima-brand';

const removeLinkClass =
    'flex items-center gap-1.5 text-xs font-bold tracking-widest text-karima-ink/40 uppercase transition-colors duration-300 hover:text-red-600';

function SectionLabel({ children }: { children: ReactNode }) {
    return (
        <h3 className="mb-1 text-xxs font-bold tracking-[0.2em] text-karima-ink/40 uppercase">
            {children}
        </h3>
    );
}

export function AccountProfile({
    locale,
    addresses,
}: {
    locale: string;
    addresses: AccountAddress[];
}) {
    const tx = (id: string, en: string) => (locale === 'en' ? en : id);
    const user = usePage().props.auth.user as unknown as AccountUser;

    const nameParts = user.name.trim().split(/\s+/);
    const displayName =
        [user.first_name, user.last_name].filter(Boolean).join(' ') ||
        user.name;

    const [editingDetails, setEditingDetails] = useState(false);
    const [editingPassword, setEditingPassword] = useState(false);
    const [emailOpen, setEmailOpen] = useState(false);
    const [addressModal, setAddressModal] = useState<{
        address: AccountAddress | null;
    } | null>(null);
    const [deletingAddress, setDeletingAddress] =
        useState<AccountAddress | null>(null);

    const detailsForm = useForm({
        first_name: user.first_name ?? nameParts[0] ?? '',
        last_name: user.last_name ?? nameParts.slice(1).join(' '),
        phone: user.phone ?? '',
    });

    const passwordForm = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const emailForm = useForm({
        email: user.email,
        current_password: '',
    });

    const startEditingDetails = () => {
        detailsForm.setData({
            first_name: user.first_name ?? nameParts[0] ?? '',
            last_name: user.last_name ?? nameParts.slice(1).join(' '),
            phone: user.phone ?? '',
        });
        detailsForm.clearErrors();
        setEditingDetails(true);
    };

    const submitDetails = (event: FormEvent) => {
        event.preventDefault();
        detailsForm.patch(`/${locale}/account/profile`, {
            preserveScroll: true,
            onSuccess: () => setEditingDetails(false),
        });
    };

    const submitPassword = (event: FormEvent) => {
        event.preventDefault();
        passwordForm.put(`/${locale}/account/password`, {
            preserveScroll: true,
            onSuccess: () => {
                passwordForm.reset();
                setEditingPassword(false);
            },
        });
    };

    const openEmailModal = () => {
        emailForm.setData({ email: user.email, current_password: '' });
        emailForm.clearErrors();
        setEmailOpen(true);
    };

    const submitEmail = (event: FormEvent) => {
        event.preventDefault();
        emailForm.patch(`/${locale}/account/email`, {
            preserveScroll: true,
            onSuccess: () => {
                emailForm.reset('current_password');
                setEmailOpen(false);
            },
        });
    };

    const setDefault = (
        address: AccountAddress,
        type: 'shipping' | 'billing',
    ) => {
        router.patch(
            `/${locale}/account/addresses/${address.id}/default`,
            { type },
            { preserveScroll: true },
        );
    };

    return (
        <>
            <div className="w-full space-y-12 py-8 text-left">
                <section className="space-y-2">
                    <SectionLabel>
                        {tx('Alamat Email', 'E-mail address')}
                    </SectionLabel>
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex flex-wrap items-center gap-3">
                            <span className="font-light text-karima-ink/70">
                                {user.email}
                            </span>
                            {!user.email_verified_at && (
                                <span className="border border-karima-accent/20 bg-karima-base/50 px-2 py-0.5 text-xxs font-bold tracking-wider text-karima-accent uppercase">
                                    {tx(
                                        'Menunggu konfirmasi',
                                        'Awaiting confirmation',
                                    )}
                                </span>
                            )}
                        </div>
                        <button
                            type="button"
                            onClick={openEmailModal}
                            className={editLinkClass}
                        >
                            <Pencil className="h-3 w-3" />
                            {tx('Ubah Email', 'Change Email')}
                        </button>
                    </div>
                </section>

                <section className="border-t border-karima-brand/10 pt-10">
                    {editingDetails ? (
                        <form onSubmit={submitDetails} className="space-y-8">
                            <div className="grid gap-6 sm:grid-cols-2">
                                <div>
                                    <Label
                                        htmlFor="account-first-name"
                                        className={labelClass}
                                    >
                                        {tx('Nama Depan', 'First Name')}
                                        <span className="text-rose-500">*</span>
                                    </Label>
                                    <Input
                                        id="account-first-name"
                                        name="first_name"
                                        value={detailsForm.data.first_name}
                                        onChange={(event) =>
                                            detailsForm.setData(
                                                'first_name',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="given-name"
                                        className={cn(
                                            inputClass,
                                            'mt-1',
                                            detailsForm.errors.first_name &&
                                                'border-rose-500',
                                        )}
                                    />
                                    <InputError
                                        message={detailsForm.errors.first_name}
                                        className="mt-1 text-xs text-red-700"
                                    />
                                </div>

                                <div>
                                    <Label
                                        htmlFor="account-last-name"
                                        className={labelClass}
                                    >
                                        {tx('Nama Belakang', 'Last Name')}
                                        <span className="text-rose-500">*</span>
                                    </Label>
                                    <Input
                                        id="account-last-name"
                                        name="last_name"
                                        value={detailsForm.data.last_name}
                                        onChange={(event) =>
                                            detailsForm.setData(
                                                'last_name',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="family-name"
                                        className={cn(
                                            inputClass,
                                            'mt-1',
                                            detailsForm.errors.last_name &&
                                                'border-rose-500',
                                        )}
                                    />
                                    <InputError
                                        message={detailsForm.errors.last_name}
                                        className="mt-1 text-xs text-red-700"
                                    />
                                </div>

                                <div>
                                    <Label
                                        htmlFor="account-phone"
                                        className={labelClass}
                                    >
                                        {tx('Nomor Telepon', 'Phone Number')}
                                    </Label>
                                    <Input
                                        id="account-phone"
                                        name="phone"
                                        type="tel"
                                        value={detailsForm.data.phone}
                                        onChange={(event) =>
                                            detailsForm.setData(
                                                'phone',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="tel"
                                        className={cn(
                                            inputClass,
                                            'mt-1',
                                            detailsForm.errors.phone &&
                                                'border-rose-500',
                                        )}
                                    />
                                    <InputError
                                        message={detailsForm.errors.phone}
                                        className="mt-1 text-xs text-red-700"
                                    />
                                </div>
                            </div>

                            <div className="flex flex-wrap gap-4 pt-2">
                                <KarimaButton
                                    type="submit"
                                    variant="primary"
                                    disabled={detailsForm.processing}
                                >
                                    {detailsForm.processing ? (
                                        <LoaderCircle className="h-4 w-4 animate-spin" />
                                    ) : (
                                        <Check className="h-4 w-4" />
                                    )}
                                    {tx('Simpan Perubahan', 'Save Changes')}
                                </KarimaButton>
                                <KarimaButton
                                    type="button"
                                    onClick={() => setEditingDetails(false)}
                                >
                                    <X className="h-4 w-4" />
                                    {tx('Batal', 'Cancel')}
                                </KarimaButton>
                            </div>
                        </form>
                    ) : (
                        <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                            <div className="grid flex-1 gap-8 sm:grid-cols-2">
                                <div>
                                    <SectionLabel>
                                        {tx('Nama Lengkap', 'Full Name')}
                                    </SectionLabel>
                                    <p className="font-medium text-karima-ink">
                                        {displayName}
                                    </p>
                                </div>
                                <div>
                                    <SectionLabel>
                                        {tx('Nomor Telepon', 'Phone Number')}
                                    </SectionLabel>
                                    <p className="font-medium text-karima-ink">
                                        {user.phone || '–'}
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={startEditingDetails}
                                className={editLinkClass}
                            >
                                <Pencil className="h-3 w-3" />
                                {tx('Edit Profil', 'Edit Profile')}
                            </button>
                        </div>
                    )}
                </section>

                <section className="border-t border-karima-brand/10 pt-10">
                    <div className="space-y-8">
                        <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <SectionLabel>
                                    {tx('Keamanan', 'Security')}
                                </SectionLabel>
                                <p className="font-medium text-karima-ink">
                                    Password
                                </p>
                            </div>
                            {!editingPassword && (
                                <button
                                    type="button"
                                    onClick={() => setEditingPassword(true)}
                                    className={editLinkClass}
                                >
                                    <Pencil className="h-3 w-3" />
                                    {user.has_password !== false
                                        ? tx('Ubah Password', 'Change Password')
                                        : tx('Buat Password', 'Set Password')}
                                </button>
                            )}
                        </div>

                        {editingPassword && (
                            <form
                                onSubmit={submitPassword}
                                className="max-w-lg space-y-6"
                            >
                                <div className="space-y-4">
                                    {user.has_password !== false && (
                                        <div>
                                            <Label
                                                htmlFor="account-current-password"
                                                className={labelClass}
                                            >
                                                {tx(
                                                    'Password Saat Ini',
                                                    'Current Password',
                                                )}
                                                <span className="text-rose-500">
                                                    *
                                                </span>
                                            </Label>
                                            <PasswordInput
                                                id="account-current-password"
                                                name="current_password"
                                                value={
                                                    passwordForm.data
                                                        .current_password
                                                }
                                                onChange={(event) =>
                                                    passwordForm.setData(
                                                        'current_password',
                                                        event.target.value,
                                                    )
                                                }
                                                autoComplete="current-password"
                                                className={cn(
                                                    inputClass,
                                                    'mt-1',
                                                    passwordForm.errors
                                                        .current_password &&
                                                        'border-rose-500',
                                                )}
                                            />
                                            <InputError
                                                message={
                                                    passwordForm.errors
                                                        .current_password
                                                }
                                                className="mt-1 text-xs text-red-700"
                                            />
                                        </div>
                                    )}

                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div>
                                            <Label
                                                htmlFor="account-new-password"
                                                className={labelClass}
                                            >
                                                {tx(
                                                    'Password Baru',
                                                    'New Password',
                                                )}
                                                <span className="text-rose-500">
                                                    *
                                                </span>
                                            </Label>
                                            <PasswordInput
                                                id="account-new-password"
                                                name="password"
                                                value={
                                                    passwordForm.data.password
                                                }
                                                onChange={(event) =>
                                                    passwordForm.setData(
                                                        'password',
                                                        event.target.value,
                                                    )
                                                }
                                                autoComplete="new-password"
                                                className={cn(
                                                    inputClass,
                                                    'mt-1',
                                                    passwordForm.errors
                                                        .password &&
                                                        'border-rose-500',
                                                )}
                                            />
                                            <InputError
                                                message={
                                                    passwordForm.errors.password
                                                }
                                                className="mt-1 text-xs text-red-700"
                                            />
                                        </div>

                                        <div>
                                            <Label
                                                htmlFor="account-confirm-password"
                                                className={labelClass}
                                            >
                                                {tx(
                                                    'Konfirmasi Password',
                                                    'Confirm Password',
                                                )}
                                                <span className="text-rose-500">
                                                    *
                                                </span>
                                            </Label>
                                            <PasswordInput
                                                id="account-confirm-password"
                                                name="password_confirmation"
                                                value={
                                                    passwordForm.data
                                                        .password_confirmation
                                                }
                                                onChange={(event) =>
                                                    passwordForm.setData(
                                                        'password_confirmation',
                                                        event.target.value,
                                                    )
                                                }
                                                autoComplete="new-password"
                                                className={cn(
                                                    inputClass,
                                                    'mt-1',
                                                    passwordForm.errors
                                                        .password_confirmation &&
                                                        'border-rose-500',
                                                )}
                                            />
                                            <InputError
                                                message={
                                                    passwordForm.errors
                                                        .password_confirmation
                                                }
                                                className="mt-1 text-xs text-red-700"
                                            />
                                        </div>
                                    </div>
                                </div>

                                <div className="flex flex-wrap gap-4">
                                    <KarimaButton
                                        type="submit"
                                        variant="primary"
                                        disabled={passwordForm.processing}
                                    >
                                        {passwordForm.processing ? (
                                            <LoaderCircle className="h-4 w-4 animate-spin" />
                                        ) : (
                                            <Check className="h-4 w-4" />
                                        )}
                                        {tx('Simpan Password', 'Save Password')}
                                    </KarimaButton>
                                    <KarimaButton
                                        type="button"
                                        onClick={() =>
                                            setEditingPassword(false)
                                        }
                                    >
                                        <X className="h-4 w-4" />
                                        {tx('Batal', 'Cancel')}
                                    </KarimaButton>
                                </div>
                            </form>
                        )}
                    </div>
                </section>

                <section className="border-t border-karima-brand/10 pt-10">
                    <div className="space-y-6">
                        <SectionLabel>
                            {tx(
                                'Alamat Pengiriman & Penagihan',
                                'Shipping & Billing Addresses',
                            )}
                        </SectionLabel>

                        <div className="mt-4 grid grid-cols-1 gap-6 md:grid-cols-2">
                            <button
                                type="button"
                                onClick={() =>
                                    setAddressModal({ address: null })
                                }
                                className="flex min-h-56 w-full flex-col justify-between border border-karima-base p-5 text-left text-karima-ink shadow-sm transition-all hover:border-karima-brand/50 hover:shadow-md"
                            >
                                <span className="text-sm font-semibold">
                                    {tx(
                                        'Tambah Alamat Baru',
                                        'Add New Address',
                                    )}
                                </span>
                                <Plus className="h-6 w-6 text-karima-brand" />
                            </button>

                            {addresses.map((address) => (
                                <AddressCard
                                    key={address.id}
                                    address={address}
                                    locale={locale}
                                    onEdit={() => setAddressModal({ address })}
                                    onDelete={() => setDeletingAddress(address)}
                                    onSetDefault={setDefault}
                                />
                            ))}
                        </div>
                    </div>
                </section>
            </div>

            {emailOpen && (
                <Dialog
                    open
                    onOpenChange={(open) => !open && setEmailOpen(false)}
                >
                    <DialogContent className="gap-0 rounded-none border-karima-brand/25 bg-karima-base p-0 sm:max-w-md">
                        <form onSubmit={submitEmail}>
                            <DialogHeader className="border-b border-karima-brand/10 px-6 py-5 text-left">
                                <DialogTitle className="font-serif text-xl text-karima-brand">
                                    {tx(
                                        'Ubah Alamat Email',
                                        'Change Email Address',
                                    )}
                                </DialogTitle>
                                <DialogDescription className="text-xs leading-relaxed text-karima-ink/60">
                                    {tx(
                                        'Kami akan mengirim email verifikasi ke alamat baru Anda.',
                                        'We will send a verification email to your new email address.',
                                    )}
                                </DialogDescription>
                            </DialogHeader>

                            <div className="space-y-4 px-6 py-6">
                                <p className="text-sm text-karima-ink/70">
                                    {tx(
                                        'Alamat email saat ini:',
                                        'Your current email address:',
                                    )}{' '}
                                    <strong className="font-semibold text-karima-ink">
                                        {user.email}
                                    </strong>
                                </p>

                                <div>
                                    <Label
                                        htmlFor="account-email"
                                        className={labelClass}
                                    >
                                        {tx(
                                            'Alamat Email Baru',
                                            'New Email Address',
                                        )}
                                        <span className="text-rose-500">*</span>
                                    </Label>
                                    <Input
                                        id="account-email"
                                        name="email"
                                        type="email"
                                        value={emailForm.data.email}
                                        onChange={(event) =>
                                            emailForm.setData(
                                                'email',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="email"
                                        className={cn(
                                            inputClass,
                                            'mt-1',
                                            emailForm.errors.email &&
                                                'border-rose-500',
                                        )}
                                    />
                                    <InputError
                                        message={emailForm.errors.email}
                                        className="mt-1 text-xs text-red-700"
                                    />
                                </div>

                                <div>
                                    <Label
                                        htmlFor="account-email-password"
                                        className={labelClass}
                                    >
                                        Password
                                        <span className="text-rose-500">*</span>
                                    </Label>
                                    <PasswordInput
                                        id="account-email-password"
                                        name="current_password"
                                        value={emailForm.data.current_password}
                                        onChange={(event) =>
                                            emailForm.setData(
                                                'current_password',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="current-password"
                                        className={cn(
                                            inputClass,
                                            'mt-1',
                                            emailForm.errors.current_password &&
                                                'border-rose-500',
                                        )}
                                    />
                                    <InputError
                                        message={
                                            emailForm.errors.current_password
                                        }
                                        className="mt-1 text-xs text-red-700"
                                    />
                                </div>
                            </div>

                            <DialogFooter className="border-t border-karima-brand/10 px-6 py-4">
                                <KarimaButton
                                    type="button"
                                    onClick={() => setEmailOpen(false)}
                                >
                                    {tx('Batal', 'Cancel')}
                                </KarimaButton>
                                <KarimaButton
                                    type="submit"
                                    variant="primary"
                                    disabled={emailForm.processing}
                                >
                                    {emailForm.processing && (
                                        <LoaderCircle className="h-4 w-4 animate-spin" />
                                    )}
                                    {tx('Simpan', 'Save')}
                                </KarimaButton>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            )}

            {addressModal && (
                <AddressFormModal
                    key={
                        addressModal.address
                            ? `edit-${addressModal.address.id}`
                            : 'create'
                    }
                    locale={locale}
                    address={addressModal.address}
                    onClose={() => setAddressModal(null)}
                />
            )}

            {deletingAddress && (
                <DeleteAddressDialog
                    locale={locale}
                    address={deletingAddress}
                    onClose={() => setDeletingAddress(null)}
                />
            )}
        </>
    );
}

function AddressCard({
    address,
    locale,
    onEdit,
    onDelete,
    onSetDefault,
}: {
    address: AccountAddress;
    locale: string;
    onEdit: () => void;
    onDelete: () => void;
    onSetDefault: (
        address: AccountAddress,
        type: 'shipping' | 'billing',
    ) => void;
}) {
    const tx = (id: string, en: string) => (locale === 'en' ? en : id);

    return (
        <div
            className={cn(
                'flex min-h-56 flex-col justify-between gap-8 border border-karima-base p-5 shadow-sm transition-colors hover:shadow-md',
                (address.is_default_shipping || address.is_default_billing) &&
                    'border-karima-brand/40 bg-karima-brand/[0.02]',
            )}
        >
            <div className="flex justify-between gap-4">
                <div className="flex flex-col text-left">
                    <span className="text-sm font-semibold text-karima-ink">
                        {address.full_name}
                    </span>
                    {address.phone && (
                        <span className="text-xs text-karima-ink/60">
                            {address.phone}
                        </span>
                    )}
                    {address.needs_region && (
                        <span className="mt-1 inline-block w-fit rounded bg-amber-100 px-2 py-0.5 text-xxs font-semibold text-amber-800">
                            {tx(
                                'Lengkapi wilayah pengiriman',
                                'Complete shipping region',
                            )}
                        </span>
                    )}
                    <div className="mt-2 flex flex-col text-sm text-karima-ink/80">
                        <span>
                            {address.street_line1}
                            {address.street_line2 && (
                                <span>, {address.street_line2}</span>
                            )}
                        </span>
                        <span>
                            {address.postal_code
                                ? `${address.postal_code}, `
                                : ''}
                            {address.city}
                        </span>
                        <span>
                            {address.province ? `${address.province}, ` : ''}
                            {address.country_code.toUpperCase()}
                        </span>
                    </div>
                </div>

                {(address.is_default_shipping ||
                    address.is_default_billing) && (
                    <div className="text-end text-xxs font-bold tracking-widest text-karima-ink/40 uppercase">
                        <span className="mb-1 block">
                            {tx('Utama', 'Default')}
                        </span>
                        <span className="block">
                            {address.is_default_shipping &&
                                tx('Pengiriman', 'Shipping')}
                            {address.is_default_shipping &&
                                address.is_default_billing && (
                                    <>
                                        <br />
                                        &amp;&nbsp;
                                    </>
                                )}
                            {address.is_default_billing &&
                                tx('Penagihan', 'Billing')}
                        </span>
                    </div>
                )}
            </div>

            <div className="flex flex-col items-start justify-between gap-4 border-t border-karima-brand/5 pt-4 xl:flex-row xl:items-center">
                <div className="flex items-center gap-4">
                    <button
                        type="button"
                        onClick={onEdit}
                        className={editLinkClass}
                    >
                        <Pencil className="h-3 w-3" />
                        {tx('Edit', 'Edit')}
                    </button>
                    <button
                        type="button"
                        onClick={onDelete}
                        className={removeLinkClass}
                    >
                        <Trash2 className="h-3 w-3" />
                        {tx('Hapus', 'Remove')}
                    </button>
                </div>

                {(!address.is_default_shipping ||
                    !address.is_default_billing) && (
                    <div className="flex flex-wrap gap-4">
                        {!address.is_default_shipping && (
                            <button
                                type="button"
                                onClick={() =>
                                    onSetDefault(address, 'shipping')
                                }
                                className="flex items-center gap-1 text-xxs font-bold tracking-widest text-karima-accent uppercase underline decoration-karima-accent/30 underline-offset-2 transition-colors hover:text-karima-brand"
                            >
                                <Truck className="h-3 w-3" />
                                {tx('Utama Pengiriman', 'Set Shipping')}
                            </button>
                        )}
                        {!address.is_default_billing && (
                            <button
                                type="button"
                                onClick={() => onSetDefault(address, 'billing')}
                                className="flex items-center gap-1 text-xxs font-bold tracking-widest text-karima-accent uppercase underline decoration-karima-accent/30 underline-offset-2 transition-colors hover:text-karima-brand"
                            >
                                <CreditCard className="h-3 w-3" />
                                {tx('Utama Penagihan', 'Set Billing')}
                            </button>
                        )}
                    </div>
                )}
            </div>
        </div>
    );
}

function AddressFormModal({
    locale,
    address,
    onClose,
}: {
    locale: string;
    address: AccountAddress | null;
    onClose: () => void;
}) {
    const tx = (id: string, en: string) => (locale === 'en' ? en : id);

    const [submitError, setSubmitError] = useState<string | null>(null);

    const form = useForm({
        full_name: address?.full_name ?? '',
        phone: address?.phone ?? '',
        street_line1: address?.street_line1 ?? '',
        street_line2: address?.street_line2 ?? '',
        city: address?.city ?? '',
        province: address?.province ?? '',
        postal_code: address?.postal_code ?? '',
        rajaongkir_destination_id: address?.rajaongkir_destination_id ?? '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setSubmitError(null);

        const options = {
            preserveScroll: true,
            onSuccess: () => onClose(),
            onError: (errors: Record<string, string>) => {
                if (Object.keys(errors).length === 0) {
                    setSubmitError(
                        tx(
                            'Gagal menyimpan alamat. Silakan coba lagi.',
                            'Failed to save address. Please try again.',
                        ),
                    );
                }
            },
        };

        if (address) {
            form.patch(`/${locale}/account/addresses/${address.id}`, options);
        } else {
            form.post(`/${locale}/account/addresses`, options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="gap-0 rounded-none border-karima-brand/25 bg-karima-base p-0 sm:max-w-lg">
                <form onSubmit={submit}>
                    <DialogHeader className="border-b border-karima-brand/10 px-6 py-5 text-left">
                        <DialogTitle className="font-serif text-xl text-karima-brand">
                            {address
                                ? tx('Edit Alamat', 'Edit Address')
                                : tx('Tambah Alamat Baru', 'Add New Address')}
                        </DialogTitle>
                        <DialogDescription className="text-xs text-karima-ink/50">
                            {tx(
                                'Alamat ini digunakan untuk pengiriman dan penagihan pesanan Anda.',
                                'This address is used for shipping and billing your orders.',
                            )}
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid max-h-[60vh] gap-4 overflow-y-auto px-6 py-6 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <Label
                                htmlFor="address-full-name"
                                className={labelClass}
                            >
                                {tx('Nama Lengkap', 'Full Name')}
                                <span className="text-rose-500">*</span>
                            </Label>
                            <Input
                                id="address-full-name"
                                name="full_name"
                                value={form.data.full_name}
                                onChange={(event) =>
                                    form.setData(
                                        'full_name',
                                        event.target.value,
                                    )
                                }
                                autoComplete="name"
                                className={cn(
                                    inputClass,
                                    'mt-1',
                                    form.errors.full_name && 'border-rose-500',
                                )}
                            />
                            <InputError
                                message={form.errors.full_name}
                                className="mt-1 text-xs text-red-700"
                            />
                        </div>

                        <div className="sm:col-span-2">
                            <Label
                                htmlFor="address-street-line1"
                                className={labelClass}
                            >
                                {tx('Alamat', 'Address')}
                                <span className="text-rose-500">*</span>
                            </Label>
                            <Input
                                id="address-street-line1"
                                name="street_line1"
                                value={form.data.street_line1}
                                onChange={(event) =>
                                    form.setData(
                                        'street_line1',
                                        event.target.value,
                                    )
                                }
                                autoComplete="address-line1"
                                className={cn(
                                    inputClass,
                                    'mt-1',
                                    form.errors.street_line1 &&
                                        'border-rose-500',
                                )}
                            />
                            <InputError
                                message={form.errors.street_line1}
                                className="mt-1 text-xs text-red-700"
                            />
                        </div>

                        <div className="sm:col-span-2">
                            <Label
                                htmlFor="address-street-line2"
                                className={labelClass}
                            >
                                {tx(
                                    'Alamat Baris 2 (patokan, catatan)',
                                    'Address Line 2 (landmark, notes)',
                                )}
                            </Label>
                            <Input
                                id="address-street-line2"
                                name="street_line2"
                                value={form.data.street_line2}
                                onChange={(event) =>
                                    form.setData(
                                        'street_line2',
                                        event.target.value,
                                    )
                                }
                                autoComplete="address-line2"
                                className={cn(inputClass, 'mt-1')}
                            />
                            <InputError
                                message={form.errors.street_line2}
                                className="mt-1 text-xs text-red-700"
                            />
                        </div>

                        <div className="sm:col-span-2">
                            <Label
                                htmlFor="address-destination"
                                className={labelClass}
                            >
                                {tx(
                                    'Kecamatan / Kota Tujuan Pengiriman',
                                    'Shipping District / City',
                                )}
                                <span className="text-rose-500">*</span>
                            </Label>
                            <div className="mt-1">
                                <DestinationSearch
                                    id="address-destination"
                                    value={
                                        form.data.rajaongkir_destination_id !==
                                        ''
                                            ? [
                                                  form.data.city,
                                                  form.data.province,
                                              ]
                                                  .filter(Boolean)
                                                  .join(', ')
                                            : ''
                                    }
                                    selectedId={
                                        form.data.rajaongkir_destination_id
                                    }
                                    placeholder={tx(
                                        'Cari kecamatan / kota (min. 3 huruf)...',
                                        'Search district / city (min. 3 chars)...',
                                    )}
                                    emptyText={tx(
                                        'Tujuan tidak ditemukan. Coba kata kunci lain.',
                                        'No destination found. Try another keyword.',
                                    )}
                                    errorText={tx(
                                        'Layanan wilayah sedang bermasalah. Coba lagi sebentar.',
                                        'Region service is unavailable. Please try again shortly.',
                                    )}
                                    loadingText={tx(
                                        'Mencari tujuan...',
                                        'Searching destinations...',
                                    )}
                                    invalid={Boolean(
                                        form.errors.rajaongkir_destination_id,
                                    )}
                                    className={cn(
                                        inputClass,
                                        form.errors.rajaongkir_destination_id &&
                                            'border-rose-500',
                                    )}
                                    onQueryChange={() =>
                                        form.setData(
                                            'rajaongkir_destination_id',
                                            '',
                                        )
                                    }
                                    onSelect={(destination) =>
                                        form.setData((prev) => ({
                                            ...prev,
                                            rajaongkir_destination_id: String(
                                                destination.id,
                                            ),
                                            city: formatDestinationCity(
                                                destination,
                                            ),
                                            province:
                                                destination.province_name ||
                                                prev.province,
                                            postal_code:
                                                destination.zip_code ||
                                                prev.postal_code,
                                        }))
                                    }
                                />
                            </div>
                            <InputError
                                message={form.errors.rajaongkir_destination_id}
                                className="mt-1 text-xs text-red-700"
                            />
                        </div>

                        <div>
                            <Label
                                htmlFor="address-city"
                                className={labelClass}
                            >
                                {tx('Kota / Kabupaten', 'City')}
                                <span className="text-rose-500">*</span>
                            </Label>
                            <Input
                                id="address-city"
                                name="city"
                                value={form.data.city}
                                onChange={(event) =>
                                    form.setData('city', event.target.value)
                                }
                                autoComplete="address-level2"
                                className={cn(
                                    inputClass,
                                    'mt-1',
                                    form.errors.city && 'border-rose-500',
                                )}
                            />
                            <InputError
                                message={form.errors.city}
                                className="mt-1 text-xs text-red-700"
                            />
                        </div>

                        <div>
                            <Label
                                htmlFor="address-province"
                                className={labelClass}
                            >
                                {tx('Provinsi', 'Province')}
                            </Label>
                            <Input
                                id="address-province"
                                name="province"
                                value={form.data.province}
                                onChange={(event) =>
                                    form.setData('province', event.target.value)
                                }
                                autoComplete="address-level1"
                                className={cn(inputClass, 'mt-1')}
                            />
                            <InputError
                                message={form.errors.province}
                                className="mt-1 text-xs text-red-700"
                            />
                        </div>

                        <div>
                            <Label
                                htmlFor="address-postal-code"
                                className={labelClass}
                            >
                                {tx('Kode Pos', 'Postal Code')}
                            </Label>
                            <Input
                                id="address-postal-code"
                                name="postal_code"
                                value={form.data.postal_code}
                                onChange={(event) =>
                                    form.setData(
                                        'postal_code',
                                        event.target.value,
                                    )
                                }
                                autoComplete="postal-code"
                                className={cn(inputClass, 'mt-1')}
                            />
                            <InputError
                                message={form.errors.postal_code}
                                className="mt-1 text-xs text-red-700"
                            />
                        </div>

                        <div>
                            <Label
                                htmlFor="address-phone"
                                className={labelClass}
                            >
                                {tx('Nomor Telepon', 'Phone Number')}
                            </Label>
                            <Input
                                id="address-phone"
                                name="phone"
                                type="tel"
                                value={form.data.phone}
                                onChange={(event) =>
                                    form.setData('phone', event.target.value)
                                }
                                autoComplete="tel"
                                className={cn(inputClass, 'mt-1')}
                            />
                            <InputError
                                message={form.errors.phone}
                                className="mt-1 text-xs text-red-700"
                            />
                        </div>
                    </div>

                    <DialogFooter className="flex-col gap-2 border-t border-karima-brand/10 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="text-xs text-red-700">
                            {submitError ||
                                (form.hasErrors
                                    ? tx(
                                          'Periksa kembali kolom yang ditandai merah.',
                                          'Please check the highlighted fields above.',
                                      )
                                    : null)}
                        </div>
                        <div className="flex items-center justify-end gap-2">
                            <KarimaButton type="button" onClick={onClose}>
                                {tx('Batal', 'Cancel')}
                            </KarimaButton>
                            <KarimaButton
                                type="submit"
                                variant="primary"
                                disabled={form.processing}
                            >
                                {form.processing && (
                                    <LoaderCircle className="h-4 w-4 animate-spin" />
                                )}
                                {tx('Simpan Alamat', 'Save Address')}
                            </KarimaButton>
                        </div>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function DeleteAddressDialog({
    locale,
    address,
    onClose,
}: {
    locale: string;
    address: AccountAddress;
    onClose: () => void;
}) {
    const tx = (id: string, en: string) => (locale === 'en' ? en : id);
    const [processing, setProcessing] = useState(false);

    const submit = () => {
        setProcessing(true);
        router.delete(`/${locale}/account/addresses/${address.id}`, {
            preserveScroll: true,
            onSuccess: () => onClose(),
            onError: () => setProcessing(false),
        });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="gap-0 rounded-none border-karima-brand/25 bg-karima-base p-0 sm:max-w-sm">
                <DialogHeader className="border-b border-karima-brand/10 px-6 py-5 text-left">
                    <DialogTitle className="font-serif text-xl text-karima-brand">
                        {tx('Hapus Alamat', 'Delete Address')}
                    </DialogTitle>
                </DialogHeader>

                <div className="px-6 py-6 text-sm text-karima-ink/70">
                    <p>
                        {tx(
                            'Yakin ingin menghapus alamat ini?',
                            'Are you sure you want to delete this address?',
                        )}
                    </p>
                    <p className="mt-2 font-medium text-karima-ink">
                        {address.full_name} — {address.street_line1},{' '}
                        {address.city}
                    </p>
                </div>

                <DialogFooter className="border-t border-karima-brand/10 px-6 py-4">
                    <KarimaButton
                        type="button"
                        onClick={onClose}
                        disabled={processing}
                    >
                        {tx('Batal', 'Cancel')}
                    </KarimaButton>
                    <KarimaButton
                        type="button"
                        variant="danger"
                        onClick={submit}
                        disabled={processing}
                    >
                        {processing && (
                            <LoaderCircle className="h-4 w-4 animate-spin" />
                        )}
                        {tx('Ya, Hapus', 'Yes, Delete')}
                    </KarimaButton>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

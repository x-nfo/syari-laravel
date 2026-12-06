import type { ReactNode } from 'react';

export const authInputClass =
    'block h-auto w-full rounded-sm border-gray-300 bg-white px-4 py-2 text-base text-karima-ink shadow-sm placeholder:text-gray-500 focus-visible:border-karima-brand focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:outline-none sm:text-sm';

export const authLabelClass = 'text-sm font-normal text-gray-500';

export const authErrorClass =
    'border-rose-500 focus-visible:border-rose-500 focus-visible:ring-rose-500';

export const authRequired = (
    <span className="text-rose-500" aria-hidden="true">
        *
    </span>
);

export function KarimaAuthCard({
    title,
    notice,
    children,
}: {
    title: string;
    notice: string;
    children: ReactNode;
}) {
    return (
        <div className="flex min-h-screen flex-col justify-center bg-white py-12 sm:px-6 lg:px-8">
            <div className="sm:mx-auto sm:w-full sm:max-w-md">
                <h1 className="mt-6 text-center font-serif text-3xl font-bold text-karima-brand">
                    {title}
                </h1>
            </div>

            <div className="mt-8 sm:mx-auto sm:w-full sm:max-w-md">
                <div className="border border-karima-brand/10 bg-white/80 px-4 py-8 shadow-xl backdrop-blur-sm sm:rounded-lg sm:px-10">
                    <div className="mb-6 rounded border border-karima-gold/20 bg-karima-gold/10 p-4 text-center text-sm font-medium text-karima-brand">
                        <p>{notice}</p>
                    </div>

                    {children}
                </div>
            </div>
        </div>
    );
}

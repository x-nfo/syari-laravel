import type { ButtonHTMLAttributes, ReactNode } from 'react';

interface KarimaButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
    variant?: 'primary' | 'outline' | 'danger';
    children: ReactNode;
}

export function KarimaButton({
    variant = 'outline',
    className = '',
    children,
    ...props
}: KarimaButtonProps) {
    const variantClass =
        variant === 'primary'
            ? 'border-karima-brand bg-karima-brand text-karima-ivory hover:border-karima-brand hover:bg-transparent hover:text-karima-brand'
            : variant === 'danger'
              ? 'border-red-700 bg-red-700 text-[#edd3db] hover:border-red-800 hover:bg-red-800'
              : 'border-karima-brand/30 bg-transparent text-karima-brand hover:border-karima-brand hover:bg-karima-brand hover:text-karima-ivory';

    return (
        <button
            {...props}
            className={`inline-flex items-center justify-center gap-2 rounded-none border px-6 py-3 font-sans text-xs font-semibold tracking-[0.2em] uppercase transition-all duration-300 focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:ring-offset-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-45 ${variantClass} ${className}`}
        >
            {children}
        </button>
    );
}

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
            ? 'border-karima-brand bg-karima-brand text-white hover:border-karima-accent hover:bg-karima-accent'
            : variant === 'danger'
              ? 'border-red-600 bg-red-600 text-white hover:border-red-700 hover:bg-red-700'
              : 'border-karima-brand/25 bg-white text-karima-brand hover:border-karima-brand hover:bg-karima-base';

    return (
        <button
            {...props}
            className={`inline-flex items-center justify-center gap-2 border px-6 py-3 font-sans text-xs font-semibold tracking-[0.2em] uppercase transition-all duration-300 focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:ring-offset-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-45 ${variantClass} ${className}`}
        >
            {children}
        </button>
    );
}

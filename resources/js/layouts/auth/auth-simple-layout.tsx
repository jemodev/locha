import { Wallet } from 'lucide-react';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="auth-dark flex min-h-svh flex-col items-center bg-background px-7 pt-16 pb-10 text-foreground">
            <div className="flex w-full max-w-sm flex-1 flex-col gap-10">
                <div className="flex flex-col gap-3.5">
                    <div className="flex size-14 items-center justify-center rounded-2xl bg-[#0e6b53]">
                        <Wallet className="size-7 text-white" />
                    </div>
                    <h1 className="font-display text-[32px] leading-[1.1] font-semibold">
                        {title}
                    </h1>
                    <p className="text-base leading-snug text-muted-foreground">
                        {description}
                    </p>
                </div>
                {children}
            </div>
        </div>
    );
}

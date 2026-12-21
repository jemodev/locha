import { useFlashToast } from '@/hooks/use-flash-toast';
import { Toaster as Sonner, type ToasterProps } from 'sonner';

function Toaster({ ...props }: ToasterProps) {
    useFlashToast();

    return (
        <Sonner
            theme="light"
            className="toaster group"
            position="bottom-right"
            toastOptions={{
                classNames: {
                    success:
                        '!border-[#003d30]/30 !bg-[#eaf5f1] !text-[#003d30]',
                    warning:
                        '!border-[#e8c9a6] !bg-[#fdf0e1] !text-[#7a2e05]',
                    error: '!border-[#f2b8b5] !bg-[#fef3f2] !text-[#b42318]',
                },
            }}
            style={
                {
                    '--normal-bg': 'var(--popover)',
                    '--normal-text': 'var(--popover-foreground)',
                    '--normal-border': 'var(--border)',
                } as React.CSSProperties
            }
            {...props}
        />
    );
}

export { Toaster };

import { Link, usePage } from '@inertiajs/react';
import { BarChart3, List, Plus, Download, Settings } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useOnlineStatus } from '@/hooks/use-online-status';
import { localToday } from '@/lib/dates';
import { formatVeRate, rateSourceLabels } from '@/lib/money';
import type { RecordExpenseProps } from '@/types/expenses';
import { cn } from '@/lib/utils';
import { index, month, record, exportMethod } from '@/routes/expenses';
import type { AppLayoutProps } from '@/types';

function useNavItems() {
    const { isCurrentUrl } = useCurrentUrl();
    const online = useOnlineStatus();
    const viewedMonth = usePage<{ month?: string }>().props.month;
    const options = viewedMonth ? { query: { month: viewedMonth } } : undefined;

    return [
        {
            title: 'Anotar',
            href: record(),
            icon: Plus,
            active: isCurrentUrl(record()),
        },
        {
            title: 'Gastos',
            href: index(options),
            icon: List,
            active: isCurrentUrl(index()),
        },
        {
            title: 'Mes',
            href: month(options),
            icon: BarChart3,
            active: isCurrentUrl(month()),
            disabled: !online,
        },
    ];
}

function RatePill({ className }: { className: string }) {
    const rate = usePage<Partial<RecordExpenseProps>>().props.todayRate?.data;

    return (
        <span
            data-test="active-rate"
            className={cn(
                'flex items-center gap-2 rounded-full border px-3.5 py-2 text-sm',
                className,
            )}
        >
            <span
                className={cn(
                    'size-2 rounded-full',
                    rate ? 'bg-[#2fa37f]' : 'bg-amber-400',
                )}
            />
            {rate ? (
                <span className="tabular-nums">
                    {rateSourceLabels[rate.source] ?? rate.source} hoy{' '}
                    <strong>{formatVeRate(Number(rate.rate))}</strong> Bs/$
                </span>
            ) : (
                'Sin tasa de hoy'
            )}
        </span>
    );
}

function ExpensesHeader() {
    const { component } = usePage();
    const showMobileRate = ['expenses/index', 'expenses/month'].includes(
        component,
    );
    const {
        auth,
        month: viewedMonth,
        todayRate,
    } = usePage<Partial<RecordExpenseProps> & { month?: string }>().props;
    const online = useOnlineStatus();
    const navItems = useNavItems();

    return (
        <header className="bg-ink text-[#fff8ee]">
            <div className="mx-auto flex max-w-7xl items-center justify-between gap-2 px-4 py-1 lg:gap-5 lg:px-8 lg:py-3">
                <Link
                    href={record()}
                    className="locha-transition font-display text-2xl font-bold tracking-tight text-brand-gold hover:opacity-90 lg:text-[26px]"
                >
                    Locha
                </Link>

                <nav
                    aria-label="Principal"
                    className="hidden items-center gap-1 lg:flex"
                >
                    {navItems.map((item) => {
                        const { active, disabled } = item;

                        return disabled ? (
                            <span
                                key={item.title}
                                aria-disabled="true"
                                data-test="nav-requires-online"
                                className="rounded-lg px-3 py-2 text-sm text-white/40"
                            >
                                {item.title} · Requiere conexión
                            </span>
                        ) : (
                            <Link
                                key={item.title}
                                href={item.href}
                                prefetch
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'locha-transition rounded-lg px-3 py-2 text-sm font-medium text-white/80 hover:text-white',
                                    active && 'bg-white/15 text-white',
                                )}
                            >
                                {item.title}
                            </Link>
                        );
                    })}
                </nav>

                <div className="flex items-center gap-2.5">
                    {todayRate !== undefined && (
                        <RatePill
                            className={cn(
                                'flex-wrap justify-end gap-1 border-transparent px-0 py-0 text-xs lg:gap-2 lg:border-white/30 lg:px-3 lg:py-2 lg:text-sm',
                                !showMobileRate && 'hidden lg:flex',
                            )}
                        />
                    )}
                    {online ? (
                        <a
                            href={exportMethod.url({
                                query: {
                                    month:
                                        viewedMonth ?? localToday().slice(0, 7),
                                },
                            })}
                            download
                            data-test="header-export-csv"
                            className="locha-transition hidden h-10 items-center gap-1.5 rounded-[10px] border border-white/30 px-3.5 text-sm font-semibold hover:bg-white/10 lg:flex"
                        >
                            <Download className="size-4" /> Exportar CSV
                        </a>
                    ) : (
                        <span
                            data-test="header-export-csv"
                            className="hidden text-xs text-white/70 lg:inline"
                        >
                            CSV · Requiere conexión
                        </span>
                    )}
                    {auth.user && (
                        <DropdownMenu>
                            <DropdownMenuTrigger
                                data-test="sidebar-menu-button"
                                aria-label="Menú de usuario"
                                className="locha-transition flex size-11 items-center justify-center rounded-lg hover:bg-white/10"
                            >
                                <Settings
                                    className="size-6"
                                    aria-hidden="true"
                                />
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="end"
                                className="min-w-56"
                            >
                                <UserMenuContent user={auth.user} />
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                </div>
            </div>
        </header>
    );
}

function BottomNav() {
    const navItems = useNavItems();

    return (
        <nav
            aria-label="Principal"
            className="fixed inset-x-0 bottom-0 z-40 grid grid-cols-3 border-t border-hairline bg-card/95 px-2 pt-1.5 pb-[max(env(safe-area-inset-bottom),0.75rem)] backdrop-blur-sm lg:hidden"
        >
            {navItems.map((item) => {
                const { active, disabled } = item;
                const content = (
                    <>
                        <item.icon
                            className="size-5.5"
                            strokeWidth={active ? 2 : 1.8}
                        />
                        {item.title}
                    </>
                );
                const base =
                    'locha-transition relative flex min-h-12 flex-col items-center gap-0.5 py-1 text-sm';

                return disabled ? (
                    <span
                        key={item.title}
                        aria-disabled="true"
                        data-test="nav-requires-online"
                        className={cn(base, 'text-muted-foreground/60')}
                    >
                        {content}
                        <span className="sr-only">· Requiere conexión</span>
                    </span>
                ) : (
                    <Link
                        key={item.title}
                        href={item.href}
                        prefetch
                        aria-current={active ? 'page' : undefined}
                        className={cn(
                            base,
                            active
                                ? 'font-bold text-primary after:absolute after:-bottom-1 after:h-0.5 after:w-12 after:rounded-full after:bg-current'
                                : 'font-medium text-foreground',
                        )}
                    >
                        {content}
                    </Link>
                );
            })}
        </nav>
    );
}

export default function AppExpensesLayout({ children }: AppLayoutProps) {
    return (
        <div className="expense-shell flex min-h-svh flex-col bg-background text-foreground">
            <ExpensesHeader />
            <main className="mx-auto flex w-full max-w-7xl flex-1 flex-col pb-[calc(5rem+env(safe-area-inset-bottom))] lg:px-4 lg:pb-8">
                {children}
            </main>
            <BottomNav />
        </div>
    );
}

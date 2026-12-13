import { Link, usePage } from "@inertiajs/react";
import { BarChart3, List, Plus, Download, type LucideIcon } from "lucide-react";
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { UserInfo } from "@/components/user-info";
import { UserMenuContent } from "@/components/user-menu-content";
import { useCurrentUrl } from "@/hooks/use-current-url";
import { useOnlineStatus } from "@/hooks/use-online-status";
import { localToday } from "@/lib/dates";
import { formatVeRate, rateSourceLabels } from "@/lib/money";
import type { RecordExpenseProps } from "@/types/expenses";
import { cn } from "@/lib/utils";
import { index, month, record, exportMethod } from "@/routes/expenses";
import type { AppLayoutProps, NavItem } from "@/types";

const navItems: (NavItem & { icon: LucideIcon })[] = [
    { title: "Anotar", href: record(), icon: Plus },
    { title: "Gastos", href: index(), icon: List },
    { title: "Mes", href: month(), icon: BarChart3, requiresOnline: true },
];

function useNavState() {
    const { isCurrentUrl } = useCurrentUrl();
    const online = useOnlineStatus();

    return (item: NavItem) => ({
        active: isCurrentUrl(item.href),
        disabled: !online && item.requiresOnline === true,
    });
}

function DesktopHeader() {
    const { auth, todayRate } = usePage<Partial<RecordExpenseProps>>().props;
    const onRecord = todayRate !== undefined;
    const rate = todayRate?.data;
    const online = useOnlineStatus();
    const stateOf = useNavState();

    return (
        <header className="hidden bg-ink text-white lg:block">
            <div className="mx-auto flex max-w-7xl items-center justify-between gap-6 px-8 py-3.5">
                <Link
                    href={record()}
                    className="flex items-center gap-2.5 font-display text-xl font-semibold"
                >
                    Mis gastos
                </Link>

                <nav aria-label="Principal" className="flex items-center gap-1">
                    {navItems.map((item) => {
                        const { active, disabled } = stateOf(item);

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
                                aria-current={active ? "page" : undefined}
                                className={cn(
                                    "rounded-lg px-3 py-2 text-sm font-medium text-white/70 hover:text-white",
                                    active && "bg-white/10 text-white",
                                )}
                            >
                                {item.title}
                            </Link>
                        );
                    })}
                </nav>

                <div className="flex items-center gap-2.5">
                    {onRecord && (
                        <>
                            <span className="flex items-center gap-2 rounded-full border border-[#3a4a44] px-3.5 py-2 text-sm">
                                <span
                                    className={cn(
                                        "size-2 rounded-full",
                                        rate ? "bg-[#2fa37f]" : "bg-amber-400",
                                    )}
                                />
                                {rate ? (
                                    <>
                                        {rateSourceLabels[rate.source] ??
                                            rate.source}{" "}
                                        hoy{" "}
                                        <strong>
                                            {formatVeRate(Number(rate.rate))}
                                        </strong>{" "}
                                        Bs/$
                                    </>
                                ) : (
                                    "Sin tasa de hoy"
                                )}
                            </span>
                            {online ? (
                                <a
                                    href={exportMethod.url({
                                        query: {
                                            month: localToday().slice(0, 7),
                                        },
                                    })}
                                    download
                                    className="flex h-10 items-center gap-1.5 rounded-[10px] border border-[#3a4a44] px-3.5 text-sm font-semibold hover:bg-white/10"
                                >
                                    <Download className="size-4" /> Exportar CSV
                                </a>
                            ) : (
                                <span className="text-xs text-white/70">
                                    CSV · Requiere conexión
                                </span>
                            )}
                        </>
                    )}
                    {auth.user && (
                        <DropdownMenu>
                            <DropdownMenuTrigger
                                data-test="sidebar-menu-button"
                                aria-label="Menú de usuario"
                                className="flex size-10 items-center justify-center rounded-lg border border-[#3a4a44] text-white hover:bg-white/10 [&>div]:hidden"
                            >
                                <UserInfo user={auth.user} />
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
    const stateOf = useNavState();

    return (
        <nav
            aria-label="Principal"
            className="fixed inset-x-0 bottom-0 z-40 grid grid-cols-3 border-t border-hairline bg-card px-2 pt-1.5 pb-[max(env(safe-area-inset-bottom),0.75rem)] lg:hidden"
        >
            {navItems.map((item) => {
                const { active, disabled } = stateOf(item);
                const content = (
                    <>
                        <item.icon
                            className="size-[22px]"
                            strokeWidth={active ? 2 : 1.8}
                        />
                        {item.title}
                    </>
                );
                const base =
                    "flex min-h-11 flex-col items-center gap-1 py-2 text-xs";

                return disabled ? (
                    <span
                        key={item.title}
                        aria-disabled="true"
                        data-test="nav-requires-online"
                        className={cn(base, "text-muted-foreground/60")}
                    >
                        {content}
                        <span className="sr-only">· Requiere conexión</span>
                    </span>
                ) : (
                    <Link
                        key={item.title}
                        href={item.href}
                        prefetch
                        aria-current={active ? "page" : undefined}
                        className={cn(
                            base,
                            active
                                ? "font-semibold text-primary"
                                : "font-medium text-muted-foreground",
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
        <div className="flex min-h-svh flex-col bg-background">
            <DesktopHeader />
            <main className="mx-auto flex w-full max-w-7xl flex-1 flex-col pb-24 lg:px-4 lg:pb-8">
                {children}
            </main>
            <BottomNav />
        </div>
    );
}

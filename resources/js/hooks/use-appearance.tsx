import { useSyncExternalStore } from "react";

export type ResolvedAppearance = "light" | "dark";
export type Appearance = ResolvedAppearance | "system";

export type UseAppearanceReturn = {
    readonly appearance: Appearance;
    readonly resolvedAppearance: ResolvedAppearance;
    readonly updateAppearance: (mode: Appearance) => void;
};

const listeners = new Set<() => void>();
let currentAppearance: Appearance = "system";

const setCookie = (name: string, value: string, days = 365): void => {
    if (typeof document === "undefined") {
        return;
    }

    const maxAge = days * 24 * 60 * 60;
    document.cookie = `${name}=${value};path=/;max-age=${maxAge};SameSite=Lax`;
};

const getStoredAppearance = (): Appearance => {
    if (typeof window === "undefined") {
        return "system";
    }

    return (localStorage.getItem("appearance") as Appearance) || "system";
};

// shortcut: the approved mocks only define a light theme; restore the system check once a dark palette exists.
const isDarkMode = (): boolean => false;

const applyTheme = (): void => {
    if (typeof document === "undefined") {
        return;
    }

    const isDark = isDarkMode();

    document.documentElement.classList.toggle("dark", isDark);
    document.documentElement.style.colorScheme = isDark ? "dark" : "light";
};

const subscribe = (callback: () => void) => {
    listeners.add(callback);

    return () => listeners.delete(callback);
};

const notify = (): void => listeners.forEach((listener) => listener());

export function initializeTheme(): void {
    if (typeof window === "undefined") {
        return;
    }

    if (!localStorage.getItem("appearance")) {
        localStorage.setItem("appearance", "system");
        setCookie("appearance", "system");
    }

    currentAppearance = getStoredAppearance();
    applyTheme();
}

export function useAppearance(): UseAppearanceReturn {
    const appearance: Appearance = useSyncExternalStore(
        subscribe,
        () => currentAppearance,
        () => "system",
    );

    const resolvedAppearance: ResolvedAppearance = isDarkMode()
        ? "dark"
        : "light";

    const updateAppearance = (mode: Appearance): void => {
        currentAppearance = mode;

        // Store in localStorage for client-side persistence...
        localStorage.setItem("appearance", mode);

        // Store in cookie for SSR...
        setCookie("appearance", mode);

        applyTheme();
        notify();
    };

    return { appearance, resolvedAppearance, updateAppearance } as const;
}

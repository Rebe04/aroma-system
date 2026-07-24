import { createContext, useCallback, useContext, useEffect, useState } from 'react';

const STORAGE_KEY = 'aroma-theme';

const ThemeContext = createContext({ theme: 'system', setTheme: () => {} });

function resolve(theme) {
    if (theme !== 'system') {
        return theme;
    }

    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

function apply(theme) {
    const dark = resolve(theme) === 'dark';

    document.documentElement.classList.toggle('dark', dark);
    document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
}

export function ThemeProvider({ children }) {
    const [theme, setThemeState] = useState(() => {
        try {
            return localStorage.getItem(STORAGE_KEY) ?? 'system';
        } catch {
            return 'system';
        }
    });

    const setTheme = useCallback((next) => {
        setThemeState(next);

        try {
            localStorage.setItem(STORAGE_KEY, next);
        } catch {
            // Private mode: the choice simply will not survive a reload.
        }

        apply(next);
    }, []);

    // Follow the OS while the preference is 'system'.
    useEffect(() => {
        if (theme !== 'system') {
            return;
        }

        const query = window.matchMedia('(prefers-color-scheme: dark)');
        const onChange = () => apply('system');

        query.addEventListener('change', onChange);

        return () => query.removeEventListener('change', onChange);
    }, [theme]);

    return (
        <ThemeContext.Provider value={{ theme, setTheme }}>
            {children}
        </ThemeContext.Provider>
    );
}

export function useTheme() {
    return useContext(ThemeContext);
}

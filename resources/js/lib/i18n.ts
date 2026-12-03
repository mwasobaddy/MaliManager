import { usePage } from '@inertiajs/react';

type Replacements = Record<string, string | number>;

/**
 * Reads the Simple dictionary shared by the server. Missing keys fall back
 * to the English entry the server merged in, then to the key itself so a
 * typo is visible in development instead of silently blank.
 */
export function useT() {
    const { translations } = usePage().props;

    return function t(
        key: string,
        replacements: Replacements = {},
        count?: number,
    ): string {
        const raw = translations[key] ?? key;
        const text =
            count !== undefined && raw.includes('|')
                ? (raw.split('|')[count === 1 ? 0 : 1] ?? raw)
                : raw;

        return Object.entries(replacements).reduce(
            (value, [name, replacement]) =>
                value.replaceAll(`:${name}`, String(replacement)),
            text,
        );
    };
}

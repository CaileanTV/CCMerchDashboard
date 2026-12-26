/**
 * The dashboard themes (ADR-154: Light and Dark, which replaced the six
 * themes of ADR-043) and the `data-theme` attribute on <html>.
 *
 * The server renders `data-theme` only for the user's explicit choice
 * (ADR-044); without it CSS follows the system's `prefers-color-scheme`. The
 * attribute is therefore the current choice: no bootstrap field, no browser
 * storage. The server validates every value again; this list only drives the
 * selector and the attribute.
 */
import { _x } from '@wordpress/i18n';

/** The themes, in display order (ThemePreference::THEMES). */
export const THEMES = [ 'light', 'dark' ] as const;

export type Theme = ( typeof THEMES )[ number ];

/** An explicit theme, or null for "follow the system". */
export type ThemeChoice = Theme | null;

export function isTheme( value: unknown ): value is Theme {
	return (
		typeof value === 'string' &&
		( THEMES as readonly string[] ).includes( value )
	);
}

/**
 * The translated name of a theme.
 *
 * @param theme Theme.
 */
export function themeLabel( theme: Theme ): string {
	switch ( theme ) {
		case 'light':
			return _x( 'Light', 'colour theme', 'merchboard' );
		case 'dark':
			return _x( 'Dark', 'colour theme', 'merchboard' );
	}
}

/**
 * The applied choice: the valid `data-theme` on <html>, or null.
 *
 * @param root Document element.
 */
export function readTheme(
	root: HTMLElement = document.documentElement
): ThemeChoice {
	const value = root.getAttribute( 'data-theme' );

	return isTheme( value ) ? value : null;
}

/**
 * Applies a choice at once: sets `data-theme`, or removes it so CSS follows
 * the system preference again.
 *
 * @param choice Theme or null.
 * @param root   Document element.
 */
export function applyTheme(
	choice: ThemeChoice,
	root: HTMLElement = document.documentElement
): void {
	if ( choice === null ) {
		root.removeAttribute( 'data-theme' );
	} else {
		root.setAttribute( 'data-theme', choice );
	}
}

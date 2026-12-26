import {
	afterEach,
	beforeEach,
	describe,
	expect,
	it,
	jest,
} from '@jest/globals';
import { resetLocaleData, setLocaleData } from '@wordpress/i18n';
import { act } from 'react';
import type { ReactNode } from 'react';

import { parsePreferences, updateTheme } from '../api/preferences';
import { ConfigContext } from '../app/config-context';
import { ThemeSettings } from '../sections/profile/ThemeSettings';
import {
	THEMES,
	applyTheme,
	isTheme,
	readTheme,
	themeLabel,
} from '../theme/themes';
import { mockApi, response } from '../testing/api';
import type { FakeResponse, RecordedRequest } from '../testing/api';
import { CONFIG, click, flush, render } from '../testing/helpers';
import type { Rendered } from '../testing/helpers';

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

const ROUTE = 'PATCH /merchboard/v1/me/preferences';
const root = document.documentElement;

/** Echoes the requested theme, like the server. */
const echo = ( request: RecordedRequest ): FakeResponse =>
	response( 200, { theme: ( request.data as { theme: unknown } ).theme } );

function renderSettings(): Rendered {
	const ui: ReactNode = (
		<ConfigContext.Provider value={ CONFIG }>
			<ThemeSettings />
		</ConfigContext.Provider>
	);

	return render( ui );
}

function radios( view: Rendered ): HTMLInputElement[] {
	return Array.from(
		view.container.querySelectorAll< HTMLInputElement >(
			'input[type="radio"]'
		)
	);
}

/** The value of the checked card ('system' follows the device). */
function checked( view: Rendered ): string | undefined {
	return radios( view ).find( ( radio ) => radio.checked )?.value;
}

/** The visible names of the cards, in order. */
function names( view: Rendered ): string[] {
	return Array.from(
		view.container.querySelectorAll( '.merchboard-theme-card__name' )
	).map( ( name ) => name.textContent ?? '' );
}

/** Picks a card like a user (click or arrow keys both fire a click). */
function choose( view: Rendered, value: string ): void {
	const radio = radios( view ).find( ( entry ) => entry.value === value );

	if ( radio === undefined ) {
		throw new Error( 'No card ' + value );
	}

	act( () => {
		radio.click();
	} );
}

/** A response the test resolves later. */
function deferred(): {
	promise: Promise< FakeResponse >;
	resolve: ( value: FakeResponse ) => void;
} {
	let resolve: ( value: FakeResponse ) => void = () => undefined;
	const promise = new Promise< FakeResponse >( ( done ) => {
		resolve = done;
	} );

	return { promise, resolve };
}

let view: Rendered | null = null;

beforeEach( () => {
	root.removeAttribute( 'data-theme' );
} );

afterEach( () => {
	view?.unmount();
	view = null;
	root.removeAttribute( 'data-theme' );
	resetLocaleData( undefined, 'merchboard' );
} );

describe( 'themes', () => {
	it( 'has exactly Light and Dark (ADR-154), without aliases', () => {
		expect( THEMES ).toEqual( [ 'light', 'dark' ] );
		expect( isTheme( 'dark' ) ).toBe( true );

		for ( const value of [
			'dark-black',
			'dark-green',
			'Light',
			'system',
			'',
			null,
			1,
		] ) {
			expect( isTheme( value ) ).toBe( false );
		}
	} );

	it( 'reads only a valid data-theme and applies or removes it', () => {
		expect( readTheme() ).toBeNull();

		root.setAttribute( 'data-theme', 'dark-red' );
		expect( readTheme() ).toBeNull();

		applyTheme( 'dark' );
		expect( root.getAttribute( 'data-theme' ) ).toBe( 'dark' );
		expect( readTheme() ).toBe( 'dark' );

		applyTheme( null );
		expect( root.hasAttribute( 'data-theme' ) ).toBe( false );
	} );

	it( 'validates the response and sends only the theme', async () => {
		expect( parsePreferences( { theme: 'dark' } ) ).toEqual( {
			theme: 'dark',
		} );
		expect( parsePreferences( { theme: null } ) ).toEqual( {
			theme: null,
		} );

		for ( const body of [
			null,
			{},
			{ theme: 'dark-green' },
			{ theme: 3 },
			[ 'light' ],
		] ) {
			expect( parsePreferences( body ) ).toBeNull();
		}

		const requests = mockApi( { [ ROUTE ]: echo } );
		const result = await updateTheme( 'dark' );

		expect( result ).toEqual( { ok: true, data: { theme: 'dark' } } );
		expect( requests ).toEqual( [
			{
				path: '/merchboard/v1/me/preferences',
				method: 'PATCH',
				data: { theme: 'dark' },
			},
		] );
	} );
} );

describe( 'ThemeSettings', () => {
	it( 'is a group of three cards: Light, Dark and Follow your device', () => {
		mockApi( {} );
		view = renderSettings();
		const fieldset = view.container.querySelector( 'fieldset' );

		expect( fieldset?.querySelector( 'legend' )?.textContent ).toBe(
			'Theme'
		);
		expect( fieldset?.getAttribute( 'aria-describedby' ) ).not.toBeNull();
		expect( view.container.querySelector( 'h2' )?.textContent ).toBe(
			'Appearance'
		);
		expect( radios( view ).map( ( radio ) => radio.value ) ).toEqual( [
			'light',
			'dark',
			'system',
		] );
		expect(
			new Set( radios( view ).map( ( radio ) => radio.name ) ).size
		).toBe( 1 );
		expect( names( view ) ).toEqual( [
			'Light',
			'Dark',
			'Follow your device',
		] );
		expect( checked( view ) ).toBe( 'system' );
	} );

	it( 'shows the Danish names through i18n', () => {
		setLocaleData(
			{
				'colour theme\u0004Light': [ 'Lys' ],
				'colour theme\u0004Dark': [ 'Mørk' ],
				'Follow your device': [ 'Følg enheden' ],
				Theme: [ 'Tema' ],
			},
			'merchboard'
		);
		mockApi( {} );
		view = renderSettings();

		expect( names( view ) ).toEqual( [ 'Lys', 'Mørk', 'Følg enheden' ] );
		expect( view.container.querySelector( 'legend' )?.textContent ).toBe(
			'Tema'
		);
		expect( themeLabel( 'dark' ) ).toBe( 'Mørk' );
	} );

	it( 'checks the server-rendered theme', () => {
		root.setAttribute( 'data-theme', 'dark' );
		mockApi( {} );
		view = renderSettings();

		expect( checked( view ) ).toBe( 'dark' );
	} );

	it( 'applies a choice at once and saves it', async () => {
		const pending = deferred();
		const requests = mockApi( { [ ROUTE ]: () => pending.promise } );
		view = renderSettings();

		choose( view, 'dark' );

		expect( root.getAttribute( 'data-theme' ) ).toBe( 'dark' );
		expect( requests.map( ( request ) => request.data ) ).toEqual( [
			{ theme: 'dark' },
		] );

		pending.resolve( response( 200, { theme: 'dark' } ) );
		await flush();

		expect( root.getAttribute( 'data-theme' ) ).toBe( 'dark' );
		expect( checked( view ) ).toBe( 'dark' );
		expect(
			view.container.querySelector( '.merchboard-toast' )?.textContent
		).toContain( 'Theme saved.' );
		expect( view.container.querySelector( '[role="alert"]' ) ).toBeNull();
	} );

	it( 'follows the device again by removing data-theme', async () => {
		root.setAttribute( 'data-theme', 'dark' );
		const requests = mockApi( { [ ROUTE ]: echo } );
		view = renderSettings();

		choose( view, 'system' );
		expect( root.hasAttribute( 'data-theme' ) ).toBe( false );
		await flush();

		expect( requests.map( ( request ) => request.data ) ).toEqual( [
			{ theme: null },
		] );
		expect( root.hasAttribute( 'data-theme' ) ).toBe( false );
		expect( checked( view ) ).toBe( 'system' );
	} );

	it( 'restores the saved theme when saving fails and can retry', async () => {
		root.setAttribute( 'data-theme', 'light' );
		let fail = true;
		const requests = mockApi( {
			[ ROUTE ]: ( request ) =>
				fail
					? response( 500, { code: 'merchboard_internal_error' } )
					: echo( request ),
		} );
		view = renderSettings();

		choose( view, 'dark' );
		expect( root.getAttribute( 'data-theme' ) ).toBe( 'dark' );
		await flush();

		expect( root.getAttribute( 'data-theme' ) ).toBe( 'light' );
		expect( checked( view ) ).toBe( 'light' );
		expect(
			view.container.querySelector( '[role="alert"]' )?.textContent
		).toContain( 'Something went wrong.' );
		expect(
			view.container.querySelector( '.merchboard-toast' )
		).toBeNull();

		fail = false;
		click(
			Array.from( view.container.querySelectorAll( 'button' ) ).find(
				( button ) => button.textContent === 'Try again'
			) ?? null
		);
		await flush();

		expect( requests.map( ( request ) => request.data ) ).toEqual( [
			{ theme: 'dark' },
			{ theme: 'dark' },
		] );
		expect( root.getAttribute( 'data-theme' ) ).toBe( 'dark' );
		expect( checked( view ) ).toBe( 'dark' );
		expect( view.container.querySelector( '[role="alert"]' ) ).toBeNull();
	} );

	it( 'never lets a late response overwrite a newer choice', async () => {
		const first = deferred();
		const second = deferred();
		const queue = [ first, second ];
		const requests = mockApi( {
			[ ROUTE ]: () => {
				const next = queue.shift();

				if ( next === undefined ) {
					throw new Error( 'Unexpected request.' );
				}

				return next.promise;
			},
		} );
		view = renderSettings();

		choose( view, 'dark' );
		choose( view, 'system' );
		choose( view, 'light' );

		expect( root.getAttribute( 'data-theme' ) ).toBe( 'light' );
		expect( requests ).toHaveLength( 1 );

		// The old request returns after the newer choices.
		first.resolve( response( 200, { theme: 'dark' } ) );
		await flush();

		expect( root.getAttribute( 'data-theme' ) ).toBe( 'light' );
		expect( checked( view ) ).toBe( 'light' );
		expect( requests.map( ( request ) => request.data ) ).toEqual( [
			{ theme: 'dark' },
			{ theme: 'light' },
		] );
		expect(
			view.container.querySelector( '.merchboard-toast' )
		).toBeNull();

		second.resolve( response( 200, { theme: 'light' } ) );
		await flush();

		expect( root.getAttribute( 'data-theme' ) ).toBe( 'light' );
		expect( checked( view ) ).toBe( 'light' );
		expect(
			view.container.querySelector( '.merchboard-toast' )?.textContent
		).toContain( 'Theme saved.' );
	} );

	it( 'a failed old request does not undo a newer choice', async () => {
		root.setAttribute( 'data-theme', 'light' );
		const first = deferred();
		const requests = mockApi( {
			[ ROUTE ]: ( request ) =>
				requests.length === 1 ? first.promise : echo( request ),
		} );
		view = renderSettings();

		choose( view, 'dark' );
		choose( view, 'system' );

		first.resolve( response( 500, { code: 'merchboard_internal_error' } ) );
		await flush();
		await flush();

		expect( requests.map( ( request ) => request.data ) ).toEqual( [
			{ theme: 'dark' },
			{ theme: null },
		] );
		expect( root.hasAttribute( 'data-theme' ) ).toBe( false );
		expect( checked( view ) ).toBe( 'system' );
		expect( view.container.querySelector( '[role="alert"]' ) ).toBeNull();
	} );

	it( 'stores nothing in the browser', async () => {
		const storage = jest.spyOn( Storage.prototype, 'setItem' );
		mockApi( { [ ROUTE ]: echo } );
		view = renderSettings();

		choose( view, 'dark' );
		await flush();

		// Cookies are forbidden by ESLint in the dashboard code.
		expect( storage ).not.toHaveBeenCalled();
		storage.mockRestore();
	} );
} );

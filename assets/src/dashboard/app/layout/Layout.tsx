import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { ReactNode } from 'react';

import { NotificationBell } from '../../components/NotificationBell';
import { useConfig } from '../config-context';
import { WhatsNew } from '../../sections/news/WhatsNew';
import { Navigation } from './Navigation';

export interface LayoutProps {
	/** Page title, rendered as the page's only h1. */
	readonly title: string;
	/** Whether only screen readers get the title. */
	readonly hideTitle?: boolean;
	/** The creator's display name from `GET /me`, once known. */
	readonly creatorName?: string;
	readonly children: ReactNode;
}

const MOBILE_NAV_ID = 'merchboard-mobile-nav';
const SIDEBAR_ID = 'merchboard-sidebar';
const MAIN_ID = 'merchboard-main';

/**
 * The logo and/or the site name (ADR-042). An admin logo replaces the site
 * name (alt = site name); the default logo is a mark next to the site name
 * (alt = ""). Without a logo, or when the image fails to load, only the site
 * name is shown, so there is never a broken image.
 *
 * ADR-103: the administrator's size (small, medium or large), the logo for
 * the dark themes (shown there instead, without the plate; CSS picks the
 * image by theme) and whether the light plate is used.
 */
function Brand() {
	const { logo, logoStyle, siteName } = useConfig();
	const [ failed, setFailed ] = useState( false );
	const showLogo = logo !== null && ! failed;
	const dark = logoStyle?.dark ?? null;
	const classes = [
		'merchboard-logo',
		`merchboard-logo--${ logoStyle?.size ?? 'small' }`,
		logoStyle?.plate === false ? 'merchboard-logo--no-plate' : '',
		dark !== null ? 'merchboard-logo--has-dark' : '',
	]
		.filter( ( name ) => name !== '' )
		.join( ' ' );

	return (
		<div className="merchboard-topbar__brand">
			{ showLogo && (
				<span className={ classes }>
					<img
						className="merchboard-logo__image merchboard-logo__image--light"
						src={ logo.url }
						width={ logo.width }
						height={ logo.height }
						alt={ logo.alt }
						onError={ () => setFailed( true ) }
					/>
					{ dark !== null && (
						<img
							className="merchboard-logo__image merchboard-logo__image--dark"
							src={ dark.url }
							width={ dark.width }
							height={ dark.height }
							alt={ dark.alt }
						/>
					) }
				</span>
			) }
			{ ( ! showLogo || ! logo.custom ) && (
				<p className="merchboard-topbar__site">{ siteName }</p>
			) }
		</div>
	);
}

/**
 * The creator's name with an initial, and "Log out", at the foot of the
 * menu (ADR-154). Rendered in the sidebar (lg and up) and in the menu below
 * lg; only one of them is shown at a time.
 *
 * @param props             Props.
 * @param props.creatorName The creator's display name, once known.
 * @param props.logoutUrl   The server's logout URL.
 */
function UserFoot( {
	creatorName,
	logoutUrl,
}: {
	readonly creatorName: string | undefined;
	readonly logoutUrl: string;
} ) {
	const initial = Array.from( creatorName?.trim() ?? '' )[ 0 ] ?? '';

	return (
		<div className="merchboard-user">
			{ creatorName !== undefined && initial !== '' && (
				<span className="merchboard-user__avatar" aria-hidden="true">
					{ initial.toLocaleUpperCase() }
				</span>
			) }
			<span className="merchboard-user__who">
				{ creatorName !== undefined && (
					<span className="merchboard-user__name">
						{ creatorName }
					</span>
				) }
				<a className="merchboard-user__logout" href={ logoutUrl }>
					{ __( 'Log out', 'merchboard' ) }
				</a>
			</span>
		</div>
	);
}

/**
 * App frame: skip link, top bar (menu button below lg, logo and/or site
 * name, notification bell), sidebar (lg and up), off-canvas navigation
 * (below lg) with the creator's name and "Log out" at their foot, and the
 * main region. In the designers' focus mode (lg and up) the menu button
 * shows and hides the sidebar instead (`is-menu-open`); the off-canvas
 * navigation is only for small screens.
 */
export function Layout( {
	title,
	hideTitle = false,
	creatorName,
	children,
}: LayoutProps ) {
	const config = useConfig();
	const [ menuOpen, setMenuOpen ] = useState( false );
	const menuButton = useRef< HTMLButtonElement >( null );
	const sidebar = useRef< HTMLDivElement >( null );
	const mobileNav = useRef< HTMLElement >( null );

	useEffect( () => {
		if ( ! menuOpen ) {
			return undefined;
		}

		const onKeyDown = ( event: KeyboardEvent ) => {
			if ( event.key === 'Escape' ) {
				setMenuOpen( false );
				menuButton.current?.focus();
			}
		};
		// A click outside the menu closes it (the sidebar lies over the
		// designers on a big screen).
		const onPointerDown = ( event: PointerEvent ) => {
			const target = event.target;
			if (
				target instanceof Node &&
				! menuButton.current?.contains( target ) &&
				! sidebar.current?.contains( target ) &&
				! mobileNav.current?.contains( target )
			) {
				setMenuOpen( false );
			}
		};
		document.addEventListener( 'keydown', onKeyDown );
		document.addEventListener( 'pointerdown', onPointerDown );

		return () => {
			document.removeEventListener( 'keydown', onKeyDown );
			document.removeEventListener( 'pointerdown', onPointerDown );
		};
	}, [ menuOpen ] );

	const closeMenu = () => setMenuOpen( false );

	return (
		<div
			className={
				menuOpen
					? 'merchboard-layout is-menu-open'
					: 'merchboard-layout'
			}
		>
			<a className="merchboard-skip-link" href={ `#${ MAIN_ID }` }>
				{ __( 'Skip to content', 'merchboard' ) }
			</a>
			<header className="merchboard-topbar">
				<button
					ref={ menuButton }
					type="button"
					className="merchboard-topbar__menu-button"
					aria-expanded={ menuOpen }
					aria-controls={ `${ MOBILE_NAV_ID } ${ SIDEBAR_ID }` }
					onClick={ () => setMenuOpen( ( open ) => ! open ) }
				>
					{ menuOpen
						? __( 'Close menu', 'merchboard' )
						: __( 'Menu', 'merchboard' ) }
				</button>
				<Brand />
				{ /* The bell once the creator is known (phase 29). */ }
				{ creatorName !== undefined && <NotificationBell /> }
			</header>
			{ config.impersonating === true && (
				<div className="merchboard-impersonation" role="status">
					<p className="merchboard-impersonation__text">
						{ creatorName !== undefined
							? sprintf(
									/* translators: %s: creator name. */
									__(
										'You view and act as %s. What you change is changed for the creator.',
										'merchboard'
									),
									creatorName
								)
							: __(
									'You view and act as the creator. What you change is changed for the creator.',
									'merchboard'
								) }
					</p>
					{ config.impersonationEndUrl !== undefined && (
						<a
							className="merchboard-impersonation__end"
							href={ config.impersonationEndUrl }
						>
							{ __(
								'Stop viewing as the creator',
								'merchboard'
							) }
						</a>
					) }
				</div>
			) }
			<nav
				ref={ mobileNav }
				id={ MOBILE_NAV_ID }
				className="merchboard-mobile-nav"
				aria-label={ __( 'Dashboard', 'merchboard' ) }
				hidden={ ! menuOpen }
			>
				<Navigation
					sections={ config.sections }
					onNavigate={ closeMenu }
				/>
				<UserFoot
					creatorName={ creatorName }
					logoutUrl={ config.logoutUrl }
				/>
			</nav>
			<div className="merchboard-layout__body">
				<div
					ref={ sidebar }
					id={ SIDEBAR_ID }
					className="merchboard-sidebar"
				>
					<nav aria-label={ __( 'Dashboard', 'merchboard' ) }>
						<Navigation
							sections={ config.sections }
							onNavigate={ closeMenu }
						/>
					</nav>
					<UserFoot
						creatorName={ creatorName }
						logoutUrl={ config.logoutUrl }
					/>
				</div>
				<main
					id={ MAIN_ID }
					className="merchboard-main"
					tabIndex={ -1 }
				>
					<h1
						className={
							hideTitle
								? 'merchboard-visually-hidden'
								: 'merchboard-main__title'
						}
					>
						{ title }
					</h1>
					{ children }
				</main>
			</div>
			{ /* "What's new" once the creator is known (step 25.11). */ }
			{ creatorName !== undefined && <WhatsNew /> }
		</div>
	);
}

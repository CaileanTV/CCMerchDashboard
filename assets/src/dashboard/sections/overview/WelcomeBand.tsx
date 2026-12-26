import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { getDiscountCode } from '../../api/discountCode';
import { useConfig } from '../../app/config-context';
import { Link } from '../../app/router';
import type { CreatorStatus } from '../../types/creator';

type CodeState =
	| { readonly status: 'hidden' }
	| { readonly status: 'loading' }
	| { readonly status: 'shown'; readonly code: string | null }
	| { readonly status: 'failed' }
	| { readonly status: 'unavailable' };

/**
 * An eye, open or struck through.
 *
 * @param props        Props.
 * @param props.struck Whether the eye is struck through (hide).
 */
function EyeIcon( { struck }: { readonly struck: boolean } ) {
	return (
		<svg
			className="merchboard-band__eye"
			viewBox="0 0 24 24"
			aria-hidden="true"
			focusable="false"
		>
			<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
			<circle cx="12" cy="12" r="3" />
			{ struck && <path d="M4 4l16 16" /> }
		</svg>
	);
}

/**
 * The creator's discount code in the band (ADR-068), masked until the eye
 * is pressed (projektejerens krav, phase 90): only then is it requested with
 * `GET /me/discount-code`, and pressing the eye again removes it from the
 * page. Unlike the profile's card it never creates a code; without one it
 * links to the profile. Without the route (no WooCommerce) it is left out.
 */
function DiscountCode() {
	const { sections } = useConfig();
	const [ state, setState ] = useState< CodeState >( { status: 'hidden' } );

	if ( state.status === 'unavailable' ) {
		return null;
	}

	const profile = sections.find( ( section ) => section.id === 'profile' );
	const shown = state.status === 'shown';

	const toggle = async () => {
		if ( shown ) {
			setState( { status: 'hidden' } );
			return;
		}

		setState( { status: 'loading' } );
		const result = await getDiscountCode();

		if ( result.ok ) {
			setState( { status: 'shown', code: result.data.code } );
		} else if (
			result.error.kind === 'not_found' &&
			result.error.code === 'rest_no_route'
		) {
			setState( { status: 'unavailable' } );
		} else {
			setState( { status: 'failed' } );
		}
	};

	let value = '••••••';

	if ( state.status === 'shown' ) {
		value =
			state.code ?? __( 'You have no discount code yet.', 'merchboard' );
	} else if ( state.status === 'failed' ) {
		value = __( 'Could not be shown. Try again.', 'merchboard' );
	}

	return (
		<span className="merchboard-band__code">
			<span>{ __( 'Discount code:', 'merchboard' ) }</span>
			{ state.status === 'shown' && state.code !== null ? (
				<code className="merchboard-band__code-value">{ value }</code>
			) : (
				<span
					className="merchboard-band__code-value"
					aria-hidden={ state.status === 'hidden' ? true : undefined }
				>
					{ value }
				</span>
			) }
			{ state.status === 'hidden' && (
				<span className="merchboard-visually-hidden">
					{ __( 'hidden', 'merchboard' ) }
				</span>
			) }
			<button
				type="button"
				className="merchboard-band__eye-button"
				aria-pressed={ shown }
				aria-label={
					shown
						? __( 'Hide discount code', 'merchboard' )
						: __( 'Show discount code', 'merchboard' )
				}
				disabled={ state.status === 'loading' }
				onClick={ () => void toggle() }
			>
				<EyeIcon struck={ shown } />
			</button>
			{ state.status === 'shown' &&
				state.code === null &&
				profile !== undefined && (
					<Link to={ profile.path } className="merchboard-band__link">
						{ __( 'Get it on your profile', 'merchboard' ) }
					</Link>
				) }
		</span>
	);
}

export interface WelcomeBandProps {
	readonly name: string;
	readonly status: CreatorStatus;
}

/**
 * The Overview's slate band (ADR-154): the welcome, the account status, the
 * discount code behind the eye and "Make a new design" when the designer is
 * one of the creator's sections.
 *
 * @param props        Props.
 * @param props.name   The creator's display name.
 * @param props.status The account status.
 */
export function WelcomeBand( { name, status }: WelcomeBandProps ) {
	const { sections } = useConfig();
	const designer = sections.find( ( section ) => section.id === 'designer' );

	return (
		<section
			className="merchboard-band"
			aria-labelledby="merchboard-band-title"
		>
			<div className="merchboard-band__text">
				<h2
					id="merchboard-band-title"
					className="merchboard-band__title"
				>
					{ sprintf(
						/* translators: %s: creator display name. */
						__( 'Welcome, %s', 'merchboard' ),
						name
					) }
				</h2>
				<div className="merchboard-band__facts">
					<span className="merchboard-overview__status">
						{ __( 'Account status:', 'merchboard' ) }{ ' ' }
						<span
							className={ `merchboard-badge merchboard-badge--${ status }` }
						>
							{ status === 'active'
								? __( 'Active', 'merchboard' )
								: __( 'Inactive', 'merchboard' ) }
						</span>
					</span>
					<DiscountCode />
				</div>
			</div>
			{ designer !== undefined && (
				<div className="merchboard-band__actions">
					<Link
						to={ designer.path }
						className="merchboard-button merchboard-button--md merchboard-button--on-band"
					>
						{ __( 'Make a new design', 'merchboard' ) }
					</Link>
				</div>
			) }
		</section>
	);
}

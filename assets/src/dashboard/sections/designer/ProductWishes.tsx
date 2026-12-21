/**
 * The designer's tab "Product wishes" (phase 75, ADR-135): the creator
 * wishes for a new blank product, with an optional image and link, and sees
 * their own wishes and our answer. Only admin sees every creator's wishes.
 */
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import {
	getWishes,
	MAX_DESCRIPTION,
	MAX_LINK,
	MAX_PRODUCT_TYPE,
	sendWish,
} from '../../api/wishes';
import type { WishesState, WishStatus } from '../../api/wishes';
import type { ApiError } from '../../api/client';
import { Alert } from '../../components/Alert';
import { ApiErrorState } from '../../components/ApiErrorState';
import { Button } from '../../components/Button';
import { Card } from '../../components/Card';
import { Field } from '../../components/Field';
import { Skeleton } from '../../components/Skeleton';

/**
 * The status of a wish, as the creator reads it.
 *
 * @param status The status.
 */
export function wishStatusText( status: WishStatus ): string {
	switch ( status ) {
		case 'considering':
			return __( 'Being considered', 'merchboard' );
		case 'making':
			return __( 'Being made', 'merchboard' );
		case 'not_now':
			return __( 'Not now', 'merchboard' );
		case 'done':
			return __( 'Made', 'merchboard' );
		default:
			return __( 'Sent', 'merchboard' );
	}
}

/**
 * Why a wish was refused.
 *
 * @param reason The server's reason code.
 */
function refusedText( reason: string | undefined ): string {
	switch ( reason ) {
		case 'wish_product_type':
			return __(
				'Tell us what kind of product you wish for.',
				'merchboard'
			);
		case 'wish_description':
			return __( 'Describe the product you wish for.', 'merchboard' );
		case 'wish_link':
			return __(
				'The link must be a web address starting with https://.',
				'merchboard'
			);
		case 'wish_limit':
			return __(
				'You have sent as many wishes as you can today. Try again tomorrow.',
				'merchboard'
			);
		case 'file_too_large':
			return __( 'The image is too large.', 'merchboard' );
		case 'file_type':
			return __(
				'The image must be a JPEG, PNG or WebP file.',
				'merchboard'
			);
		case 'merchboard_designer_disabled':
			return __( 'The designer is switched off.', 'merchboard' );
		default:
			return __(
				'The wish could not be sent. Try again in a minute.',
				'merchboard'
			);
	}
}

/**
 * A wish's date in the dashboard's locale (the raw date where the locale
 * is not a valid language tag, e.g. de_DE_formal).
 *
 * @param iso    ISO 8601 time.
 * @param locale WordPress locale.
 */
function wishDate( iso: string, locale: string ): string {
	try {
		return new Intl.DateTimeFormat( locale.replace( '_', '-' ), {
			dateStyle: 'medium',
		} ).format( new Date( iso ) );
	} catch {
		return iso.slice( 0, 10 );
	}
}

/**
 * The tab.
 *
 * @param props        Props.
 * @param props.locale The dashboard's locale, for dates.
 */
/** More products the company can make (the owner's wish 2026-12-21). */
const MORE_PRODUCTS = 'https://ccmerch.alltextiles.dk/da/home';

export function ProductWishes( { locale }: { readonly locale: string } ) {
	const [ state, setState ] = useState< WishesState | null >( null );
	const [ error, setError ] = useState< ApiError | null >( null );
	const [ productType, setProductType ] = useState( '' );
	const [ description, setDescription ] = useState( '' );
	const [ link, setLink ] = useState( '' );
	const [ image, setImage ] = useState< File | null >( null );
	// A new file input after sending: its chosen file cannot be cleared otherwise.
	const [ fileInput, setFileInput ] = useState( 0 );
	// The thanks take the focus after sending, as the emptied form disables the button.
	const thanks = useRef< HTMLDivElement >( null );
	const [ busy, setBusy ] = useState( false );
	const [ failed, setFailed ] = useState< string | null >( null );
	const [ sent, setSent ] = useState( false );

	const load = useCallback( ( signal?: AbortSignal ) => {
		setError( null );
		void getWishes( signal ).then( ( result ) => {
			if ( signal?.aborted === true ) {
				return;
			}

			if ( result.ok ) {
				setState( result.data );
			} else {
				setError( result.error );
			}
		} );
	}, [] );

	useEffect( () => {
		const controller = new AbortController();
		load( controller.signal );

		return () => controller.abort();
	}, [ load ] );

	useEffect( () => {
		if ( sent ) {
			thanks.current?.focus();
		}
	}, [ sent ] );

	if ( error !== null ) {
		return <ApiErrorState error={ error } onRetry={ () => load() } />;
	}

	if ( state === null ) {
		return (
			<Skeleton
				label={ __( 'Loading your wishes', 'merchboard' ) }
				lines={ 4 }
			/>
		);
	}

	const ready =
		state.available &&
		productType.trim() !== '' &&
		description.trim() !== '';

	const send = async () => {
		if ( busy || ! ready ) {
			return;
		}

		setBusy( true );
		setFailed( null );
		setSent( false );

		const result = await sendWish( {
			productType: productType.trim(),
			description: description.trim(),
			link: link.trim(),
			image,
		} );

		setBusy( false );

		if ( result.ok ) {
			setState( result.data );
			setProductType( '' );
			setDescription( '' );
			setLink( '' );
			setImage( null );
			setFileInput( ( value ) => value + 1 );
			setSent( true );
		} else {
			setFailed(
				refusedText(
					result.error.reason ?? result.error.code ?? undefined
				)
			);

			if ( result.error.reason === 'wish_limit' ) {
				setState( ( current ) =>
					current === null
						? current
						: { ...current, available: false }
				);
			}
		}
	};

	return (
		<div className="merchboard-product-wishes">
			<Card title={ __( 'Wish for a new product', 'merchboard' ) }>
				<p>
					{ __(
						'Is there a product you would like to design on that is not in the catalog? Tell us, and we will look at it. You can follow your wishes and our answer below.',
						'merchboard'
					) }
				</p>
				<p className="merchboard-product-wishes__more">
					{ __(
						'Looking for ideas? See more products we can make:',
						'merchboard'
					) }{ ' ' }
					<a
						href={ MORE_PRODUCTS }
						target="_blank"
						rel="noopener noreferrer"
					>
						{ __( 'See the product range', 'merchboard' ) }
					</a>{ ' ' }
					{ __(
						'These are not all the products we can make. If you wish for something else, we are happy to hear about it and look into the options.',
						'merchboard'
					) }
				</p>
				<div ref={ thanks } tabIndex={ -1 }>
					{ sent ? (
						<Alert tone="success">
							{ __(
								'Thank you! Your wish is sent.',
								'merchboard'
							) }
						</Alert>
					) : null }
				</div>
				{ failed === null ? null : (
					<Alert tone="danger">{ failed }</Alert>
				) }
				{ state.available ? null : (
					<Alert tone="info">
						{ sprintf(
							/* translators: %d: wishes a creator may send a day. */
							__(
								'You can send %d wishes a day. Try again tomorrow.',
								'merchboard'
							),
							state.limit
						) }
					</Alert>
				) }
				<form
					className="merchboard-product-wishes__form"
					onSubmit={ ( event ) => {
						event.preventDefault();
						void send();
					} }
				>
					<Field
						label={ __( 'Kind of product', 'merchboard' ) }
						help={ __(
							'For example a zip hoodie, a phone case or a tote bag.',
							'merchboard'
						) }
					>
						{ ( control ) => (
							<input
								{ ...control }
								type="text"
								className="merchboard-input"
								value={ productType }
								maxLength={ MAX_PRODUCT_TYPE }
								required
								onChange={ ( event ) =>
									setProductType( event.target.value )
								}
							/>
						) }
					</Field>
					<Field
						label={ __( 'Description', 'merchboard' ) }
						help={ __(
							'What should it be like, and what would you put on it?',
							'merchboard'
						) }
					>
						{ ( control ) => (
							<textarea
								{ ...control }
								className="merchboard-input merchboard-input--textarea"
								value={ description }
								maxLength={ MAX_DESCRIPTION }
								rows={ 4 }
								required
								onChange={ ( event ) =>
									setDescription( event.target.value )
								}
							/>
						) }
					</Field>
					<Field
						label={ __( 'Link (optional)', 'merchboard' ) }
						help={ __(
							'A page that shows a product like it.',
							'merchboard'
						) }
					>
						{ ( control ) => (
							<input
								{ ...control }
								type="url"
								className="merchboard-input"
								value={ link }
								maxLength={ MAX_LINK }
								placeholder="https://"
								onChange={ ( event ) =>
									setLink( event.target.value )
								}
							/>
						) }
					</Field>
					<Field
						label={ __( 'Image (optional)', 'merchboard' ) }
						help={ __(
							'A photo or sketch of the product: JPEG, PNG or WebP. Only we see it.',
							'merchboard'
						) }
					>
						{ ( control ) => (
							<input
								{ ...control }
								key={ fileInput }
								type="file"
								accept="image/jpeg,image/png,image/webp"
								onChange={ ( event ) =>
									setImage(
										event.target.files?.[ 0 ] ?? null
									)
								}
							/>
						) }
					</Field>
					<Button
						type="submit"
						// Not disabled while it sends: the focus would leave the button.
						aria-disabled={ busy || undefined }
						disabled={ ! ready }
					>
						{ __( 'Send wish', 'merchboard' ) }
					</Button>
				</form>
			</Card>
			<Card title={ __( 'My wishes', 'merchboard' ) }>
				{ state.wishes.length === 0 ? (
					<p>
						{ __(
							'You have not sent any wishes yet.',
							'merchboard'
						) }
					</p>
				) : (
					<ul className="merchboard-product-wishes__list">
						{ state.wishes.map( ( wish ) => (
							<li
								key={ wish.id }
								className="merchboard-product-wishes__item"
							>
								<div className="merchboard-product-wishes__head">
									<strong>{ wish.productType }</strong>
									<span
										className={ `merchboard-product-wishes__status merchboard-product-wishes__status--${ wish.status }` }
									>
										{ wishStatusText( wish.status ) }
									</span>
								</div>
								<p className="merchboard-product-wishes__meta">
									{ wishDate( wish.createdAt, locale ) }
									{ wish.hasImage
										? ` · ${ __( 'With image', 'merchboard' ) }`
										: '' }
								</p>
								<p className="merchboard-product-wishes__text">
									{ wish.description }
								</p>
								{ wish.link === null ? null : (
									<p className="merchboard-product-wishes__link">
										<a
											href={ wish.link }
											target="_blank"
											rel="noopener noreferrer nofollow"
										>
											{ wish.link }
										</a>
									</p>
								) }
								{ wish.product === null ? null : (
									<p>
										{ sprintf(
											/* translators: %s: the new product's name. */
											__(
												'Made as "%s": you find it in the catalog.',
												'merchboard'
											),
											wish.product
										) }
									</p>
								) }
								{ wish.note === null ? null : (
									<p className="merchboard-product-wishes__note">
										<strong>
											{ __(
												'Our answer:',
												'merchboard'
											) }
										</strong>{ ' ' }
										{ wish.note }
									</p>
								) }
							</li>
						) ) }
					</ul>
				) }
			</Card>
		</div>
	);
}

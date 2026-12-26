import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { FormEvent } from 'react';

import type { ApiError, ApiResult } from '../../api/client';
import { MAX_PER_PAGE } from '../../api/client';
import {
	ANIMATIONS,
	DESIGNS,
	getMerchAd,
	regenerateMerchAd,
	saveMerchAd,
	showMerchAd,
} from '../../api/merchAd';
import type {
	MerchAdAnimation,
	MerchAdDesign,
	MerchAdState,
	MerchAdValues,
} from '../../api/merchAd';
import { getProducts } from '../../api/products';
import { Alert } from '../../components/Alert';
import { ApiErrorState } from '../../components/ApiErrorState';
import { Button } from '../../components/Button';
import { Card } from '../../components/Card';
import { Skeleton } from '../../components/Skeleton';
import { StudioTools } from '../../components/StudioTools';
import type { StudioTab } from '../../components/StudioTools';
import { Toast } from '../../components/Toast';
import { useApi } from '../../hooks/useApi';
import { MoreMenu } from '../designer/EditorChrome';

const MAX_PRODUCT_PAGES = 5;

interface ProductChoice {
	readonly id: number;
	readonly name: string;
}

/**
 * A design's name and description.
 *
 * @param design Design.
 */
function designText( design: MerchAdDesign ): [ string, string ] {
	switch ( design ) {
		case 'shelf':
			return [
				__( 'Shelf', 'merchboard' ),
				__(
					'Up to four products in a row on a glass bar.',
					'merchboard'
				),
			];
		case 'carousel':
			return [
				__( 'Carousel', 'merchboard' ),
				__( 'A strip where the products run past.', 'merchboard' ),
			];
		case 'corner':
			return [
				__( 'Corner card', 'merchboard' ),
				__( 'A small card with product, name and pill.', 'merchboard' ),
			];
		case 'stack':
			return [
				__( 'Stack', 'merchboard' ),
				__(
					'One product in front, the two others right behind it, turned to the sides.',
					'merchboard'
				),
			];
		case 'showcase':
			return [
				__( 'Three in front', 'merchboard' ),
				__(
					'Three products, the outer two turned at an angle, with the pill below.',
					'merchboard'
				),
			];
		default:
			return [
				__( 'Spotlight', 'merchboard' ),
				__(
					'One big product at a time, with its name and the pill.',
					'merchboard'
				),
			];
	}
}

/**
 * An animation's name.
 *
 * @param animation Animation.
 */
function animationText( animation: MerchAdAnimation ): string {
	switch ( animation ) {
		case 'slide':
			return __( 'Slide', 'merchboard' );
		case 'pop':
			return __( 'Pop', 'merchboard' );
		case 'zoom':
			return __( 'Zoom', 'merchboard' );
		case 'blur':
			return __( 'Blur', 'merchboard' );
		default:
			return __( 'Fade', 'merchboard' );
	}
}

/**
 * The text of a field error code.
 *
 * @param code Code from the server.
 */
function fieldError( code: string ): string {
	switch ( code ) {
		case 'too_many':
			return __( 'Choose at most 12 products.', 'merchboard' );
		case 'not_owned':
			return __( 'Choose only your own products.', 'merchboard' );
		case 'too_long':
			return __( 'Use at most 60 characters.', 'merchboard' );
		case 'no_links':
			return __(
				'Links and web addresses are not allowed in the pill. Write a chat command instead, e.g. !merch.',
				'merchboard'
			);
		case 'too_large':
			return __( 'The image is too large (at most 4 MB).', 'merchboard' );
		case 'not_png':
			return __( 'The image must be a PNG.', 'merchboard' );
		case 'size':
			return __(
				'The image must be between 16 and 2000 pixels wide and high.',
				'merchboard'
			);
		default:
			return __( 'Check this field.', 'merchboard' );
	}
}

/**
 * The creator's products for the picker: every page, at most 500.
 *
 * @param signal Abort signal.
 */
async function loadProducts(
	signal: AbortSignal
): Promise< ProductChoice[] | null > {
	const products: ProductChoice[] = [];

	for ( let page = 1; page <= MAX_PRODUCT_PAGES; page++ ) {
		const result = await getProducts( page, MAX_PER_PAGE, signal );

		if ( ! result.ok ) {
			return null;
		}

		products.push(
			...result.data.items.map( ( product ) => ( {
				id: product.id,
				name: product.name,
			} ) )
		);

		if ( page >= result.data.totalPages ) {
			break;
		}
	}

	return products;
}

/**
 * Community Features → Merch ad (ADR-113): the creator designs an ad with
 * products without background that shows in the stream every few minutes,
 * adds it to OBS as a browser source and can show it now. Since phase 91
 * (ADR-155) it is built like the product designer: a bar with the switch,
 * "Show now" and "Save", a rail of tools and the saved ad's preview on the
 * work table, with the OBS link below it.
 */
export function MerchAdSection() {
	const { state, retry } = useApi( getMerchAd );
	const [ current, setCurrent ] = useState< MerchAdState | null >( null );
	const [ values, setValues ] = useState< MerchAdValues | null >( null );
	const [ products, setProducts ] = useState< ProductChoice[] | null >(
		null
	);
	const [ productsFailed, setProductsFailed ] = useState( false );
	const [ search, setSearch ] = useState( '' );
	const [ busy, setBusy ] = useState< string | null >( null );
	const [ error, setError ] = useState< ApiError | null >( null );
	const [ toast, setToast ] = useState< string | null >( null );
	const [ frame, setFrame ] = useState( 0 );
	const [ tool, setTool ] = useState< AdTool >( 'design' );
	// The phone's sheet; on a big screen the panel is always shown.
	const [ sheet, setSheet ] = useState( false );
	const dismissToast = useCallback( () => setToast( null ), [] );

	useEffect( () => {
		if ( state.status === 'success' ) {
			setCurrent( state.data );
			setValues( state.data );
		}
	}, [ state ] );

	useEffect( () => {
		const controller = new AbortController();

		void loadProducts( controller.signal ).then( ( loaded ) => {
			if ( ! controller.signal.aborted ) {
				setProducts( loaded ?? [] );
				setProductsFailed( loaded === null );
			}
		} );

		return () => controller.abort();
	}, [] );

	const names = useMemo(
		() =>
			new Map(
				( products ?? [] ).map( ( product ) => [
					product.id,
					product.name,
				] )
			),
		[ products ]
	);
	const shown = useMemo( () => {
		const needle = search.trim().toLowerCase();

		return ( products ?? [] ).filter(
			( product ) =>
				needle === '' || product.name.toLowerCase().includes( needle )
		);
	}, [ products, search ] );

	const title = __( 'Merch ad', 'merchboard' );

	if (
		state.status === 'loading' ||
		( state.status === 'success' && values === null )
	) {
		return (
			<Card title={ title }>
				<Skeleton
					label={ __( 'Loading the merch ad…', 'merchboard' ) }
					lines={ 3 }
				/>
			</Card>
		);
	}

	if ( state.status === 'error' || values === null || current === null ) {
		return (
			<Card title={ title }>
				{ state.status === 'error' && (
					<ApiErrorState error={ state.error } onRetry={ retry } />
				) }
			</Card>
		);
	}

	const errors = error?.fields ?? {};
	const chosen = values.productIds;
	const full = chosen.length >= current.limits.maxProducts;

	const apply = ( result: ApiResult< MerchAdState >, message?: string ) => {
		if ( result.ok ) {
			setCurrent( result.data );
			setFrame( ( value ) => value + 1 );

			if ( message !== undefined ) {
				setToast( message );
			}

			return result.data;
		}

		setError( result.error );

		return null;
	};

	const toggle = ( id: number, on: boolean ) =>
		setValues( {
			...values,
			productIds: on
				? [ ...chosen.filter( ( item ) => item !== id ), id ]
				: chosen.filter( ( item ) => item !== id ),
		} );

	const move = ( index: number, by: -1 | 1 ) => {
		const moved = chosen[ index ];
		const other = chosen[ index + by ];

		if ( moved === undefined || other === undefined ) {
			return;
		}

		const next = [ ...chosen ];
		next[ index ] = other;
		next[ index + by ] = moved;
		setValues( { ...values, productIds: next } );
	};

	const submit = async ( event: FormEvent ) => {
		event.preventDefault();
		setBusy( 'save' );
		setError( null );
		const saved = apply(
			await saveMerchAd( values ),
			__( 'Merch ad saved.', 'merchboard' )
		);
		setBusy( null );

		if ( saved !== null ) {
			setValues( saved );
		}
	};

	const number = ( field: 'every' | 'seconds', text: string ) =>
		setValues( { ...values, [ field ]: Number.parseInt( text, 10 ) || 0 } );

	const dirty = unsaved( values, current );

	const designTab = (
		<>
			<p className="merchboard-field__help">
				{ __(
					'Show your products in your stream every few minutes. Products are shown without background, with an optional pill such as "Type !merch in the chat". Add the ad to OBS as its own browser source.',
					'merchboard'
				) }
			</p>
			<fieldset className="merchboard-community-campaign">
				<legend className="merchboard-field__label">
					{ __( 'Design', 'merchboard' ) }
				</legend>
				<div className="merchboard-merch-ad-designs">
					{ DESIGNS.map( ( design ) => {
						const [ name, description ] = designText( design );

						return (
							<label
								key={ design }
								className={ `merchboard-merch-ad-design${
									values.design === design
										? ' is-selected'
										: ''
								}` }
								htmlFor={ `merchboard-merch-ad-design-${ design }` }
							>
								<input
									id={ `merchboard-merch-ad-design-${ design }` }
									type="radio"
									name="merchboard-merch-ad-design"
									checked={ values.design === design }
									onChange={ () =>
										setValues( { ...values, design } )
									}
								/>
								<span
									className={ `merchboard-merch-ad-thumb merchboard-merch-ad-thumb--${ design }` }
									aria-hidden="true"
								>
									<i />
									<i />
									<i />
								</span>
								<strong>{ name }</strong>
								<span>{ description }</span>
							</label>
						);
					} ) }
				</div>
			</fieldset>
			{ values.design === 'stack' && (
				<div className="merchboard-field">
					<label
						className="merchboard-field__label"
						htmlFor="merchboard-merch-ad-stack-spread"
					>
						{ __( 'Stack: spread', 'merchboard' ) }
					</label>
					<input
						id="merchboard-merch-ad-stack-spread"
						type="range"
						min={ 0 }
						max={ 100 }
						value={ values.stackSpread }
						onChange={ ( event ) =>
							setValues( {
								...values,
								stackSpread: Number( event.target.value ),
							} )
						}
					/>
					<p className="merchboard-field__help">
						{ __(
							'Left: the products behind are close to the one in front. Right: they are spread out.',
							'merchboard'
						) }
					</p>
				</div>
			) }
			<AdSwitch
				id="merchboard-merch-ad-names"
				label={ __( "Show the products' names", 'merchboard' ) }
				checked={ values.showNames }
				onChange={ ( showNames ) =>
					setValues( { ...values, showNames } )
				}
			/>
		</>
	);

	const productsTab = (
		<>
			<p className="merchboard-field__help">
				{ __(
					'Choose up to 12 products in the order you want. Choose none, and the ad shows your newest products.',
					'merchboard'
				) }
			</p>
			{ chosen.length > 0 && (
				<ol className="merchboard-twitch-panel-order">
					{ chosen.map( ( id, index ) => (
						<li key={ id }>
							<span>
								{ names.get( id ) ??
									sprintf(
										/* translators: %d: product id. */
										__( 'Product %d', 'merchboard' ),
										id
									) }
							</span>
							<Button
								variant="ghost"
								size="sm"
								disabled={ index === 0 }
								aria-label={ __( 'Move up', 'merchboard' ) }
								onClick={ () => move( index, -1 ) }
							>
								↑
							</Button>
							<Button
								variant="ghost"
								size="sm"
								disabled={ index === chosen.length - 1 }
								aria-label={ __( 'Move down', 'merchboard' ) }
								onClick={ () => move( index, 1 ) }
							>
								↓
							</Button>
							<Button
								variant="ghost"
								size="sm"
								onClick={ () => toggle( id, false ) }
							>
								{ __( 'Remove', 'merchboard' ) }
							</Button>
						</li>
					) ) }
				</ol>
			) }
			<div className="merchboard-product-picker">
				{ products === null && (
					<Skeleton
						label={ __( 'Loading your products…', 'merchboard' ) }
						lines={ 3 }
					/>
				) }
				{ productsFailed && (
					<Alert tone="warning">
						{ __(
							'Your products could not be loaded. Please try again later.',
							'merchboard'
						) }
					</Alert>
				) }
				{ products !== null && products.length > 0 && (
					<>
						<input
							className="merchboard-input"
							type="search"
							value={ search }
							placeholder={ __(
								'Search your products',
								'merchboard'
							) }
							aria-label={ __(
								'Search your products',
								'merchboard'
							) }
							onChange={ ( event ) =>
								setSearch( event.target.value )
							}
						/>
						<ul className="merchboard-product-picker__list">
							{ shown.map( ( product ) => {
								const checked = chosen.includes( product.id );

								return (
									<li key={ product.id }>
										<label
											htmlFor={ `merchboard-merch-ad-product-${ product.id }` }
										>
											<input
												id={ `merchboard-merch-ad-product-${ product.id }` }
												type="checkbox"
												checked={ checked }
												disabled={ ! checked && full }
												onChange={ ( event ) =>
													toggle(
														product.id,
														event.target.checked
													)
												}
											/>{ ' ' }
											{ product.name }
										</label>
									</li>
								);
							} ) }
						</ul>
					</>
				) }
			</div>
			{ errors.product_ids !== undefined && (
				<p className="merchboard-field__error">
					{ fieldError( errors.product_ids ) }
				</p>
			) }
		</>
	);

	const pillTab = (
		<>
			<div className="merchboard-field">
				<label
					className="merchboard-field__label"
					htmlFor="merchboard-merch-ad-note"
				>
					{ __( 'Text in the pill (optional)', 'merchboard' ) }
				</label>
				<input
					id="merchboard-merch-ad-note"
					className="merchboard-input"
					type="text"
					value={ values.note }
					maxLength={ current.limits.maxNote }
					placeholder={ __(
						'Type !merch in the chat',
						'merchboard'
					) }
					onChange={ ( event ) =>
						setValues( { ...values, note: event.target.value } )
					}
				/>
				{ errors.note !== undefined && (
					<p className="merchboard-field__error">
						{ fieldError( errors.note ) }
					</p>
				) }
			</div>
			<div className="merchboard-merch-ad-grid">
				<div className="merchboard-field">
					<label
						className="merchboard-field__label"
						htmlFor="merchboard-merch-ad-pill-position"
					>
						{ __( 'Pill', 'merchboard' ) }
					</label>
					<select
						id="merchboard-merch-ad-pill-position"
						className="merchboard-input"
						value={ values.pillPosition }
						onChange={ ( event ) =>
							setValues( {
								...values,
								pillPosition:
									event.target.value === 'over'
										? 'over'
										: 'below',
							} )
						}
					>
						<option value="below">
							{ __( 'Below the products', 'merchboard' ) }
						</option>
						<option value="over">
							{ __(
								'Over the product image (lower third)',
								'merchboard'
							) }
						</option>
					</select>
				</div>
				<div className="merchboard-field">
					<label
						className="merchboard-field__label"
						htmlFor="merchboard-merch-ad-pill-size"
					>
						{ __( 'Pill size', 'merchboard' ) }
					</label>
					<select
						id="merchboard-merch-ad-pill-size"
						className="merchboard-input"
						value={ values.pillSize }
						onChange={ ( event ) =>
							setValues( {
								...values,
								pillSize: event.target
									.value as MerchAdValues[ 'pillSize' ],
							} )
						}
					>
						<option value="small">
							{ __( 'Small', 'merchboard' ) }
						</option>
						<option value="medium">
							{ __( 'Medium', 'merchboard' ) }
						</option>
						<option value="large">
							{ __( 'Large', 'merchboard' ) }
						</option>
					</select>
				</div>
			</div>
			<AdSwitch
				id="merchboard-merch-ad-gradient"
				label={ __(
					'Gradient on the pill (off: one colour)',
					'merchboard'
				) }
				checked={ values.pillGradient }
				onChange={ ( pillGradient ) =>
					setValues( { ...values, pillGradient } )
				}
			/>
		</>
	);

	const animationSelect = (
		field: 'enter' | 'leave',
		id: string,
		label: string
	) => (
		<div className="merchboard-field">
			<label className="merchboard-field__label" htmlFor={ id }>
				{ label }
			</label>
			<select
				id={ id }
				className="merchboard-input"
				value={ values[ field ] }
				onChange={ ( event ) =>
					setValues( {
						...values,
						[ field ]: event.target.value as MerchAdAnimation,
					} )
				}
			>
				{ ANIMATIONS.map( ( animation ) => (
					<option key={ animation } value={ animation }>
						{ animationText( animation ) }
					</option>
				) ) }
			</select>
		</div>
	);

	const timingTab = (
		<div className="merchboard-merch-ad-grid">
			<div className="merchboard-field">
				<label
					className="merchboard-field__label"
					htmlFor="merchboard-merch-ad-every"
				>
					{ __( 'Show every … minutes', 'merchboard' ) }
				</label>
				<input
					id="merchboard-merch-ad-every"
					className="merchboard-input"
					type="number"
					min={ current.limits.every[ 0 ] }
					max={ current.limits.every[ 1 ] }
					value={ values.every }
					onChange={ ( event ) =>
						number( 'every', event.target.value )
					}
				/>
				{ errors.every !== undefined && (
					<p className="merchboard-field__error">
						{ sprintf(
							/* translators: 1: least, 2: most. */
							__( 'Choose between %1$d and %2$d.', 'merchboard' ),
							current.limits.every[ 0 ],
							current.limits.every[ 1 ]
						) }
					</p>
				) }
			</div>
			<div className="merchboard-field">
				<label
					className="merchboard-field__label"
					htmlFor="merchboard-merch-ad-seconds"
				>
					{ __( 'For … seconds', 'merchboard' ) }
				</label>
				<input
					id="merchboard-merch-ad-seconds"
					className="merchboard-input"
					type="number"
					min={ current.limits.seconds[ 0 ] }
					max={ current.limits.seconds[ 1 ] }
					value={ values.seconds }
					onChange={ ( event ) =>
						number( 'seconds', event.target.value )
					}
				/>
				{ errors.seconds !== undefined && (
					<p className="merchboard-field__error">
						{ sprintf(
							/* translators: 1: least, 2: most. */
							__( 'Choose between %1$d and %2$d.', 'merchboard' ),
							current.limits.seconds[ 0 ],
							current.limits.seconds[ 1 ]
						) }
					</p>
				) }
			</div>
			{ animationSelect(
				'enter',
				'merchboard-merch-ad-enter',
				__( 'Animation in', 'merchboard' )
			) }
			{ animationSelect(
				'leave',
				'merchboard-merch-ad-leave',
				__( 'Animation out', 'merchboard' )
			) }
		</div>
	);

	const lookTab = (
		<>
			<div className="merchboard-merch-ad-grid">
				<div className="merchboard-field">
					<label
						className="merchboard-field__label"
						htmlFor="merchboard-merch-ad-theme"
					>
						{ __( 'Card', 'merchboard' ) }
					</label>
					<select
						id="merchboard-merch-ad-theme"
						className="merchboard-input"
						value={ values.theme }
						onChange={ ( event ) =>
							setValues( {
								...values,
								theme:
									event.target.value === 'light'
										? 'light'
										: 'dark',
							} )
						}
					>
						<option value="dark">
							{ __( 'Dark', 'merchboard' ) }
						</option>
						<option value="light">
							{ __( 'Light', 'merchboard' ) }
						</option>
					</select>
				</div>
				<div className="merchboard-field">
					<label
						className="merchboard-field__label"
						htmlFor="merchboard-merch-ad-accent"
					>
						{ __( 'Accent colour', 'merchboard' ) }
					</label>
					<input
						id="merchboard-merch-ad-accent"
						className="merchboard-input merchboard-merch-ad-colour"
						type="color"
						value={ values.accent }
						onChange={ ( event ) =>
							setValues( {
								...values,
								accent: event.target.value,
							} )
						}
					/>
				</div>
			</div>
			<AdSwitch
				id="merchboard-merch-ad-glow"
				label={ __(
					'Glow in the accent colour around the products and the pill',
					'merchboard'
				) }
				checked={ values.glow }
				onChange={ ( glow ) => setValues( { ...values, glow } ) }
			/>
		</>
	);

	const tabs: ReadonlyArray< StudioTab< AdTool > > = [
		{
			key: 'design',
			label: __( 'Design', 'merchboard' ),
			icon: 'design',
			content: designTab,
		},
		{
			key: 'products',
			label: __( 'Products', 'merchboard' ),
			title: __( 'Products in the ad', 'merchboard' ),
			icon: 'product',
			content: productsTab,
		},
		{
			key: 'pill',
			label: __( 'Pill', 'merchboard' ),
			icon: 'pill',
			content: pillTab,
		},
		{
			key: 'timing',
			label: __( 'Timing', 'merchboard' ),
			title: __( 'Timing and animation', 'merchboard' ),
			icon: 'timing',
			content: timingTab,
		},
		{
			key: 'look',
			label: __( 'Look', 'merchboard' ),
			title: __( 'Card and colours', 'merchboard' ),
			icon: 'palette',
			content: lookTab,
		},
	];

	const showNow = async () => {
		setBusy( 'show' );
		apply(
			await showMerchAd(),
			__( 'The ad shows in your stream within 10 seconds.', 'merchboard' )
		);
		setBusy( null );
	};

	const newLink = async () => {
		setBusy( 'regenerate' );
		apply(
			await regenerateMerchAd(),
			__(
				'You have a new link. Update the browser source in OBS; the old link no longer works.',
				'merchboard'
			)
		);
		setBusy( null );
	};

	return (
		<>
			<form
				className="merchboard-community-form merchboard-studio merchboard-merch-ad-studio"
				noValidate
				onSubmit={ ( event ) => void submit( event ) }
			>
				<div className="merchboard-studio__bar">
					<h2 className="merchboard-studio__title">{ title }</h2>
					<AdSwitch
						id="merchboard-merch-ad-enabled"
						label={ __( 'Show the ad in my stream', 'merchboard' ) }
						checked={ values.enabled }
						onChange={ ( enabled ) =>
							setValues( { ...values, enabled } )
						}
					/>
					<p
						className={ `merchboard-studio__status${
							dirty ? '' : ' is-saved'
						}` }
						role="status"
					>
						{ dirty
							? __( 'Not saved', 'merchboard' )
							: __( 'Saved', 'merchboard' ) }
					</p>
					<div className="merchboard-studio__bar-group merchboard-studio__bar-group--main">
						<MoreMenu
							items={
								current.url === null
									? []
									: [
											{
												id: 'regenerate',
												label: __(
													'New link',
													'merchboard'
												),
												disabled: busy !== null,
												onSelect: () => void newLink(),
											},
										]
							}
						/>
						{ current.url !== null && (
							<Button
								variant="secondary"
								size="sm"
								isBusy={ busy === 'show' }
								onClick={ () => void showNow() }
							>
								{ __( 'Show now', 'merchboard' ) }
							</Button>
						) }
						<Button
							type="submit"
							size="sm"
							isBusy={ busy === 'save' }
						>
							{ __( 'Save', 'merchboard' ) }
						</Button>
					</div>
				</div>
				{ error !== null && Object.keys( errors ).length === 0 && (
					<ApiErrorState error={ error } />
				) }
				<div className="merchboard-studio__body">
					<StudioTools
						label={ __( 'Merch ad settings', 'merchboard' ) }
						tabs={ tabs }
						active={ tool }
						open={ sheet }
						onSelect={ ( next ) => {
							setTool( next );
							setSheet( true );
						} }
						onClose={ () => setSheet( false ) }
					/>
					<section
						className="merchboard-studio__stage"
						aria-label={ __( 'Preview', 'merchboard' ) }
					>
						<div className="merchboard-studio__table">
							{ current.previewUrl === null ? (
								<p className="merchboard-merch-ad-empty">
									{ __(
										'Save the ad to see it here.',
										'merchboard'
									) }
								</p>
							) : (
								<div className="merchboard-merch-ad-preview">
									<iframe
										key={ frame }
										src={ current.previewUrl }
										title={ __(
											'Preview of the merch ad',
											'merchboard'
										) }
									/>
								</div>
							) }
						</div>
						{ current.previewUrl !== null && (
							<p className="merchboard-field__help merchboard-merch-ad-note">
								{ dirty
									? __(
											'The preview shows the saved ad. Save to see your changes.',
											'merchboard'
										)
									: __(
											'The saved ad, shown again and again.',
											'merchboard'
										) }
							</p>
						) }
						<ObsCard
							current={ current }
							onCopied={ () =>
								setToast(
									__( 'The link was copied.', 'merchboard' )
								)
							}
						/>
					</section>
				</div>
			</form>
			<Toast message={ toast } onDismiss={ dismissToast } />
		</>
	);
}

/** The tools of the merch ad's rail. */
type AdTool = 'design' | 'products' | 'pill' | 'timing' | 'look';

const VALUE_KEYS: ReadonlyArray< keyof MerchAdValues > = [
	'enabled',
	'design',
	'productIds',
	'note',
	'every',
	'seconds',
	'enter',
	'leave',
	'accent',
	'theme',
	'pillPosition',
	'pillSize',
	'showNames',
	'glow',
	'pillGradient',
	'stackSpread',
];

/**
 * Whether the form differs from the saved ad.
 *
 * @param values The form.
 * @param saved  The saved ad.
 */
function unsaved( values: MerchAdValues, saved: MerchAdValues ): boolean {
	return VALUE_KEYS.some(
		( key ) =>
			JSON.stringify( values[ key ] ) !== JSON.stringify( saved[ key ] )
	);
}

/**
 * A switch with a fixed id.
 *
 * @param props          Props.
 * @param props.id       The input's id.
 * @param props.label    Label.
 * @param props.checked  Whether it is on.
 * @param props.onChange Switches it.
 */
function AdSwitch( {
	id,
	label,
	checked,
	onChange,
}: {
	readonly id: string;
	readonly label: string;
	readonly checked: boolean;
	readonly onChange: ( checked: boolean ) => void;
} ) {
	return (
		<div className="merchboard-alert-control__switch">
			<input
				id={ id }
				type="checkbox"
				role="switch"
				checked={ checked }
				onChange={ ( event ) => onChange( event.target.checked ) }
			/>
			<label htmlFor={ id }>{ label }</label>
		</div>
	);
}

/**
 * "In OBS": the link to add as a browser source.
 *
 * @param props          Props.
 * @param props.current  The saved ad.
 * @param props.onCopied The link was copied.
 */
function ObsCard( {
	current,
	onCopied,
}: {
	readonly current: MerchAdState;
	readonly onCopied: () => void;
} ) {
	return (
		<Card title={ __( 'In OBS', 'merchboard' ) }>
			{ current.url !== null && ! current.enabled && (
				<Alert tone="warning">
					{ __(
						'The ad is switched off, so OBS shows nothing. Switch on "Show the ad in my stream" and save. "Show now" shows it once anyway.',
						'merchboard'
					) }
				</Alert>
			) }
			{ current.url === null ? (
				<p className="merchboard-field__help">
					{ __(
						'Save the ad to get your link for OBS.',
						'merchboard'
					) }
				</p>
			) : (
				<>
					<p className="merchboard-field__help">
						{ __(
							'Add a browser source in OBS with this link, e.g. 1920 × 1080, and place and scale it where you want the ad. Keep the link to yourself.',
							'merchboard'
						) }
						{ current.enabled &&
							' ' +
								__(
									'The browser source is transparent between the showings: the ad appears 15 seconds after OBS loads it and then at the times you chose.',
									'merchboard'
								) }
					</p>
					<div className="merchboard-merch-ad-link">
						<input
							className="merchboard-input"
							readOnly
							value={ current.url }
							aria-label={ __( 'Link for OBS', 'merchboard' ) }
							onFocus={ ( event ) => event.target.select() }
						/>
						<Button
							variant="secondary"
							onClick={ () =>
								void navigator.clipboard
									?.writeText( current.url ?? '' )
									.then( onCopied )
							}
						>
							{ __( 'Copy link', 'merchboard' ) }
						</Button>
					</div>
				</>
			) }
		</Card>
	);
}

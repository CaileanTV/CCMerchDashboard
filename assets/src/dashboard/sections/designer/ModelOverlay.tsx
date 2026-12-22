/**
 * A phone model on a model side (phase 84, ADR-146): its frame and shape
 * drawn over the print area (what the model does not print is shaded, the
 * camera holes filled, the safe distance dashed), and the creator's zoom,
 * move and the model's checks. Guides only: never part of a file.
 */
import { __ } from '@wordpress/i18n';

import type { DesignerModel } from '../../api/designer';
import type { ModelAdjust } from './design-model';
import { MAX_ZOOM, frameOf, shapeOf } from './model-frames';
import type { Frame, ModelCheck } from './model-frames';

/**
 * Points as an SVG path inside a frame.
 *
 * @param points Shares of the frame.
 * @param frame  The frame, as shares of the print area.
 */
function path(
	points: ReadonlyArray< readonly [ number, number ] >,
	frame: Frame
): string {
	return (
		points
			.map(
				( [ x, y ], index ) =>
					`${ index === 0 ? 'M' : 'L' }${ frame.x + x * frame.width } ${
						frame.y + y * frame.height
					}`
			)
			.join( ' ' ) + ' Z'
	);
}

/**
 * The frame and shape of the model shown.
 *
 * @param props       Props.
 * @param props.model The model.
 * @param props.frame Its frame.
 */
export function ModelOverlay( props: {
	readonly model: DesignerModel;
	readonly frame: Frame;
} ) {
	const { model, frame } = props;
	const shape = shapeOf( model );
	const xs = shape.outline.map( ( [ x ] ) => x );
	const ys = shape.outline.map( ( [ , y ] ) => y );
	const safeX = ( shape.safe / model.widthMm ) * frame.width;
	const safeY = ( shape.safe / model.heightMm ) * frame.height;
	const left = frame.x + Math.min( ...xs ) * frame.width + safeX;
	const top = frame.y + Math.min( ...ys ) * frame.height + safeY;
	const right = frame.x + Math.max( ...xs ) * frame.width - safeX;
	const bottom = frame.y + Math.max( ...ys ) * frame.height - safeY;

	return (
		<svg
			className="merchboard-product-designer__model"
			viewBox="0 0 1 1"
			preserveAspectRatio="none"
			aria-hidden="true"
		>
			<path
				className={
					model.wrap === true
						? 'merchboard-product-designer__model-shade merchboard-product-designer__model-shade--wrap'
						: 'merchboard-product-designer__model-shade'
				}
				fillRule="evenodd"
				d={ `M0 0 L1 0 L1 1 L0 1 Z ${ path( shape.outline, frame ) }` }
			/>
			{ shape.holes.map( ( hole, index ) => (
				<path
					key={ index }
					className="merchboard-product-designer__model-hole"
					d={ path( hole, frame ) }
					vectorEffect="non-scaling-stroke"
				/>
			) ) }
			<path
				className="merchboard-product-designer__model-edge"
				d={ path( shape.outline, frame ) }
				vectorEffect="non-scaling-stroke"
			/>
			{ shape.safePath ? (
				<path
					className="merchboard-product-designer__model-safe"
					d={ path( shape.safePath, frame ) }
					vectorEffect="non-scaling-stroke"
				/>
			) : null }
			{ ! shape.safePath && right > left && bottom > top ? (
				<rect
					className="merchboard-product-designer__model-safe"
					x={ left }
					y={ top }
					width={ right - left }
					height={ bottom - top }
					vectorEffect="non-scaling-stroke"
				/>
			) : null }
		</svg>
	);
}

/**
 * A slider from 0 to 1000 for a share between `low` and `high`.
 *
 * @param value The share.
 * @param low   The least.
 * @param high  The most.
 */
const toSlider = ( value: number, low: number, high: number ): number =>
	high - low < 0.0005
		? 500
		: Math.round( ( ( value - low ) / ( high - low ) ) * 1000 );

/**
 * The zoom and move of the model shown, and what its checks found.
 *
 * @param props          Props.
 * @param props.model    The model.
 * @param props.adjust   The creator's adjustment; undefined for "Fill".
 * @param props.checks   What the checks found.
 * @param props.onBegin  Before a slider moves (one step of the history).
 * @param props.onEnd    After it moved.
 * @param props.onChange A new adjustment (null for "Fill"); live while a slider moves.
 */
export function ModelControls( props: {
	readonly model: DesignerModel;
	readonly adjust: ModelAdjust | undefined;
	readonly checks: readonly ModelCheck[];
	readonly onBegin: () => void;
	readonly onEnd: () => void;
	readonly onChange: ( adjust: ModelAdjust | null, live: boolean ) => void;
} ) {
	const { model, adjust, checks, onBegin, onEnd, onChange } = props;
	let note: string = __(
		'Only what is inside the outline is printed; the grey holes are cut out.',
		'merchboard'
	);

	if ( model.wrap === true ) {
		note = __(
			'The print wraps around the edges: the blue part outside the outline lands on the edge of the case, so keep text inside the dashed line. The grey holes are cut out.',
			'merchboard'
		);
	}

	if ( model.shape === null ) {
		note = __(
			'This model is shown with a plain outline: check the camera hole on the finished product.',
			'merchboard'
		);
	}
	const frame = frameOf( model, adjust );
	const zoom = adjust?.zoom ?? 1;
	const x = frame.x + frame.width / 2;
	const y = frame.y + frame.height / 2;
	const slider = {
		type: 'range' as const,
		onPointerDown: onBegin,
		onKeyDown: onBegin,
		onPointerUp: onEnd,
		onKeyUp: onEnd,
		onBlur: onEnd,
	};

	return (
		<div className="merchboard-product-designer__model-controls">
			<span className="merchboard-product-designer__model-control">
				{ __( 'Zoom', 'merchboard' ) }
				<input
					aria-label={ __( 'Zoom', 'merchboard' ) }
					{ ...slider }
					min={ 100 }
					max={ MAX_ZOOM * 100 }
					value={ Math.round( zoom * 100 ) }
					onChange={ ( event ) =>
						onChange(
							{ zoom: Number( event.target.value ) / 100, x, y },
							true
						)
					}
				/>
			</span>
			<span className="merchboard-product-designer__model-control">
				{ __( 'Across', 'merchboard' ) }
				<input
					aria-label={ __( 'Across', 'merchboard' ) }
					{ ...slider }
					min={ 0 }
					max={ 1000 }
					disabled={ frame.width > 0.9995 }
					value={ toSlider(
						x,
						frame.width / 2,
						1 - frame.width / 2
					) }
					onChange={ ( event ) =>
						onChange(
							{
								zoom,
								x:
									frame.width / 2 +
									( Number( event.target.value ) / 1000 ) *
										( 1 - frame.width ),
								y,
							},
							true
						)
					}
				/>
			</span>
			<span className="merchboard-product-designer__model-control">
				{ __( 'Down', 'merchboard' ) }
				<input
					aria-label={ __( 'Down', 'merchboard' ) }
					{ ...slider }
					min={ 0 }
					max={ 1000 }
					disabled={ frame.height > 0.9995 }
					value={ toSlider(
						y,
						frame.height / 2,
						1 - frame.height / 2
					) }
					onChange={ ( event ) =>
						onChange(
							{
								zoom,
								x,
								y:
									frame.height / 2 +
									( Number( event.target.value ) / 1000 ) *
										( 1 - frame.height ),
							},
							true
						)
					}
				/>
			</span>
			<button
				type="button"
				className="merchboard-button merchboard-button--secondary"
				disabled={ adjust === undefined }
				onClick={ () => onChange( null, false ) }
			>
				{ __( 'Fill the model again', 'merchboard' ) }
			</button>
			<p className="merchboard-product-designer__trim-note" role="status">
				{ checks.includes( 'hole' )
					? `⚠ ${ __(
							'Text or an element lies under the camera hole on this model.',
							'merchboard'
						) } `
					: null }
				{ checks.includes( 'edge' )
					? `⚠ ${ __(
							'Something lies closer to the edge than the safe distance (the dashed red line) on this model.',
							'merchboard'
						) } `
					: null }
				{ checks.length === 0
					? `✓ ${ __( 'The design fits this model.', 'merchboard' ) } `
					: null }
				{ note }
			</p>
		</div>
	);
}

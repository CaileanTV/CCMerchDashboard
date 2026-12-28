/**
 * A phone model on a model side (phase 84, ADR-146): its frame and shape
 * drawn over the print area (what the model does not print is shaded, the
 * camera holes filled, the safe distance dashed), and the creator's zoom,
 * move and the model's checks. Phase 86 (ADR-150): a model with its own
 * template shows it over its frame instead, with the labels at its lines
 * and no checks. Guides only: never part of a file.
 */
import { __ } from '@wordpress/i18n';

import type { DesignerModel, DesignerModelGuide } from '../../api/designer';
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

/** How far out of the frame a label's line reaches at least (a share of the print area). */
const MIN_REACH = 0.06;

/**
 * A model's own template over its frame (phase 86): the image, the dashed
 * line to the safe print area drawn on out of the frame with "Safe print
 * area" at its end, and "Edges of the case" at the striped edge on the
 * other side.
 *
 * @param props       Props.
 * @param props.guide The template.
 * @param props.src   Its image.
 * @param props.frame The model's frame.
 */
function GuideOverlay( props: {
	readonly guide: DesignerModelGuide;
	readonly src: string;
	readonly frame: Frame;
} ) {
	const { guide, src, frame } = props;
	// A clear case's picture shows the whole case, also what is outside the print area (ADR-158).
	const box = guide.box ?? { x: 0, y: 0, width: 1, height: 1 };
	const line = guide.line;
	const right = line === null || line.side === 'right';
	const reach = Math.max( MIN_REACH, ( line?.length ?? 0 ) * frame.width );
	const lineY = frame.y + ( line?.y ?? 0.5 ) * frame.height;
	const lineFrom = right ? frame.x + frame.width : frame.x;
	const lineTo = right ? lineFrom + reach : lineFrom - reach;
	// The edges' label goes to the other side, near the top, from inside the striped band.
	const edgeY = frame.y + 0.12 * frame.height;
	const edgeFrom = right
		? frame.x + 0.02 * frame.width
		: frame.x + 0.98 * frame.width;
	const edgeTo = right
		? frame.x - MIN_REACH
		: frame.x + frame.width + MIN_REACH;
	const label = ( x: number, y: number, toRight: boolean ) => ( {
		top: `${ y * 100 }%`,
		...( toRight
			? { left: `calc(${ x * 100 }% + 4px)` }
			: { right: `calc(${ ( 1 - x ) * 100 }% + 4px)` } ),
	} );

	return (
		<div className="merchboard-product-designer__model" aria-hidden="true">
			<img
				className="merchboard-product-designer__model-guide"
				src={ src }
				alt=""
				style={ {
					left: `${ ( frame.x + box.x * frame.width ) * 100 }%`,
					top: `${ ( frame.y + box.y * frame.height ) * 100 }%`,
					width: `${ box.width * frame.width * 100 }%`,
					height: `${ box.height * frame.height * 100 }%`,
				} }
			/>
			<svg
				className="merchboard-product-designer__model"
				viewBox="0 0 1 1"
				preserveAspectRatio="none"
			>
				{ line === null ? null : (
					<line
						className="merchboard-product-designer__model-leader"
						x1={ lineFrom }
						y1={ lineY }
						x2={ lineTo }
						y2={ lineY }
						vectorEffect="non-scaling-stroke"
					/>
				) }
				{ guide.edges ? (
					<line
						className="merchboard-product-designer__model-leader merchboard-product-designer__model-leader--edge"
						x1={ edgeFrom }
						y1={ edgeY }
						x2={ edgeTo }
						y2={ edgeY }
						vectorEffect="non-scaling-stroke"
					/>
				) : null }
			</svg>
			{ line === null ? null : (
				<span
					className="merchboard-product-designer__model-label"
					style={ label( lineTo, lineY, right ) }
				>
					{ __( 'Safe print area', 'merchboard' ) }
				</span>
			) }
			{ guide.edges ? (
				<span
					className="merchboard-product-designer__model-label"
					style={ label( edgeTo, edgeY, ! right ) }
				>
					{ __( 'Edges of the case', 'merchboard' ) }
				</span>
			) : null }
		</div>
	);
}

/**
 * The frame and shape of the model shown, or its own template (phase 86).
 *
 * @param props       Props.
 * @param props.model The model.
 * @param props.frame Its frame.
 * @param props.guide The image of its template, once loaded.
 */
export function ModelOverlay( props: {
	readonly model: DesignerModel;
	readonly frame: Frame;
	readonly guide?: string | undefined;
} ) {
	const { model, frame, guide } = props;

	if ( model.guide && guide !== undefined ) {
		return (
			<GuideOverlay guide={ model.guide } src={ guide } frame={ frame } />
		);
	}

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
			{ right > left && bottom > top ? (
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

	// Phase 86 (ADR-150): the model's own template shows what fits; no checks (the owner's choice 2026-12-23).
	const guided = model.guide !== undefined && model.guide !== null;

	if ( guided ) {
		note = __(
			'The template shows this model: the striped edges and the grey camera hole are not on the back of the case. Keep text and faces inside the dashed safe print area.',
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
				{ ! guided && checks.includes( 'hole' )
					? `⚠ ${ __(
							'Text or an element lies under the camera hole on this model.',
							'merchboard'
						) } `
					: null }
				{ ! guided && checks.includes( 'edge' )
					? `⚠ ${ __(
							'Something lies closer to the edge than the safe distance (the dashed red line) on this model.',
							'merchboard'
						) } `
					: null }
				{ ! guided && checks.length === 0
					? `✓ ${ __( 'The design fits this model.', 'merchboard' ) } `
					: null }
				{ note }
			</p>
		</div>
	);
}

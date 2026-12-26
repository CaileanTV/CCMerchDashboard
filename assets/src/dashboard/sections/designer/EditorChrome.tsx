/**
 * The product designer's frame of phase 90 (ADR-154): icons of the tool
 * rail, the "More" menu of the rare actions and the small toolbar of the
 * selected element. Only presentation: every action is the editor's own.
 */
import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { ReactNode } from 'react';

export type ToolIconName =
	| 'product'
	| 'text'
	| 'shapes'
	| 'cliparts'
	| 'uploads'
	| 'background'
	| 'layers'
	| 'undo'
	| 'redo'
	| 'more'
	| 'forward'
	| 'backward'
	| 'duplicate'
	| 'delete'
	// The overlay designers (phase 91).
	| 'variations'
	| 'voice'
	| 'animation'
	| 'position'
	| 'design'
	| 'pill'
	| 'timing'
	| 'palette'
	| 'play';

const PATHS: Readonly< Record< ToolIconName, readonly string[] > > = {
	product: [ 'M8 3 3 6l2 4 2-1v11h10V9l2 1 2-4-5-3a4 4 0 0 1-8 0Z' ],
	text: [ 'M5 7V4h14v3', 'M12 4v16', 'M9 20h6' ],
	shapes: [
		'M3 13h8v8H3Z',
		'M17 3.5a3.5 3.5 0 1 1 0 7 3.5 3.5 0 0 1 0-7Z',
		'M17 14l4 7h-8Z',
	],
	cliparts: [
		'M12 3l2.6 5.6 6 .7-4.5 4.1 1.2 6L12 16.4l-5.3 3 1.2-6-4.5-4.1 6-.7Z',
	],
	uploads: [ 'M12 15V4', 'm7 9 5-5 5 5', 'M4 15v5h16v-5' ],
	background: [ 'M4 4h16v16H4Z', 'm4 15 5-5 4 4 3-3 4 4' ],
	layers: [ 'm12 3 9 5-9 5-9-5Z', 'm3 12 9 5 9-5', 'm3 16 9 5 9-5' ],
	undo: [ 'M9 14 4 9l5-5', 'M4 9h11a5 5 0 0 1 0 10h-4' ],
	redo: [ 'm15 14 5-5-5-5', 'M20 9H9a5 5 0 0 0 0 10h4' ],
	more: [ 'M5 12h.01', 'M12 12h.01', 'M19 12h.01' ],
	forward: [ 'M12 19V5', 'm6 11 6-6 6 6' ],
	backward: [ 'M12 5v14', 'm6 13 6 6 6-6' ],
	duplicate: [ 'M8 8h12v12H8Z', 'M4 16V4h12' ],
	delete: [ 'M4 7h16', 'M9 7V4h6v3', 'M6 7l1 13h10l1-13' ],
	variations: [ 'M4 4h7v7H4Z', 'M13 13h7v7h-7Z', 'M13 7h7', 'M4 17h7' ],
	voice: [
		'M11 5 6 9H3v6h3l5 4Z',
		'M16 9a4 4 0 0 1 0 6',
		'M19 6a8 8 0 0 1 0 12',
	],
	animation: [
		'M5 19c4-1 6-5 7-9s3-6 7-6',
		'M5 5h.01',
		'M9 5h.01',
		'M19 19h.01',
	],
	position: [ 'M4 4h16v16H4Z', 'M4 9h16', 'M9 9v11' ],
	design: [
		'M4 4h7v9H4Z',
		'M13 4h7v5h-7Z',
		'M13 11h7v9h-7Z',
		'M4 15h7v5H4Z',
	],
	pill: [ 'M7 8h10a4 4 0 0 1 0 8H7a4 4 0 0 1 0-8Z' ],
	timing: [ 'M12 5a8 8 0 1 1 0 16 8 8 0 0 1 0-16Z', 'M12 9v4l2 2', 'M9 2h6' ],
	palette: [
		'M12 3a9 9 0 0 0 0 18c1.5 0 2-1 2-2s-1-1.5-1-2.5 1-1.5 2-1.5h2a4 4 0 0 0 4-4c0-4.5-4-8-9-8Z',
		'M7.5 11h.01',
		'M11 7.5h.01',
		'M16 8.5h.01',
	],
	play: [ 'M7 4v16l13-8Z' ],
};

/**
 * A line icon; decorative, the control carries the name.
 *
 * @param props      Props.
 * @param props.name Icon.
 */
export function ToolIcon( { name }: { readonly name: ToolIconName } ) {
	return (
		<svg
			className={ `merchboard-tool-icon merchboard-tool-icon--${ name }` }
			viewBox="0 0 24 24"
			aria-hidden="true"
			focusable="false"
		>
			{ PATHS[ name ].map( ( path ) => (
				<path key={ path } d={ path } />
			) ) }
		</svg>
	);
}

export interface MoreMenuItem {
	readonly id: string;
	readonly label: string;
	readonly onSelect: () => void;
	readonly disabled?: boolean;
	readonly danger?: boolean;
}

/**
 * "More" (⋯): the rare actions of the bar as a list that opens below the
 * button. Escape or a click outside closes it and returns focus; choosing an
 * action closes it first.
 *
 * @param props       Props.
 * @param props.items The actions, in order.
 */
export function MoreMenu( {
	items,
}: {
	readonly items: readonly MoreMenuItem[];
} ) {
	const [ open, setOpen ] = useState( false );
	const listId = useId();
	const root = useRef< HTMLDivElement >( null );
	const toggle = useRef< HTMLButtonElement >( null );

	useEffect( () => {
		if ( ! open ) {
			return undefined;
		}

		const onKey = ( event: KeyboardEvent ) => {
			if ( event.key === 'Escape' ) {
				setOpen( false );
				toggle.current?.focus();
			}
		};
		const onPointer = ( event: MouseEvent ) => {
			if (
				root.current !== null &&
				event.target instanceof Node &&
				! root.current.contains( event.target )
			) {
				setOpen( false );
			}
		};

		document.addEventListener( 'keydown', onKey );
		document.addEventListener( 'mousedown', onPointer );

		return () => {
			document.removeEventListener( 'keydown', onKey );
			document.removeEventListener( 'mousedown', onPointer );
		};
	}, [ open ] );

	if ( items.length === 0 ) {
		return null;
	}

	return (
		<div className="merchboard-more" ref={ root }>
			<button
				ref={ toggle }
				type="button"
				className="merchboard-icon-button"
				aria-expanded={ open }
				aria-controls={ listId }
				aria-label={ __( 'More actions', 'merchboard' ) }
				title={ __( 'More actions', 'merchboard' ) }
				onClick={ () => setOpen( ! open ) }
			>
				<ToolIcon name="more" />
			</button>
			<ul
				id={ listId }
				className="merchboard-more__list"
				hidden={ ! open }
			>
				{ items.map( ( item ) => (
					<li key={ item.id }>
						<button
							type="button"
							className={
								item.danger === true
									? 'merchboard-more__item merchboard-more__item--danger'
									: 'merchboard-more__item'
							}
							disabled={ item.disabled === true }
							onClick={ () => {
								setOpen( false );
								item.onSelect();
							} }
						>
							{ item.label }
						</button>
					</li>
				) ) }
			</ul>
		</div>
	);
}

/**
 * An icon button with its name as label and tooltip.
 *
 * @param props          Props.
 * @param props.icon     Icon.
 * @param props.label    Name.
 * @param props.onClick  Action.
 * @param props.disabled Whether it is disabled.
 * @param props.danger   Whether it removes something.
 */
export function IconButton( {
	icon,
	label,
	onClick,
	disabled = false,
	danger = false,
}: {
	readonly icon: ToolIconName;
	readonly label: string;
	readonly onClick: () => void;
	readonly disabled?: boolean;
	readonly danger?: boolean;
} ) {
	return (
		<button
			type="button"
			className={
				danger
					? 'merchboard-icon-button merchboard-icon-button--danger'
					: 'merchboard-icon-button'
			}
			aria-label={ label }
			title={ label }
			disabled={ disabled }
			onClick={ onClick }
		>
			<ToolIcon name={ icon } />
		</button>
	);
}

/**
 * The selected element's small toolbar above the canvas: the frequent
 * actions, the same as in "Selected element".
 *
 * @param props          Props.
 * @param props.name     What is selected, e.g. "Text".
 * @param props.children The actions.
 */
export function ObjectToolbar( {
	name,
	children,
}: {
	readonly name: string;
	readonly children: ReactNode;
} ) {
	return (
		<div
			className="merchboard-object-toolbar"
			role="toolbar"
			aria-label={ __( 'Selected element', 'merchboard' ) }
		>
			<span className="merchboard-object-toolbar__name">{ name }</span>
			{ children }
		</div>
	);
}

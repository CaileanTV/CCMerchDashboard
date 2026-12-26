/**
 * The overlay designers' tools (phase 91, ADR-155), built like the product
 * designer's: a rail of icon tabs and one panel at a time beside it. On a
 * phone the rail is a bar at the bottom and the panel a sheet above it,
 * which "Close" folds away. Every panel stays mounted, so its fields keep
 * their state and belong to their form when it is hidden.
 */
import { useId } from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';
import type { KeyboardEvent, ReactNode } from 'react';

import { ToolIcon } from '../sections/designer/EditorChrome';
import type { ToolIconName } from '../sections/designer/EditorChrome';

export interface StudioTab< K extends string > {
	readonly key: K;
	/** The tab's short name under its icon. */
	readonly label: string;
	/** The panel's heading; the label when left out. */
	readonly title?: string;
	readonly icon: ToolIconName;
	readonly content: ReactNode;
}

/**
 * The rail and its panels.
 *
 * @param props          Props.
 * @param props.label    Name of the tab list.
 * @param props.tabs     The tabs, in order.
 * @param props.active   The chosen tab.
 * @param props.open     Whether the panel is open (the phone's sheet).
 * @param props.onSelect Chooses a tab and opens its panel.
 * @param props.onClose  Folds the phone's sheet away.
 */
export function StudioTools< K extends string >( {
	label,
	tabs,
	active,
	open,
	onSelect,
	onClose,
}: {
	readonly label: string;
	readonly tabs: ReadonlyArray< StudioTab< K > >;
	readonly active: K;
	readonly open: boolean;
	readonly onSelect: ( key: K ) => void;
	readonly onClose: () => void;
} ) {
	const id = useId();

	// The arrow keys move between the tabs, as in every tab list.
	const move = (
		event: KeyboardEvent< HTMLButtonElement >,
		index: number
	) => {
		const step =
			{ ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[
				event.key as 'ArrowDown'
			] ?? 0;

		if ( step === 0 || tabs.length === 0 ) {
			return;
		}

		event.preventDefault();
		const next = tabs[ ( index + step + tabs.length ) % tabs.length ];

		if ( next !== undefined ) {
			onSelect( next.key );
			event.currentTarget.ownerDocument
				.getElementById( `${ id }-tab-${ next.key }` )
				?.focus();
		}
	};

	return (
		<div className="merchboard-studio__tools">
			<div
				className="merchboard-studio__rail"
				role="tablist"
				aria-label={ label }
				aria-orientation="vertical"
			>
				{ tabs.map( ( tab, index ) => (
					<button
						key={ tab.key }
						id={ `${ id }-tab-${ tab.key }` }
						type="button"
						role="tab"
						className="merchboard-studio__tab"
						aria-selected={ tab.key === active }
						aria-controls={ `${ id }-panel-${ tab.key }` }
						tabIndex={ tab.key === active ? 0 : -1 }
						onClick={ () => onSelect( tab.key ) }
						onKeyDown={ ( event ) => move( event, index ) }
					>
						<ToolIcon name={ tab.icon } />
						<span className="merchboard-studio__tab-label">
							{ tab.label }
						</span>
					</button>
				) ) }
			</div>
			<div className="merchboard-studio__panel" data-open={ open }>
				{ tabs.map( ( tab ) => (
					<section
						key={ tab.key }
						id={ `${ id }-panel-${ tab.key }` }
						role="tabpanel"
						aria-labelledby={ `${ id }-tab-${ tab.key }` }
						className="merchboard-studio__section"
						hidden={ tab.key !== active }
					>
						<div className="merchboard-studio__panel-head">
							<h2 className="merchboard-studio__panel-title">
								{ tab.title ?? tab.label }
							</h2>
							<button
								type="button"
								className="merchboard-studio__sheet-close"
								onClick={ onClose }
							>
								{ __( 'Close', 'merchboard' ) }
							</button>
						</div>
						{ tab.content }
					</section>
				) ) }
			</div>
		</div>
	);
}

/**
 * The backgrounds the stage can show the overlay on.
 */
export type StageBackground = 'stream' | 'light' | 'transparent';

/**
 * Chooses the stage's background: a dark stream, a light one or the
 * transparent checkerboard OBS sees through.
 *
 * @param props          Props.
 * @param props.value    The chosen background.
 * @param props.onChange Chooses another.
 */
export function StageBackgrounds( {
	value,
	onChange,
}: {
	readonly value: StageBackground;
	readonly onChange: ( value: StageBackground ) => void;
} ) {
	const options: ReadonlyArray< [ StageBackground, string ] > = [
		[ 'stream', __( 'Stream', 'merchboard' ) ],
		[ 'light', _x( 'Light', 'stage background', 'merchboard' ) ],
		[ 'transparent', __( 'Transparent', 'merchboard' ) ],
	];

	return (
		<div
			className="merchboard-studio__segment"
			role="group"
			aria-label={ __( 'Background', 'merchboard' ) }
		>
			{ options.map( ( [ key, text ] ) => (
				<button
					key={ key }
					type="button"
					aria-pressed={ value === key }
					onClick={ () => onChange( key ) }
				>
					{ text }
				</button>
			) ) }
		</div>
	);
}

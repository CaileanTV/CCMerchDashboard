/**
 * The alert designer (alert designer 2.0, ADR-088), built like the product
 * designer since phase 91 (ADR-155): a bar with the frequent actions (undo,
 * play, test alert) and the rare ones under "More", a rail of tools with one
 * panel at a time ("Merch alert" first, "Position" last) and the canvas on a
 * dotted work table. On a phone the tools are a bar at the bottom.
 *
 * Every change is one undo step (a drag is one step) and is saved
 * automatically a moment after the last one (AUTOSAVE_DELAY); invalid
 * values are marked and not saved. Saving changes the overlay's version,
 * so an open OBS source reloads with the new look.
 */
import {
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { KeyboardEvent, ReactNode } from 'react';

import type { ApiError } from '../../../api/client';
import { ApiErrorState } from '../../../components/ApiErrorState';
import { Button } from '../../../components/Button';
import { StudioTools } from '../../../components/StudioTools';
import type {
	StageBackground,
	StudioTab,
} from '../../../components/StudioTools';
import { IconButton, MoreMenu } from '../../designer/EditorChrome';
import { NUMBER_FIELDS, TEMPLATE_MAX_LENGTH } from '../../../types/alerts';
import type {
	AlertFontOption,
	AlertsAudio,
	AlertsImages,
	AlertsOverlayState,
	NumberField,
	OverlayLayout,
	OverlaySettings,
} from '../../../types/alerts';
import { historyKey, useHistory } from '../history';
import { useOverlayApi } from '../overlay-api-context';
import { AlertCanvas } from './AlertCanvas';
import {
	AnimationSection,
	MerchAlertPanel,
	PositionPanel,
	TextSection,
	TtsSection,
} from './AlertPanels';
import type { EditorFields } from './AlertPanels';
import { lookOf, sampleParts } from './look';
import { PanelRail } from './Panel';
import {
	canAddVariation,
	followBox,
	newVariation,
	variationView,
	writeVariation,
} from './variations';
import {
	VariationBanner,
	VariationHeader,
	VariationsSection,
} from './VariationsPanel';

/** Waiting time after the last change before it is saved (ms). */
export const AUTOSAVE_DELAY = 800;

type Errors = Partial< Record< keyof OverlaySettings, string > >;

/**
 * Client-side checks with the server's limits; the server normalizes again.
 *
 * @param values Settings.
 */
export function validateOverlaySettings( values: OverlaySettings ): Errors {
	const errors: Errors = {};

	for ( const [ field, range ] of Object.entries( NUMBER_FIELDS ) ) {
		const value = values[ field as NumberField ];

		if (
			! Number.isInteger( value ) ||
			value < range.min ||
			value > range.max
		) {
			errors[ field as NumberField ] = sprintf(
				/* translators: 1: minimum, 2: maximum. */
				__( 'Enter a whole number from %1$d to %2$d.', 'merchboard' ),
				range.min,
				range.max
			);
		}
	}

	if ( values.template.trim() === '' ) {
		errors.template = __( 'Enter a text for the alert.', 'merchboard' );
	}

	for ( const field of [ 'template', 'secondary_template' ] as const ) {
		if ( values[ field ].length > TEMPLATE_MAX_LENGTH ) {
			errors[ field ] = sprintf(
				/* translators: %d: maximum number of characters. */
				__( 'Use at most %d characters.', 'merchboard' ),
				TEMPLATE_MAX_LENGTH
			);
		}
	}

	return errors;
}

type SaveStatus = 'idle' | 'pending' | 'saving' | 'saved' | 'invalid' | 'error';

function statusText( status: SaveStatus ): string {
	switch ( status ) {
		case 'pending':
		case 'saving':
			return __( 'Saving…', 'merchboard' );
		case 'saved':
			return __( 'All changes are saved.', 'merchboard' );
		case 'invalid':
			return __( 'Not saved: correct the marked fields.', 'merchboard' );
		case 'error':
			return __(
				'Not saved. Change a field to try again.',
				'merchboard'
			);
		default:
			return __( 'Changes are saved automatically.', 'merchboard' );
	}
}

interface Document {
	readonly settings: OverlaySettings;
	readonly layout: OverlayLayout;
}

/** Drawers of the top bar. */
type Drawer = 'source' | 'designs' | 'help' | null;

/** The tools of the rail. */
type Tool = 'merch' | 'variations' | 'tts' | 'text' | 'animation' | 'position';

interface Props {
	readonly settings: OverlaySettings;
	readonly layout: OverlayLayout;
	readonly fonts: readonly AlertFontOption[];
	readonly fontApproved: boolean;
	readonly images: AlertsImages | null;
	/** Whether an administrator switched the read-out on (ADR-089). */
	readonly ttsAvailable?: boolean;
	/** The sounds (the library and the categories); null when not available. */
	readonly audio: AlertsAudio | null;
	/** The default sound's URL, for the preview ('' for none). */
	readonly sound: string;
	/** The sound controls (null when sounds are not available). */
	readonly sounds: ReactNode;
	/** The browser source's card (null for a standard overlay). */
	readonly browserSource: ReactNode;
	/** The saved designs' card (null outside the creator's page). */
	readonly designs: ReactNode;
	/** Cards above the editor (the global overlay's switch and replay). */
	readonly controls?: ReactNode;
	readonly onSaved: ( state: AlertsOverlayState ) => void;
	readonly notify: ( message: string ) => void;
}

/**
 * The editor.
 *
 * @param props               Props.
 * @param props.settings      The saved settings.
 * @param props.layout        The saved layout.
 * @param props.fonts         The approved fonts.
 * @param props.fontApproved  Whether the saved font is still approved.
 * @param props.images        Images a text can be filled with.
 * @param props.audio         The sounds.
 * @param props.ttsAvailable  Whether the read-out is switched on.
 * @param props.sound         The default sound's URL.
 * @param props.sounds        The sound controls.
 * @param props.browserSource The browser source's card.
 * @param props.designs       The saved designs' card.
 * @param props.controls      Cards above the editor.
 * @param props.onSaved       Called with the answer after saving.
 * @param props.notify        Shows a short message.
 */
export function AlertEditor( {
	settings,
	layout,
	fonts,
	fontApproved,
	images,
	audio,
	ttsAvailable = false,
	sound,
	sounds,
	browserSource,
	designs,
	controls,
	onSaved,
	notify,
}: Props ) {
	const api = useOverlayApi();
	const doc = useHistory< Document >( { settings, layout } );
	const overlayValues = doc.value.settings;
	// The variation being edited (ADR-088); '' for the default.
	const [ editing, setEditing ] = useState( '' );
	const variation = overlayValues.variations.find(
		( item ) => item.id === editing
	);
	const view =
		variation === undefined
			? { settings: overlayValues, layout: doc.value.layout }
			: variationView( overlayValues, doc.value.layout, variation );
	const values = view.settings;
	// An undone variation is no longer edited (30.15 review).
	const editingId = variation === undefined ? '' : editing;

	useEffect( () => {
		if ( editing !== '' && variation === undefined ) {
			setEditing( '' );
		}
	}, [ editing, variation ] );
	const [ status, setStatus ] = useState< SaveStatus >( 'idle' );
	const [ errors, setErrors ] = useState< Errors >( {} );
	const [ saveError, setSaveError ] = useState< ApiError | null >( null );
	const [ drawer, setDrawer ] = useState< Drawer >( null );
	const [ testing, setTesting ] = useState( false );
	const [ playRequest, setPlayRequest ] = useState( 0 );
	const [ playing, setPlaying ] = useState( false );
	const [ tool, setTool ] = useState< Tool >( 'merch' );
	// The phone's sheet; on a big screen the panel is always shown.
	const [ sheet, setSheet ] = useState( false );
	const [ background, setBackground ] =
		useState< StageBackground >( 'stream' );
	const saved = useRef( JSON.stringify( { settings, layout } ) );
	const latest = useRef( doc.value );
	const saving = useRef( false );
	const timer = useRef< number | null >( null );
	const saveRef = useRef< () => Promise< void > >( async () => undefined );

	latest.current = doc.value;

	// A change as shown, written to the default or the edited variation; free
	// elements elsewhere move with the alert box.
	const apply = (
		nextSettings: OverlaySettings,
		nextLayout: OverlayLayout
	): Document => {
		const written =
			variation === undefined
				? { settings: nextSettings, layout: nextLayout }
				: writeVariation(
						overlayValues,
						doc.value.layout,
						variation,
						nextSettings,
						nextLayout
					);

		return followBox(
			written.settings,
			written.layout,
			nextSettings.widget.x - values.widget.x,
			nextSettings.widget.y - values.widget.y,
			editingId
		);
	};

	const fields: EditorFields = {
		values,
		layout: view.layout,
		set: ( change ) =>
			doc.set( apply( { ...values, ...change }, view.layout ) ),
		setBoth: ( nextSettings, nextLayout ) =>
			doc.set( apply( nextSettings, nextLayout ) ),
	};

	const setVariations = ( variations: OverlaySettings[ 'variations' ] ) =>
		doc.set( ( current ) => ( {
			...current,
			settings: { ...current.settings, variations },
		} ) );

	const schedule = useCallback( ( delay: number ) => {
		if ( timer.current !== null ) {
			window.clearTimeout( timer.current );
		}

		timer.current = window.setTimeout( () => {
			timer.current = null;
			void saveRef.current();
		}, delay );
	}, [] );

	saveRef.current = async () => {
		const current = latest.current;
		const key = JSON.stringify( current );

		if ( key === saved.current ) {
			// Nothing to save after all (e.g. a layout converted on opening, ADR-109).
			setStatus( ( shown ) => ( shown === 'pending' ? 'idle' : shown ) );
			return;
		}

		const clientErrors = validateOverlaySettings( current.settings );
		setErrors( clientErrors );

		if ( Object.keys( clientErrors ).length > 0 ) {
			setStatus( 'invalid' );
			return;
		}

		if ( saving.current ) {
			schedule( AUTOSAVE_DELAY );
			return;
		}

		// A font that is no longer approved is kept until another is picked;
		// whether sounds play is the sound controls' own.
		const unavailable =
			current.settings.font_family !== 'inherit' &&
			! fonts.some(
				( font ) => font.family === current.settings.font_family
			);
		const {
			font_family: fontFamily,
			audio_enabled: audioEnabled,
			...rest
		} = current.settings;

		void audioEnabled;
		saving.current = true;
		setStatus( 'saving' );
		setSaveError( null );
		const result = await api.update( {
			...rest,
			...( unavailable ? {} : { font_family: fontFamily } ),
			layout: current.layout,
		} );
		saving.current = false;

		if ( ! result.ok ) {
			setSaveError( result.error );
			setStatus( 'error' );
			return;
		}

		saved.current = key;

		// The server's values (normalized) when nothing changed meanwhile.
		if (
			result.data.overlay !== null &&
			JSON.stringify( latest.current ) === key
		) {
			const normalized = {
				settings: result.data.overlay.settings,
				layout: result.data.overlay.layout,
			};
			saved.current = JSON.stringify( normalized );
			doc.live( normalized );
		}

		onSaved( result.data );
		setStatus( 'saved' );
	};

	useEffect( () => {
		if ( JSON.stringify( doc.value ) !== saved.current ) {
			setStatus( 'pending' );
			schedule( AUTOSAVE_DELAY );
		}
	}, [ doc.value, schedule ] );

	// Leaving the section saves a change that still waits.
	useEffect(
		() => () => {
			if ( timer.current !== null ) {
				window.clearTimeout( timer.current );
				void saveRef.current();
			}
		},
		[]
	);

	const test = async () => {
		setTesting( true );
		const result = await api.sendTest( editingId );
		setTesting( false );
		notify(
			result.ok
				? __(
						'Test alert sent. It appears in your open overlay within a few seconds.',
						'merchboard'
					)
				: __( 'The test alert could not be sent.', 'merchboard' )
		);
	};

	// Ctrl+Z and Ctrl+Y (or Ctrl+Shift+Z) outside text fields.
	const keys = ( event: KeyboardEvent< HTMLDivElement > ) => {
		const action = historyKey( event );

		if (
			action === null ||
			( event.target as HTMLElement ).matches( 'input, textarea, select' )
		) {
			return;
		}

		event.preventDefault();

		if ( action === 'undo' ) {
			doc.undo();
		} else {
			doc.redo();
		}
	};

	const look = useMemo(
		() => lookOf( values, view.layout, images ),
		[ values, view.layout, images ]
	);
	const sample = useMemo(
		() => ( {
			parts: sampleParts(
				values.template,
				values.number_format,
				values.max_name_length
			),
			secondaryParts: sampleParts(
				values.secondary_template,
				values.number_format,
				values.max_name_length
			),
		} ),
		[
			values.template,
			values.secondary_template,
			values.number_format,
			values.max_name_length,
		]
	);

	const choose = ( next: Tool ) => {
		setTool( next );
		setSheet( true );
	};

	const moreItems = [
		{
			id: 'help',
			label: __( 'Help', 'merchboard' ),
			onSelect: () => setDrawer( 'help' ),
		},
		...( browserSource === null
			? []
			: [
					{
						id: 'source',
						label: __( 'Browser source', 'merchboard' ),
						onSelect: () => setDrawer( 'source' ),
					},
				] ),
		...( designs === null
			? []
			: [
					{
						id: 'designs',
						label: __( 'Designs', 'merchboard' ),
						onSelect: () => setDrawer( 'designs' ),
					},
				] ),
	];

	const drawerTitle = {
		help: __( 'Help', 'merchboard' ),
		source: __( 'Browser source', 'merchboard' ),
		designs: __( 'Designs', 'merchboard' ),
	};

	const tabs: ReadonlyArray< StudioTab< Tool > > = [
		{
			key: 'merch',
			label: __( 'Merch alert', 'merchboard' ),
			icon: 'product',
			content: (
				<MerchAlertPanel
					fields={ fields }
					sounds={ variation === undefined ? sounds : null }
					isDefault={ variation === undefined }
				/>
			),
		},
		{
			key: 'variations',
			label: __( 'Variations', 'merchboard' ),
			icon: 'variations',
			content:
				variation === undefined ? (
					<VariationsSection
						variations={ overlayValues.variations }
						canAdd={ canAddVariation( overlayValues ) }
						onAdd={ () => {
							const added = newVariation(
								overlayValues,
								doc.value.layout,
								sprintf(
									/* translators: %d: number of the variation. */
									__( 'Variation %d', 'merchboard' ),
									overlayValues.variations.length + 1
								)
							);
							setVariations( [
								...overlayValues.variations,
								added,
							] );
							setEditing( added.id );
						} }
						onEdit={ setEditing }
						onChange={ setVariations }
					/>
				) : (
					<VariationHeader
						variation={ variation }
						audio={ audio }
						categories={ audio?.categories ?? [] }
						onChange={ ( next ) =>
							setVariations(
								overlayValues.variations.map( ( item ) =>
									item.id === next.id ? next : item
								)
							)
						}
					/>
				),
		},
		{
			key: 'tts',
			label: __( 'Read-out', 'merchboard' ),
			title: __( 'Read-out (TTS)', 'merchboard' ),
			icon: 'voice',
			content: (
				<TtsSection fields={ fields } available={ ttsAvailable } />
			),
		},
		{
			key: 'text',
			label: __( 'Text', 'merchboard' ),
			icon: 'text',
			content: (
				<TextSection
					fields={ fields }
					fonts={ fonts }
					fontApproved={ fontApproved }
				/>
			),
		},
		{
			key: 'animation',
			label: __( 'Animation', 'merchboard' ),
			icon: 'animation',
			content: (
				<AnimationSection
					fields={ fields }
					images={ images }
					onSaved={ onSaved }
					notify={ notify }
					onPlay={ () => setPlayRequest( ( count ) => count + 1 ) }
				/>
			),
		},
		{
			key: 'position',
			label: __( 'Position', 'merchboard' ),
			title: __( 'Position, size and style', 'merchboard' ),
			icon: 'position',
			content: <PositionPanel fields={ fields } />,
		},
	];

	return (
		// eslint-disable-next-line jsx-a11y/no-static-element-interactions -- Undo and redo for the whole editor; every control has its own keys.
		<div
			className="merchboard-alert-editor merchboard-studio"
			onKeyDown={ keys }
		>
			{ controls }
			<div className="merchboard-studio__bar">
				<h2 className="merchboard-studio__title">
					{ __( 'Alert designer', 'merchboard' ) }
				</h2>
				<p
					className={ `merchboard-studio__status is-${ status }` }
					role="status"
					aria-live="polite"
				>
					{ statusText( status ) }
				</p>
				<div className="merchboard-studio__bar-group">
					<IconButton
						icon="undo"
						label={ __( 'Undo', 'merchboard' ) }
						onClick={ doc.undo }
						disabled={ ! doc.canUndo }
					/>
					<IconButton
						icon="redo"
						label={ __( 'Redo', 'merchboard' ) }
						onClick={ doc.redo }
						disabled={ ! doc.canRedo }
					/>
					<MoreMenu items={ moreItems } />
				</div>
				<div className="merchboard-studio__bar-group merchboard-studio__bar-group--main">
					<Button
						variant="secondary"
						size="sm"
						disabled={ playing }
						onClick={ () =>
							setPlayRequest( ( count ) => count + 1 )
						}
					>
						{ __( 'Play', 'merchboard' ) }
					</Button>
					<Button
						size="sm"
						isBusy={ testing }
						onClick={ () => void test() }
					>
						{ __( 'Test alert', 'merchboard' ) }
					</Button>
				</div>
			</div>
			{ drawer !== null && (
				<div
					className="merchboard-studio__drawer"
					role="region"
					aria-label={ drawerTitle[ drawer ] }
				>
					<div className="merchboard-studio__panel-head">
						<h2 className="merchboard-studio__panel-title">
							{ drawerTitle[ drawer ] }
						</h2>
						<button
							type="button"
							className="merchboard-studio__drawer-close"
							onClick={ () => setDrawer( null ) }
						>
							{ __( 'Close', 'merchboard' ) }
						</button>
					</div>
					{ drawer === 'help' && (
						<div className="merchboard-alert-editor__help">
							<p>
								{ __(
									'Design the alert on the canvas: drag it to place it and its corners to size it; in the layout Free, drag the image and the texts one by one. Change what it shows and how with the tools beside it. Everything is saved automatically, and your open overlay reloads with the new look.',
									'merchboard'
								) }
							</p>
							<p>
								{ __(
									'Play shows the alert here with its animations; Test alert sends one to your overlay in OBS.',
									'merchboard'
								) }
							</p>
						</div>
					) }
					{ drawer === 'source' && browserSource }
					{ drawer === 'designs' && designs }
				</div>
			) }
			{ saveError !== null && <ApiErrorState error={ saveError } /> }
			{ Object.keys( errors ).length > 0 && (
				<ul className="merchboard-alert-editor__errors" role="alert">
					{ Object.values( errors ).map( ( message ) => (
						<li key={ message }>{ message }</li>
					) ) }
				</ul>
			) }
			<div className="merchboard-studio__body">
				<PanelRail.Provider value>
					<StudioTools
						label={ __( 'Alert settings', 'merchboard' ) }
						tabs={ tabs }
						active={ tool }
						open={ sheet }
						onSelect={ choose }
						onClose={ () => setSheet( false ) }
					/>
				</PanelRail.Provider>
				<section
					className="merchboard-studio__stage"
					aria-label={ __( 'Canvas', 'merchboard' ) }
				>
					{ variation !== undefined && (
						<VariationBanner
							variation={ variation }
							onBack={ () => setEditing( '' ) }
						/>
					) }
					<AlertCanvas
						settings={ values }
						layout={ view.layout }
						look={ look }
						sample={ sample }
						sound={ sound }
						onBegin={ doc.checkpoint }
						onLive={ ( nextSettings, nextLayout ) =>
							doc.live( apply( nextSettings, nextLayout ) )
						}
						onEnd={ doc.settle }
						onChange={ ( nextSettings, nextLayout ) =>
							doc.set( apply( nextSettings, nextLayout ) )
						}
						playRequest={ playRequest }
						onPlaying={ setPlaying }
						background={ background }
						onBackground={ setBackground }
						lookKey={ editingId }
						onConvert={ ( next ) => {
							const converted = apply(
								next.settings,
								next.layout
							);

							// It follows the drawing (ADR-109): part of the current step, and
							// on its own it is saved with the creator's next change.
							if (
								JSON.stringify( doc.value ) === saved.current
							) {
								saved.current = JSON.stringify( converted );
							}

							doc.live( converted );
						} }
					/>
				</section>
			</div>
		</div>
	);
}

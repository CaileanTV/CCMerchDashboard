/**
 * Sends a saved draft for approval (phase 30, step 30.9, ADR-080 pkt. 5):
 * the browser renders one transparent PNG print file per used side (a JPEG
 * on white on a flat side) in the side's print size and one JPEG mockup per
 * used side and chosen colour in
 * the template's size, sends them one by one (each request stays small) and
 * then submits. The server checks the exact sizes and that the files belong
 * to the saved draft. An embroidered side sends a close-up per colour too
 * (ADR-085).
 */
import {
	copySubmissionFile,
	submitDesign,
	uploadSubmissionFile,
} from '../../api/designer';
import type {
	DesignerBase,
	DesignerModel,
	DesignerModelScene,
	DesignerPreview,
	DesignerProduct,
	DesignerView,
} from '../../api/designer';
import {
	backgroundOf,
	coversSizes,
	objectsOf,
	onColor,
	effectiveParts,
	partDoc,
	partOf,
	SHARED,
	usedSides,
} from './design-model';
import type { DesignDocument } from './design-model';
import {
	closeBox,
	composeMockup,
	composeScene,
	flatJpegOf,
	pngOf,
} from './mockup';
import type { AssetLookup, ClipartPictures } from './clipart-objects';
import { ruledObjects } from './clipart-objects';
import { withDpi } from './dpi';
import { adjustOf, frameOf } from './model-frames';
import { colorLayersOf, layersOf } from './side-layers';
import { clipartThreads, threadCanvas, threadSide } from './threads';

export interface SubmissionInput {
	readonly product: number;
	readonly base: DesignerBase;
	/** The saved design and colours (the draft the files belong to). */
	readonly design: DesignDocument;
	readonly colors: readonly string[];
	/** The saved sizes. */
	readonly sizes: readonly string[];
	/** A file as a `data:` URL (template layers and images), or null. */
	readonly image: ( id: number ) => Promise< string | null >;
	/** Resolves when the design's fonts are ready to draw. */
	readonly fonts: () => Promise< void >;
	/**
	 * The cliparts with a definition (ADR-121): their rules and pictures.
	 * Without, every image is drawn as its file.
	 */
	readonly cliparts?: {
		readonly lookup: AssetLookup;
		readonly pictures: ClipartPictures;
	};
}

export type SubmissionResult =
	| { readonly ok: true; readonly product: DesignerProduct }
	| { readonly ok: false; readonly reason: string };

export type UploadResult =
	{ readonly ok: true } | { readonly ok: false; readonly reason: string };

/**
 * The number of files a design sends.
 *
 * @param design The design.
 * @param colors The chosen colours.
 * @param views  The sides of the base product.
 * @param sizes  The chosen sizes: a model with a scene sends its own image (step 85.5).
 */
export function submissionSize(
	design: DesignDocument,
	colors: readonly string[],
	views: readonly DesignerView[],
	sizes: readonly string[] = []
): number {
	// Every design the colours use sends its own files (ADR-096); a side of some colours only has their images (ADR-115).
	return effectiveParts( design, colors ).reduce( ( sum, part ) => {
		const sides = usedSides( partDoc( design, part.id ) );
		const images = ( key: string ) =>
			part.colors.filter( ( color ) =>
				onColor( views, [ key ], color ).includes( key )
			).length;
		const closeUps = views
			.filter(
				( view ) => sides.includes( view.key ) && hasStitches( view )
			)
			.reduce( ( total, view ) => total + images( view.key ), 0 );
		const models = views
			.filter( ( view ) => sides.includes( view.key ) )
			.reduce(
				( total, view ) =>
					total +
					images( view.key ) * sceneModels( view, sizes ).length,
				0
			);

		return (
			sum +
			sides.reduce( ( total, key ) => total + 1 + images( key ), 0 ) +
			closeUps +
			models
		);
	}, 0 );
}

/**
 * Whether a side's images show stitches. A PSD scene draws its own product.
 *
 * @param view The side.
 */
export function hasStitches( view: DesignerView ): boolean {
	return view.embroidery?.stitched === true && view.scene === null;
}

/**
 * The chosen models of a model side that have a scene (step 85.5, ADR-149),
 * in the base product's order: each gets its own image, and the first one's
 * is the side's mockup.
 *
 * @param view  The side.
 * @param sizes The chosen sizes.
 */
export function sceneModels(
	view: DesignerView,
	sizes: readonly string[]
): DesignerModel[] {
	return ( view.models ?? [] ).filter(
		( model ) =>
			sizes.includes( model.size ) && ( model.scenes?.length ?? 0 ) > 0
	);
}

/**
 * A model's scene drawn from the model's part of the side's print, as the
 * server crops its print file (ModelFrames); null when it cannot be drawn.
 *
 * @param input The draft with one design as its document.
 * @param view  The model side.
 * @param print The side's print file.
 * @param model The model.
 * @param scene One of its scenes.
 */
async function modelScene(
	input: SubmissionInput,
	view: DesignerView,
	print: HTMLCanvasElement,
	model: DesignerModel,
	scene: DesignerModelScene
): Promise< Blob | null > {
	const frame = frameOf(
		model,
		adjustOf( input.design, view.key, model.size )
	);
	const width = Math.max( 1, Math.round( frame.width * print.width ) );
	const height = Math.max( 1, Math.round( frame.height * print.height ) );
	const crop = document.createElement( 'canvas' );
	const context = crop.getContext( '2d' );

	crop.width = width;
	crop.height = height;

	if ( context === null ) {
		return null;
	}

	context.drawImage(
		print,
		Math.round( frame.x * print.width ),
		Math.round( frame.y * print.height ),
		width,
		height,
		0,
		0,
		width,
		height
	);

	const atlas = await input.image( scene.asset );

	return atlas === null ? null : composeScene( scene, atlas, crop, true );
}

/**
 * The key a side's close-ups are stored under, among the mockups.
 *
 * @param side The side.
 */
function closeKey( side: string ): string {
	return `_close-${ side }`;
}

/**
 * Renders and sends the files, then submits.
 *
 * @param input    The draft.
 * @param progress Called after each file with the files sent and their total.
 */
export async function submitWithFiles(
	input: SubmissionInput,
	progress: ( done: number, total: number ) => void
): Promise< SubmissionResult > {
	const uploaded = await uploadFiles( input, progress );

	if ( ! uploaded.ok ) {
		return uploaded;
	}

	const submitted = await submitDesign( input.product );

	return submitted.ok
		? { ok: true, product: submitted.data }
		: { ok: false, reason: submitted.error.reason ?? 'submit' };
}

/**
 * A side's print file, or null when an image cannot be read.
 *
 * @param input The draft.
 * @param view  The side.
 */
async function printOf(
	input: SubmissionInput,
	view: DesignerView
): Promise< HTMLCanvasElement | null > {
	const { renderPrintFile } = await import( './fabric-stage' );
	const kit = input.cliparts;
	const embroidered = view.embroidery !== null;
	// As the server stores it, whatever edit made it (ADR-121).
	const objects =
		kit === undefined
			? objectsOf( input.design, view.key )
			: ruledObjects(
					objectsOf( input.design, view.key ),
					kit.lookup,
					view.printWidth,
					view.printHeight,
					embroidered
				);

	if (
		kit !== undefined &&
		! ( await kit.pictures.ready( objects, kit.lookup ) )
	) {
		return null;
	}

	const images = new Map< number, string >();

	for ( const object of objects ) {
		if ( object.type === 'image' && ! images.has( object.asset ) ) {
			const url = await input.image( object.asset );

			if ( url === null ) {
				return null;
			}

			images.set( object.asset, url );
		}
	}

	const pack = view.embroidery;
	const threaded =
		pack === null
			? null
			: await threadSide(
					objects,
					images,
					input.design.threads?.[ view.key ] ?? {},
					pack,
					kit === undefined
						? undefined
						: ( object ) =>
								kit.pictures.pixels(
									object,
									kit.lookup,
									true,
									pack.threads
								)
				);
	const print = await renderPrintFile(
		threaded?.objects ?? objects,
		threaded?.images ?? images,
		view.printWidth,
		view.printHeight,
		// An embroidered side has no background (ADR-095).
		view.embroidery === null
			? backgroundOf( input.design, view.key )
			: null,
		kit === undefined
			? null
			: kit.pictures.resolver(
					kit.lookup,
					embroidered,
					pack?.threads ?? null
				)
	);

	if ( print === null ) {
		return null;
	}

	if ( threaded !== null ) {
		threadCanvas( print, threaded.plan );
	}

	return print;
}

/**
 * A file as a `data:` URL: the dashboard's CSP takes no other.
 *
 * @param file The file.
 */
function dataUrl( file: Blob ): Promise< string | null > {
	return new Promise( ( resolve ) => {
		const reader = new FileReader();

		reader.onload = () =>
			resolve( typeof reader.result === 'string' ? reader.result : null );
		reader.onerror = () => resolve( null );
		reader.readAsDataURL( file );
	} );
}

/**
 * The images of a stitched side in a colour, as `data:` URLs: the product,
 * and the design close up. Null when one cannot be drawn.
 *
 * @param input    The design as it stands.
 * @param view     The side.
 * @param print    Its print file.
 * @param colorKey The colour.
 */
async function stitchedImages(
	input: SubmissionInput,
	view: DesignerView,
	print: HTMLCanvasElement,
	colorKey: string
): Promise< DesignerPreview[ 'images' ] | null > {
	const color = input.base.colors.find(
		( candidate ) => candidate.key === colorKey
	);
	const layers = await layersOf( input.image, view );
	const own =
		layers === null
			? null
			: await colorLayersOf( input.image, view, layers, colorKey );

	if ( color === undefined || own === null ) {
		return null;
	}

	const whole = await composeMockup( view, own, color.hex, print );
	const box = closeBox( view, print );
	const close =
		box === null
			? null
			: await composeMockup( view, own, color.hex, print, box );
	const url = whole === null ? null : await dataUrl( whole );
	const closeUrl = close === null ? null : await dataUrl( close );

	if ( url === null ) {
		return null;
	}

	return [
		{ side: view.key, color: colorKey, url },
		...( closeUrl === null
			? []
			: [
					{
						side: closeKey( view.key ),
						color: colorKey,
						url: closeUrl,
					},
				] ),
	];
}

/**
 * The mockups a creator can see while designing: drawn here from the side's
 * PSD scene or its stitches, so nothing is sent. Null when one cannot be drawn.
 *
 * @param whole The design as it stands; the first colour's design is shown.
 */
export async function sceneImages(
	whole: SubmissionInput,
	model?: string
): Promise< DesignerPreview[ 'images' ] | null > {
	// The first colour's design (ADR-096).
	const input = {
		...whole,
		design: partDoc(
			whole.design,
			partOf( whole.design, whole.colors[ 0 ] ?? '' )
		),
	};
	const sides = usedSides( input.design );
	const shown: { side: string; color: string; url: string }[] = [];

	await input.fonts();

	for ( const view of input.base.views ) {
		const first = input.colors[ 0 ];
		const models = sceneModels( view, input.sizes );

		// Step 85.5: every scene of the chosen model (the first without).
		if ( sides.includes( view.key ) && models.length > 0 ) {
			const chosen =
				models.find( ( item ) => item.size === model ) ?? models[ 0 ];
			const print = await printOf( input, view );

			for ( const scene of chosen?.scenes ?? [] ) {
				const drawn =
					print === null || chosen === undefined
						? null
						: await modelScene( input, view, print, chosen, scene );
				const url = drawn === null ? null : await dataUrl( drawn );

				if ( url === null ) {
					return null;
				}

				shown.push( { side: view.key, color: first ?? '', url } );
			}

			continue;
		}

		if ( sides.includes( view.key ) && hasStitches( view ) ) {
			const print = await printOf( input, view );
			const images =
				print === null || first === undefined
					? null
					: await stitchedImages( input, view, print, first );

			if ( images === null ) {
				return null;
			}

			shown.push( ...images );
			continue;
		}

		if ( view.scene?.preview !== true || ! sides.includes( view.key ) ) {
			continue;
		}

		const atlas = await input.image( view.scene.asset );
		const print = await printOf( input, view );
		const mockup =
			atlas === null || print === null
				? null
				: await composeScene( view.scene, atlas, print );
		const url = mockup === null ? null : await dataUrl( mockup );

		if ( url === null ) {
			return null;
		}

		shown.push( { side: view.key, color: input.colors[ 0 ] ?? '', url } );
	}

	return shown;
}

/**
 * Whether the cliparts of an embroidered side alone need more threads than
 * it may have (ADR-121): such a design cannot be sent.
 *
 * @param input The draft.
 * @param parts Its designs.
 */
async function clipartsNeedTooMany(
	input: SubmissionInput,
	parts: ReturnType< typeof effectiveParts >
): Promise< boolean > {
	const kit = input.cliparts;

	if ( kit === undefined ) {
		return false;
	}

	for ( const part of parts ) {
		const doc = partDoc( input.design, part.id );

		for ( const key of usedSides( doc ) ) {
			const view = input.base.views.find(
				( candidate ) => candidate.key === key
			);
			const pack = view?.embroidery ?? null;

			if ( view === undefined || pack === null ) {
				continue;
			}

			const objects = ruledObjects(
				objectsOf( doc, key ),
				kit.lookup,
				view.printWidth,
				view.printHeight,
				true
			);

			await kit.pictures.ready( objects, kit.lookup );

			if (
				clipartThreads(
					objects,
					( object ) =>
						kit.pictures.pixels(
							object,
							kit.lookup,
							true,
							pack.threads
						),
					pack
				).length > pack.max
			) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Renders and sends the files of the draft, for a submission or a preview.
 *
 * @param input    The draft.
 * @param progress Called after each file with the files sent and their total.
 */
export async function uploadFiles(
	input: SubmissionInput,
	progress: ( done: number, total: number ) => void
): Promise< UploadResult > {
	// Each design the colours use, with its colours (ADR-096).
	const parts = effectiveParts( input.design, input.colors );

	if ( parts.length === 0 ) {
		return { ok: false, reason: 'design_empty' };
	}

	for ( const part of parts ) {
		const doc = partDoc( input.design, part.id );

		if ( usedSides( doc ).length === 0 ) {
			return { ok: false, reason: 'design_empty' };
		}

		if (
			! coversSizes( input.base.views, doc, input.sizes, part.colors )
		) {
			return { ok: false, reason: 'design_sizes' };
		}
	}

	if ( await clipartsNeedTooMany( input, parts ) ) {
		return { ok: false, reason: 'clipart_threads' };
	}

	const total = submissionSize(
		input.design,
		input.colors,
		input.base.views,
		input.sizes
	);
	let done = 0;

	await input.fonts();

	for ( const part of parts ) {
		const result = await uploadPart(
			{
				...input,
				design: partDoc( input.design, part.id ),
				colors: part.colors,
			},
			part.id,
			() => progress( ++done, total )
		);

		if ( ! result.ok ) {
			return result;
		}
	}

	return { ok: true };
}

/**
 * Renders and sends the files of one design: its print files and the
 * mockups of its colours.
 *
 * @param input The draft with one design as its document and that design's colours.
 * @param id    The design's id; SHARED for the shared design.
 * @param tick  Called after each file.
 */
async function uploadPart(
	input: SubmissionInput,
	id: string,
	tick: () => void
): Promise< UploadResult > {
	const sides = usedSides( input.design );

	for ( const key of sides ) {
		const view = input.base.views.find(
			( candidate ) => candidate.key === key
		);

		if ( view === undefined ) {
			return { ok: false, reason: 'design_stale' };
		}

		const print = await printOf( input, view );

		if ( print === null ) {
			return { ok: false, reason: 'render' };
		}

		const layers = await layersOf( input.image, view );

		if ( layers === null ) {
			return { ok: false, reason: 'render' };
		}

		const encoded = await ( view.flat
			? flatJpegOf( print )
			: pngOf( print ) );

		if ( encoded === null ) {
			return { ok: false, reason: 'render' };
		}

		// The side's dpi in the file, so it prints and opens at its real size.
		const file = await withDpi( encoded, view.dpi );

		const sent = await uploadSubmissionFile(
			input.product,
			id === SHARED ? `print:${ key }` : `print:${ key }:${ id }`,
			file,
			`print-${ key }.${ view.flat ? 'jpg' : 'png' }`
		);

		if ( ! sent.ok ) {
			return { ok: false, reason: sent.error.reason ?? 'upload' };
		}

		tick();

		// A PSD scene draws the product as it is: the same mockup for each colour.
		// Step 85.5: on a model side with scenes, the first chosen model's front scene.
		const models = sceneModels( view, input.sizes );
		const main = models[ 0 ];
		const mainScene = main?.scenes?.[ 0 ];
		const sceneUrl =
			view.scene === null ? null : await input.image( view.scene.asset );
		let sceneMockup: Blob | null = null;

		if ( main !== undefined && mainScene !== undefined ) {
			sceneMockup = await modelScene(
				input,
				view,
				print,
				main,
				mainScene
			);
		} else if ( view.scene !== null && sceneUrl !== null ) {
			sceneMockup = await composeScene(
				view.scene,
				sceneUrl,
				print,
				true
			);
		}

		if (
			( view.scene !== null || mainScene !== undefined ) &&
			sceneMockup === null
		) {
			return { ok: false, reason: 'render' };
		}

		const modelSent = await uploadModels(
			input,
			view,
			print,
			models,
			tick
		);

		if ( ! modelSent.ok ) {
			return modelSent;
		}

		// Phase 78: colours that look the same here (a frame's glazes) are drawn and sent once.
		const drawn = new Map< string, string >();

		// A side of some colours only has images of those (ADR-115).
		for ( const colorKey of input.colors.filter(
			( own ) => view.colors.length === 0 || view.colors.includes( own )
		) ) {
			const color = input.base.colors.find(
				( candidate ) => candidate.key === colorKey
			);
			const look = `${ color?.hex ?? colorKey }|${
				view.backgrounds[ colorKey ] ?? ''
			}`;
			const alike = hasStitches( view ) ? undefined : drawn.get( look );

			if ( alike !== undefined ) {
				const copied = await copySubmissionFile(
					input.product,
					`mockup:${ key }:${ colorKey }`,
					`mockup:${ key }:${ alike }`
				);

				if ( ! copied.ok ) {
					return {
						ok: false,
						reason: copied.error.reason ?? 'upload',
					};
				}

				tick();
				continue;
			}

			drawn.set( look, colorKey );
			const colorLayers = await colorLayersOf(
				input.image,
				view,
				layers,
				colorKey
			);
			// Without background (PNG) when the side has an outline or the PSD a transparent
			// background (ADR-114); sides without one stay JPEG on white.
			const transparent = sceneMockup === null;
			const mockup =
				sceneMockup ??
				( color === undefined || colorLayers === null
					? null
					: await composeMockup(
							view,
							colorLayers,
							color.hex,
							print,
							null,
							transparent
						) );

			if ( mockup === null ) {
				return { ok: false, reason: 'render' };
			}

			const result = await uploadSubmissionFile(
				input.product,
				`mockup:${ key }:${ colorKey }`,
				mockup,
				`mockup-${ key }.${ mockup.type === 'image/png' ? 'png' : 'jpg' }`
			);

			if ( ! result.ok ) {
				return { ok: false, reason: result.error.reason ?? 'upload' };
			}

			tick();

			if ( ! hasStitches( view ) ) {
				continue;
			}

			// Nothing on the print shows no close-up; the design is still sent.
			const box = closeBox( view, print );
			const close =
				box === null || color === undefined || colorLayers === null
					? null
					: await composeMockup(
							view,
							colorLayers,
							color.hex,
							print,
							box
						);

			if ( close !== null ) {
				const closeResult = await uploadSubmissionFile(
					input.product,
					`mockup:${ closeKey( key ) }:${ colorKey }`,
					close,
					`close-${ key }.jpg`
				);

				if ( ! closeResult.ok ) {
					return {
						ok: false,
						reason: closeResult.error.reason ?? 'upload',
					};
				}
			}

			tick();
		}
	}

	return { ok: true };
}

/**
 * Sends each chosen model's own image (step 85.5, ADR-149): its front scene
 * drawn from its part of the print, the image of its variations in the shop.
 * The same image for each colour of the side.
 *
 * @param input  The draft with one design as its document and that design's colours.
 * @param view   The model side.
 * @param print  The side's print file.
 * @param models The chosen models with a scene.
 * @param tick   Called after each file.
 */
async function uploadModels(
	input: SubmissionInput,
	view: DesignerView,
	print: HTMLCanvasElement,
	models: readonly DesignerModel[],
	tick: () => void
): Promise< UploadResult > {
	for ( const model of models ) {
		const scene = model.scenes?.[ 0 ];
		const index = input.base.sizes.indexOf( model.size );
		const image =
			scene === undefined || index < 0
				? null
				: await modelScene( input, view, print, model, scene );

		if ( image === null ) {
			return { ok: false, reason: 'render' };
		}

		// A side of some colours only has images of those (ADR-115).
		for ( const colorKey of input.colors.filter(
			( own ) => view.colors.length === 0 || view.colors.includes( own )
		) ) {
			const sent = await uploadSubmissionFile(
				input.product,
				`model:${ index }:${ colorKey }`,
				image,
				`model.${ image.type === 'image/png' ? 'png' : 'jpg' }`
			);

			if ( ! sent.ok ) {
				return { ok: false, reason: sent.error.reason ?? 'upload' };
			}

			tick();
		}
	}

	return { ok: true };
}

/**
 * A mockup of one colour on one side as a `data:` URL, drawn here as the
 * submission would draw it, without sending anything: the preview of the
 * product image (ADR-096). Null when it cannot be drawn.
 *
 * @param input    The design as it stands (the whole document and its colours).
 * @param sideKey  The side.
 * @param colorKey The colour.
 */
export async function mockupPreview(
	input: SubmissionInput,
	sideKey: string,
	colorKey: string
): Promise< string | null > {
	const view = input.base.views.find( ( item ) => item.key === sideKey );
	const color = input.base.colors.find( ( item ) => item.key === colorKey );

	if ( view === undefined || color === undefined ) {
		return null;
	}

	const part = {
		...input,
		design: partDoc( input.design, partOf( input.design, colorKey ) ),
		colors: [ colorKey ],
	};

	await input.fonts();

	const print = await printOf( part, view );

	if ( print === null ) {
		return null;
	}

	// Step 85.5: a model side's mockup is the first chosen model's front scene.
	const main = sceneModels( view, input.sizes )[ 0 ];
	const mainScene = main?.scenes?.[ 0 ];

	if ( main !== undefined && mainScene !== undefined ) {
		const drawn = await modelScene( part, view, print, main, mainScene );

		return drawn === null ? null : dataUrl( drawn );
	}

	if ( view.scene !== null ) {
		const atlas = await input.image( view.scene.asset );
		const scene =
			atlas === null
				? null
				: await composeScene( view.scene, atlas, print );

		return scene === null ? null : dataUrl( scene );
	}

	const layers = await layersOf( part.image, view );
	const own =
		layers === null
			? null
			: await colorLayersOf( part.image, view, layers, colorKey );
	const mockup =
		own === null
			? null
			: await composeMockup( view, own, color.hex, print );

	return mockup === null ? null : dataUrl( mockup );
}

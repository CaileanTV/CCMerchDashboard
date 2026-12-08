/**
 * `/me/designer/wishes` (phase 75, ADR-135): the creator's own wishes for
 * new blank products, and our answer to each. The creator is the one the
 * server resolves for the logged-in user; nothing here takes or sends a
 * creator id. Only admin sees every creator's wishes.
 */
import { request } from './client';
import type { ApiResult } from './client';
import { isRecord } from './validate';

const PATH = '/merchboard/v1/me/designer/wishes';

export type WishStatus = 'new' | 'considering' | 'making' | 'not_now' | 'done';

const STATUSES: readonly WishStatus[] = [
	'new',
	'considering',
	'making',
	'not_now',
	'done',
];

/** Longest product type, in characters (the server's limit too). */
export const MAX_PRODUCT_TYPE = 100;

/** Longest description, in characters (the server's limit too). */
export const MAX_DESCRIPTION = 2000;

/** Longest link, in characters (the server's limit too). */
export const MAX_LINK = 500;

export interface ProductWish {
	readonly id: number;
	/** What kind of product, e.g. "Hoodie with zip". */
	readonly productType: string;
	readonly description: string;
	readonly link: string | null;
	/** Whether an image came with it. */
	readonly hasImage: boolean;
	readonly status: WishStatus;
	/** Our note to the creator. */
	readonly note: string | null;
	/** The blank product it was made as, once done. */
	readonly product: string | null;
	/** When it was sent (ISO 8601). */
	readonly createdAt: string;
}

export interface WishesState {
	/** Whether a wish can be sent now (the daily limit is not reached). */
	readonly available: boolean;
	/** Wishes a creator may send a day. */
	readonly limit: number;
	/** Newest first. */
	readonly wishes: readonly ProductWish[];
}

export interface WishInput {
	readonly productType: string;
	readonly description: string;
	readonly link: string;
	readonly image: File | null;
}

function whole( value: unknown ): number | null {
	return typeof value === 'number' && Number.isInteger( value ) && value >= 0
		? value
		: null;
}

function text( value: unknown ): string | null | undefined {
	return value === null || typeof value === 'string' ? value : undefined;
}

function parseWish( body: unknown ): ProductWish | null {
	if ( ! isRecord( body ) ) {
		return null;
	}

	const id = whole( body.id );
	const link = text( body.link );
	const note = text( body.note );
	const product = text( body.product );

	if (
		id === null ||
		typeof body.product_type !== 'string' ||
		typeof body.description !== 'string' ||
		typeof body.has_image !== 'boolean' ||
		typeof body.created_at !== 'string' ||
		! STATUSES.includes( body.status as WishStatus ) ||
		link === undefined ||
		note === undefined ||
		product === undefined
	) {
		return null;
	}

	return {
		id,
		productType: body.product_type,
		description: body.description,
		link,
		hasImage: body.has_image,
		status: body.status as WishStatus,
		note,
		product,
		createdAt: body.created_at,
	};
}

/**
 * Validates `GET /me/designer/wishes` (and the answer of a new wish).
 *
 * @param body Response body.
 */
export function parseWishes( body: unknown ): WishesState | null {
	if (
		! isRecord( body ) ||
		typeof body.available !== 'boolean' ||
		! Array.isArray( body.wishes )
	) {
		return null;
	}

	const limit = whole( body.limit );
	const wishes = body.wishes.map( parseWish );

	return limit === null || wishes.includes( null )
		? null
		: {
				available: body.available,
				limit,
				wishes: wishes as ProductWish[],
			};
}

/**
 * The creator's own wishes.
 *
 * @param signal Abort signal.
 */
export function getWishes(
	signal?: AbortSignal
): Promise< ApiResult< WishesState > > {
	return request(
		{ path: PATH, ...( signal === undefined ? {} : { signal } ) },
		parseWishes
	);
}

/**
 * Sends a wish for a new blank product, with an image when given.
 *
 * @param input The wish.
 */
export function sendWish(
	input: WishInput
): Promise< ApiResult< WishesState > > {
	const body = new FormData();
	body.append( 'product_type', input.productType );
	body.append( 'description', input.description );
	body.append( 'link', input.link );

	if ( input.image !== null ) {
		body.append( 'file', input.image );
	}

	return request( { path: PATH, method: 'POST', body }, parseWishes );
}

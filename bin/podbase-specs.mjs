#!/usr/bin/env node
/**
 * Builds src/Modules/ProductDesigner/Providers/podbase-specs.json, the print
 * sizes of Podbase's variants that come with the plugin (step 85.2,
 * ADR-148).
 *
 * Podbase's API has no print areas; they are in a public spreadsheet. The
 * plugin never fetches it (ADR-016): the owner downloads it as CSV, and this
 * script keeps the six columns that matter, row by row:
 *
 *   node bin/podbase-specs.mjs <printmaal.csv> [date]
 *
 * Product, Model, Variant ID, SKU, Design file type and Print file dimensions
 * are found by their headings. Nothing else is decided here: the plugin reads
 * the rows (PodbaseSpecs), the same way as a CSV the administrator uploads.
 */
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

export const FORMAT = 1;

/**
 * The columns kept, by the start of their heading (case ignored).
 */
export const COLUMNS = [
	'product',
	'model',
	'variant id',
	'sku',
	'design file type',
	'print file dimensions',
];

/**
 * The rows of a CSV text (RFC 4180: quoted fields may hold commas, quotes as
 * "" and line breaks).
 *
 * @param {string} text CSV.
 * @return {string[][]} Rows.
 */
export function parse( text ) {
	const rows = [];
	let row = [];
	let field = '';
	let quoted = false;
	const source = 0xfeff === text.charCodeAt( 0 ) ? text.slice( 1 ) : text;

	for ( let i = 0; i < source.length; i++ ) {
		const char = source[ i ];

		if ( quoted ) {
			if ( '"' === char && '"' === source[ i + 1 ] ) {
				field += '"';
				i++;
			} else if ( '"' === char ) {
				quoted = false;
			} else {
				field += char;
			}
		} else if ( '"' === char ) {
			quoted = true;
		} else if ( ',' === char ) {
			row.push( field );
			field = '';
		} else if ( '\n' === char || '\r' === char ) {
			if ( '\r' === char && '\n' === source[ i + 1 ] ) {
				i++;
			}

			row.push( field );
			rows.push( row );
			row = [];
			field = '';
		} else {
			field += char;
		}
	}

	if ( '' !== field || row.length > 0 ) {
		row.push( field );
		rows.push( row );
	}

	return rows;
}

/**
 * The kept columns of every data row.
 *
 * @param {string[][]} rows The CSV's rows, the headings first.
 * @return {string[][]} Rows of COLUMNS.length fields, trimmed.
 * @throws {Error} When a column is missing.
 */
export function pick( rows ) {
	const headings = ( rows[ 0 ] ?? [] ).map( ( heading ) =>
		heading.trim().toLowerCase()
	);
	const at = COLUMNS.map( ( column ) => {
		const index = headings.findIndex( ( heading ) =>
			heading.startsWith( column )
		);

		if ( index < 0 ) {
			throw new Error( `The column "${ column }" is missing.` );
		}

		return index;
	} );

	return rows
		.slice( 1 )
		.map( ( row ) => at.map( ( index ) => ( row[ index ] ?? '' ).trim() ) )
		.filter( ( row ) => row.some( ( value ) => '' !== value ) );
}

/**
 * The file's data.
 *
 * @param {string} text CSV.
 * @param {string} date The export's date (YYYY-MM-DD).
 * @return {{format: number, date: string, rows: string[][]}} Data.
 */
export function build( text, date ) {
	if ( ! /^\d{4}-\d{2}-\d{2}$/.test( date ) ) {
		throw new Error( `"${ date }" is not a date (YYYY-MM-DD).` );
	}

	return { format: FORMAT, date, rows: pick( parse( text ) ) };
}

const main = () => {
	const [ csv, date ] = process.argv.slice( 2 );

	if ( ! csv ) {
		process.stderr.write(
			'usage: node bin/podbase-specs.mjs <printmaal.csv> [YYYY-MM-DD]\n'
		);
		process.exit( 1 );
	}

	const target = join(
		dirname( fileURLToPath( import.meta.url ) ),
		'..',
		'src/Modules/ProductDesigner/Providers/podbase-specs.json'
	);

	try {
		const data = build(
			readFileSync( csv, 'utf8' ),
			date ?? new Date().toISOString().slice( 0, 10 )
		);

		writeFileSync(
			target,
			'{\n\t"format": ' +
				data.format +
				',\n\t"date": ' +
				JSON.stringify( data.date ) +
				',\n\t"rows": [\n' +
				data.rows
					.map( ( row ) => '\t\t' + JSON.stringify( row ) )
					.join( ',\n' ) +
				'\n\t]\n}\n'
		);
		process.stdout.write(
			`${ data.rows.length } rows, ${
				data.rows.filter( ( row ) => /^PBV-/.test( row[ 2 ] ) ).length
			} with a variant id → ${ target }\n`
		);
	} catch ( error ) {
		process.stderr.write( `${ error.message }\n` );
		process.exit( 1 );
	}
};

if (
	process.argv[ 1 ] &&
	fileURLToPath( import.meta.url ) === process.argv[ 1 ]
) {
	main();
}

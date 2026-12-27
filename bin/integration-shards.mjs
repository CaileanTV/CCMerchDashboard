/**
 * Splits the integration tests into parts that run beside each other in CI
 * (`node bin/integration.mjs --shard=2/8`, docs/TESTING.md). Every test file
 * is in exactly one part; the parts get about the same number of tests.
 */
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

/**
 * Every integration test file with its number of test methods.
 *
 * @param {string} root Repository root.
 * @return {{file: string, tests: number}[]} Files, relative with forward slashes.
 */
export function testFiles( root ) {
	return readdirSync( join( root, 'tests', 'Integration' ), {
		recursive: true,
	} )
		.map( ( file ) => String( file ).replaceAll( '\\', '/' ) )
		.filter( ( file ) => file.endsWith( 'Test.php' ) )
		.map( ( file ) => `tests/Integration/${ file }` )
		.map( ( file ) => ( {
			file,
			tests: (
				readFileSync( join( root, file ), 'utf8' ).match(
					/public function test_/g
				) ?? []
			).length,
		} ) );
}

/**
 * The files of one part: the largest file first, always to the smallest part.
 *
 * @param {{file: string, tests: number}[]} files Files.
 * @param {string}                          shard `<part>/<parts>`, from 1.
 * @return {string[]} Files of the part.
 */
export function shardFiles( files, shard ) {
	const [ , part, parts ] = /^(\d+)\/(\d+)$/.exec( shard ) ?? [];
	const index = Number( part );
	const count = Number( parts );

	if ( ! ( index >= 1 && index <= count && count <= files.length ) ) {
		throw new Error( `Invalid shard: ${ shard }` );
	}

	const shards = Array.from( { length: count }, () => ( {
		tests: 0,
		files: [],
	} ) );
	const sorted = [ ...files ].sort(
		( a, b ) => b.tests - a.tests || ( a.file < b.file ? -1 : 1 )
	);

	for ( const { file, tests } of sorted ) {
		const smallest = shards.reduce( ( a, b ) =>
			b.tests < a.tests ? b : a
		);
		smallest.files.push( file );
		smallest.tests += tests;
	}

	return shards[ index - 1 ].files;
}

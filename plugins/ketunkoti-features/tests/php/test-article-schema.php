<?php
/**
 * Tests for the `BlogPosting` schema of blog posts.
 *
 * Run inside the wp-env CLI container:
 *
 *     wp eval-file wp-content/plugins/ketunkoti-features/tests/php/test-article-schema.php
 *
 * Prints one PASS/FAIL line per check and exits with status 1 if any failed.
 * The SEO Framework is not needed: its graph is passed in by hand. The posts
 * created here are deleted at the end.
 *
 * @package Ketunkoti\Features
 */

namespace Ketunkoti\Tests;

use function Ketunkoti\add_article_schema;

// Only runnable through WP-CLI, never over HTTP.
if ( ! defined( 'WP_CLI' ) ) {
	exit;
}

// wp eval-file runs this file inside a method, so the counter lives in
// $GLOBALS rather than in a file-level variable.
$GLOBALS['ketunkoti_test_failures'] = 0;

/**
 * Compares an expected and an actual value strictly and prints the result.
 *
 * @param string $name     Check name.
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @return void
 */
function check( string $name, $expected, $actual ): void {
	if ( $expected === $actual ) {
		echo 'PASS ', $name, PHP_EOL;
		return;
	}

	++$GLOBALS['ketunkoti_test_failures'];
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Test output.
	echo 'FAIL ', $name, ': expected ', var_export( $expected, true ), ', got ', var_export( $actual, true ), PHP_EOL;
}

/**
 * Points the main query at a single post or page, as on its own URL.
 *
 * @param int $post_id Post ID.
 * @return void
 */
function visit( int $post_id ): void {
	query_posts( // phpcs:ignore WordPress.WP.DiscouragedFunctions.query_posts_query_posts -- Sets the main query on purpose.
		'page' === get_post_type( $post_id ) ? [ 'page_id' => $post_id ] : [ 'p' => $post_id ]
	);
}

$graph = [
	[
		'@type'     => 'WebSite',
		'publisher' => [
			'@type' => 'Organization',
			'@id'   => 'https://example.test/#/schema/Organization',
		],
	],
	[
		'@type'       => 'WebPage',
		'@id'         => 'https://example.test/artikkeli/',
		'description' => 'Kuvaus.',
		'inLanguage'  => 'fi',
		'author'      => [
			'@type' => 'Person',
			'@id'   => 'https://example.test/#/schema/Person/1',
		],
	],
];

$category   = get_term( (int) get_option( 'default_category' ), 'category' );
$new_post   = [
	'post_title'    => 'Ketun &amp; <em>kodin</em> artikkeli',
	'post_content'  => "<!-- wp:paragraph -->\n<p>Äiti möi 1,5 miljoonan asunto-osakkeen.</p>\n<!-- /wp:paragraph --><table><tr><td>yksi</td><td>kaksi</td></tr></table>",
	'post_status'   => 'publish',
	'post_author'   => 1,
	'post_date_gmt' => '2026-12-01 10:00:00',
	'post_date'     => get_date_from_gmt( '2026-12-01 10:00:00' ),
];
$article_id = wp_insert_post( $new_post );
$page_id    = wp_insert_post( [ 'post_type' => 'page' ] + $new_post );

visit( $article_id );
$result  = add_article_schema( $graph );
$article = $result[2] ?? [];

check( 'one entity is added', 3, count( $result ) );
check( 'existing entities stay as they were', $graph, array_slice( $result, 0, 2 ) );
check( 'type', 'BlogPosting', $article['@type'] ?? null );
check( 'headline is plain text', 'Ketun & kodin artikkeli', $article['headline'] ?? null );
check( 'description comes from the page', 'Kuvaus.', $article['description'] ?? null );
check( 'published date', '2026-12-01T10:00:00+00:00', $article['datePublished'] ?? null );
check( 'author shares the page author id', 'https://example.test/#/schema/Person/1', $article['author']['@id'] ?? null );
check( 'author url', home_url( '/ketun-kodista/' ), $article['author']['url'] ?? null );
check( 'publisher', [ '@id' => 'https://example.test/#/schema/Organization' ], $article['publisher'] ?? null );
check( 'main entity of page', [ '@id' => 'https://example.test/artikkeli/' ], $article['mainEntityOfPage'] ?? null );
check( 'categories', [ $category->name ], $article['articleSection'] ?? null );
check( 'words with ä and ö, decimals, hyphens and table cells', 7, $article['wordCount'] ?? null );
check( 'no image property without a featured image', false, isset( $article['image'] ) );
check( 'no second article entity', $result, add_article_schema( $result ) );
check( 'nothing without a page entity', [ $graph[0] ], add_article_schema( [ $graph[0] ] ) );
check( 'invalid graph', [], add_article_schema( null ) );

visit( $page_id );
check( 'pages are left alone', $graph, add_article_schema( $graph ) );

wp_reset_query(); // phpcs:ignore WordPress.WP.DiscouragedFunctions.wp_reset_query_wp_reset_query -- Undoes query_posts().
wp_delete_post( $article_id, true );
wp_delete_post( $page_id, true );

exit( $GLOBALS['ketunkoti_test_failures'] ? 1 : 0 );

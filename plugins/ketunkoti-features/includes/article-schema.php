<?php
/**
 * Article schema for blog posts.
 *
 * The free version of The SEO Framework marks posts as a plain `WebPage`. This
 * adds a `BlogPosting` entity next to it, so search engines also get the
 * featured image, categories and publisher of the article.
 *
 * Remove this file if The SEO Framework's paid Articles extension is taken
 * into use, otherwise every post gets two article entities.
 *
 * @package Ketunkoti\Features
 */

namespace Ketunkoti;

use WP_Post;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Path of the page that introduces the author.
 *
 * Every post on the site is written by the same person.
 */
const ARTICLE_AUTHOR_PATH = '/ketun-kodista/';

/**
 * Counts the words in the text of a post.
 *
 * `str_word_count()` splits words at ä and ö, so the words are matched as runs
 * of Unicode letters and numbers instead.
 *
 * @param WP_Post $post Post to count.
 * @return int Number of words.
 */
function count_article_words( WP_Post $post ): int {
	// A space before each tag keeps words in adjacent table cells apart.
	$text = wp_strip_all_tags( str_replace( '<', ' <', strip_shortcodes( $post->post_content ) ) );

	return (int) preg_match_all( '/[\p{L}\p{N}]+(?:[-–\'’.,:][\p{L}\p{N}]+)*/u', html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
}

/**
 * Returns the featured image of a post as an `ImageObject`.
 *
 * @param WP_Post $post Post.
 * @return array|null Image entity, or null when the post has no featured image.
 */
function article_image_schema( WP_Post $post ): ?array {
	$image = wp_get_attachment_image_src( (int) get_post_thumbnail_id( $post ), 'full' );

	if ( ! $image ) {
		return null;
	}

	return [
		'@type'  => 'ImageObject',
		'url'    => $image[0],
		'width'  => $image[1],
		'height' => $image[2],
	];
}

/**
 * Builds the `BlogPosting` entity of a post.
 *
 * @param WP_Post $post    Post.
 * @param array   $webpage The post's `WebPage` entity from The SEO Framework.
 * @param array   $website The `WebSite` entity from The SEO Framework.
 * @return array Article entity without empty properties.
 */
function article_schema( WP_Post $post, array $webpage, array $website ): array {
	$url          = get_permalink( $post );
	$page_id      = $webpage['@id'] ?? $url;
	$publisher_id = $website['publisher']['@id'] ?? null;
	$categories   = get_the_terms( $post, 'category' );

	$author = [
		'@type' => 'Person',
		'@id'   => $webpage['author']['@id'] ?? null,
		'name'  => get_the_author_meta( 'display_name', (int) $post->post_author ),
		'url'   => home_url( ARTICLE_AUTHOR_PATH ),
	];

	$article = [
		'@type'            => 'BlogPosting',
		'@id'              => $url . '#blogposting',
		'headline'         => html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
		'description'      => $webpage['description'] ?? null,
		'image'            => article_image_schema( $post ),
		'datePublished'    => get_post_time( 'c', true, $post ),
		'dateModified'     => get_post_modified_time( 'c', true, $post ),
		'author'           => array_filter( $author ),
		'publisher'        => $publisher_id ? [ '@id' => $publisher_id ] : null,
		'mainEntityOfPage' => [ '@id' => $page_id ],
		'articleSection'   => is_array( $categories ) ? wp_list_pluck( $categories, 'name' ) : null,
		'wordCount'        => count_article_words( $post ),
		'inLanguage'       => $webpage['inLanguage'] ?? null,
	];

	return array_filter( $article );
}

/**
 * Adds a `BlogPosting` entity to The SEO Framework's graph on single posts.
 *
 * Nothing is added when the graph has no `WebPage` entity or already contains
 * a `BlogPosting`.
 *
 * @param array $graph A sequential list of graph entities.
 * @return array Filtered graph.
 */
function add_article_schema( $graph ): array {
	if ( ! is_array( $graph ) ) {
		return [];
	}

	if ( ! is_singular( 'post' ) ) {
		return $graph;
	}

	$post     = get_queried_object();
	$entities = [];

	foreach ( $graph as $entity ) {
		// `@type` can also be a list of types.
		foreach ( (array) ( $entity['@type'] ?? [] ) as $type ) {
			$entities[ $type ] = $entity;
		}
	}

	if ( ! $post instanceof WP_Post || ! isset( $entities['WebPage'] ) || isset( $entities['BlogPosting'] ) ) {
		return $graph;
	}

	$graph[] = article_schema( $post, $entities['WebPage'], $entities['WebSite'] ?? [] );

	return $graph;
}
add_filter( 'the_seo_framework_schema_graph_data', __NAMESPACE__ . '\add_article_schema' );

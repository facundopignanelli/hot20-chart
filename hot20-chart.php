<?php
/**
 * Plugin Name: Facundo's Hot 20 Chart
 * Description: Clean, responsive, click-to-load chart shortcodes ([hot20_chart] and [hot20_track]) for Facundo's Hot 20.
 * Version: 1.0.1
 * Author: Facundo Pignanelli
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HOT20_CHART_VERSION', '1.0.1' );

/**
 * Register frontend assets (enqueued only when [hot20_chart] is rendered).
 */
function hot20_register_assets() {
	$base_url = plugin_dir_url( __FILE__ );

	wp_register_style(
		'hot20-chart',
		$base_url . 'assets/hot20-chart.css',
		array(),
		HOT20_CHART_VERSION
	);

	wp_register_script(
		'hot20-chart',
		$base_url . 'assets/hot20-chart.js',
		array(),
		HOT20_CHART_VERSION,
		true
	);
}
add_action( 'wp_enqueue_scripts', 'hot20_register_assets' );

/**
 * [hot20_chart year="2026" main="" secondary=""] ... [/hot20_chart]
 */
function hot20_chart_shortcode( $atts, $content = null ) {
	wp_enqueue_style( 'hot20-chart' );
	wp_enqueue_script( 'hot20-chart' );

	$atts = shortcode_atts(
		array(
			'year'      => gmdate( 'Y' ),
			'main'      => '',
			'secondary' => '',
		),
		$atts,
		'hot20_chart'
	);

	$year = preg_replace( '/[^0-9]/', '', $atts['year'] );
	$main = $atts['main'] !== ''
		? $atts['main']
		: 'var(--wp--preset--color--custom-hot-' . $year . '-main, var(--wp--preset--color--custom-color-1, #d24404))';
	$secondary = $atts['secondary'] !== ''
		? $atts['secondary']
		: 'var(--wp--preset--color--custom-hot-' . $year . '-secondary, var(--wp--preset--color--custom-color-2, #edb719))';

	$style = sprintf(
		'--hot20-main: %s; --hot20-secondary: %s;',
		esc_attr( $main ),
		esc_attr( $secondary )
	);

	// Strip empty <p> and <br> tags injected by wpautop around inner shortcodes.
	$inner = shortcode_unautop( $content );
	$inner = do_shortcode( $inner );

	return '<ol class="hot20-chart" style="' . $style . '">' . $inner . '</ol>';
}
add_shortcode( 'hot20_chart', 'hot20_chart_shortcode' );

/**
 * [hot20_track num="01" title="..." artist="..." album="..." year="..." youtube="..." spotify="..."]Liner note[/hot20_track]
 */
function hot20_track_shortcode( $atts, $content = null ) {
	$atts = shortcode_atts(
		array(
			'num'     => '',
			'title'   => '',
			'artist'  => '',
			'album'   => '',
			'year'    => '',
			'youtube' => '',
			'spotify' => '',
		),
		$atts,
		'hot20_track'
	);

	$num     = esc_html( trim( $atts['num'] ) );
	$title   = esc_html( trim( $atts['title'] ) );
	$artist  = esc_html( trim( $atts['artist'] ) );
	$album   = esc_html( trim( $atts['album'] ) );
	$year    = esc_html( trim( $atts['year'] ) );
	$youtube = preg_replace( '/[^a-zA-Z0-9_-]/', '', trim( $atts['youtube'] ) );
	$spotify = preg_replace( '/[^a-zA-Z0-9]/', '', trim( $atts['spotify'] ) );

	$media_html = '';
	$label_full = $artist !== '' ? $title . ' by ' . $artist : $title;

	if ( $youtube !== '' ) {
		$thumb_url = 'https://i.ytimg.com/vi/' . rawurlencode( $youtube ) . '/mqdefault.jpg';

		$media_html = sprintf(
			'<div class="hot20-media-slot" data-provider="youtube" data-media-id="%s" data-title="%s">
				<button type="button" class="hot20-media-facade">
					<img class="hot20-yt-thumb" src="%s" alt="" loading="lazy" decoding="async" />
					<span class="hot20-media-info">
						<strong>%s</strong>
						<span>YouTube</span>
					</span>
					<span class="hot20-play-pill">&#9654; Play</span>
				</button>
			</div>',
			esc_attr( $youtube ),
			esc_attr( $label_full ),
			esc_url( $thumb_url ),
			$title
		);
	} elseif ( $spotify !== '' ) {
		$media_html = sprintf(
			'<div class="hot20-media-slot" data-provider="spotify" data-media-id="%s" data-title="%s">
				<button type="button" class="hot20-media-facade">
					<span class="hot20-media-info">
						<strong>%s</strong>
						<span>Spotify</span>
					</span>
					<span class="hot20-play-pill">&#9654; Play</span>
				</button>
			</div>',
			esc_attr( $spotify ),
			esc_attr( $label_full ),
			$title
		);
	}

	// Format liner note paragraphs cleanly.
	$note = trim( (string) $content );
	$note = preg_replace( '/^<\/p>\s*|\s*<p>$/i', '', $note );
	$note_html = $note !== '' ? '<div class="hot20-note">' . wpautop( wp_kses_post( $note ) ) . '</div>' : '';

	$rank_label = ltrim( $num, '0' );
	if ( $rank_label === '' ) {
		$rank_label = $num;
	}

	$artist_html = $artist !== '' ? '<p class="hot20-artist">' . $artist . '</p>' : '';

	$album_parts = array();
	if ( $album !== '' ) {
		$album_parts[] = '<em>' . $album . '</em>';
	}
	if ( $year !== '' ) {
		$album_parts[] = '(' . $year . ')';
	}
	$album_html = ! empty( $album_parts ) ? '<p class="hot20-album">' . implode( ' ', $album_parts ) . '</p>' : '';

	return sprintf(
		'<li class="hot20-track">
			<div class="hot20-rank" aria-label="Number %s">%s</div>
			<div class="hot20-body">
				<header class="hot20-meta">
					<h3 class="hot20-title">%s</h3>
					%s
					%s
				</header>
				%s
				%s
			</div>
		</li>',
		esc_attr( $rank_label ),
		$num,
		$title,
		$artist_html,
		$album_html,
		$media_html,
		$note_html
	);
}
add_shortcode( 'hot20_track', 'hot20_track_shortcode' );

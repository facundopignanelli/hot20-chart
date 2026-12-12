<?php
/**
 * Plugin Name: Facundo's Hot 20 Chart
 * Description: Interactive booklet + YouTube audio player shortcodes ([hot20_chart] and [hot20_track]) for Facundo's Hot 20.
 * Version: 2.2.0
 * Author: Facundo Pignanelli
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HOT20_CHART_VERSION', '2.2.0' );

/**
 * Collect track data while rendering nested [hot20_track] shortcodes.
 */
$GLOBALS['hot20_collecting_tracks'] = null;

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
 * Parse a timestamp ("m:ss" or integer seconds) into integer seconds.
 */
function hot20_parse_seconds( $value ) {
	$value = trim( (string) $value );
	if ( $value === '' ) {
		return 0;
	}
	if ( strpos( $value, ':' ) !== false ) {
		$parts = array_map( 'intval', explode( ':', $value ) );
		if ( count( $parts ) === 2 ) {
			return ( $parts[0] * 60 ) + $parts[1];
		}
		if ( count( $parts ) === 3 ) {
			return ( $parts[0] * 3600 ) + ( $parts[1] * 60 ) + $parts[2];
		}
	}
	return max( 0, intval( $value ) );
}

/**
 * [hot20_chart year="2026" main="" secondary="" order="desc" intro="true"] ... [/hot20_chart]
 */
function hot20_chart_shortcode( $atts, $content = null ) {
	wp_enqueue_style( 'hot20-chart' );
	wp_enqueue_script( 'hot20-chart' );

	$atts = shortcode_atts(
		array(
			'year'      => gmdate( 'Y' ),
			'main'      => '',
			'secondary' => '',
			'order'     => 'desc',
			'intro'     => 'true',
		),
		$atts,
		'hot20_chart'
	);

	$year = preg_replace( '/[^0-9]/', '', $atts['year'] );
	$main = $atts['main'] !== ''
		? $atts['main']
		: 'var(--wp--preset--color--custom-hot-' . $year . '-main, var(--wp--preset--color--custom-color-1, #882b6e))';
	$secondary = $atts['secondary'] !== ''
		? $atts['secondary']
		: 'var(--wp--preset--color--custom-hot-' . $year . '-secondary, var(--wp--preset--color--custom-color-2, #d3badb))';

	$style = sprintf(
		'--hot20-main: %s; --hot20-secondary: %s;',
		esc_attr( $main ),
		esc_attr( $secondary )
	);

	// Collect structured tracks from inner [hot20_track] shortcodes.
	$GLOBALS['hot20_collecting_tracks'] = array();
	do_shortcode( shortcode_unautop( $content ) );
	$tracks = $GLOBALS['hot20_collecting_tracks'];
	$GLOBALS['hot20_collecting_tracks'] = null;

	if ( empty( $tracks ) ) {
		return '';
	}

	if ( strtolower( trim( $atts['order'] ) ) === 'desc' ) {
		$tracks = array_reverse( $tracks );
	}

	$show_intro = filter_var( $atts['intro'], FILTER_VALIDATE_BOOLEAN );
	$items      = array();

	if ( $show_intro ) {
		$items[] = array(
			'isIntro' => true,
			'num'     => 'Intro',
			'title'   => '',
			'artist'  => '',
			'album'   => '',
			'year'    => '',
			'artwork' => '',
			'youtube' => '',
			'video'   => '',
			'start'   => 0,
			'note'    => '',
		);
	}

	foreach ( $tracks as $t ) {
		$items[] = $t;
	}

	$queue_html = '';
	$heads_html = '';
	$notes_html = '';

	$first_audio = '';
	foreach ( $items as $it ) {
		if ( empty( $it['isIntro'] ) && $it['youtube'] !== '' ) {
			$first_audio = $it['youtube'];
			break;
		}
	}

	foreach ( $items as $idx => $it ) {
		$is_intro   = ! empty( $it['isIntro'] );
		$is_active  = ( $idx === 0 );
		$active_cls = $is_active ? ' is-active' : '';
		$hidden     = $is_active ? '' : ' hidden';

		if ( $is_intro ) {
			$notes_html .= sprintf(
				'<div class="hot20-entry-note%s" data-index="0">
					<p>Welcome to <strong>Facundo’s Hot 20</strong> for the year %s! This year, I am trying something different: The chart and the music live together in one place. Use the <strong>list on the left</strong> (or <strong>View List</strong> on mobile) to jump to any song, or click the <strong>arrow buttons</strong> to step through the countdown from <strong>#20</strong> to <strong>#01</strong>.</p>
					<p style="margin-top:0.95rem;">When you start the countdown, each track begins playing automatically from a <strong>highlighted moment</strong> in the song that I’ve personally picked, and keeps playing through to the end while you read. Drag the progress bar anytime if you want to hear a song from the beginning, or hit <strong>Watch on YouTube</strong> to open the official music video when available.</p>
					<p style="margin-top:0.95rem;">I hope you have as much fun reading this as I did putting this together! <strong>To begin, click on the button below:</strong></p>
					<div style="margin-top:1.35rem;">
						<button type="button" class="hot20-start-btn" data-start-countdown>
							<i class="fa-solid fa-play" aria-hidden="true"></i>
							<span>Start Countdown at #%s</span>
						</button>
					</div>
				</div>',
				esc_attr( $active_cls ),
				esc_html( $year ),
				esc_html( $tracks[0]['num'] )
			);
			continue;
		}

		$art_html_q = $it['artwork'] !== ''
			? sprintf( '<img class="hot20-q-art" src="%s" alt="" loading="lazy" decoding="async" />', esc_url( $it['artwork'] ) )
			: '';

		$queue_html .= sprintf(
			'<button type="button" class="hot20-q-item%s" data-index="%d">
				<span class="hot20-q-num">%s</span>
				%s
				<span class="hot20-q-text">
					<strong>%s</strong>
					<span>%s</span>
				</span>
			</button>',
			esc_attr( $active_cls ),
			$idx,
			esc_html( $it['num'] ),
			$art_html_q,
			esc_html( $it['title'] ),
			esc_html( $it['artist'] )
		);

		$rank_label = ltrim( $it['num'], '0' );
		if ( $rank_label === '' ) {
			$rank_label = $it['num'];
		}

		$art_html_head = $it['artwork'] !== ''
			? sprintf( '<img class="hot20-entry-art" src="%s" alt="%s album cover" loading="lazy" decoding="async" />', esc_url( $it['artwork'] ), esc_attr( $it['album'] ) )
			: '';

		$album_parts = array();
		if ( $it['album'] !== '' ) {
			$album_parts[] = '<em>' . esc_html( $it['album'] ) . '</em>';
		}
		if ( $it['year'] !== '' ) {
			$album_parts[] = '(' . esc_html( $it['year'] ) . ')';
		}
		$album_line = ! empty( $album_parts ) ? '<p class="hot20-entry-album">' . implode( ' ', $album_parts ) . '</p>' : '';

		$heads_html .= sprintf(
			'<header class="hot20-entry-head%s" data-index="%d"%s>
				<div class="hot20-rank-tile" aria-label="Position %s">%s</div>
				%s
				<div class="hot20-entry-meta">
					<h3 class="hot20-entry-title">%s</h3>
					<p class="hot20-entry-artist">%s</p>
					%s
				</div>
			</header>',
			esc_attr( $active_cls ),
			$idx,
			$hidden,
			esc_attr( $rank_label ),
			esc_html( $it['num'] ),
			$art_html_head,
			esc_html( $it['title'] ),
			esc_html( $it['artist'] ),
			$album_line
		);

		$notes_html .= sprintf(
			'<div class="hot20-entry-note%s" data-index="%d"%s>%s</div>',
			esc_attr( $active_cls ),
			$idx,
			$hidden,
			$it['note']
		);
	}

	// JSON payload for client-side player (strip HTML note to keep attribute compact).
	$js_items = array();
	foreach ( $items as $it ) {
		$js_items[] = array(
			'isIntro' => ! empty( $it['isIntro'] ),
			'num'     => $it['num'],
			'title'   => $it['title'],
			'artist'  => $it['artist'],
			'youtube' => $it['youtube'],
			'video'   => $it['video'],
			'start'   => $it['start'],
		);
	}

	$yt_disabled_cls = $show_intro ? ' is-disabled' : '';
	$yt_href_attr    = ( ! $show_intro && $first_audio !== '' )
		? ' href="https://www.youtube.com/watch?v=' . esc_attr( $first_audio ) . '"'
		: '';

	$prev_disabled = ( $show_intro || count( $items ) <= 1 ) ? ' disabled' : '';

	return sprintf(
		'<div class="hot20-booklet" style="%s" data-tracks="%s">
			<aside class="hot20-sidebar" aria-label="Chart Tracklist">
				<div class="hot20-nav-bar">
					<button type="button" class="hot20-arrow-btn" data-nav="prev" aria-label="Previous track"%s>
						<i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
					</button>
					<button type="button" class="hot20-list-toggle" data-list-toggle aria-expanded="false">
						<i class="fa-solid fa-list-ul" aria-hidden="true"></i>
						<span>View List</span>
					</button>
					<button type="button" class="hot20-arrow-btn" data-nav="next" aria-label="Next track">
						<i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
					</button>
				</div>

				<div class="hot20-player-wrap">
					<div class="hot20-player-shell">
						<div class="hot20-yt-hidden" aria-hidden="true">
							<div class="hot20-yt-host"></div>
						</div>
						<div class="hot20-player-bar" aria-label="Audio player controls">
							<div class="hot20-bar-row">
								<button type="button" class="hot20-play-btn" data-ctrl="play" aria-label="Play or pause">
									<i class="fa-solid fa-play" aria-hidden="true"></i>
								</button>
								<input type="range" class="hot20-seek" data-ctrl="seek" min="0" max="1000" value="0" aria-label="Seek track" />
								<div class="hot20-vol-wrap">
									<button type="button" class="hot20-mute-btn" data-ctrl="mute" aria-label="Mute or unmute">
										<i class="fa-solid fa-volume-high" aria-hidden="true"></i>
									</button>
									<input type="range" class="hot20-vol" data-ctrl="vol" min="0" max="100" value="100" aria-label="Volume" />
								</div>
							</div>
							<div class="hot20-times">
								<span data-ctrl="current">0:00</span>
								<a class="hot20-yt-link%s" data-ctrl="yt"%s target="_blank" rel="noopener noreferrer">
									<i class="fa-brands fa-youtube" aria-hidden="true"></i>
									<span>Watch on YouTube</span>
								</a>
								<span data-ctrl="duration">0:00</span>
							</div>
						</div>
					</div>
				</div>

				<div class="hot20-queue">%s</div>
			</aside>

			<div class="hot20-main">
				<div class="hot20-entry-heads">%s</div>
				<div class="hot20-entry-notes">%s</div>
			</div>
		</div>',
		$style,
		esc_attr( wp_json_encode( $js_items ) ),
		$prev_disabled,
		esc_attr( $yt_disabled_cls ),
		$yt_href_attr,
		$queue_html,
		$heads_html,
		$notes_html
	);
}
add_shortcode( 'hot20_chart', 'hot20_chart_shortcode' );

/**
 * [hot20_track num="01" title="..." artist="..." album="..." year="..." artwork="..." youtube="..." video="..." start="122"]Liner note[/hot20_track]
 */
function hot20_track_shortcode( $atts, $content = null ) {
	$atts = shortcode_atts(
		array(
			'num'     => '',
			'title'   => '',
			'artist'  => '',
			'album'   => '',
			'year'    => '',
			'artwork' => '',
			'youtube' => '',
			'video'   => '',
			'start'   => '0',
		),
		$atts,
		'hot20_track'
	);

	$note = trim( (string) $content );
	$note = preg_replace( '/^<\/p>\s*|\s*<p>$/i', '', $note );

	$track = array(
		'isIntro' => false,
		'num'     => trim( $atts['num'] ),
		'title'   => trim( $atts['title'] ),
		'artist'  => trim( $atts['artist'] ),
		'album'   => trim( $atts['album'] ),
		'year'    => trim( $atts['year'] ),
		'artwork' => trim( $atts['artwork'] ),
		'youtube' => preg_replace( '/[^a-zA-Z0-9_-]/', '', trim( $atts['youtube'] ) ),
		'video'   => preg_replace( '/[^a-zA-Z0-9_-]/', '', trim( $atts['video'] ) ),
		'start'   => hot20_parse_seconds( $atts['start'] ),
		'note'    => $note !== '' ? wpautop( wp_kses_post( $note ) ) : '',
	);

	if ( is_array( $GLOBALS['hot20_collecting_tracks'] ) ) {
		$GLOBALS['hot20_collecting_tracks'][] = $track;
		return '';
	}

	return '';
}
add_shortcode( 'hot20_track', 'hot20_track_shortcode' );

/**
 * Collect highlight items while rendering nested [hot20_highlight] shortcodes.
 */
$GLOBALS['hot20_collecting_highlights'] = null;

/**
 * Return inline SVG icon for a highlight card.
 */
function hot20_highlight_svg( $icon ) {
	$icon = strtolower( trim( (string) $icon ) );
	$svgs = array(
		'fire'         => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M13.5 2.2c.3 2.4-.9 4.2-2.2 5.6-1.1 1.2-1.8 2.2-1.8 3.7 0 1.1.7 2.1 1.8 2.5-.4-.7-.5-1.5-.1-2.3.4-.8 1.2-1.3 2-1.7-.1 1.3.5 2.4 1.3 3.2.8.8 1.3 1.8 1.3 3 0 2.5-2 4.5-4.6 4.5-2.8 0-5.2-2.1-5.2-5.1 0-2.5 1.3-4.6 3-6.4 1.5-1.6 3.5-3.4 4.5-7z"/></svg>',
		'single'       => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 3v10.55A4 4 0 1 0 14 17V7h4V3h-6z"/></svg>',
		'album'        => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm0 13.5a3.5 3.5 0 1 1 0-7 3.5 3.5 0 0 1 0 7zm0-4.8a1.3 1.3 0 1 0 0 2.6 1.3 1.3 0 0 0 0-2.6z"/></svg>',
		'artist'       => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm0 2h14v2H5v-2z"/></svg>',
		'star'         => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2l2.9 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l7.1-1.01L12 2z"/></svg>',
		'award'        => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a6 6 0 1 0 0 12 6 6 0 0 0 0-12zm-3.5 12.6L7 22l5-2.5L17 22l-1.5-7.4a7.9 7.9 0 0 1-7 0z"/></svg>',
	);
	return isset( $svgs[ $icon ] ) ? $svgs[ $icon ] : $svgs['star'];
}

/**
 * [hot20_highlights year="2026" main="" secondary="" tracks="4,068" artists="592"] ... [/hot20_highlights]
 */
function hot20_highlights_shortcode( $atts, $content = null ) {
	wp_enqueue_style( 'hot20-chart' );

	$atts = shortcode_atts(
		array(
			'year'      => gmdate( 'Y' ),
			'main'      => '',
			'secondary' => '',
			'tracks'    => '',
			'artists'   => '',
		),
		$atts,
		'hot20_highlights'
	);

	$year = preg_replace( '/[^0-9]/', '', $atts['year'] );
	$main = $atts['main'] !== ''
		? $atts['main']
		: 'var(--wp--preset--color--custom-hot-' . $year . '-main, var(--wp--preset--color--custom-color-1, #882b6e))';
	$secondary = $atts['secondary'] !== ''
		? $atts['secondary']
		: 'var(--wp--preset--color--custom-hot-' . $year . '-secondary, var(--wp--preset--color--custom-color-2, #d3badb))';

	$style = sprintf(
		'--hot20-main: %s; --hot20-secondary: %s;',
		esc_attr( $main ),
		esc_attr( $secondary )
	);

	$GLOBALS['hot20_collecting_highlights'] = array();
	do_shortcode( shortcode_unautop( $content ) );
	$items = $GLOBALS['hot20_collecting_highlights'];
	$GLOBALS['hot20_collecting_highlights'] = null;

	if ( empty( $items ) && $atts['tracks'] === '' && $atts['artists'] === '' ) {
		return '';
	}

	$cards_html = '';
	foreach ( $items as $it ) {
		$img_html = $it['image'] !== ''
			? sprintf( '<img class="hot20-hl-img" src="%s" alt="%s" loading="lazy" decoding="async" />', esc_url( $it['image'] ), esc_attr( $it['value'] ) )
			: '';
		$sub_html = $it['sub'] !== ''
			? '<div class="hot20-hl-sub">' . esc_html( $it['sub'] ) . '</div>'
			: '';
		$diff_html = '';
		if ( $it['diff'] !== '' ) {
			$arrow_svg = strtolower( $it['dir'] ) === 'up'
				? '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 20V6.83l-4.59 4.58L6 10l6-6 6 6-1.41 1.41L13 6.83V20h-1z"/></svg>'
				: '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 4v13.17l4.59-4.58L18 14l-6 6-6-6 1.41-1.41L11 17.17V4h1z"/></svg>';
			$diff_html = sprintf(
				'<div class="hot20-hl-diff">%s<span>%s</span></div>',
				$arrow_svg,
				esc_html( $it['diff'] )
			);
		}
		$cards_html .= sprintf(
			'<div class="hot20-hl-card">
				%s
				<div class="hot20-hl-body">
					<div class="hot20-hl-label">%s<span>%s</span></div>
					<div class="hot20-hl-value">%s</div>
					%s
					%s
				</div>
			</div>',
			$img_html,
			hot20_highlight_svg( $it['icon'] ),
			esc_html( $it['label'] ),
			esc_html( $it['value'] ),
			$sub_html,
			$diff_html
		);
	}

	$stats_html = '';
	$tracks_val = trim( (string) $atts['tracks'] );
	$artists_val = trim( (string) $atts['artists'] );
	if ( $tracks_val !== '' || $artists_val !== '' ) {
		$stat_items = '';
		if ( $tracks_val !== '' ) {
			$stat_items .= sprintf(
				'<div class="hot20-hl-stat"><strong>%s</strong><span>individual tracks</span></div>',
				esc_html( $tracks_val )
			);
		}
		if ( $artists_val !== '' ) {
			$stat_items .= sprintf(
				'<div class="hot20-hl-stat"><strong>%s</strong><span>individual artists</span></div>',
				esc_html( $artists_val )
			);
		}
		$stats_html = '<div class="hot20-hl-stats">' . $stat_items . '</div>';
	}

	return sprintf(
		'<div class="hot20-highlights" style="%s">
			<div class="hot20-hl-grid">%s</div>
			%s
		</div>',
		$style,
		$cards_html,
		$stats_html
	);
}
add_shortcode( 'hot20_highlights', 'hot20_highlights_shortcode' );

/**
 * [hot20_highlight label="Top Single" value="..." sub="..." image="..." diff="..." dir="down" icon="single"]
 */
function hot20_highlight_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'label'   => '',
			'value'   => '',
			'sub'     => '',
			'image'   => '',
			'artwork' => '',
			'diff'    => '',
			'dir'     => 'down',
			'icon'    => 'star',
		),
		$atts,
		'hot20_highlight'
	);

	$img = trim( $atts['image'] ) !== '' ? trim( $atts['image'] ) : trim( $atts['artwork'] );

	if ( is_array( $GLOBALS['hot20_collecting_highlights'] ) ) {
		$GLOBALS['hot20_collecting_highlights'][] = array(
			'label' => trim( $atts['label'] ),
			'value' => trim( $atts['value'] ),
			'sub'   => trim( $atts['sub'] ),
			'image' => $img,
			'diff'  => trim( $atts['diff'] ),
			'dir'   => trim( $atts['dir'] ),
			'icon'  => trim( $atts['icon'] ),
		);
	}

	return '';
}
add_shortcode( 'hot20_highlight', 'hot20_highlight_shortcode' );

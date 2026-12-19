<?php
/**
 * Forms inside posts, by category, at a set position, without editing a post.
 *
 * Each rule picks a form, which posts it is for (every post, or posts in some
 * categories, optionally with their subcategories) and where it goes (after
 * paragraph N, in the middle, or at the end). The form is added through
 * `the_content` as the post is shown, so existing posts need no change.
 *
 * One form per post: when several rules match, the most specific wins — a rule
 * naming the post's own category beats one that reaches it through a parent
 * category, which beats "every post"; the deeper category wins a tie, then
 * the rule higher in the list.
 *
 * Never added to: a post that already shows a SendBeam form (block or
 * shortcode), a post marked "no form here", feeds, AMP pages, excerpts,
 * password-protected posts, or anything but the main post of a single-post
 * page. Nothing is loaded on a post no rule matches, and nothing is fetched to
 * decide: the rules are one option, the categories are already cached by
 * WordPress for the post being shown.
 *
 * Also here: the post's category as the form's "page topic", which a SendBeam
 * form tag rule turns into a tag (owner, 4 Dec 2026: interest tags).
 *
 * @package SendBeam
 */

defined( 'ABSPATH' ) || exit;

const SENDBEAM_PLACEMENTS_OPTION = 'sendbeam_placements';
const SENDBEAM_TOPIC_OPTION      = 'sendbeam_topic_tags';
const SENDBEAM_NO_FORM_META      = '_sendbeam_no_form';

add_filter( 'the_content', 'sendbeam_placement_filter', 20 );
add_action( 'admin_post_sendbeam_save_placements', 'sendbeam_handle_save_placements' );
add_action( 'init', 'sendbeam_register_no_form_meta' );
add_action( 'add_meta_boxes_post', 'sendbeam_add_no_form_box' );
add_action( 'save_post_post', 'sendbeam_save_no_form_box' );

/* ───────────────────────────────────────────────────────────── the rules ── */

/**
 * A blank rule.
 *
 * @return array<string,mixed>
 */
function sendbeam_placement_defaults() {
	return array(
		'enabled'  => 1,
		'form'     => '',
		'scope'    => 'all',
		'cats'     => array(),
		'children' => 1,
		'where'    => 'after',
		'n'        => 3,
	);
}

/**
 * Where a form can go.
 *
 * @return array<string,string>
 */
function sendbeam_placement_wheres() {
	return array(
		'after'  => __( 'After a paragraph', 'sendbeam' ),
		'middle' => __( 'In the middle of the post', 'sendbeam' ),
		'end'    => __( 'At the end of the post', 'sendbeam' ),
	);
}

/**
 * The saved rules, in order.
 *
 * @return array<int,array<string,mixed>>
 */
function sendbeam_placements() {
	$stored = get_option( SENDBEAM_PLACEMENTS_OPTION, array() );
	$out    = array();
	foreach ( is_array( $stored ) ? $stored : array() as $rule ) {
		if ( is_array( $rule ) ) {
			$out[] = array_merge( sendbeam_placement_defaults(), $rule );
		}
	}
	return $out;
}

/**
 * Does a rule that is switched on put this form inside posts?
 *
 * @param string $form_id Form ID.
 * @return bool
 */
function sendbeam_form_in_posts( $form_id ) {
	foreach ( sendbeam_placements() as $rule ) {
		if ( ! empty( $rule['enabled'] ) && 0 === strcasecmp( (string) $rule['form'], (string) $form_id ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Clean one posted rule.
 *
 * @param array $raw Raw input (already unslashed).
 * @return array<string,mixed>
 */
function sendbeam_clean_placement( $raw ) {
	$d   = sendbeam_placement_defaults();
	$out = $d;

	$form           = isset( $raw['form'] ) ? strtolower( trim( sanitize_text_field( $raw['form'] ) ) ) : '';
	$out['form']    = sendbeam_is_form_id( $form ) ? $form : '';
	$out['enabled'] = empty( $raw['enabled'] ) ? 0 : 1;
	$out['scope']   = isset( $raw['scope'] ) && 'cats' === $raw['scope'] ? 'cats' : 'all';

	$cats = array();
	if ( isset( $raw['cats'] ) && is_array( $raw['cats'] ) ) {
		foreach ( $raw['cats'] as $id ) {
			$id = absint( $id );
			if ( $id > 0 && term_exists( $id, 'category' ) ) {
				$cats[] = $id;
			}
		}
	}
	$out['cats']     = array_values( array_unique( $cats ) );
	$out['children'] = empty( $raw['children'] ) ? 0 : 1;

	$where        = isset( $raw['where'] ) ? sanitize_key( $raw['where'] ) : '';
	$out['where'] = isset( sendbeam_placement_wheres()[ $where ] ) ? $where : $d['where'];
	$out['n']     = isset( $raw['n'] ) ? max( 1, min( 50, (int) $raw['n'] ) ) : $d['n'];

	// "Posts in these categories" with none ticked is a rule for nothing.
	if ( 'cats' === $out['scope'] && empty( $out['cats'] ) ) {
		$out['enabled'] = 0;
	}
	return $out;
}

/** Save the rules (Forms screen). Order is the order they were posted in. */
function sendbeam_handle_save_placements() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'sendbeam' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'sendbeam_save_placements' );

	$rules = array();
	// Each field of each rule is sanitised in sendbeam_clean_placement().
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$posted = isset( $_POST['sendbeam_placement'] ) && is_array( $_POST['sendbeam_placement'] ) ? wp_unslash( $_POST['sendbeam_placement'] ) : array();
	foreach ( $posted as $raw ) {
		if ( ! is_array( $raw ) ) {
			continue;
		}
		$clean = sendbeam_clean_placement( $raw );
		if ( '' === $clean['form'] ) {
			continue; // A row with no form is an empty row, not a rule.
		}
		$rules[] = $clean;
	}
	update_option( SENDBEAM_PLACEMENTS_OPTION, array_slice( $rules, 0, 50 ), false );
	update_option( SENDBEAM_TOPIC_OPTION, empty( $_POST['sendbeam_topic_tags'] ) ? 0 : 1, false );

	wp_safe_redirect( add_query_arg( 'sendbeam_rules_saved', '1', sendbeam_tab_url( 'forms' ) ) . '#sendbeam-inpost' );
	exit;
}

/* ─────────────────────────────────────────────────── which rule, if any ── */

/**
 * How specific a rule is for a post with these categories; -1 when it does not apply.
 *
 * Scores:
 *   every post                                   0
 *   a parent of one of the post's categories     100 + that parent's depth
 *   one of the post's own categories             200 + that category's depth
 *
 * @param array $rule     Rule.
 * @param int[] $post_cat The post's category IDs.
 * @param array $ancestry Category ID => its ancestor IDs.
 * @return int
 */
function sendbeam_placement_score( $rule, $post_cat, $ancestry ) {
	if ( 'all' === $rule['scope'] ) {
		return 0;
	}
	$best = -1;
	foreach ( $rule['cats'] as $cat ) {
		$cat = (int) $cat;
		if ( in_array( $cat, $post_cat, true ) ) {
			$depth = isset( $ancestry[ $cat ] ) ? count( $ancestry[ $cat ] ) : 0;
			$best  = max( $best, 200 + $depth );
			continue;
		}
		if ( ! empty( $rule['children'] ) ) {
			foreach ( $post_cat as $own ) {
				if ( isset( $ancestry[ $own ] ) && in_array( $cat, $ancestry[ $own ], true ) ) {
					$depth = isset( $ancestry[ $cat ] ) ? count( $ancestry[ $cat ] ) : 0;
					$best  = max( $best, 100 + $depth );
				}
			}
		}
	}
	return $best;
}

/**
 * The one rule for this post, or null.
 *
 * @param int $post_id Post ID.
 * @return array|null
 */
function sendbeam_placement_for_post( $post_id ) {
	$rules = sendbeam_placements();
	if ( empty( $rules ) ) {
		return null;
	}
	$post_cat = array_map( 'intval', wp_get_post_categories( $post_id ) );
	$ancestry = array();
	foreach ( $rules as $rule ) {
		foreach ( array_merge( $post_cat, array_map( 'intval', (array) $rule['cats'] ) ) as $cat ) {
			if ( ! isset( $ancestry[ $cat ] ) ) {
				$ancestry[ $cat ] = array_map( 'intval', get_ancestors( $cat, 'category', 'taxonomy' ) );
			}
		}
	}

	$best  = null;
	$score = -1;
	foreach ( $rules as $rule ) {
		if ( empty( $rule['enabled'] ) || ! sendbeam_is_form_id( $rule['form'] ) || sendbeam_form_gone( $rule['form'] ) ) {
			continue;
		}
		$s = sendbeam_placement_score( $rule, $post_cat, $ancestry );
		if ( $s > $score ) { // Strictly greater: on a tie, the rule higher in the list keeps it.
			$best  = $rule;
			$score = $s;
		}
	}
	return $best;
}

/* ─────────────────────────────────────────────────────────── the filter ── */

/**
 * Does this post already show a SendBeam form of its own?
 *
 * @param WP_Post $post Post.
 * @return bool
 */
function sendbeam_post_has_own_form( $post ) {
	$content = (string) $post->post_content;
	return has_block( 'sendbeam/form', $post )
		|| has_shortcode( $content, 'sendbeam_form' )
		|| has_shortcode( $content, 'sendbeam_contact' )
		|| has_shortcode( $content, 'sendbeam_popup_button' );
}

/**
 * Add the matching form to a single post's content.
 *
 * @param string $content Post content, as rendered so far.
 * @return string
 */
function sendbeam_placement_filter( $content ) {
	if ( is_admin() || is_feed() || ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	if ( doing_filter( 'get_the_excerpt' ) || doing_filter( 'wp_trim_excerpt' ) ) {
		return $content;
	}
	if ( ( function_exists( 'amp_is_request' ) && amp_is_request() ) || ( function_exists( 'is_amp_endpoint' ) && is_amp_endpoint() ) ) {
		return $content;
	}
	$post = get_post();
	if ( ! $post || (int) get_queried_object_id() !== (int) $post->ID || post_password_required( $post ) ) {
		return $content;
	}
	if ( get_post_meta( $post->ID, SENDBEAM_NO_FORM_META, true ) || sendbeam_post_has_own_form( $post ) ) {
		return $content;
	}
	$rule = sendbeam_placement_for_post( $post->ID );
	if ( null === $rule ) {
		return $content;
	}
	$html = sendbeam_form_html( $rule['form'], 520, __( 'Newsletter sign-up', 'sendbeam' ) );
	if ( '' === $html ) {
		return $content;
	}
	return sendbeam_insert_into_content( $content, '<div class="sendbeam-form-wrap sendbeam-inpost">' . $html . '</div>', $rule['where'], (int) $rule['n'] );
}

/**
 * Where each top-level paragraph of this HTML ends.
 *
 * A paragraph inside a quote, a list, a table, a column, a group or any other
 * container is not counted, and nothing is ever inserted inside one: putting
 * a form in a blockquote or a column would break the layout the author made.
 * Script, style and pre contents are skipped whole.
 *
 * @param string $html HTML.
 * @return int[] Byte offsets just after each top-level </p>.
 */
function sendbeam_paragraph_ends( $html ) {
	$containers = array( 'div', 'blockquote', 'figure', 'ul', 'ol', 'li', 'table', 'section', 'details', 'aside', 'form', 'nav', 'header', 'footer', 'article', 'main', 'dl', 'fieldset', 'iframe', 'video', 'audio', 'picture', 'object', 'svg', 'math', 'template', 'figcaption' );
	$raw        = array( 'script', 'style', 'pre', 'textarea', 'noscript' );
	$ends       = array();
	$depth      = 0;
	$offset     = 0;
	$length     = strlen( $html );

	while ( $offset < $length && preg_match( '#<(/?)([a-zA-Z][a-zA-Z0-9-]*)\b[^>]*>#', $html, $m, PREG_OFFSET_CAPTURE, $offset ) ) {
		$tag     = strtolower( $m[2][0] );
		$closing = '/' === $m[1][0];
		$end     = $m[0][1] + strlen( $m[0][0] );
		$offset  = $end;

		if ( ! $closing && in_array( $tag, $raw, true ) ) {
			$close = stripos( $html, '</' . $tag, $end );
			if ( false === $close ) {
				break;
			}
			$gt     = strpos( $html, '>', $close );
			$offset = false === $gt ? $length : $gt + 1;
			continue;
		}
		if ( in_array( $tag, $containers, true ) ) {
			if ( '/>' === substr( $m[0][0], -2 ) ) {
				continue;
			}
			$depth = $closing ? max( 0, $depth - 1 ) : $depth + 1;
			continue;
		}
		if ( 'p' === $tag && $closing && 0 === $depth ) {
			$ends[] = $end;
		}
	}
	return $ends;
}

/**
 * Put $insert into $content at the rule's position.
 *
 * After paragraph N, or in the middle (after half the paragraphs, rounded up);
 * a post with fewer paragraphs than that gets the form at the end.
 *
 * @param string $content Content.
 * @param string $insert  HTML to add.
 * @param string $where   after|middle|end.
 * @param int    $n       Paragraph number, for "after".
 * @return string
 */
function sendbeam_insert_into_content( $content, $insert, $where, $n = 3 ) {
	if ( 'end' === $where ) {
		return $content . "\n" . $insert;
	}
	$ends  = sendbeam_paragraph_ends( $content );
	$total = count( $ends );
	$after = 'middle' === $where ? (int) ceil( $total / 2 ) : max( 1, (int) $n );
	if ( 0 === $total || $after > $total || ( 'middle' === $where && $after >= $total ) ) {
		return $content . "\n" . $insert;
	}
	$at = $ends[ $after - 1 ];
	return substr( $content, 0, $at ) . "\n" . $insert . "\n" . substr( $content, $at );
}

/* ───────────────────────────────────────────── "no form here", per post ── */

/** The per-post switch, readable and writable in the block editor by people who may edit the post. */
function sendbeam_register_no_form_meta() {
	register_post_meta(
		'post',
		SENDBEAM_NO_FORM_META,
		array(
			'type'          => 'boolean',
			'single'        => true,
			'default'       => false,
			'show_in_rest'  => true,
			'auth_callback' => static function ( $allowed, $meta_key, $post_id ) {
				return current_user_can( 'edit_post', $post_id );
			},
		)
	);
}

/** A small box beside the post editor, only when some rule could add a form. */
function sendbeam_add_no_form_box() {
	if ( empty( sendbeam_placements() ) ) {
		return;
	}
	add_meta_box( 'sendbeam-no-form', __( 'SendBeam', 'sendbeam' ), 'sendbeam_no_form_box', 'post', 'side', 'low' );
}

/**
 * The box.
 *
 * @param WP_Post $post Post.
 */
function sendbeam_no_form_box( $post ) {
	wp_nonce_field( 'sendbeam_no_form', 'sendbeam_no_form_nonce' );
	printf(
		'<label><input type="checkbox" name="sendbeam_no_form" value="1" %1$s /> %2$s</label>',
		checked( (bool) get_post_meta( $post->ID, SENDBEAM_NO_FORM_META, true ), true, false ),
		esc_html__( 'Do not add a sign-up form to this post', 'sendbeam' )
	);
}

/**
 * Save the box.
 *
 * @param int $post_id Post ID.
 */
function sendbeam_save_no_form_box( $post_id ) {
	if ( ! isset( $_POST['sendbeam_no_form_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['sendbeam_no_form_nonce'] ) ), 'sendbeam_no_form' ) ) {
		return;
	}
	if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	if ( empty( $_POST['sendbeam_no_form'] ) ) {
		delete_post_meta( $post_id, SENDBEAM_NO_FORM_META );
	} else {
		update_post_meta( $post_id, SENDBEAM_NO_FORM_META, true );
	}
}

/* ──────────────────────────────────────────────────── the page's topic ── */

/**
 * Tag sign-ups with the post's category?
 *
 * @return bool
 */
function sendbeam_topic_tags_on() {
	return (bool) get_option( SENDBEAM_TOPIC_OPTION, 1 );
}

/**
 * The topic of the page being shown: a single post's main category, or ''.
 *
 * The main category is the one an SEO plugin marks as primary (Yoast SEO,
 * Rank Math), else the post's first category. "Uncategorized" (the default
 * category) is not a topic. Held to the same rules SendBeam applies to a tag
 * value, so what is sent is what will be used.
 *
 * @return string
 */
function sendbeam_page_topic() {
	if ( is_admin() || ! sendbeam_topic_tags_on() || ! is_singular( 'post' ) ) {
		return '';
	}
	$post_id = (int) get_queried_object_id();
	$cats    = array_map( 'intval', wp_get_post_categories( $post_id ) );
	if ( empty( $cats ) ) {
		return '';
	}
	$primary = 0;
	foreach ( array( '_yoast_wpseo_primary_category', 'rank_math_primary_category' ) as $key ) {
		$id = (int) get_post_meta( $post_id, $key, true );
		if ( $id > 0 && in_array( $id, $cats, true ) ) {
			$primary = $id;
			break;
		}
	}
	$default = (int) get_option( 'default_category' );
	if ( 0 === $primary ) {
		foreach ( $cats as $id ) {
			if ( $id !== $default ) {
				$primary = $id;
				break;
			}
		}
	}
	if ( 0 === $primary || $primary === $default ) {
		return '';
	}
	$term = get_term( $primary, 'category' );
	if ( ! $term || is_wp_error( $term ) ) {
		return '';
	}
	return sendbeam_clean_topic( $term->name );
}

/**
 * A category name as SendBeam accepts a tag value: at most 40 characters,
 * letters and digits and a few separators. Anything else is not sent.
 *
 * @param string $name Category name.
 * @return string
 */
function sendbeam_clean_topic( $name ) {
	$name = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $name ), ENT_QUOTES, 'UTF-8' ) ) );
	// A typographer's apostrophe is the same word to a person; SendBeam takes the plain one.
	$name = str_replace( array( "\u{2019}", "\u{2018}" ), "'", $name );
	$len  = function_exists( 'mb_strlen' ) ? mb_strlen( $name ) : strlen( $name );
	if ( '' === $name || $len > 40 || ! preg_match( "/^[\\p{L}\\p{N}][\\p{L}\\p{N} &'().,\\/_+-]*$/u", $name ) ) {
		return '';
	}
	return $name;
}

<?php
/**
 * Quick actions: set up one goal by answering a few questions.
 *
 * Every other screen in this plugin is organised the way the plugin is
 * built — forms here, pop-ups there, form plugins under Audience — which is
 * only easy for somebody who already knows where things live. Quick actions
 * start from what the person wants ("show a pop-up") and ask only what that
 * needs, with our recommended answer already picked at every step, so a
 * beginner can press Continue all the way through.
 *
 * How a flow runs:
 *  1. Questions. One page; with JavaScript one step shows at a time and the
 *     follow-up questions appear under the answer that needs them. Without
 *     it every step shows at once.
 *  2. Continue posts the answers to admin-post.php, which cleans them
 *     against the same definitions that drew them, keeps them for an hour
 *     under a token, and redirects to the Check page. Everything on the
 *     Check page — the summary and the list of what will happen — comes from
 *     the same PHP that does the work, so it cannot promise one thing and do
 *     another.
 *  3. Set it up runs each step in order and records what it made, so if
 *     step three fails, trying again does not make a second list.
 *
 * A quick action writes the plugin's normal settings and nothing of its own:
 * the Pop-ups, Forms, Audience and Site email screens show exactly what it
 * set up, and that is where it is changed later.
 *
 * @package SendBeam
 */

defined( 'ABSPATH' ) || exit;

/** Goals finished through a quick action, with when: some leave no other trace. */
const SENDBEAM_QUICK_DONE_OPTION = 'sendbeam_quick_done';
/** How long answers wait between the questions and Set it up. */
const SENDBEAM_QUICK_TTL = HOUR_IN_SECONDS;

add_action( 'admin_post_sendbeam_quick', 'sendbeam_quick_handle_post' );

/* ──────────────────────────────────────────────────────────── the goals ── */

/**
 * Every goal this site can use, in the order they are offered.
 *
 * A goal that cannot apply here (no WooCommerce, no other form plugin, no
 * newsletter plugin to import from) is left out rather than shown and
 * refused.
 *
 * @return array<string,array{title:string,blurb:string,icon:string,questions:int,minutes:int,change:string}>
 */
function sendbeam_quick_goals() {
	$goals = array(
		'signups' => array(
			'title'     => __( 'Collect newsletter sign-ups', 'sendbeam' ),
			'blurb'     => __( 'Put a sign-up form in your posts, on a page of its own, or both.', 'sendbeam' ),
			'icon'      => 'mail',
			'questions' => 3,
			'minutes'   => 1,
			'change'    => 'sendbeam-forms',
		),
		'popup'   => array(
			'title'     => __( 'Show a pop-up', 'sendbeam' ),
			'blurb'     => __( 'Ask visitors to join, at the right moment and on the right pages.', 'sendbeam' ),
			'icon'      => 'popup',
			'questions' => 5,
			'minutes'   => 2,
			'change'    => 'sendbeam-popups',
		),
		'contact' => array(
			'title'     => __( 'Add a contact form', 'sendbeam' ),
			'blurb'     => __( 'Let people message you. Spam is blocked, and messages arrive by email.', 'sendbeam' ),
			'icon'      => 'chat',
			'questions' => 3,
			'minutes'   => 1,
			'change'    => 'sendbeam-forms',
		),
	);

	$plugins = sendbeam_quick_form_plugins();
	if ( $plugins ) {
		$goals['forms'] = array(
			'title'     => __( 'Add sign-ups from my other forms', 'sendbeam' ),
			/* translators: %s: the form plugins found, e.g. "Contact Form 7 and WPForms" */
			'blurb'     => sprintf( __( 'Found on this site: %s. People who tick a box join your list.', 'sendbeam' ), wp_sprintf_l( '%l', array_values( $plugins ) ) ),
			'icon'      => 'list',
			'questions' => 4,
			'minutes'   => 2,
			'change'    => 'sendbeam-audience',
		);
	}

	if ( class_exists( 'WooCommerce' ) ) {
		$goals['shop'] = array(
			'title'     => __( 'Turn shoppers into subscribers', 'sendbeam' ),
			'blurb'     => __( 'A box at checkout, carts people leave behind, and your orders in SendBeam.', 'sendbeam' ),
			'icon'      => 'cart',
			'questions' => 3,
			'minutes'   => 2,
			'change'    => 'sendbeam-ecommerce',
		);
	}

	$goals['mail'] = array(
		'title'     => __( 'Send my site\'s emails through SendBeam', 'sendbeam' ),
		'blurb'     => __( 'Order emails, password resets and form notices, delivered properly.', 'sendbeam' ),
		'icon'      => 'plane',
		'questions' => 2,
		'minutes'   => 1,
		'change'    => 'sendbeam-mail',
	);

	if ( sendbeam_import_found() ) {
		$goals['import'] = array(
			'title'     => __( 'Bring in people I already have', 'sendbeam' ),
			'blurb'     => __( 'Move the subscribers from your old newsletter plugin, with their consent records.', 'sendbeam' ),
			'icon'      => 'people',
			'questions' => 3,
			'minutes'   => 1,
			'change'    => 'sendbeam-audience',
		);
	}

	return $goals;
}

/**
 * Has this goal been set up, by a quick action or by hand?
 *
 * Where the plugin's own settings can answer, they do, so a pop-up made on
 * the Pop-ups screen counts. The rest fall back to the record a quick
 * action leaves.
 *
 * @param string $goal Goal key.
 * @return bool
 */
function sendbeam_quick_is_done( $goal ) {
	switch ( $goal ) {
		case 'popup':
			foreach ( sendbeam_popups() as $rule ) {
				if ( ! empty( $rule['enabled'] ) && sendbeam_is_form_id( $rule['form'] ) ) {
					return true;
				}
			}
			return false;
		case 'contact':
			$settings = sendbeam_settings();
			return sendbeam_is_form_id( (string) $settings['contact_form'] );
		case 'signups':
			foreach ( sendbeam_placements() as $rule ) {
				if ( ! empty( $rule['enabled'] ) && sendbeam_is_form_id( $rule['form'] ) ) {
					return true;
				}
			}
			break;
		case 'shop':
			$sync = sendbeam_sync_settings();
			$shop = sendbeam_ecommerce_settings();
			return ! empty( $sync['woocommerce'] ) && $sync['lists'] && ( ! empty( $shop['order_placed'] ) || ! empty( $shop['cart_abandoned'] ) );
		case 'mail':
			return sendbeam_mail_enabled();
	}
	$done = get_option( SENDBEAM_QUICK_DONE_OPTION, array() );
	return is_array( $done ) && ! empty( $done[ $goal ] );
}

/**
 * Remember that a goal was finished here.
 *
 * @param string $goal Goal key.
 */
function sendbeam_quick_mark_done( $goal ) {
	$done = get_option( SENDBEAM_QUICK_DONE_OPTION, array() );
	$done = is_array( $done ) ? $done : array();

	$done[ $goal ] = time();
	update_option( SENDBEAM_QUICK_DONE_OPTION, $done, false );
}

/**
 * The URL of the hub, or of one goal's flow.
 *
 * @param string $goal Goal key, or '' for the hub.
 * @param array  $args Extra query arguments.
 * @return string
 */
function sendbeam_quick_url( $goal = '', $args = array() ) {
	$url = sendbeam_page_url( 'sendbeam-quick' );
	if ( '' !== $goal ) {
		$args = array_merge( array( 'goal' => $goal ), $args );
	}
	return $args ? add_query_arg( array_map( 'rawurlencode', $args ), $url ) : $url;
}

/* ─────────────────────────────────────────────────── what this site has ── */

/**
 * The form plugins on this site that Quick actions can connect, by key.
 *
 * Gravity Forms and Elementor Pro are listed too: their forms are set up
 * inside those plugins, and the flow says so and links there.
 *
 * @return array<string,string> Key => plugin name.
 */
function sendbeam_quick_form_plugins() {
	$out = array();
	if ( class_exists( 'WPCF7_ContactForm' ) ) {
		$out['cf7'] = 'Contact Form 7';
	}
	if ( function_exists( 'wpforms' ) ) {
		$out['wpforms'] = 'WPForms';
	}
	if ( class_exists( '\FluentForm\App\Models\Form' ) ) {
		$out['fluent'] = 'Fluent Forms';
	}
	if ( class_exists( 'GFForms' ) ) {
		$out['gravity'] = 'Gravity Forms';
	}
	if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
		$out['elementor'] = 'Elementor Pro';
	}
	return $out;
}

/**
 * The site's own name as a quick action names things after it.
 *
 * @return string
 */
function sendbeam_quick_site() {
	return sendbeam_create_site_name();
}

/**
 * The workspace's lists, id => name, with how many people when SendBeam says.
 *
 * @return array<string,string>
 */
function sendbeam_quick_lists() {
	$lists = sendbeam_lists();
	$out   = array();
	if ( is_array( $lists ) ) {
		foreach ( $lists as $list ) {
			if ( ! isset( $list['id'], $list['name'] ) ) {
				continue;
			}
			$count = null;
			foreach ( array( 'contact_count', 'contacts_count', 'count', 'subscribers' ) as $key ) {
				if ( isset( $list[ $key ] ) && is_numeric( $list[ $key ] ) ) {
					$count = (int) $list[ $key ];
					break;
				}
			}
			$out[ (string) $list['id'] ] = null === $count
				? (string) $list['name']
				/* translators: 1: list name, 2: number of people */
				: sprintf( _n( '%1$s (%2$s person)', '%1$s (%2$s people)', $count, 'sendbeam' ), (string) $list['name'], number_format_i18n( $count ) );
		}
	}
	return $out;
}

/**
 * The name a new list gets, and the list of that name if one is already there.
 *
 * Every quick action that needs a newsletter list offers the same one, so
 * running three of them makes one list, not three.
 *
 * @return array{name:string,id:string}
 */
function sendbeam_quick_newsletter_list() {
	/* translators: %s: the site name */
	$name  = sprintf( __( '%s newsletter', 'sendbeam' ), sendbeam_quick_site() );
	$lists = sendbeam_lists();
	if ( is_array( $lists ) ) {
		foreach ( $lists as $list ) {
			if ( isset( $list['id'], $list['name'] ) && 0 === strcasecmp( trim( (string) $list['name'] ), $name ) ) {
				return array(
					'name' => $name,
					'id'   => (string) $list['id'],
				);
			}
		}
	}
	return array(
		'name' => $name,
		'id'   => '',
	);
}

/**
 * The workspace's sign-up forms, id => name.
 *
 * @return array<string,string>
 */
function sendbeam_quick_signup_forms() {
	$out     = array();
	$choices = sendbeam_form_choices( 'signup' );
	if ( is_array( $choices ) ) {
		foreach ( $choices as $id => $label ) {
			if ( sendbeam_is_form_id( (string) $id ) ) {
				$out[ (string) $id ] = is_array( $label ) && isset( $label['name'] ) ? (string) $label['name'] : (string) $label;
			}
		}
	}
	return $out;
}

/**
 * This site's page about contacting it, if it has one: the page called
 * Contact, or with the address /contact/ or /contact-us/.
 *
 * @return WP_Post|null
 */
function sendbeam_quick_contact_page() {
	foreach ( array( 'contact', 'contact-us' ) as $slug ) {
		$page = get_page_by_path( $slug );
		if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
			return $page;
		}
	}
	return null;
}

/**
 * Published pages, id => title, for a picker.
 *
 * @return array<string,string>
 */
function sendbeam_quick_pages() {
	$out = array();
	foreach ( get_pages( array( 'post_status' => 'publish' ) ) as $page ) {
		$title                     = trim( (string) $page->post_title );
		$out[ (string) $page->ID ] = '' !== $title ? $title : sprintf( '#%d', $page->ID );
	}
	return $out;
}

/* ──────────────────────────────────────────────────────── the questions ── */

/**
 * The shared "what should people join?" questions: a new form or one the
 * workspace has, and for a new one, a new list or one it has.
 *
 * @param string $title The question, in the words this goal needs.
 * @return array<int,array<string,mixed>>
 */
function sendbeam_quick_join_fields( $title ) {
	$forms      = sendbeam_quick_signup_forms();
	$lists      = sendbeam_quick_lists();
	$newsletter = sendbeam_quick_newsletter_list();
	$can_create = sendbeam_can_create();

	$form_options = array(
		'new'  => array(
			'label'    => __( 'A new sign-up form, made for you', 'sendbeam' ),
			'hint'     => __( 'Name and email, in your site\'s colours. You can change it in SendBeam later.', 'sendbeam' ),
			'rec'      => $can_create,
			'disabled' => $can_create ? '' : __( 'This site was not given permission to create forms. Reconnect and tick "Create forms, lists and pop-ups" to use this.', 'sendbeam' ),
		),
		'have' => array(
			'label' => __( 'A form I already have', 'sendbeam' ),
			'hint'  => __( 'Choose one of your SendBeam sign-up forms.', 'sendbeam' ),
			'rec'   => ! $can_create,
		),
	);
	if ( ! $forms ) {
		unset( $form_options['have'] );
	}

	$list_options = array(
		'new'  => array(
			/* translators: %s: the new list's name */
			'label' => sprintf( __( 'A new list: "%s"', 'sendbeam' ), $newsletter['name'] ),
			'hint'  => __( 'Keeps these sign-ups together, so you can email them as a group.', 'sendbeam' ),
			'rec'   => '' === $newsletter['id'],
		),
		'have' => array(
			'label' => __( 'A list I already have', 'sendbeam' ),
			'hint'  => __( 'Add them to people you already email.', 'sendbeam' ),
			'rec'   => '' !== $newsletter['id'],
		),
	);
	if ( '' !== $newsletter['id'] ) {
		unset( $list_options['new'] );
	}
	if ( ! $lists ) {
		unset( $list_options['have'] );
	}

	return array(
		array(
			'name'    => 'form',
			'type'    => 'choice',
			'title'   => $title,
			'summary' => __( 'People join', 'sendbeam' ),
			'options' => $form_options,
			'default' => $can_create || ! $forms ? 'new' : 'have',
		),
		array(
			'name'    => 'form_id',
			'type'    => 'select',
			'title'   => __( 'Which form?', 'sendbeam' ),
			'options' => $forms,
			'default' => (string) key( $forms ),
			'when'    => array( 'form', array( 'have' ) ),
			'sub'     => true,
		),
		array(
			'name'    => 'list',
			'type'    => 'choice',
			'title'   => __( 'Which list should they join?', 'sendbeam' ),
			'options' => $list_options,
			'default' => '' !== $newsletter['id'] || ! isset( $list_options['new'] ) ? 'have' : 'new',
			'when'    => array( 'form', array( 'new' ) ),
		),
		array(
			'name'    => 'list_id',
			'type'    => 'select',
			'title'   => __( 'Which list?', 'sendbeam' ),
			'options' => $lists,
			'default' => '' !== $newsletter['id'] ? $newsletter['id'] : (string) key( $lists ),
			'when'    => array( 'list', array( 'have' ) ),
			'sub'     => true,
		),
	);
}

/**
 * The shared "which list?" question for things that are not a SendBeam form.
 *
 * @param string $title The question.
 * @return array<int,array<string,mixed>>
 */
function sendbeam_quick_list_fields( $title ) {
	$lists      = sendbeam_quick_lists();
	$newsletter = sendbeam_quick_newsletter_list();
	$options    = array();
	if ( '' === $newsletter['id'] ) {
		$options['new'] = array(
			/* translators: %s: the new list's name */
			'label' => sprintf( __( 'A new list: "%s"', 'sendbeam' ), $newsletter['name'] ),
			'hint'  => __( 'Keeps these sign-ups together, so you can email them as a group.', 'sendbeam' ),
			'rec'   => true,
		);
	}
	if ( $lists ) {
		$options['have'] = array(
			'label' => __( 'A list I already have', 'sendbeam' ),
			'hint'  => __( 'Add them to people you already email.', 'sendbeam' ),
			'rec'   => '' !== $newsletter['id'],
		);
	}
	return array(
		array(
			'name'    => 'list',
			'type'    => 'choice',
			'title'   => $title,
			'summary' => __( 'List', 'sendbeam' ),
			'options' => $options,
			'default' => isset( $options['new'] ) ? 'new' : 'have',
		),
		array(
			'name'    => 'list_id',
			'type'    => 'select',
			'title'   => __( 'Which list?', 'sendbeam' ),
			'options' => $lists,
			'default' => '' !== $newsletter['id'] ? $newsletter['id'] : (string) key( $lists ),
			'when'    => array( 'list', array( 'have' ) ),
			'sub'     => true,
		),
	);
}

/**
 * Every step of one goal, each a label for the step list and its questions.
 *
 * Field types: choice (cards to pick one), chips (small buttons to pick
 * one), select, text, checks (tick any), note and warn (words, no answer),
 * fixed (a value carried along, never shown). `when` is
 * array( field, values ): the question is asked only when that field is
 * asked and its answer is one of those values.
 *
 * @param string $goal    Goal key.
 * @param array  $context Things the flow was started with, such as a form to preselect.
 * @return array<int,array{label:string,fields:array<int,array<string,mixed>>}>
 */
function sendbeam_quick_steps( $goal, $context = array() ) {
	$site = sendbeam_quick_site();

	switch ( $goal ) {
		case 'popup':
			return array(
				array(
					'label'  => __( 'What they join', 'sendbeam' ),
					'fields' => sendbeam_quick_join_fields( __( 'What should people join?', 'sendbeam' ) ),
				),
				array(
					'label'  => __( 'When', 'sendbeam' ),
					'fields' => array(
						array(
							'name'    => 'trigger',
							'type'    => 'choice',
							'title'   => __( 'When should it appear?', 'sendbeam' ),
							'summary' => __( 'When', 'sendbeam' ),
							'options' => array(
								'timer'  => array(
									'label' => __( 'A few seconds after they arrive', 'sendbeam' ),
									'hint'  => __( 'Gives people a moment to look around first.', 'sendbeam' ),
									'rec'   => true,
								),
								'scroll' => array(
									'label' => __( 'When they have scrolled part of the way down', 'sendbeam' ),
									'hint'  => __( 'Shows to people who are reading, not leaving.', 'sendbeam' ),
								),
								'exit'   => array(
									'label' => __( 'When they are about to leave', 'sendbeam' ),
									'hint'  => __( 'Computers only: on a phone there is no mouse to watch.', 'sendbeam' ),
								),
								'button' => array(
									'label' => __( 'From a small button in the corner', 'sendbeam' ),
									'hint'  => __( 'Nothing jumps out. People open it when they want.', 'sendbeam' ),
								),
								'manual' => array(
									'label' => __( 'Only from a button I put on a page', 'sendbeam' ),
									'hint'  => __( 'You decide exactly where it can be opened.', 'sendbeam' ),
								),
							),
							'default' => 'timer',
						),
						array(
							'name'    => 'delay',
							'type'    => 'chips',
							'title'   => __( 'How many seconds?', 'sendbeam' ),
							'options' => array(
								'5'  => __( '5 seconds', 'sendbeam' ),
								'10' => __( '10 seconds', 'sendbeam' ),
								'20' => __( '20 seconds', 'sendbeam' ),
								'30' => __( '30 seconds', 'sendbeam' ),
							),
							'default' => '10',
							'when'    => array( 'trigger', array( 'timer' ) ),
							'sub'     => true,
						),
						array(
							'name'    => 'scroll',
							'type'    => 'chips',
							'title'   => __( 'How far down the page?', 'sendbeam' ),
							'options' => array(
								'25' => '25%',
								'50' => '50%',
								'75' => '75%',
							),
							'default' => '50',
							'when'    => array( 'trigger', array( 'scroll' ) ),
							'sub'     => true,
						),
						array(
							'name'    => 'label',
							'type'    => 'text',
							'title'   => __( 'What should the button say?', 'sendbeam' ),
							'default' => __( 'Join our newsletter', 'sendbeam' ),
							'max'     => 30,
							'require' => true,
							'when'    => array( 'trigger', array( 'button' ) ),
							'sub'     => true,
						),
						array(
							'name' => 'manual_note',
							'type' => 'note',
							'text' => __( 'After you press Set it up, we show you the button to put on any page, as a shortcode.', 'sendbeam' ),
							'when' => array( 'trigger', array( 'manual' ) ),
							'sub'  => true,
						),
					),
				),
				array(
					'label'  => __( 'Where', 'sendbeam' ),
					'fields' => array(
						array(
							'name'    => 'where',
							'type'    => 'choice',
							'title'   => __( 'Where should it show?', 'sendbeam' ),
							'summary' => __( 'Where', 'sendbeam' ),
							'options' => array(
								'everywhere' => array(
									'label' => __( 'Every page', 'sendbeam' ),
									'hint'  => __( 'The most people see it.', 'sendbeam' ),
									'rec'   => true,
								),
								'home'       => array(
									'label' => __( 'Home page only', 'sendbeam' ),
									'hint'  => __( 'Quiet everywhere else.', 'sendbeam' ),
								),
								'posts'      => array(
									'label' => __( 'Blog posts only', 'sendbeam' ),
									'hint'  => __( 'For people already reading what you write.', 'sendbeam' ),
								),
								'pages'      => array(
									'label' => __( 'Pages only', 'sendbeam' ),
									'hint'  => __( 'Like About or Contact, not posts.', 'sendbeam' ),
								),
								'url'        => array(
									'label' => __( 'Only pages whose address contains…', 'sendbeam' ),
									'hint'  => __( 'For one section of the site.', 'sendbeam' ),
								),
							),
							'default' => 'everywhere',
						),
						array(
							'name'    => 'url',
							'type'    => 'text',
							'title'   => __( 'The address contains', 'sendbeam' ),
							'hint'    => __( 'For example /blog shows it on every page under /blog.', 'sendbeam' ),
							'default' => '/blog',
							'max'     => 200,
							'require' => true,
							'when'    => array( 'where', array( 'url' ) ),
							'sub'     => true,
						),
					),
				),
				array(
					'label'  => __( 'Look', 'sendbeam' ),
					'fields' => array(
						array(
							'name'    => 'style',
							'type'    => 'choice',
							'grid'    => true,
							'title'   => __( 'How should it look?', 'sendbeam' ),
							'summary' => __( 'Look', 'sendbeam' ),
							'options' => array(
								'split'     => array(
									'label' => __( 'Split with image', 'sendbeam' ),
									'hint'  => __( 'A picture beside the form.', 'sendbeam' ),
									'rec'   => true,
								),
								'editorial' => array(
									'label' => __( 'Editorial', 'sendbeam' ),
									'hint'  => __( 'Calm, centred, serif.', 'sendbeam' ),
								),
								'bold'      => array(
									'label' => __( 'Bold colour', 'sendbeam' ),
									'hint'  => __( 'Your brand colour, hard to miss.', 'sendbeam' ),
								),
								'slide'     => array(
									'label' => __( 'Slide-in', 'sendbeam' ),
									'hint'  => __( 'A small card in the corner. No dark background.', 'sendbeam' ),
								),
							),
							'default' => 'split',
						),
						array(
							'name'    => 'heading',
							'type'    => 'text',
							'title'   => __( 'Heading', 'sendbeam' ),
							'summary' => __( 'Heading', 'sendbeam' ),
							/* translators: %s: the site name */
							'default' => sprintf( __( 'Join the %s newsletter', 'sendbeam' ), $site ),
							'max'     => 80,
							'require' => true,
						),
						array(
							'name'    => 'blurb',
							'type'    => 'text',
							'title'   => __( 'A line under it', 'sendbeam' ),
							'hint'    => __( 'We wrote these from your site\'s name. Change them if you like.', 'sendbeam' ),
							'default' => __( 'News and offers by email. Unsubscribe any time.', 'sendbeam' ),
							'max'     => 200,
						),
					),
				),
				array(
					'label'  => __( 'How often', 'sendbeam' ),
					'fields' => array(
						array(
							'name'    => 'once',
							'type'    => 'choice',
							'title'   => __( 'After someone closes it', 'sendbeam' ),
							'summary' => __( 'After closing', 'sendbeam' ),
							'options' => array(
								'day'     => array(
									'label' => __( 'Hide it for a day', 'sendbeam' ),
									'hint'  => __( 'Friendly: they may be ready tomorrow.', 'sendbeam' ),
									'rec'   => true,
								),
								'week'    => array(
									'label' => __( 'Hide it for a week', 'sendbeam' ),
									'hint'  => __( 'For sites people visit every day.', 'sendbeam' ),
								),
								'forever' => array(
									'label' => __( 'Never show it to them again', 'sendbeam' ),
									'hint'  => __( 'One chance only.', 'sendbeam' ),
								),
								'never'   => array(
									'label' => __( 'Show it on every visit', 'sendbeam' ),
									'hint'  => __( 'Can annoy people. Best for a short offer.', 'sendbeam' ),
								),
							),
							'default' => 'day',
						),
					),
				),
			);

		case 'signups':
			$cats = array();
			foreach ( get_categories( array( 'hide_empty' => false ) ) as $cat ) {
				$cats[ (string) $cat->term_id ] = $cat->name;
			}
			$pages = sendbeam_quick_pages();
			return array(
				array(
					'label'  => __( 'Where', 'sendbeam' ),
					'fields' => array(
						array(
							'name'    => 'place',
							'type'    => 'choice',
							'title'   => __( 'Where should people find the form?', 'sendbeam' ),
							'summary' => __( 'Where', 'sendbeam' ),
							'options' => array(
								'posts' => array(
									'label' => __( 'In my blog posts', 'sendbeam' ),
									'hint'  => __( 'Added as each post is shown. No post is edited.', 'sendbeam' ),
									'rec'   => true,
								),
								'page'  => array(
									'label' => __( 'On a page of its own', 'sendbeam' ),
									'hint'  => __( 'A page you can link to from your menu, emails and social posts.', 'sendbeam' ),
								),
								'both'  => array(
									'label' => __( 'Both', 'sendbeam' ),
									'hint'  => __( 'In your posts, and on a page of its own.', 'sendbeam' ),
								),
							),
							'default' => 'posts',
						),
						array(
							'name'    => 'position',
							'type'    => 'chips',
							'title'   => __( 'Where in each post?', 'sendbeam' ),
							'options' => array(
								'after'  => __( 'After the 3rd paragraph', 'sendbeam' ),
								'middle' => __( 'In the middle', 'sendbeam' ),
								'end'    => __( 'At the end', 'sendbeam' ),
							),
							'default' => 'after',
							'when'    => array( 'place', array( 'posts', 'both' ) ),
							'sub'     => true,
						),
						array(
							'name'    => 'scope',
							'type'    => 'chips',
							'title'   => __( 'Which posts?', 'sendbeam' ),
							'options' => array(
								'all'  => __( 'Every post', 'sendbeam' ),
								'cats' => __( 'Posts in some categories', 'sendbeam' ),
							),
							'default' => 'all',
							'when'    => array( 'place', array( 'posts', 'both' ) ),
							'sub'     => true,
						),
						array(
							'name'    => 'cats',
							'type'    => 'checks',
							'title'   => __( 'Which categories?', 'sendbeam' ),
							'options' => $cats,
							'default' => array(),
							'require' => true,
							'when'    => array( 'scope', array( 'cats' ) ),
							'sub'     => true,
						),
						array(
							'name'    => 'page',
							'type'    => 'chips',
							'title'   => __( 'Which page?', 'sendbeam' ),
							'options' => $pages ? array(
								'new'  => __( 'A new page', 'sendbeam' ),
								'have' => __( 'A page I already have', 'sendbeam' ),
							) : array( 'new' => __( 'A new page', 'sendbeam' ) ),
							'default' => 'new',
							'when'    => array( 'place', array( 'page', 'both' ) ),
							'sub'     => true,
						),
						array(
							'name'    => 'page_title',
							'type'    => 'text',
							'title'   => __( 'Page title', 'sendbeam' ),
							'hint'    => __( 'It goes live straight away. Add it to your menu from Appearance.', 'sendbeam' ),
							'default' => __( 'Join our newsletter', 'sendbeam' ),
							'max'     => 80,
							'require' => true,
							'when'    => array( 'page', array( 'new' ) ),
							'sub'     => true,
						),
						array(
							'name'    => 'page_id',
							'type'    => 'select',
							'title'   => __( 'Add it to', 'sendbeam' ),
							'options' => $pages,
							'default' => (string) key( $pages ),
							'when'    => array( 'page', array( 'have' ) ),
							'sub'     => true,
						),
					),
				),
				array(
					'label'  => __( 'What they join', 'sendbeam' ),
					'fields' => sendbeam_quick_join_fields( __( 'What should people join?', 'sendbeam' ) ),
				),
				array(
					'label'  => __( 'Tags', 'sendbeam' ),
					'fields' => array(
						array(
							'name'    => 'topic',
							'type'    => 'choice',
							'title'   => __( 'Tag people with what they were reading?', 'sendbeam' ),
							'summary' => __( 'Tags', 'sendbeam' ),
							'options' => array(
								'yes' => array(
									'label' => __( 'Yes, tag them with the post\'s category', 'sendbeam' ),
									'hint'  => __( 'Someone who joins from a post about brewing is tagged "Brewing", so you can send them more of it.', 'sendbeam' ),
									'rec'   => true,
								),
								'no'  => array(
									'label' => __( 'No', 'sendbeam' ),
									'hint'  => __( 'Everyone joins the same way.', 'sendbeam' ),
								),
							),
							'default' => 'yes',
							'when'    => array( 'place', array( 'posts', 'both' ) ),
						),
						array(
							'name' => 'topic_skip',
							'type' => 'note',
							'text' => __( 'Nothing to ask here: tags come from the post someone is reading, and this form is on a page of its own. Press Continue.', 'sendbeam' ),
							'when' => array( 'place', array( 'page' ) ),
						),
					),
				),
			);

		case 'contact':
			$kinds = array(
				'new' => array(
					'label' => __( 'A new SendBeam contact form', 'sendbeam' ),
					'hint'  => __( 'Spam is blocked for you, and messages arrive by email.', 'sendbeam' ),
					'rec'   => true,
				),
			);
			if ( ! sendbeam_can_create() ) {
				$kinds['new']['disabled'] = __( 'This site was not given permission to create forms. Reconnect and tick "Create forms, lists and pop-ups" to use this.', 'sendbeam' );
				$kinds['new']['rec']      = false;
			}
			foreach ( sendbeam_quick_plugin_form_list() as $key => $form ) {
				$kinds[ 'plugin:' . $key ] = array(
					/* translators: 1: form plugin, 2: form title */
					'label' => sprintf( __( 'My %1$s form: %2$s', 'sendbeam' ), $form['plugin_label'], $form['title'] ),
					'hint'  => __( 'Keep the form you have, and add the people who send it to your list.', 'sendbeam' ),
					'badge' => __( 'Found on this site', 'sendbeam' ),
				);
			}
			$candidates = sendbeam_contact_notify_candidates();
			$account    = strtolower( (string) get_option( 'sendbeam_account_email', '' ) );
			$me         = strtolower( (string) wp_get_current_user()->user_email );
			$notify     = array();
			foreach ( $candidates as $i => $address ) {
				if ( $address === $account ) {
					$hint = __( 'The address you sign in to SendBeam with.', 'sendbeam' );
				} elseif ( $address === $me ) {
					$hint = __( 'Your address on this site.', 'sendbeam' );
				} else {
					$hint = __( 'This site\'s admin address.', 'sendbeam' );
				}
				$notify[ $address ] = array(
					'label' => $address,
					'hint'  => $hint,
					'rec'   => 0 === $i,
				);
			}
			$notify['other'] = array(
				'label' => __( 'Another address', 'sendbeam' ),
				'hint'  => __( 'One of your team, or an address on your own domain, such as orders@.', 'sendbeam' ),
			);
			$contact         = sendbeam_quick_contact_page();
			$places          = array();
			if ( $contact ) {
				$places['existing'] = array(
					/* translators: %s: the page's title */
					'label' => sprintf( __( 'On my "%s" page', 'sendbeam' ), get_the_title( $contact ) ),
					'hint'  => __( 'You already have this page. We add the form at the bottom.', 'sendbeam' ),
					'rec'   => true,
					'badge' => __( 'Found on this site', 'sendbeam' ),
				);
			}
			$places['page'] = array(
				'label' => __( 'On a new page', 'sendbeam' ),
				'hint'  => __( 'We make the page for you.', 'sendbeam' ),
				'rec'   => ! $contact,
			);
			$places['self'] = array(
				'label' => __( 'I will put it in myself', 'sendbeam' ),
				'hint'  => __( 'We give you a shortcode to place anywhere.', 'sendbeam' ),
			);
			return array(
				array(
					'label'  => __( 'Which form', 'sendbeam' ),
					'fields' => array(
						array(
							'name'    => 'kind',
							'type'    => 'choice',
							'title'   => __( 'Which form should people use?', 'sendbeam' ),
							'summary' => __( 'Form', 'sendbeam' ),
							'options' => $kinds,
							'default' => sendbeam_can_create() ? 'new' : (string) key( $kinds ),
						),
						array(
							'name' => 'kind_note',
							'type' => 'note',
							'text' => __( 'Continue takes you to the questions for your existing form.', 'sendbeam' ),
							'when' => array( 'kind', array_values( array_diff( array_keys( $kinds ), array( 'new' ) ) ) ),
							'sub'  => true,
						),
					),
				),
				array(
					'label'  => __( 'Who gets messages', 'sendbeam' ),
					'fields' => array(
						array(
							'name'    => 'notify',
							'type'    => 'choice',
							'title'   => __( 'Who should get the messages?', 'sendbeam' ),
							'summary' => __( 'Messages go to', 'sendbeam' ),
							'options' => $notify,
							'default' => (string) key( $notify ),
						),
						array(
							'name'     => 'notify_other',
							'type'     => 'text',
							'title'    => __( 'Which address?', 'sendbeam' ),
							'default'  => '',
							'max'      => 200,
							'validate' => 'email',
							'require'  => true,
							'when'     => array( 'notify', array( 'other' ) ),
							'sub'      => true,
						),
						array(
							'name' => 'notify_note',
							'type' => 'note',
							'text' => __( 'Messages can only go to your team or an address on your own domain, so nobody can use your form to send email to strangers.', 'sendbeam' ),
						),
					),
				),
				array(
					'label'  => __( 'Where it goes', 'sendbeam' ),
					'fields' => array(
						array(
							'name'    => 'place',
							'type'    => 'choice',
							'title'   => __( 'Where should it go?', 'sendbeam' ),
							'summary' => __( 'Where', 'sendbeam' ),
							'options' => $places,
							'default' => (string) key( $places ),
						),
						array(
							'name'    => 'page_title',
							'type'    => 'text',
							'title'   => __( 'Page title', 'sendbeam' ),
							'hint'    => __( 'It goes live straight away. Add it to your menu from Appearance.', 'sendbeam' ),
							'default' => $contact ? __( 'Get in touch', 'sendbeam' ) : __( 'Contact', 'sendbeam' ),
							'max'     => 80,
							'require' => true,
							'when'    => array( 'place', array( 'page' ) ),
							'sub'     => true,
						),
						array(
							'name'  => 'contact_page',
							'type'  => 'fixed',
							'value' => $contact ? (string) $contact->ID : '',
						),
					),
				),
			);

		case 'forms':
			return sendbeam_quick_forms_steps( isset( $context['form'] ) ? (string) $context['form'] : '' );

		case 'shop':
			$sync = sendbeam_sync_settings();
			return array(
				array(
					'label'  => __( 'Checkout', 'sendbeam' ),
					'fields' => array_merge(
						array(
							array(
								'name'    => 'optin',
								'type'    => 'choice',
								'title'   => __( 'Ask shoppers to join at checkout?', 'sendbeam' ),
								'summary' => __( 'At checkout', 'sendbeam' ),
								'options' => array(
									'yes' => array(
										'label' => __( 'Yes, with a box they can tick', 'sendbeam' ),
										'hint'  => __( 'The box starts unticked, so only people who want your emails get them.', 'sendbeam' ),
										'rec'   => true,
									),
									'no'  => array(
										'label' => __( 'No', 'sendbeam' ),
										'hint'  => __( 'Checkout stays as it is.', 'sendbeam' ),
									),
								),
								'default' => 'yes',
							),
							array(
								'name'    => 'optin_label',
								'type'    => 'text',
								'title'   => __( 'Words beside the box', 'sendbeam' ),
								'default' => sendbeam_sync_label(),
								'max'     => 200,
								'require' => true,
								'when'    => array( 'optin', array( 'yes' ) ),
								'sub'     => true,
							),
						),
						array_map(
							function ( $field ) {
								$field['when'] = isset( $field['when'] ) ? $field['when'] : array( 'optin', array( 'yes' ) );
								$field['sub']  = true;
								return $field;
							},
							sendbeam_quick_list_fields( __( 'Which list should they join?', 'sendbeam' ) )
						)
					),
				),
				array(
					'label'  => __( 'Carts', 'sendbeam' ),
					'fields' => array(
						array(
							'name'    => 'carts',
							'type'    => 'choice',
							'title'   => __( 'Tell SendBeam when someone leaves a cart behind?', 'sendbeam' ),
							'summary' => __( 'Left carts', 'sendbeam' ),
							'options' => array(
								'yes' => array(
									'label' => __( 'Yes', 'sendbeam' ),
									'hint'  => __( 'Then a "cart left behind" automation in SendBeam can remind them. Only for shoppers whose email we know.', 'sendbeam' ),
									'rec'   => true,
								),
								'no'  => array(
									'label' => __( 'No', 'sendbeam' ),
									'hint'  => __( 'Nothing is sent about carts.', 'sendbeam' ),
								),
							),
							'default' => 'yes',
						),
						array(
							'name'    => 'window',
							'type'    => 'chips',
							'title'   => __( 'Count a cart as left behind after', 'sendbeam' ),
							'options' => array(
								'30'   => __( '30 minutes', 'sendbeam' ),
								'60'   => __( '1 hour', 'sendbeam' ),
								'180'  => __( '3 hours', 'sendbeam' ),
								'1440' => __( '24 hours', 'sendbeam' ),
							),
							'default' => '60',
							'when'    => array( 'carts', array( 'yes' ) ),
							'sub'     => true,
						),
					),
				),
				array(
					'label'  => __( 'Orders', 'sendbeam' ),
					'fields' => array(
						array(
							'name'    => 'orders',
							'type'    => 'choice',
							'title'   => __( 'Send your orders and products to SendBeam?', 'sendbeam' ),
							'summary' => __( 'Orders and products', 'sendbeam' ),
							'options' => array(
								'yes' => array(
									'label' => __( 'Yes', 'sendbeam' ),
									'hint'  => __( 'So you can thank first-time buyers, and email people about products they bought or looked at.', 'sendbeam' ),
									'rec'   => true,
								),
								'no'  => array(
									'label' => __( 'No', 'sendbeam' ),
									'hint'  => __( 'SendBeam knows nothing about orders.', 'sendbeam' ),
								),
							),
							'default' => 'yes',
						),
						array(
							'name'  => 'had_lists',
							'type'  => 'fixed',
							'value' => implode( ',', $sync['lists'] ),
						),
					),
				),
			);

		case 'mail':
			$status = sendbeam_is_connected() ? sendbeam_connect_status() : sendbeam_connect_empty_status();
			$own    = sendbeam_own_domain_sender( $status );
			$shared = trim( (string) $status['sender']['from_email'] );
			$from   = array();
			if ( '' !== $own ) {
				$from['own'] = array(
					'label' => $own,
					/* translators: %s: the sending domain */
					'hint'  => sprintf( __( 'On %s, which SendBeam has verified. The best choice.', 'sendbeam' ), (string) $status['domain']['name'] ),
					'rec'   => true,
				);
			}
			if ( '' !== $shared && $shared !== $own ) {
				$from['shared'] = array(
					'label' => $shared,
					'hint'  => __( 'Your workspace\'s own SendBeam address. Works straight away.', 'sendbeam' ),
					'rec'   => '' === $own,
				);
			}
			$from['other'] = array(
				'label' => __( 'Another address', 'sendbeam' ),
				'hint'  => __( 'It is used as written once its domain is verified in SendBeam.', 'sendbeam' ),
				'rec'   => ! $from,
			);
			$settings      = sendbeam_settings();
			$fields        = array(
				array(
					'name'    => 'from',
					'type'    => 'choice',
					'title'   => __( 'Who should the emails come from?', 'sendbeam' ),
					'summary' => __( 'From', 'sendbeam' ),
					'options' => $from,
					'default' => (string) key( $from ),
				),
				array(
					'name'     => 'from_other',
					'type'     => 'text',
					'title'    => __( 'Which address?', 'sendbeam' ),
					'default'  => (string) $settings['mail_from_email'],
					'max'      => 200,
					'validate' => 'email',
					'require'  => true,
					'when'     => array( 'from', array( 'other' ) ),
					'sub'      => true,
				),
				array(
					'name'    => 'from_name',
					'type'    => 'text',
					'title'   => __( 'Name people see', 'sendbeam' ),
					'summary' => __( 'Name', 'sendbeam' ),
					'default' => '' !== trim( (string) $settings['mail_from_name'] ) ? (string) $settings['mail_from_name'] : $site,
					'max'     => 80,
					'require' => true,
				),
			);
			if ( '' === $own && '' !== (string) $status['domain']['name'] && empty( $status['domain']['verified'] ) ) {
				$fields[] = array(
					'name' => 'domain_warn',
					'type' => 'warn',
					/* translators: %s: the sending domain */
					'text' => sprintf( __( '%s is not verified in SendBeam yet, so your emails go from your workspace address until it is. Verifying it takes two DNS records.', 'sendbeam' ), (string) $status['domain']['name'] ),
				);
			}
			return array(
				array(
					'label'  => __( 'From', 'sendbeam' ),
					'fields' => $fields,
				),
				array(
					'label'  => __( 'Test', 'sendbeam' ),
					'fields' => array(
						array(
							'name'    => 'test',
							'type'    => 'choice',
							'title'   => __( 'Send yourself a test email now?', 'sendbeam' ),
							'summary' => __( 'Test email', 'sendbeam' ),
							'options' => array(
								'yes' => array(
									/* translators: %s: the person's email address */
									'label' => sprintf( __( 'Yes, to %s', 'sendbeam' ), (string) wp_get_current_user()->user_email ),
									'hint'  => __( 'So you can see it arrives, and how it looks.', 'sendbeam' ),
									'rec'   => true,
								),
								'no'  => array(
									'label' => __( 'No', 'sendbeam' ),
									'hint'  => __( 'You can send one later from Site email.', 'sendbeam' ),
								),
							),
							'default' => 'yes',
						),
					),
				),
			);

		case 'import':
			$found   = sendbeam_import_found();
			$sources = array();
			$first   = true;
			foreach ( $found as $key => $src ) {
				$sources[ $key ] = array(
					'label' => $src['label'],
					/* translators: 1: people who confirmed, 2: people who unsubscribed or bounced */
					'hint'  => sprintf( __( '%1$s confirmed subscribers come in as subscribed; %2$s who said no come in as unsubscribed, so they are never emailed.', 'sendbeam' ), number_format_i18n( $src['yes'] ), number_format_i18n( $src['no'] ) ),
					'rec'   => $first,
				);
				$first           = false;
			}
			return array(
				array(
					'label'  => __( 'From where', 'sendbeam' ),
					'fields' => array(
						array(
							'name'    => 'source',
							'type'    => 'choice',
							'title'   => __( 'Where are they now?', 'sendbeam' ),
							'summary' => __( 'From', 'sendbeam' ),
							'options' => $sources,
							'default' => (string) key( $sources ),
						),
						array(
							'name' => 'source_note',
							'type' => 'note',
							'text' => __( 'People who never confirmed are left behind: there is no consent to email them.', 'sendbeam' ),
						),
					),
				),
				array(
					'label'  => __( 'List', 'sendbeam' ),
					'fields' => sendbeam_quick_list_fields( __( 'Which list should they join?', 'sendbeam' ) ),
				),
				array(
					'label'  => __( 'Consent', 'sendbeam' ),
					'fields' => array(
						array(
							'name'    => 'consent',
							'type'    => 'checks',
							'title'   => __( 'Before we bring them in', 'sendbeam' ),
							'options' => array(
								/* translators: %s: the site name */
								'yes' => sprintf( __( 'These people signed up to hear from %s, and I can show when and where.', 'sendbeam' ), $site ),
							),
							'default' => array(),
							'require' => true,
							'error'   => __( 'Tick the box to confirm these people agreed to hear from you.', 'sendbeam' ),
						),
						array(
							'name' => 'consent_note',
							'type' => 'note',
							'text' => __( 'An import emails nobody and starts no automation.', 'sendbeam' ),
						),
					),
				),
			);
	}
	return array();
}

/* ────────────────────────────────────────────── other form plugins' forms ── */

/**
 * Every form in the form plugins Quick actions can connect, with its fields.
 *
 * Keys are "<plugin>:<id>". Each field is a reference the plugin's bridge
 * reads back (a Contact Form 7 tag name, a WPForms field id, a Fluent Forms
 * input name) with a label and what kind of field it looks like.
 *
 * @return array<string,array{plugin:string,plugin_label:string,id:int,title:string,fields:array<int,array{ref:string,label:string,kind:string}>,on:bool}>
 */
function sendbeam_quick_plugin_form_list() {
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}
	$out = array();

	if ( class_exists( 'WPCF7_ContactForm' ) ) {
		$posts = get_posts(
			array(
				'post_type'   => 'wpcf7_contact_form',
				'numberposts' => 50,
				'post_status' => 'publish',
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
		foreach ( $posts as $post ) {
			$form = WPCF7_ContactForm::get_instance( $post->ID );
			if ( ! $form ) {
				continue;
			}
			$fields = array();
			foreach ( (array) $form->scan_form_tags() as $tag ) {
				$name = isset( $tag->name ) ? (string) $tag->name : '';
				$base = isset( $tag->basetype ) ? (string) $tag->basetype : '';
				if ( '' === $name ) {
					continue;
				}
				if ( 'email' === $base ) {
					$kind = 'email';
				} elseif ( in_array( $base, array( 'acceptance', 'checkbox' ), true ) ) {
					$kind = 'consent';
				} elseif ( 'text' === $base ) {
					$kind = false !== stripos( $name, 'name' ) ? 'name' : 'text';
				} else {
					continue;
				}
				$fields[] = array(
					'ref'   => $name,
					'label' => $name,
					'kind'  => $kind,
				);
			}
			$config                    = sendbeam_cf7_config( $post->ID );
			$out[ 'cf7:' . $post->ID ] = array(
				'plugin'       => 'cf7',
				'plugin_label' => 'Contact Form 7',
				'id'           => (int) $post->ID,
				'title'        => get_the_title( $post ),
				'fields'       => $fields,
				'on'           => ! empty( $config['enabled'] ) && '' !== (string) get_post_meta( $post->ID, SENDBEAM_CF7_META, true ),
			);
		}
	}

	if ( function_exists( 'wpforms' ) ) {
		$posts = get_posts(
			array(
				'post_type'   => 'wpforms',
				'numberposts' => 50,
				'post_status' => 'publish',
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
		foreach ( $posts as $post ) {
			$data   = sendbeam_quick_wpforms_data( $post->ID );
			$fields = array();
			foreach ( isset( $data['fields'] ) && is_array( $data['fields'] ) ? $data['fields'] : array() as $field ) {
				$type = isset( $field['type'] ) ? (string) $field['type'] : '';
				$kind = array(
					'email'         => 'email',
					'name'          => 'name',
					'checkbox'      => 'consent',
					'gdpr-checkbox' => 'consent',
					'text'          => 'text',
				);
				if ( ! isset( $field['id'], $kind[ $type ] ) ) {
					continue;
				}
				$label    = isset( $field['label'] ) && '' !== trim( (string) $field['label'] ) ? (string) $field['label'] : $type;
				$fields[] = array(
					'ref'   => (string) $field['id'],
					'label' => $label,
					'kind'  => 'text' === $kind[ $type ] && false !== stripos( $label, 'name' ) ? 'name' : $kind[ $type ],
				);
			}
			$settings                      = isset( $data['settings'] ) && is_array( $data['settings'] ) ? $data['settings'] : array();
			$out[ 'wpforms:' . $post->ID ] = array(
				'plugin'       => 'wpforms',
				'plugin_label' => 'WPForms',
				'id'           => (int) $post->ID,
				'title'        => get_the_title( $post ),
				'fields'       => $fields,
				'on'           => ! empty( $settings['sendbeam_enabled'] ),
			);
		}
	}

	if ( class_exists( '\FluentForm\App\Models\Form' ) ) {
		$forms = \FluentForm\App\Models\Form::select( array( 'id', 'title', 'form_fields' ) )->orderBy( 'id', 'ASC' )->limit( 50 )->get();
		$saved = sendbeam_bridge_settings();
		$saved = isset( $saved['fluentforms'] ) && is_array( $saved['fluentforms'] ) ? $saved['fluentforms'] : array();
		foreach ( $forms as $form ) {
			$json   = json_decode( (string) $form->form_fields, true );
			$fields = array();
			foreach ( isset( $json['fields'] ) && is_array( $json['fields'] ) ? $json['fields'] : array() as $el ) {
				$element = isset( $el['element'] ) ? (string) $el['element'] : '';
				$name    = isset( $el['attributes']['name'] ) ? (string) $el['attributes']['name'] : '';
				$label   = isset( $el['settings']['admin_field_label'] ) && '' !== $el['settings']['admin_field_label'] ? (string) $el['settings']['admin_field_label'] : ( isset( $el['settings']['label'] ) ? wp_strip_all_tags( (string) $el['settings']['label'] ) : $name );
				if ( '' === $name ) {
					continue;
				}
				if ( 'input_email' === $element ) {
					$kind = 'email';
				} elseif ( 'input_name' === $element ) {
					$kind = 'name';
				} elseif ( in_array( $element, array( 'gdpr_agreement', 'terms_and_condition', 'input_checkbox' ), true ) ) {
					$kind = 'consent';
				} elseif ( 'input_text' === $element ) {
					$kind = false !== stripos( $name . ' ' . $label, 'name' ) ? 'name' : 'text';
				} else {
					continue;
				}
				$fields[] = array(
					'ref'   => $name,
					'label' => '' !== $label ? $label : $name,
					'kind'  => $kind,
					'split' => 'input_name' === $element,
				);
			}
			$out[ 'fluent:' . (int) $form->id ] = array(
				'plugin'       => 'fluent',
				'plugin_label' => 'Fluent Forms',
				'id'           => (int) $form->id,
				'title'        => (string) $form->title,
				'fields'       => $fields,
				'on'           => ! empty( $saved[ (string) (int) $form->id ]['enabled'] ),
			);
		}
	}

	$cache = $out;
	return $out;
}

/**
 * A WPForms form's whole definition.
 *
 * @param int $id Form id.
 * @return array<string,mixed>
 */
function sendbeam_quick_wpforms_data( $id ) {
	$post = get_post( (int) $id );
	if ( ! $post || 'wpforms' !== $post->post_type ) {
		return array();
	}
	$data = function_exists( 'wpforms_decode' ) ? wpforms_decode( $post->post_content ) : json_decode( $post->post_content, true );
	return is_array( $data ) ? $data : array();
}

/**
 * The first field of a kind, by reference, or ''.
 *
 * @param array  $form A form from sendbeam_quick_plugin_form_list().
 * @param string $kind email|name|consent.
 * @return string
 */
function sendbeam_quick_guess_field( $form, $kind ) {
	foreach ( $form['fields'] as $field ) {
		if ( $kind === $field['kind'] ) {
			return $field['ref'];
		}
	}
	return '';
}

/**
 * The steps for "add sign-ups from my other forms".
 *
 * The field questions depend on which form is picked, so each form gets its
 * own, asked only when that form is the answer.
 *
 * @param string $preselect A form key to start on.
 * @return array<int,array{label:string,fields:array<int,array<string,mixed>>}>
 */
function sendbeam_quick_forms_steps( $preselect = '' ) {
	$forms   = sendbeam_quick_plugin_form_list();
	$plugins = sendbeam_quick_form_plugins();
	$site    = sendbeam_quick_site();

	$choose = array();
	foreach ( $forms as $key => $form ) {
		$choose[ $key ] = array(
			'label' => '' !== $form['title'] ? $form['title'] : sprintf( '#%d', $form['id'] ),
			'hint'  => $form['on']
				/* translators: %s: form plugin */
				? sprintf( __( '%s · already adds people to SendBeam. Going through this changes how.', 'sendbeam' ), $form['plugin_label'] )
				: $form['plugin_label'],
		);
	}
	$default = isset( $forms[ $preselect ] ) ? $preselect : (string) key( $forms );

	$step_one  = array(
		array(
			'name'    => 'form',
			'type'    => 'choice',
			'title'   => __( 'Which form?', 'sendbeam' ),
			'summary' => __( 'Form', 'sendbeam' ),
			'options' => $choose,
			'default' => $default,
		),
	);
	$elsewhere = array_intersect_key( $plugins, array_flip( array( 'gravity', 'elementor' ) ) );
	if ( $elsewhere ) {
		$step_one[] = array(
			'name' => 'elsewhere_note',
			'type' => 'note',
			/* translators: %s: Gravity Forms and/or Elementor Pro */
			'text' => sprintf( __( '%s forms are connected inside those plugins: open the form there and add the SendBeam feed or action.', 'sendbeam' ), wp_sprintf_l( '%l', array_values( $elsewhere ) ) ),
		);
	}
	if ( ! $forms ) {
		$step_one[] = array(
			'name'  => 'no_forms',
			'type'  => 'warn',
			'block' => true,
			'text'  => __( 'No forms were found in Contact Form 7, WPForms or Fluent Forms. Make one there first, then come back.', 'sendbeam' ),
		);
	}

	$fields_step  = array();
	$consent_step = array();
	foreach ( $forms as $key => $form ) {
		$suffix = str_replace( ':', '_', $key );
		$when   = array( 'form', array( $key ) );
		$emails = array();
		$names  = array( '' => __( 'There is no name field', 'sendbeam' ) );
		$boxes  = array();
		foreach ( $form['fields'] as $field ) {
			$label = $field['label'] . ( $field['label'] !== $field['ref'] && 'wpforms' !== $form['plugin'] ? ' (' . $field['ref'] . ')' : '' );
			if ( 'email' === $field['kind'] ) {
				$emails[ $field['ref'] ] = $label;
			}
			if ( in_array( $field['kind'], array( 'name', 'text' ), true ) ) {
				$names[ $field['ref'] ] = $label;
			}
			if ( 'consent' === $field['kind'] ) {
				$boxes[ 'field:' . $field['ref'] ] = array(
					/* translators: %s: the field's label */
					'label' => sprintf( __( 'Use the "%s" box already on the form', 'sendbeam' ), $field['label'] ),
					'hint'  => __( 'Only if it asks people whether they want your emails, not to accept your terms.', 'sendbeam' ),
				);
			}
		}
		if ( ! $emails ) {
			$fields_step[] = array(
				'name'  => 'noemail_' . $suffix,
				'type'  => 'warn',
				'block' => true,
				'text'  => __( 'This form has no email field, so there is nobody to add. Add an email field to it first, or pick another form.', 'sendbeam' ),
				'when'  => $when,
			);
		} else {
			$fields_step[] = array(
				'name'    => 'email_' . $suffix,
				'type'    => 'select',
				'title'   => __( 'Which field is their email?', 'sendbeam' ),
				'summary' => __( 'Email field', 'sendbeam' ),
				'options' => $emails,
				'default' => sendbeam_quick_guess_field( $form, 'email' ),
				'when'    => $when,
			);
		}
		$fields_step[] = array(
			'name'    => 'name_' . $suffix,
			'type'    => 'select',
			'title'   => __( 'Which field is their name?', 'sendbeam' ),
			'summary' => __( 'Name field', 'sendbeam' ),
			'options' => $names,
			'default' => sendbeam_quick_guess_field( $form, 'name' ),
			'when'    => $when,
		);

		$consent        = array(
			'add' => array(
				'label' => __( 'Only people who tick a box. Add the box for me', 'sendbeam' ),
				'hint'  => __( 'We add an unticked box to the form. This keeps you within UK and EU privacy law.', 'sendbeam' ),
				'rec'   => true,
			),
		) + $boxes + array(
			'all' => array(
				'label' => __( 'Everyone who sends the form', 'sendbeam' ),
				'hint'  => __( 'Only if the form itself is a newsletter sign-up.', 'sendbeam' ),
			),
		);
		$consent_step[] = array(
			'name'    => 'consent_' . $suffix,
			'type'    => 'choice',
			'title'   => __( 'Who should join your list?', 'sendbeam' ),
			'summary' => __( 'Who joins', 'sendbeam' ),
			'options' => $consent,
			'default' => 'add',
			'when'    => $when,
		);
		$consent_step[] = array(
			'name'    => 'words_' . $suffix,
			'type'    => 'text',
			'title'   => __( 'Words beside the box', 'sendbeam' ),
			/* translators: %s: the site name */
			'default' => sprintf( __( 'Send me the %s newsletter', 'sendbeam' ), $site ),
			'hint'    => __( 'The box starts unticked.', 'sendbeam' ),
			'max'     => 120,
			'require' => true,
			'when'    => array( 'consent_' . $suffix, array( 'add' ) ),
			'sub'     => true,
		);
		$consent_step[] = array(
			'name' => 'allwarn_' . $suffix,
			'type' => 'warn',
			'text' => __( 'Only choose this if the form already asks people for permission to email them. Adding people who did not agree breaks UK and EU privacy law.', 'sendbeam' ),
			'when' => array( 'consent_' . $suffix, array( 'all' ) ),
			'sub'  => true,
		);
	}

	$list_step   = sendbeam_quick_list_fields( __( 'Which list should they join?', 'sendbeam' ) );
	$list_step[] = array(
		'name'    => 'tag',
		'type'    => 'text',
		'title'   => __( 'Tag them with', 'sendbeam' ),
		'summary' => __( 'Tag', 'sendbeam' ),
		'hint'    => __( 'So you can see in SendBeam where they came from.', 'sendbeam' ),
		'default' => 'website-form',
		'max'     => 60,
	);

	return array(
		array(
			'label'  => __( 'Which form', 'sendbeam' ),
			'fields' => $step_one,
		),
		array(
			'label'  => __( 'Fields', 'sendbeam' ),
			'fields' => $fields_step,
		),
		array(
			'label'  => __( 'Who joins', 'sendbeam' ),
			'fields' => $consent_step,
		),
		array(
			'label'  => __( 'List', 'sendbeam' ),
			'fields' => $list_step,
		),
	);
}

/* ───────────────────────────────────────────────────────────── answers ── */

/**
 * Every field of a goal, in order, flattened out of its steps.
 *
 * @param array $steps From sendbeam_quick_steps().
 * @return array<string,array<string,mixed>> Name => field.
 */
function sendbeam_quick_fields( $steps ) {
	$out = array();
	foreach ( $steps as $step ) {
		foreach ( $step['fields'] as $field ) {
			$out[ $field['name'] ] = $field;
		}
	}
	return $out;
}

/**
 * Is a field asked, given the other answers? A follow-up is asked only when
 * the question it hangs off is itself asked and answered one of its values.
 *
 * @param array  $fields  All fields, by name.
 * @param array  $answers Answers so far.
 * @param string $name    The field.
 * @param int    $depth   Guard against a loop in the definitions.
 * @return bool
 */
function sendbeam_quick_asked( $fields, $answers, $name, $depth = 0 ) {
	if ( ! isset( $fields[ $name ] ) || $depth > 8 ) {
		return false;
	}
	$field = $fields[ $name ];
	if ( empty( $field['when'] ) ) {
		return true;
	}
	list( $parent, $values ) = $field['when'];
	if ( ! sendbeam_quick_asked( $fields, $answers, $parent, $depth + 1 ) ) {
		return false;
	}
	return isset( $answers[ $parent ] ) && in_array( (string) $answers[ $parent ], array_map( 'strval', $values ), true );
}

/**
 * Clean posted answers against a goal's own questions.
 *
 * Anything not one of the offered answers falls back to the recommended
 * one; required text left empty, and a blocking warning that applies, are
 * errors the questions page shows beside the field.
 *
 * @param string $goal    Goal key.
 * @param array  $raw     Posted answers, unslashed.
 * @param array  $context Flow context.
 * @return array{answers:array<string,mixed>,errors:array<string,string>}
 */
function sendbeam_quick_clean( $goal, $raw, $context = array() ) {
	$fields  = sendbeam_quick_fields( sendbeam_quick_steps( $goal, $context ) );
	$answers = array();
	$errors  = array();
	$raw     = is_array( $raw ) ? $raw : array();

	// First pass: every value, so follow-ups can be judged against them.
	foreach ( $fields as $name => $field ) {
		$value = isset( $raw[ $name ] ) ? $raw[ $name ] : null;
		switch ( $field['type'] ) {
			case 'fixed':
				$answers[ $name ] = (string) $field['value'];
				break;
			case 'choice':
			case 'chips':
			case 'select':
				$value   = is_scalar( $value ) ? (string) $value : '';
				$options = $field['options'];
				$ok      = '' !== $value && isset( $options[ $value ] ) && ! ( is_array( $options[ $value ] ) && ! empty( $options[ $value ]['disabled'] ) );
				if ( ! $ok && isset( $options[''] ) && '' === $value && null !== $raw && array_key_exists( $name, $raw ) ) {
					$ok = true; // An offered "none" answer.
				}
				$answers[ $name ] = $ok ? $value : (string) $field['default'];
				break;
			case 'text':
				$value            = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : (string) $field['default'];
				$answers[ $name ] = mb_substr( trim( $value ), 0, isset( $field['max'] ) ? (int) $field['max'] : 200 );
				break;
			case 'checks':
				$picked = array();
				foreach ( is_array( $value ) ? $value : array() as $item ) {
					if ( is_scalar( $item ) && isset( $field['options'][ (string) $item ] ) ) {
						$picked[] = (string) $item;
					}
				}
				$answers[ $name ] = array_values( array_unique( $picked ) );
				break;
		}
	}

	// Second pass: only what is asked counts.
	foreach ( $fields as $name => $field ) {
		$asked = sendbeam_quick_asked( $fields, $answers, $name );
		if ( ! $asked ) {
			if ( 'fixed' !== $field['type'] ) {
				unset( $answers[ $name ] );
			}
			continue;
		}
		if ( 'warn' === $field['type'] && ! empty( $field['block'] ) ) {
			$errors[ $name ] = $field['text'];
			continue;
		}
		if ( ! isset( $answers[ $name ] ) ) {
			continue;
		}
		$value = $answers[ $name ];
		if ( ! empty( $field['require'] ) && ( array() === $value || '' === $value ) ) {
			$errors[ $name ] = isset( $field['error'] ) ? $field['error'] : __( 'This needs an answer.', 'sendbeam' );
			continue;
		}
		if ( isset( $field['validate'] ) && 'email' === $field['validate'] && '' !== $value && ! is_email( $value ) ) {
			$errors[ $name ] = __( 'That is not an email address.', 'sendbeam' );
		}
	}

	return array(
		'answers' => $answers,
		'errors'  => $errors,
	);
}

/**
 * The summary rows for the Check page: every asked question with a summary
 * label, its answer in words, and the step it is changed on.
 *
 * @param string $goal    Goal key.
 * @param array  $answers Clean answers.
 * @param array  $context Flow context.
 * @return array<int,array{label:string,value:string,step:int}>
 */
function sendbeam_quick_summary( $goal, $answers, $context = array() ) {
	$rows  = array();
	$steps = sendbeam_quick_steps( $goal, $context );
	$all   = sendbeam_quick_fields( $steps );
	foreach ( $steps as $index => $step ) {
		foreach ( $step['fields'] as $field ) {
			if ( ! isset( $answers[ $field['name'] ] ) || ! sendbeam_quick_asked( $all, $answers, $field['name'] ) ) {
				continue;
			}
			$words = sendbeam_quick_words( $field, $answers[ $field['name'] ] );
			if ( empty( $field['summary'] ) ) {
				// A follow-up adds to the row of the question it hangs off.
				if ( $rows && ! empty( $field['sub'] ) && '' !== $words ) {
					$rows[ count( $rows ) - 1 ]['value'] .= ' · ' . $words;
				}
				continue;
			}
			$rows[] = array(
				'label' => $field['summary'],
				'value' => $words,
				'step'  => $index + 1,
			);
		}
	}
	return $rows;
}

/**
 * One answer in words.
 *
 * @param array $field The question.
 * @param mixed $value The answer.
 * @return string
 */
function sendbeam_quick_words( $field, $value ) {
	if ( is_array( $value ) ) {
		$out = array();
		foreach ( $value as $item ) {
			$out[] = isset( $field['options'][ $item ] ) ? ( is_array( $field['options'][ $item ] ) ? $field['options'][ $item ]['label'] : $field['options'][ $item ] ) : $item;
		}
		return implode( ', ', $out );
	}
	if ( isset( $field['options'][ $value ] ) ) {
		$option = $field['options'][ $value ];
		return is_array( $option ) ? (string) $option['label'] : (string) $option;
	}
	return (string) $value;
}

/* ─────────────────────────────────────────────────────── the flow state ── */

/**
 * Keep a flow's state for an hour, for this person only.
 *
 * @param string $token Flow token, or '' for a new one.
 * @param array  $state goal, answers, context, made, result.
 * @return string The token.
 */
function sendbeam_quick_save_state( $token, $state ) {
	if ( ! preg_match( '/^[a-z0-9]{12}$/', $token ) ) {
		$token = strtolower( wp_generate_password( 12, false, false ) );
	}
	set_transient( 'sendbeam_quick_' . get_current_user_id() . '_' . $token, $state, SENDBEAM_QUICK_TTL );
	return $token;
}

/**
 * A flow's state, or null when it has expired or belongs to someone else.
 *
 * @param string $token Flow token.
 * @return array|null
 */
function sendbeam_quick_load_state( $token ) {
	if ( ! is_string( $token ) || ! preg_match( '/^[a-z0-9]{12}$/', $token ) ) {
		return null;
	}
	$state = get_transient( 'sendbeam_quick_' . get_current_user_id() . '_' . $token );
	return is_array( $state ) && isset( $state['goal'], $state['answers'] ) ? $state : null;
}

/* ─────────────────────────────────────────────────── what each goal does ── */

/**
 * Permissions a goal needs from a Connect connection, beyond being connected.
 *
 * @param string $goal    Goal key.
 * @param array  $answers Answers, when known: some needs depend on them.
 * @return string[]
 */
function sendbeam_quick_scopes( $goal, $answers = array() ) {
	switch ( $goal ) {
		case 'popup':
		case 'signups':
			return isset( $answers['form'] ) && 'have' === $answers['form'] ? array() : array( 'forms:manage' );
		case 'contact':
			return array( 'forms:manage' );
		case 'forms':
		case 'import':
			return isset( $answers['list'] ) && 'have' === $answers['list'] ? array( 'contacts:write' ) : array( 'contacts:write', 'forms:manage' );
		case 'shop':
			return array( 'contacts:write', 'ecommerce' );
		case 'mail':
			return array( 'transactional:send' );
	}
	return array();
}

/**
 * The permissions a goal still lacks on this site.
 *
 * A site connected with a pasted key has whatever that key has, which this
 * plugin cannot see; SendBeam's answer to the request is what tells.
 *
 * @param string $goal    Goal key.
 * @param array  $answers Answers, when known.
 * @return string[]
 */
function sendbeam_quick_missing_scopes( $goal, $answers = array() ) {
	if ( ! sendbeam_connected_via_connect() ) {
		return array();
	}
	$missing = array();
	foreach ( sendbeam_quick_scopes( $goal, $answers ) as $scope ) {
		if ( ! sendbeam_connect_granted( $scope ) ) {
			$missing[] = $scope;
		}
	}
	return $missing;
}

/**
 * The list a goal's answers point at, made if it has to be.
 *
 * @param array $answers Answers.
 * @param array $made    What this flow has made so far (by reference).
 * @return true|string True, or why not.
 */
function sendbeam_quick_ensure_list( $answers, &$made ) {
	if ( ! empty( $made['list_id'] ) ) {
		return true;
	}
	if ( isset( $answers['list'] ) && 'have' === $answers['list'] ) {
		$made['list_id'] = (string) $answers['list_id'];
		return true;
	}
	$newsletter = sendbeam_quick_newsletter_list();
	if ( '' !== $newsletter['id'] ) {
		$made['list_id'] = $newsletter['id'];
		return true;
	}
	$list = sendbeam_create_list( $newsletter['name'] );
	if ( ! $list['ok'] ) {
		/* translators: %s: the reason SendBeam gave */
		return sprintf( __( 'SendBeam would not create the list: %s', 'sendbeam' ), $list['error'] );
	}
	$made['list_id']  = $list['id'];
	$made['new_list'] = $newsletter['name'];
	return true;
}

/**
 * The sign-up form a goal's answers point at, made if it has to be.
 *
 * @param array  $answers Answers.
 * @param array  $made    What this flow has made so far (by reference).
 * @param string $name    The new form's name.
 * @return true|string True, or why not.
 */
function sendbeam_quick_ensure_form( $answers, &$made, $name ) {
	if ( ! empty( $made['form_id'] ) ) {
		return true;
	}
	if ( isset( $answers['form'] ) && 'have' === $answers['form'] ) {
		$made['form_id'] = (string) $answers['form_id'];
		return true;
	}
	$list = sendbeam_quick_ensure_list( $answers, $made );
	if ( true !== $list ) {
		return $list;
	}
	$form = sendbeam_create_remote_form( 'signup', $name, $made['list_id'] );
	if ( ! $form['ok'] ) {
		/* translators: %s: the reason SendBeam gave */
		return sprintf( __( 'SendBeam would not create the form: %s', 'sendbeam' ), $form['error'] );
	}
	$made['form_id']  = $form['id'];
	$made['new_form'] = $name;
	return true;
}

/**
 * A page with a shortcode in it: a new one, or added to the end of one.
 *
 * @param string $shortcode The shortcode.
 * @param int    $page_id   Existing page, or 0 for a new one.
 * @param string $title     A new page's title.
 * @return int|string The page id, or why not.
 */
function sendbeam_quick_put_on_page( $shortcode, $page_id, $title ) {
	$block = "<!-- wp:shortcode -->\n" . $shortcode . "\n<!-- /wp:shortcode -->";
	if ( $page_id > 0 ) {
		$page = get_post( $page_id );
		if ( ! $page || 'page' !== $page->post_type ) {
			return __( 'That page is no longer there.', 'sendbeam' );
		}
		if ( false !== strpos( (string) $page->post_content, $shortcode ) ) {
			return (int) $page_id; // Already there: a second copy helps nobody.
		}
		$ok = wp_update_post(
			array(
				'ID'           => (int) $page_id,
				'post_content' => rtrim( (string) $page->post_content ) . "\n\n" . $block,
			),
			true
		);
		return is_wp_error( $ok ) ? $ok->get_error_message() : (int) $page_id;
	}
	$id = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_content' => $block,
		),
		true
	);
	return is_wp_error( $id ) ? $id->get_error_message() : (int) $id;
}

/**
 * What a goal will do, in order: the Check page lists the words, Set it up
 * runs the work. One list for both, so they cannot disagree.
 *
 * Each step's `run` takes the answers and what the flow has made so far,
 * adds to that, and returns true or the reason it could not.
 *
 * @param string $goal    Goal key.
 * @param array  $answers Clean answers.
 * @return array<int,array{id:string,text:string,run:callable}>
 */
function sendbeam_quick_plan( $goal, $answers ) {
	$site       = sendbeam_quick_site();
	$newsletter = sendbeam_quick_newsletter_list();
	$plan       = array();

	$list_step = function () use ( $answers, $newsletter, &$plan ) {
		if ( isset( $answers['list'] ) && 'new' === $answers['list'] && '' === $newsletter['id'] ) {
			$plan[] = array(
				'id'   => 'list',
				/* translators: %s: the new list's name */
				'text' => sprintf( __( 'Create the list "%s" in SendBeam', 'sendbeam' ), $newsletter['name'] ),
				'run'  => function ( $a, &$made ) {
					return sendbeam_quick_ensure_list( $a, $made );
				},
			);
		}
	};
	$form_step = function ( $name ) use ( $answers, &$plan ) {
		if ( isset( $answers['form'] ) && 'new' === $answers['form'] ) {
			$plan[] = array(
				'id'   => 'form',
				/* translators: %s: the new form's name */
				'text' => sprintf( __( 'Create the sign-up form "%s", in your site\'s colours', 'sendbeam' ), $name ),
				'run'  => function ( $a, &$made ) use ( $name ) {
					return sendbeam_quick_ensure_form( $a, $made, $name );
				},
			);
		}
	};

	switch ( $goal ) {
		case 'popup':
			/* translators: %s: the site name */
			$name = sprintf( __( '%s pop-up', 'sendbeam' ), $site );
			if ( isset( $answers['form'] ) && 'new' === $answers['form'] ) {
				$list_step();
			}
			$form_step( $name );
			$plan[] = array(
				'id'   => 'popup',
				'text' => 'manual' === $answers['trigger']
					? __( 'Add the pop-up, opened only from a button you place', 'sendbeam' )
					: __( 'Add the pop-up and switch it on', 'sendbeam' ),
				'run'  => function ( $a, &$made ) use ( $name ) {
					$form = sendbeam_quick_ensure_form( $a, $made, $name );
					if ( true !== $form ) {
						return $form;
					}
					$rule = sendbeam_clean_popup(
						wp_slash(
							array(
								'enabled' => 1,
								'form'    => $made['form_id'],
								'trigger' => $a['trigger'],
								'delay'   => isset( $a['delay'] ) ? (int) $a['delay'] : 10,
								'scroll'  => isset( $a['scroll'] ) ? (int) $a['scroll'] : 50,
								'label'   => isset( $a['label'] ) ? $a['label'] : '',
								'where'   => $a['where'],
								'url'     => isset( $a['url'] ) ? $a['url'] : '',
								'once'    => $a['once'],
								'style'   => $a['style'],
								'heading' => $a['heading'],
								'blurb'   => $a['blurb'],
							)
						)
					);
					$rules   = sendbeam_popups();
					$rules[] = $rule;
					update_option( SENDBEAM_POPUPS_OPTION, $rules, false );
					$made['popup'] = count( $rules );
					return true;
				},
			);
			break;

		case 'signups':
			/* translators: %s: the site name */
			$name = sprintf( __( '%s newsletter', 'sendbeam' ), $site );
			if ( isset( $answers['form'] ) && 'new' === $answers['form'] ) {
				$list_step();
			}
			$form_step( $name );
			if ( in_array( $answers['place'], array( 'posts', 'both' ), true ) ) {
				$where  = array(
					'after'  => __( 'after the 3rd paragraph', 'sendbeam' ),
					'middle' => __( 'in the middle', 'sendbeam' ),
					'end'    => __( 'at the end', 'sendbeam' ),
				);
				$plan[] = array(
					'id'   => 'placement',
					'text' => 'cats' === $answers['scope']
						/* translators: %s: where in the post */
						? sprintf( __( 'Show the form in posts in the categories you picked, %s', 'sendbeam' ), $where[ $answers['position'] ] )
						/* translators: %s: where in the post */
						: sprintf( __( 'Show the form in every post, %s', 'sendbeam' ), $where[ $answers['position'] ] ),
					'run'  => function ( $a, &$made ) use ( $name ) {
						$form = sendbeam_quick_ensure_form( $a, $made, $name );
						if ( true !== $form ) {
							return $form;
						}
						$rules   = sendbeam_placements();
						$rules[] = sendbeam_clean_placement(
							array(
								'form'     => $made['form_id'],
								'enabled'  => 1,
								'scope'    => $a['scope'],
								'cats'     => isset( $a['cats'] ) ? $a['cats'] : array(),
								'children' => 1,
								'where'    => $a['position'],
								'n'        => 3,
							)
						);
						update_option( SENDBEAM_PLACEMENTS_OPTION, array_slice( $rules, 0, 50 ), false );
						update_option( SENDBEAM_TOPIC_OPTION, isset( $a['topic'] ) && 'yes' === $a['topic'] ? 1 : 0 );
						return true;
					},
				);
			}
			if ( in_array( $answers['place'], array( 'page', 'both' ), true ) ) {
				$plan[] = array(
					'id'   => 'page',
					'text' => 'new' === $answers['page']
						/* translators: %s: the page title */
						? sprintf( __( 'Publish a page called "%s" with the form on it', 'sendbeam' ), $answers['page_title'] )
						/* translators: %s: the page title */
						: sprintf( __( 'Add the form to the end of "%s"', 'sendbeam' ), get_the_title( (int) $answers['page_id'] ) ),
					'run'  => function ( $a, &$made ) use ( $name ) {
						$form = sendbeam_quick_ensure_form( $a, $made, $name );
						if ( true !== $form ) {
							return $form;
						}
						$page = sendbeam_quick_put_on_page( '[sendbeam_form id="' . $made['form_id'] . '"]', 'have' === $a['page'] ? (int) $a['page_id'] : 0, isset( $a['page_title'] ) ? $a['page_title'] : '' );
						if ( ! is_int( $page ) ) {
							return $page;
						}
						$made['page_id'] = $page;
						return true;
					},
				);
			}
			break;

		case 'contact':
			/* translators: %s: the site name */
			$name   = sprintf( __( '%s contact', 'sendbeam' ), $site );
			$notify = 'other' === $answers['notify'] ? $answers['notify_other'] : $answers['notify'];
			$plan[] = array(
				'id'   => 'form',
				/* translators: 1: form name, 2: email address */
				'text' => sprintf( __( 'Create the contact form "%1$s", sending messages to %2$s', 'sendbeam' ), $name, $notify ),
				'run'  => function ( $a, &$made ) use ( $name, $notify ) {
					$form = sendbeam_create_remote_form( 'contact', $name, '', $notify );
					if ( ! $form['ok'] ) {
						return 'other' === $a['notify']
							/* translators: %s: the reason SendBeam gave */
							? sprintf( __( 'SendBeam would not send messages to that address. It has to belong to someone in your SendBeam team, or be on a domain you have verified. (%s)', 'sendbeam' ), $form['error'] )
							/* translators: %s: the reason SendBeam gave */
							: sprintf( __( 'SendBeam would not create the form: %s', 'sendbeam' ), $form['error'] );
					}
					$made['form_id']  = $form['id'];
					$made['notify']   = $form['notify'];
					$made['new_form'] = $name;
					return true;
				},
			);
			$plan[] = array(
				'id'   => 'setting',
				'text' => __( 'Make it this site\'s contact form, for the Contact block and shortcode', 'sendbeam' ),
				'run'  => function ( $a, &$made ) {
					$settings                 = sendbeam_settings();
					$settings['contact_form'] = $made['form_id'];
					sendbeam_write_settings( $settings );
					return true;
				},
			);
			if ( 'self' !== $answers['place'] ) {
				$page   = 'existing' === $answers['place'] ? (int) $answers['contact_page'] : 0;
				$plan[] = array(
					'id'   => 'page',
					'text' => $page
						/* translators: %s: page title */
						? sprintf( __( 'Add the form to the end of your "%s" page', 'sendbeam' ), get_the_title( $page ) )
						/* translators: %s: page title */
						: sprintf( __( 'Publish a page called "%s" with the form on it', 'sendbeam' ), $answers['page_title'] ),
					'run'  => function ( $a, &$made ) use ( $page ) {
						$id = sendbeam_quick_put_on_page( '[sendbeam_contact id="' . $made['form_id'] . '"]', $page, isset( $a['page_title'] ) ? $a['page_title'] : '' );
						if ( ! is_int( $id ) ) {
							return $id;
						}
						$made['page_id'] = $id;
						return true;
					},
				);
			}
			break;

		case 'forms':
			$forms = sendbeam_quick_plugin_form_list();
			$key   = $answers['form'];
			if ( ! isset( $forms[ $key ] ) ) {
				break;
			}
			$form    = $forms[ $key ];
			$suffix  = str_replace( ':', '_', $key );
			$consent = $answers[ 'consent_' . $suffix ];
			$list_step();
			if ( 'add' === $consent ) {
				$plan[] = array(
					'id'   => 'box',
					/* translators: 1: the box's words, 2: form title */
					'text' => sprintf( __( 'Add an unticked box, "%1$s", to "%2$s"', 'sendbeam' ), $answers[ 'words_' . $suffix ], $form['title'] ),
					'run'  => function ( $a, &$made ) use ( $form, $suffix ) {
						if ( ! empty( $made['box'] ) ) {
							return true;
						}
						$box = sendbeam_quick_add_box( $form, $a[ 'words_' . $suffix ] );
						if ( ! is_string( $box ) || '' === $box || 0 === strpos( $box, '!' ) ) {
							return is_string( $box ) && '' !== $box ? substr( $box, 1 ) : __( 'The box could not be added to the form.', 'sendbeam' );
						}
						$made['box'] = $box;
						return true;
					},
				);
			}
			$plan[] = array(
				'id'   => 'connect',
				/* translators: %s: form title */
				'text' => 'all' === $consent ? sprintf( __( 'Add everyone who sends "%s" to the list', 'sendbeam' ), $form['title'] )
					/* translators: %s: form title */
					: sprintf( __( 'Add people who tick the box on "%s" to the list', 'sendbeam' ), $form['title'] ) . ( '' !== $answers['tag'] ? sprintf( /* translators: %s: tag */ __( ', tagged "%s"', 'sendbeam' ), $answers['tag'] ) : '' ),
				'run'  => function ( $a, &$made ) use ( $form, $suffix, $consent ) {
					$list = sendbeam_quick_ensure_list( $a, $made );
					if ( true !== $list ) {
						return $list;
					}
					$box = 'add' === $consent ? (string) $made['box'] : ( 0 === strpos( $consent, 'field:' ) ? substr( $consent, 6 ) : '' );
					return sendbeam_quick_connect_form( $form, $a[ 'email_' . $suffix ], $a[ 'name_' . $suffix ], 'all' === $consent ? 'signup' : 'field', $box, $made['list_id'], $a['tag'] );
				},
			);
			break;

		case 'shop':
			if ( 'yes' === $answers['optin'] ) {
				$list_step();
				$plan[] = array(
					'id'   => 'optin',
					'text' => __( 'Add an unticked "join our newsletter" box to checkout', 'sendbeam' ),
					'run'  => function ( $a, &$made ) {
						$list = sendbeam_quick_ensure_list( $a, $made );
						if ( true !== $list ) {
							return $list;
						}
						$sync                = sendbeam_sync_settings();
						$sync['woocommerce'] = 1;
						$sync['lists']       = array_values( array_unique( array_merge( $sync['lists'], array( $made['list_id'] ) ) ) );
						$sync['label']       = $a['optin_label'];
						update_option( SENDBEAM_SYNC_OPTION, $sync, false );
						return true;
					},
				);
			}
			if ( 'yes' === $answers['carts'] || 'yes' === $answers['orders'] ) {
				$words = array();
				if ( 'yes' === $answers['carts'] ) {
					$words[] = __( 'carts left behind', 'sendbeam' );
				}
				if ( 'yes' === $answers['orders'] ) {
					$words[] = __( 'orders, product views and your product catalogue', 'sendbeam' );
				}
				$plan[] = array(
					'id'   => 'events',
					/* translators: %s: what is sent, e.g. "carts left behind and orders" */
					'text' => sprintf( __( 'Send %s to SendBeam', 'sendbeam' ), wp_sprintf_l( '%l', $words ) ),
					'run'  => function ( $a ) {
						$was = sendbeam_ecommerce_settings();
						$out = $was;
						if ( 'yes' === $a['carts'] ) {
							$out['cart_abandoned']        = 1;
							$out['cart_abandoned_window'] = max( SENDBEAM_CART_WINDOW_MIN, min( SENDBEAM_CART_WINDOW_MAX, (int) $a['window'] ) );
						}
						if ( 'yes' === $a['orders'] ) {
							$out['order_placed']   = 1;
							$out['product_viewed'] = 1;
							$out['catalogue']      = 1;
						}
						update_option( SENDBEAM_ECOMMERCE_OPTION, $out );
						if ( ! empty( $out['catalogue'] ) && ( empty( $was['catalogue'] ) || 'yes' === $a['orders'] ) && function_exists( 'sendbeam_catalogue_start_backfill' ) ) {
							sendbeam_catalogue_start_backfill();
						}
						return true;
					},
				);
			}
			break;

		case 'mail':
			$from   = sendbeam_quick_mail_from( $answers );
			$plan[] = array(
				'id'   => 'mail',
				/* translators: 1: sender name, 2: sender address */
				'text' => sprintf( __( 'Send every email this site sends through SendBeam, from %1$s <%2$s>', 'sendbeam' ), $answers['from_name'], '' !== $from ? $from : __( 'your workspace address', 'sendbeam' ) ),
				'run'  => function ( $a ) use ( $from ) {
					$settings                    = sendbeam_settings();
					$settings['mail_enabled']    = 1;
					$settings['mail_from_name']  = $a['from_name'];
					$settings['mail_from_email'] = $from;
					sendbeam_write_settings( $settings );
					return true;
				},
			);
			if ( 'yes' === $answers['test'] ) {
				$to     = (string) wp_get_current_user()->user_email;
				$plan[] = array(
					'id'   => 'test',
					/* translators: %s: email address */
					'text' => sprintf( __( 'Send a test email to %s', 'sendbeam' ), $to ),
					'run'  => function ( $a, &$made ) use ( $to ) {
						$status = sendbeam_is_connected() ? sendbeam_connect_status() : sendbeam_connect_empty_status();
						$sender = sendbeam_effective_sender( $status );
						$facts  = sendbeam_mail_facts( $status );
						$result = sendbeam_api_send(
							array(
								'to'      => $to,
								/* translators: %s: site name */
								'subject' => sprintf( __( 'Test email from %s via SendBeam', 'sendbeam' ), get_bloginfo( 'name' ) ),
								'html'    => sendbeam_test_mail_html( $facts, $sender, $status ),
								'text'    => sendbeam_test_mail_text( $facts, $sender, $status ),
							)
						);
						sendbeam_mail_log( $to, __( 'Test email', 'sendbeam' ), $result['ok'] ? 'sent' : 'failed', $result['ok'] ? '' : $result['error'] );
						if ( ! $result['ok'] ) {
							return sendbeam_test_mail_means( $result ) . ' ' . sendbeam_test_mail_advice( $result );
						}
						$made['test_to'] = $to;
						return true;
					},
				);
			}
			break;

		case 'import':
			$found = sendbeam_import_found();
			$src   = isset( $found[ $answers['source'] ] ) ? $found[ $answers['source'] ] : null;
			if ( ! $src ) {
				break;
			}
			$list_step();
			$plan[] = array(
				'id'   => 'import',
				/* translators: 1: number of people, 2: plugin name */
				'text' => sprintf( __( 'Bring in %1$s people from %2$s, unsubscribed people first', 'sendbeam' ), number_format_i18n( $src['yes'] + $src['no'] ), $src['label'] ),
				'run'  => function ( $a, &$made ) {
					$list = sendbeam_quick_ensure_list( $a, $made );
					if ( true !== $list ) {
						return $list;
					}
					sendbeam_import_start( $a['source'], $made['list_id'] );
					return true;
				},
			);
			break;
	}

	return $plan;
}

/**
 * The From address the mail answers mean: '' is "the workspace's own".
 *
 * @param array $answers Answers.
 * @return string
 */
function sendbeam_quick_mail_from( $answers ) {
	if ( 'other' === $answers['from'] ) {
		return (string) $answers['from_other'];
	}
	$status = sendbeam_is_connected() ? sendbeam_connect_status() : sendbeam_connect_empty_status();
	return 'own' === $answers['from'] ? sendbeam_own_domain_sender( $status ) : '';
}

/**
 * Add an unticked "send me the newsletter" box to another plugin's form.
 *
 * @param array  $form  A form from sendbeam_quick_plugin_form_list().
 * @param string $words The words beside the box.
 * @return string The new field's reference, or "!" and why it could not.
 */
function sendbeam_quick_add_box( $form, $words ) {
	$words = trim( wp_strip_all_tags( $words ) );
	$fail  = '!' . __( 'The box could not be added to the form. Add a tick-box to it in the form plugin, then choose "Use the box already on the form".', 'sendbeam' );

	switch ( $form['plugin'] ) {
		case 'cf7':
			$cf7 = WPCF7_ContactForm::get_instance( $form['id'] );
			if ( ! $cf7 ) {
				return $fail;
			}
			$name     = 'sendbeam-newsletter';
			$template = (string) $cf7->prop( 'form' );
			if ( false !== strpos( $template, $name ) ) {
				return $name;
			}
			$tag = '<p>[acceptance ' . $name . ' optional] ' . str_replace( array( '[', ']' ), '', $words ) . ' [/acceptance]</p>' . "\n\n";
			$at  = strpos( $template, '[submit' );
			$cf7->set_properties( array( 'form' => false === $at ? $template . "\n\n" . $tag : substr( $template, 0, $at ) . $tag . substr( $template, $at ) ) );
			$cf7->save();
			return $name;

		case 'wpforms':
			$data = sendbeam_quick_wpforms_data( $form['id'] );
			if ( ! $data || ! function_exists( 'wpforms' ) ) {
				return $fail;
			}
			$fields = isset( $data['fields'] ) && is_array( $data['fields'] ) ? $data['fields'] : array();
			$next   = isset( $data['field_id'] ) ? (int) $data['field_id'] : 0;
			foreach ( array_keys( $fields ) as $key ) {
				$next = max( $next, (int) $key + 1 );
			}
			$fields[ (string) $next ] = array(
				'id'         => (string) $next,
				'type'       => 'checkbox',
				'label'      => __( 'Newsletter', 'sendbeam' ),
				'label_hide' => '1',
				'choices'    => array(
					'1' => array(
						'label' => $words,
						'value' => '',
					),
				),
			);
			$data['fields']           = $fields;
			$data['field_id']         = $next + 1;
			$ok                       = wpforms()->obj( 'form' )->update( $form['id'], $data );
			return $ok ? (string) $next : $fail;

		case 'fluent':
			if ( ! class_exists( '\FluentForm\App\Models\Form' ) ) {
				return $fail;
			}
			$model = \FluentForm\App\Models\Form::find( $form['id'] );
			$json  = $model ? json_decode( (string) $model->form_fields, true ) : null;
			if ( ! is_array( $json ) ) {
				return $fail;
			}
			$name = 'sendbeam-newsletter';
			foreach ( isset( $json['fields'] ) && is_array( $json['fields'] ) ? $json['fields'] : array() as $el ) {
				if ( isset( $el['attributes']['name'] ) && $name === $el['attributes']['name'] ) {
					return $name;
				}
			}
			$json['fields'][]   = array(
				'index'          => count( isset( $json['fields'] ) ? (array) $json['fields'] : array() ),
				'element'        => 'gdpr_agreement',
				'attributes'     => array(
					'type'  => 'checkbox',
					'name'  => $name,
					'value' => false,
					'class' => 'ff_gdpr_field',
				),
				'settings'       => array(
					'label'                  => '',
					'tnc_html'               => esc_html( $words ),
					'admin_field_label'      => __( 'Newsletter', 'sendbeam' ),
					'has_checkbox'           => true,
					'container_class'        => '',
					'validation_rules'       => array(
						'required' => array(
							'value'   => false,
							'message' => '',
						),
					),
					'required_field_message' => '',
					'conditional_logics'     => array(),
				),
				'editor_options' => array(
					'title'    => 'GDPR Agreement',
					'template' => 'termCheckbox',
				),
				'uniqElKey'      => 'el_sbnews' . time(),
			);
			$model->form_fields = wp_json_encode( $json );
			$model->save();
			return $name;
	}
	return $fail;
}

/**
 * Point another plugin's form at a list, the way its own SendBeam settings do.
 *
 * @param array  $form    A form from sendbeam_quick_plugin_form_list().
 * @param string $email   Email field reference.
 * @param string $name    Name field reference, or ''.
 * @param string $consent field|signup.
 * @param string $box     Consent field reference.
 * @param string $list_id List.
 * @param string $tag     Tag, or ''.
 * @return true|string
 */
function sendbeam_quick_connect_form( $form, $email, $name, $consent, $box, $list_id, $tag ) {
	$first = $name;
	$last  = '';
	foreach ( $form['fields'] as $field ) {
		if ( $field['ref'] === $name && ! empty( $field['split'] ) ) {
			$first = $name . '.first_name';
			$last  = $name . '.last_name';
		}
	}
	$config = sendbeam_bridge_config(
		array(
			'enabled'       => 1,
			'lists'         => array( $list_id ),
			'tag'           => $tag,
			'consent'       => $consent,
			'email_field'   => $email,
			'first_field'   => $first,
			'last_field'    => $last,
			'consent_field' => 'signup' === $consent ? '' : $box,
		)
	);

	switch ( $form['plugin'] ) {
		case 'cf7':
			update_post_meta( $form['id'], SENDBEAM_CF7_META, $config );
			return true;

		case 'wpforms':
			$data = sendbeam_quick_wpforms_data( $form['id'] );
			if ( ! $data ) {
				return __( 'The form could not be read.', 'sendbeam' );
			}
			$data['settings']                           = isset( $data['settings'] ) && is_array( $data['settings'] ) ? $data['settings'] : array();
			$data['settings']['sendbeam_enabled']       = '1';
			$data['settings']['sendbeam_email_field']   = $email;
			$data['settings']['sendbeam_name_field']    = $name;
			$data['settings']['sendbeam_consent']       = $consent;
			$data['settings']['sendbeam_consent_field'] = 'signup' === $consent ? '' : $box;
			$data['settings']['sendbeam_list']          = $list_id;
			$data['settings']['sendbeam_tag']           = $tag;
			return wpforms()->obj( 'form' )->update( $form['id'], $data ) ? true : __( 'WPForms would not save the form.', 'sendbeam' );

		case 'fluent':
			$settings                = sendbeam_bridge_settings();
			$settings['fluentforms'] = isset( $settings['fluentforms'] ) && is_array( $settings['fluentforms'] ) ? $settings['fluentforms'] : array();

			$settings['fluentforms'][ (string) $form['id'] ] = $config;
			update_option( SENDBEAM_BRIDGE_OPTION, $settings, false );
			return true;
	}
	return __( 'That form plugin is not supported here.', 'sendbeam' );
}

/**
 * Send a test message through a new contact form, from the server.
 *
 * The form's own address check is the site's address, which this request
 * presents as its Origin, the same as a visitor's browser would.
 *
 * @param string $form_id Contact form.
 * @return true|string
 */
function sendbeam_quick_contact_test( $form_id ) {
	$user     = wp_get_current_user();
	$response = wp_remote_post(
		sendbeam_app_url() . '/api/forms/' . rawurlencode( $form_id ),
		array(
			'timeout' => 15,
			'headers' => array(
				'Content-Type' => 'application/json',
				'Origin'       => untrailingslashit( home_url() ),
			),
			'body'    => wp_json_encode(
				array(
					'email'   => (string) $user->user_email,
					'name'    => '' !== trim( (string) $user->display_name ) ? (string) $user->display_name : 'WordPress',
					/* translators: %s: site name */
					'message' => sprintf( __( 'This is a test message from Quick actions on %s. If it reached you, your contact form works.', 'sendbeam' ), get_bloginfo( 'name' ) ),
				)
			),
		)
	);
	if ( is_wp_error( $response ) ) {
		return $response->get_error_message();
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( $code >= 200 && $code < 300 ) {
		return true;
	}
	$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	return is_array( $body ) && ! empty( $body['error'] ) ? (string) $body['error'] : sprintf( 'HTTP %d', $code );
}

/* ────────────────────────────────────────────────────────── the handler ── */

/**
 * Questions answered, Set it up pressed, or a test message asked for.
 */
function sendbeam_quick_handle_post() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'sendbeam' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'sendbeam_quick' );

	$goals = sendbeam_quick_goals();
	$stage = isset( $_POST['stage'] ) ? sanitize_key( wp_unslash( $_POST['stage'] ) ) : '';
	$token = isset( $_POST['token'] ) ? sanitize_key( wp_unslash( $_POST['token'] ) ) : '';

	if ( 'check' === $stage ) {
		$goal = isset( $_POST['goal'] ) ? sanitize_key( wp_unslash( $_POST['goal'] ) ) : '';
		if ( ! isset( $goals[ $goal ] ) ) {
			wp_safe_redirect( sendbeam_quick_url() );
			exit;
		}
		$context = array();
		if ( isset( $_POST['context_form'] ) ) {
			$context['form'] = sanitize_text_field( wp_unslash( $_POST['context_form'] ) );
		}
		// Each answer is checked against the goal's own questions in sendbeam_quick_clean().
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw   = isset( $_POST['qa'] ) && is_array( $_POST['qa'] ) ? wp_unslash( $_POST['qa'] ) : array();
		$clean = sendbeam_quick_clean( $goal, $raw, $context );

		// "My Contact Form 7 form" is the other-forms flow, started on that form.
		if ( 'contact' === $goal && 0 === strpos( (string) $clean['answers']['kind'], 'plugin:' ) && isset( $goals['forms'] ) ) {
			wp_safe_redirect( sendbeam_quick_url( 'forms', array( 'form' => substr( $clean['answers']['kind'], 7 ) ) ) );
			exit;
		}

		$state = array(
			'goal'    => $goal,
			'answers' => $clean['answers'],
			'errors'  => $clean['errors'],
			'context' => $context,
			'made'    => array(),
		);
		$token = sendbeam_quick_save_state( '', $state );
		if ( $clean['errors'] ) {
			wp_safe_redirect(
				sendbeam_quick_url(
					$goal,
					array(
						'edit' => $token,
						'step' => sendbeam_quick_error_step( $goal, $clean['errors'], $context ),
					)
				)
			);
			exit;
		}
		wp_safe_redirect( sendbeam_quick_url( $goal, array( 'review' => $token ) ) );
		exit;
	}

	$state = sendbeam_quick_load_state( $token );
	if ( ! $state || ! isset( $goals[ $state['goal'] ] ) ) {
		wp_safe_redirect( add_query_arg( 'expired', '1', sendbeam_quick_url() ) );
		exit;
	}
	$goal = $state['goal'];

	if ( 'apply' === $stage ) {
		if ( ! empty( $state['finished'] ) ) {
			wp_safe_redirect( sendbeam_quick_url( $goal, array( 'done' => $token ) ) );
			exit;
		}
		$missing = sendbeam_quick_missing_scopes( $goal, $state['answers'] );
		if ( $missing ) {
			$state['error'] = __( 'This site needs one more permission from SendBeam first. Press "Give permission", then come back and press Set it up again.', 'sendbeam' );
			sendbeam_quick_save_state( $token, $state );
			wp_safe_redirect( sendbeam_quick_url( $goal, array( 'review' => $token ) ) );
			exit;
		}

		$made         = isset( $state['made'] ) && is_array( $state['made'] ) ? $state['made'] : array();
		$made['done'] = isset( $made['done'] ) && is_array( $made['done'] ) ? $made['done'] : array();
		unset( $state['error'] );
		foreach ( sendbeam_quick_plan( $goal, $state['answers'] ) as $step ) {
			if ( ! empty( $made['done'][ $step['id'] ] ) ) {
				continue; // Done on an earlier try: doing it twice would make two.
			}
			$run    = $step['run'];
			$result = $run( $state['answers'], $made );
			if ( true !== $result ) {
				$state['made']  = $made;
				$state['error'] = (string) $result;
				sendbeam_quick_save_state( $token, $state );
				wp_safe_redirect( sendbeam_quick_url( $goal, array( 'review' => $token ) ) );
				exit;
			}
			$made['done'][ $step['id'] ] = true;
		}
		$state['made']     = $made;
		$state['finished'] = time();
		sendbeam_quick_save_state( $token, $state );
		sendbeam_quick_mark_done( $goal );
		wp_safe_redirect( sendbeam_quick_url( $goal, array( 'done' => $token ) ) );
		exit;
	}

	if ( 'test' === $stage && 'contact' === $goal && ! empty( $state['made']['form_id'] ) ) {
		$state['test'] = sendbeam_quick_contact_test( $state['made']['form_id'] );
		$state['test'] = true === $state['test'] ? 'sent' : (string) $state['test'];
		sendbeam_quick_save_state( $token, $state );
		wp_safe_redirect( sendbeam_quick_url( $goal, array( 'done' => $token ) ) . '#sb-qa-test' );
		exit;
	}

	wp_safe_redirect( sendbeam_quick_url() );
	exit;
}

/**
 * The step holding the first error, counted from 1.
 *
 * @param string $goal    Goal key.
 * @param array  $errors  Field => message.
 * @param array  $context Flow context.
 * @return int
 */
function sendbeam_quick_error_step( $goal, $errors, $context ) {
	foreach ( sendbeam_quick_steps( $goal, $context ) as $index => $step ) {
		foreach ( $step['fields'] as $field ) {
			if ( isset( $errors[ $field['name'] ] ) ) {
				return $index + 1;
			}
		}
	}
	return 1;
}

/* ──────────────────────────────────────────────────────────── the screens ── */

/**
 * A small line icon for a goal tile.
 *
 * @param string $name Icon key.
 * @return string Safe SVG markup.
 */
function sendbeam_quick_icon( $name ) {
	$paths = array(
		'mail'   => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
		'popup'  => '<rect x="3" y="3" width="18" height="18" rx="2"/><rect x="7" y="8" width="10" height="8" rx="1"/>',
		'chat'   => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>',
		'list'   => '<path d="M9 6h11M9 12h11M9 18h11"/><path d="m3 6 1.5 1.5L7 5M3 12l1.5 1.5L7 11M3 18l1.5 1.5L7 17"/>',
		'cart'   => '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.6 12.4a2 2 0 0 0 2 1.6h7.8a2 2 0 0 0 2-1.6L21 8H6"/>',
		'plane'  => '<path d="M22 2 11 13"/><path d="m22 2-7 20-4-9-9-4 20-7z"/>',
		'people' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14.5a6.5 6.5 0 0 1 3.5 5.5"/>',
	);
	$path  = isset( $paths[ $name ] ) ? $paths[ $name ] : $paths['mail'];
	return '<svg class="sb-qa__icon" aria-hidden="true" focusable="false" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $path . '</svg>';
}

/** The Quick actions page: the hub, or one goal's questions, check or result. */
function sendbeam_screen_quick() {
	$goals = sendbeam_quick_goals();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only navigation; every change goes through the nonce-checked handler.
	$goal   = isset( $_GET['goal'] ) ? sanitize_key( wp_unslash( $_GET['goal'] ) ) : '';
	$review = isset( $_GET['review'] ) ? sanitize_key( wp_unslash( $_GET['review'] ) ) : '';
	$done   = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
	$edit   = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : '';
	$step   = isset( $_GET['step'] ) ? max( 1, (int) $_GET['step'] ) : 1;
	$form   = isset( $_GET['form'] ) ? sanitize_text_field( wp_unslash( $_GET['form'] ) ) : '';
	$gone   = ! empty( $_GET['expired'] );
	// phpcs:enable

	if ( ! isset( $goals[ $goal ] ) ) {
		sendbeam_quick_render_hub( $goals, $gone );
		return;
	}
	if ( ! sendbeam_is_connected() ) {
		sendbeam_quick_render_hub( $goals, false );
		return;
	}

	foreach ( array( $done, $review, $edit ) as $token ) {
		if ( '' !== $token ) {
			$state = sendbeam_quick_load_state( $token );
			if ( ! $state || $state['goal'] !== $goal ) {
				sendbeam_quick_render_hub( $goals, true );
				return;
			}
			break;
		}
	}

	if ( '' !== $done ) {
		sendbeam_quick_render_done( $goals[ $goal ], $goal, $done, $state );
	} elseif ( '' !== $review ) {
		sendbeam_quick_render_check( $goals[ $goal ], $goal, $review, $state );
	} else {
		$answers = '' !== $edit ? $state['answers'] : array();
		$errors  = '' !== $edit && isset( $state['errors'] ) ? $state['errors'] : array();
		$context = '' !== $edit ? $state['context'] : ( '' !== $form ? array( 'form' => $form ) : array() );
		sendbeam_quick_render_questions( $goals[ $goal ], $goal, $answers, $errors, $context, $step );
	}
}

/**
 * The hub: what do you want to do?
 *
 * @param array $goals   The goals.
 * @param bool  $expired Whether the visitor came back to a flow that has expired.
 */
function sendbeam_quick_render_hub( $goals, $expired ) {
	$connected = sendbeam_is_connected();
	if ( $expired ) {
		sendbeam_notice( esc_html__( 'That set-up was left for over an hour, so its answers were cleared. Nothing was changed. Pick it again below.', 'sendbeam' ), 'warning' );
	}
	echo '<section class="sb-card sb-qa">';
	echo '<div class="sb-card__body">';
	echo '<h2 class="sb-qa__title">' . esc_html__( 'What do you want to do?', 'sendbeam' ) . '</h2>';
	echo '<p class="sb-qa__lede">' . esc_html__( 'Pick a goal and answer a few questions. We pick the best answer for you at every step, so you can just press Continue. Nothing changes until you have checked it and pressed Set it up.', 'sendbeam' ) . '</p>';

	if ( ! $connected ) {
		echo '<div class="sb-qa__connect">';
		echo '<p><strong>' . esc_html__( 'Connect this site to SendBeam first.', 'sendbeam' ) . '</strong> ' . esc_html__( 'It takes one click, and every goal below needs it.', 'sendbeam' ) . '</p>';
		echo '<a class="sb-btn sb-btn--primary" href="' . esc_url( sendbeam_connect_start_url() ) . '">' . esc_html__( 'Connect to SendBeam', 'sendbeam' ) . '</a>';
		echo '</div>';
	}

	echo '<ul class="sb-qa__tiles" role="list">';
	foreach ( $goals as $key => $goal ) {
		$is_done = $connected && sendbeam_quick_is_done( $key );
		$meta    = sprintf(
			/* translators: 1: number of questions, 2: number of minutes */
			_n( '%1$d questions · about %2$d minute', '%1$d questions · about %2$d minutes', $goal['minutes'], 'sendbeam' ),
			$goal['questions'],
			$goal['minutes']
		);
		$inner = '<span class="sb-qa__tile-icon">' . sendbeam_quick_icon( $goal['icon'] ) . '</span>'
			. '<span class="sb-qa__tile-text"><span class="sb-qa__tile-title">' . esc_html( $goal['title'] ) . '</span>'
			. '<span class="sb-qa__tile-blurb">' . esc_html( $goal['blurb'] ) . '</span>'
			. '<span class="sb-qa__tile-meta">' . ( $is_done ? '<span class="sb-qa__done-chip">' . esc_html__( 'Set up', 'sendbeam' ) . '</span> ' . esc_html__( 'Run it again to add another', 'sendbeam' ) : esc_html( $meta ) ) . '</span></span>';
		echo '<li>';
		if ( $connected ) {
			echo '<a class="sb-qa__tile' . ( $is_done ? ' is-done' : '' ) . '" href="' . esc_url( sendbeam_quick_url( $key ) ) . '" data-goal="' . esc_attr( $key ) . '">' . $inner . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escaped above.
		} else {
			echo '<span class="sb-qa__tile is-off" aria-disabled="true">' . $inner . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escaped above.
		}
		echo '</li>';
	}
	echo '</ul>';
	echo '<p class="sb-qa__foot">' . esc_html__( 'Everything a quick action sets up appears on the normal screens, Forms, Pop-ups, Audience and the rest, and that is where you change it later.', 'sendbeam' ) . '</p>';
	echo '</div></section>';
}

/**
 * The progress rail above a flow.
 *
 * @param array $steps   Step labels.
 * @param int   $current The current step, from 1; count + 1 is the Check page.
 */
function sendbeam_quick_render_rail( $steps, $current ) {
	$labels   = wp_list_pluck( $steps, 'label' );
	$labels[] = __( 'Check', 'sendbeam' );
	echo '<ol class="sb-qa__rail" aria-label="' . esc_attr__( 'Steps', 'sendbeam' ) . '">';
	foreach ( $labels as $index => $label ) {
		$n     = $index + 1;
		$class = $n < $current ? 'is-past' : ( $n === $current ? 'is-now' : '' );
		printf(
			'<li class="%1$s" data-rail="%2$d"%3$s><span class="sb-qa__rail-n" aria-hidden="true">%2$d</span><span class="sb-qa__rail-label">%4$s</span></li>',
			esc_attr( $class ),
			(int) $n,
			$n === $current ? ' aria-current="step"' : '',
			esc_html( $label )
		);
	}
	echo '</ol>';
}

/**
 * The top of a flow: back to the hub, the goal's name, the rail.
 *
 * @param array $goal    The goal.
 * @param array $steps   Its steps.
 * @param int   $current Current step.
 */
function sendbeam_quick_render_flow_head( $goal, $steps, $current ) {
	echo '<p class="sb-qa__crumb"><a href="' . esc_url( sendbeam_quick_url() ) . '">' . esc_html__( '← Quick actions', 'sendbeam' ) . '</a></p>';
	echo '<h2 class="sb-qa__title"><span class="sb-qa__title-icon">' . sendbeam_quick_icon( $goal['icon'] ) . '</span>' . esc_html( $goal['title'] ) . '</h2>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup, title escaped.
	sendbeam_quick_render_rail( $steps, $current );
}

/**
 * Warn about permissions the goal will need and this site does not have.
 *
 * @param string $goal    Goal key.
 * @param array  $answers Answers, when known.
 */
function sendbeam_quick_render_scopes( $goal, $answers ) {
	$missing = sendbeam_quick_missing_scopes( $goal, $answers );
	if ( ! $missing ) {
		return;
	}
	echo '<div class="sb-qa__warn sb-qa__warn--block" role="note"><p><strong>' . esc_html__( 'This site needs one more permission from SendBeam.', 'sendbeam' ) . '</strong> ' . esc_html__( 'When this site was connected, it was not allowed to do everything this needs. Give permission once and come back: your answers are kept for an hour.', 'sendbeam' ) . '</p>';
	echo '<a class="sb-btn" href="' . esc_url( sendbeam_connect_start_url( true ) ) . '">' . esc_html__( 'Give permission', 'sendbeam' ) . '</a></div>';
}

/**
 * The questions.
 *
 * @param array  $goal    The goal.
 * @param string $key     Goal key.
 * @param array  $answers Answers to start from (coming back to change one).
 * @param array  $errors  Field => message, from a refused Continue.
 * @param array  $context Flow context.
 * @param int    $start   The step to open on.
 */
function sendbeam_quick_render_questions( $goal, $key, $answers, $errors, $context, $start ) {
	$steps = sendbeam_quick_steps( $key, $context );
	$all   = sendbeam_quick_fields( $steps );
	$start = min( max( 1, $start ), count( $steps ) );

	// Fill in the recommended answer wherever there is none yet.
	foreach ( $all as $name => $field ) {
		if ( ! isset( $answers[ $name ] ) && isset( $field['default'] ) ) {
			$answers[ $name ] = $field['default'];
		}
	}

	echo '<section class="sb-card sb-qa"><div class="sb-card__body">';
	sendbeam_quick_render_flow_head( $goal, $steps, $start );
	sendbeam_quick_render_scopes( $key, $answers );
	if ( $errors ) {
		echo '<div class="sb-qa__warn sb-qa__warn--block" role="alert"><p>' . esc_html__( 'One answer needs another look. It is marked below.', 'sendbeam' ) . '</p></div>';
	}

	echo '<form class="sb-qa__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-start="' . (int) $start . '" data-needed="' . esc_attr__( 'This needs an answer.', 'sendbeam' ) . '" novalidate>';
	wp_nonce_field( 'sendbeam_quick' );
	echo '<input type="hidden" name="action" value="sendbeam_quick" /><input type="hidden" name="stage" value="check" />';
	echo '<input type="hidden" name="goal" value="' . esc_attr( $key ) . '" />';
	if ( isset( $context['form'] ) ) {
		echo '<input type="hidden" name="context_form" value="' . esc_attr( $context['form'] ) . '" />';
	}

	foreach ( $steps as $index => $step ) {
		$n = $index + 1;
		printf(
			'<fieldset class="sb-qa__step" data-step="%1$d" id="sb-qa-step-%1$d"><legend class="sb-qa__step-label">%2$s</legend>',
			(int) $n,
			esc_html(
				sprintf(
					/* translators: 1: step number, 2: number of steps, 3: step name */
					__( 'Step %1$d of %2$d · %3$s', 'sendbeam' ),
					$n,
					count( $steps ),
					$step['label']
				)
			)
		);
		foreach ( $step['fields'] as $field ) {
			sendbeam_quick_render_field( $field, $answers, isset( $errors[ $field['name'] ] ) ? $errors[ $field['name'] ] : '' );
		}
		echo '</fieldset>';
	}

	echo '<div class="sb-qa__bar">';
	echo '<a class="sb-btn sb-btn--ghost sb-qa__back" href="' . esc_url( sendbeam_quick_url() ) . '">' . esc_html__( 'Back', 'sendbeam' ) . '</a>';
	echo '<button type="submit" class="sb-btn sb-btn--primary sb-qa__next">' . esc_html__( 'Continue', 'sendbeam' ) . '</button>';
	echo '</div>';
	echo '</form>';
	echo '</div></section>';
}

/**
 * One question.
 *
 * @param array  $field   The question.
 * @param array  $answers Current answers.
 * @param string $error   Message to show beside it, or ''.
 */
function sendbeam_quick_render_field( $field, $answers, $error ) {
	$name = $field['name'];
	if ( 'fixed' === $field['type'] ) {
		return; // Carried by the server, never by the form.
	}
	$value = isset( $answers[ $name ] ) ? $answers[ $name ] : '';
	$id    = 'sb-qa-' . $name;
	$err   = '' !== $error ? $id . '-error' : '';

	$attrs = ' class="sb-qa__field' . ( ! empty( $field['sub'] ) ? ' sb-qa__field--sub' : '' ) . ( '' !== $error ? ' has-error' : '' ) . '" data-field="' . esc_attr( $name ) . '"';
	if ( 'checks' === $field['type'] && ! empty( $field['require'] ) ) {
		$attrs .= ' data-required="1"';
	}
	if ( ! empty( $field['when'] ) ) {
		$attrs .= ' data-when="' . esc_attr( $field['when'][0] ) . '" data-when-values="' . esc_attr( implode( '|', $field['when'][1] ) ) . '"';
	}
	echo '<div' . $attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value escaped above.

	switch ( $field['type'] ) {
		case 'note':
			echo '<p class="sb-qa__note">' . esc_html( $field['text'] ) . '</p>';
			break;

		case 'warn':
			echo '<p class="sb-qa__warn' . ( ! empty( $field['block'] ) ? ' sb-qa__warn--block' : '' ) . '" role="note">' . esc_html( $field['text'] ) . '</p>';
			break;

		case 'choice':
			echo '<fieldset class="sb-qa__group"' . ( $err ? ' aria-describedby="' . esc_attr( $err ) . '"' : '' ) . '><legend class="sb-qa__q">' . esc_html( $field['title'] ) . '</legend>';
			echo '<div class="sb-qa__opts' . ( ! empty( $field['grid'] ) ? ' sb-qa__opts--grid' : '' ) . '">';
			foreach ( $field['options'] as $option_key => $option ) {
				$disabled = ! empty( $option['disabled'] );
				$checked  = (string) $option_key === (string) $value && ! $disabled;
				printf(
					'<label class="sb-qa__opt%1$s"><input type="radio" name="qa[%2$s]" value="%3$s"%4$s%5$s%6$s /><span class="sb-qa__opt-text"><span class="sb-qa__opt-label">%7$s%8$s%9$s</span><span class="sb-qa__opt-hint">%10$s</span></span></label>',
					esc_attr( $disabled ? ' is-off' : '' ),
					esc_attr( $name ),
					esc_attr( $option_key ),
					checked( $checked, true, false ),
					disabled( $disabled, true, false ),
					0 === strpos( (string) $option_key, 'plugin:' ) ? ' data-jump="1"' : '',
					esc_html( $option['label'] ),
					! empty( $option['rec'] ) ? ' <span class="sb-qa__rec">' . esc_html__( 'Recommended', 'sendbeam' ) . '</span>' : '',
					! empty( $option['badge'] ) ? ' <span class="sb-qa__badge">' . esc_html( $option['badge'] ) . '</span>' : '',
					esc_html( $disabled ? $option['disabled'] : ( isset( $option['hint'] ) ? $option['hint'] : '' ) )
				);
			}
			echo '</div></fieldset>';
			break;

		case 'chips':
			echo '<fieldset class="sb-qa__group"><legend class="sb-qa__q">' . esc_html( $field['title'] ) . '</legend><div class="sb-qa__chips">';
			foreach ( $field['options'] as $option_key => $label ) {
				printf(
					'<label class="sb-qa__chip"><input type="radio" name="qa[%1$s]" value="%2$s"%3$s /><span>%4$s</span></label>',
					esc_attr( $name ),
					esc_attr( $option_key ),
					checked( (string) $option_key, (string) $value, false ),
					esc_html( $label )
				);
			}
			echo '</div></fieldset>';
			break;

		case 'select':
			printf( '<label class="sb-qa__q" for="%1$s">%2$s</label>', esc_attr( $id ), esc_html( $field['title'] ) );
			printf( '<select id="%1$s" name="qa[%2$s]"%3$s>', esc_attr( $id ), esc_attr( $name ), $err ? ' aria-describedby="' . esc_attr( $err ) . '"' : '' );
			foreach ( $field['options'] as $option_key => $label ) {
				printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $option_key ), selected( (string) $option_key, (string) $value, false ), esc_html( $label ) );
			}
			echo '</select>';
			break;

		case 'text':
			printf( '<label class="sb-qa__q" for="%1$s">%2$s</label>', esc_attr( $id ), esc_html( $field['title'] ) );
			printf(
				'<input type="%1$s" id="%2$s" name="qa[%3$s]" value="%4$s" maxlength="%5$d" class="regular-text"%6$s%7$s />',
				isset( $field['validate'] ) && 'email' === $field['validate'] ? 'email' : 'text',
				esc_attr( $id ),
				esc_attr( $name ),
				esc_attr( (string) $value ),
				isset( $field['max'] ) ? (int) $field['max'] : 200,
				$err ? ' aria-invalid="true" aria-describedby="' . esc_attr( $err ) . '"' : '',
				! empty( $field['require'] ) ? ' data-required="1"' : ''
			);
			if ( ! empty( $field['hint'] ) ) {
				echo '<p class="sb-qa__hint">' . esc_html( $field['hint'] ) . '</p>';
			}
			break;

		case 'checks':
			echo '<fieldset class="sb-qa__group"' . ( $err ? ' aria-describedby="' . esc_attr( $err ) . '"' : '' ) . '><legend class="sb-qa__q">' . esc_html( $field['title'] ) . '</legend><div class="sb-qa__checks">';
			if ( ! $field['options'] ) {
				echo '<p class="sb-qa__note">' . esc_html__( 'There is nothing to choose from yet.', 'sendbeam' ) . '</p>';
			}
			foreach ( $field['options'] as $option_key => $label ) {
				printf(
					'<label class="sb-qa__check"><input type="checkbox" name="qa[%1$s][]" value="%2$s"%3$s /> <span>%4$s</span></label>',
					esc_attr( $name ),
					esc_attr( $option_key ),
					checked( in_array( (string) $option_key, (array) $value, true ), true, false ),
					esc_html( $label )
				);
			}
			echo '</div></fieldset>';
			break;
	}

	if ( '' !== $error ) {
		echo '<p class="sb-qa__error" id="' . esc_attr( $err ) . '">' . esc_html( $error ) . '</p>';
	}
	echo '</div>';
}

/**
 * The Check page: the answers, and exactly what pressing Set it up will do.
 *
 * @param array  $goal  The goal.
 * @param string $key   Goal key.
 * @param string $token Flow token.
 * @param array  $state Flow state.
 */
function sendbeam_quick_render_check( $goal, $key, $token, $state ) {
	$steps = sendbeam_quick_steps( $key, $state['context'] );
	$plan  = sendbeam_quick_plan( $key, $state['answers'] );
	$made  = isset( $state['made']['done'] ) ? $state['made']['done'] : array();

	echo '<section class="sb-card sb-qa"><div class="sb-card__body">';
	sendbeam_quick_render_flow_head( $goal, $steps, count( $steps ) + 1 );
	sendbeam_quick_render_scopes( $key, $state['answers'] );

	if ( ! empty( $state['error'] ) ) {
		echo '<div class="sb-qa__warn sb-qa__warn--block" role="alert"><p><strong>' . esc_html__( 'That did not finish.', 'sendbeam' ) . '</strong> ' . esc_html( $state['error'] ) . '</p>';
		if ( $made ) {
			echo '<p>' . esc_html__( 'The steps with a tick are done and will not be repeated. Press Set it up to try the rest again.', 'sendbeam' ) . '</p>';
		}
		echo '</div>';
	}

	echo '<h3 class="sb-qa__h">' . esc_html__( 'Your answers', 'sendbeam' ) . '</h3>';
	echo '<dl class="sb-qa__summary">';
	foreach ( sendbeam_quick_summary( $key, $state['answers'], $state['context'] ) as $row ) {
		printf(
			'<div><dt>%1$s</dt><dd><span>%2$s</span> <a href="%3$s">%4$s<span class="screen-reader-text"> %1$s</span></a></dd></div>',
			esc_html( $row['label'] ),
			esc_html( $row['value'] ),
			esc_url(
				sendbeam_quick_url(
					$key,
					array(
						'edit' => $token,
						'step' => $row['step'],
					)
				)
			),
			esc_html__( 'Change', 'sendbeam' )
		);
	}
	echo '</dl>';

	echo '<h3 class="sb-qa__h">' . esc_html__( 'What will happen', 'sendbeam' ) . '</h3>';
	echo '<ol class="sb-qa__plan">';
	foreach ( $plan as $step ) {
		$is = ! empty( $made[ $step['id'] ] );
		echo '<li' . ( $is ? ' class="is-done"' : '' ) . '>' . esc_html( $step['text'] ) . ( $is ? ' <span class="sb-qa__done-chip">' . esc_html__( 'Done', 'sendbeam' ) . '</span>' : '' ) . '</li>';
	}
	echo '</ol>';
	echo '<p class="sb-qa__note">' . esc_html__( 'Nothing is emailed to anybody by setting this up.', 'sendbeam' ) . '</p>';

	echo '<form class="sb-qa__bar" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'sendbeam_quick' );
	echo '<input type="hidden" name="action" value="sendbeam_quick" /><input type="hidden" name="stage" value="apply" /><input type="hidden" name="token" value="' . esc_attr( $token ) . '" />';
	echo '<a class="sb-btn sb-btn--ghost" href="' . esc_url(
		sendbeam_quick_url(
			$key,
			array(
				'edit' => $token,
				'step' => count( $steps ),
			)
		)
	) . '">' . esc_html__( 'Back', 'sendbeam' ) . '</a>';
	echo '<button type="submit" class="sb-btn sb-btn--primary" data-busy="' . esc_attr__( 'Setting it up…', 'sendbeam' ) . '">' . esc_html( ! empty( $state['error'] ) ? __( 'Try again', 'sendbeam' ) : __( 'Set it up', 'sendbeam' ) ) . '</button>';
	echo '</form>';
	echo '</div></section>';
}

/**
 * The result: what was done, and what to do next.
 *
 * @param array  $goal  The goal.
 * @param string $key   Goal key.
 * @param string $token Flow token.
 * @param array  $state Flow state.
 */
function sendbeam_quick_render_done( $goal, $key, $token, $state ) {
	if ( empty( $state['finished'] ) ) {
		sendbeam_quick_render_check( $goal, $key, $token, $state );
		return;
	}
	$a     = $state['answers'];
	$made  = $state['made'];
	$plan  = sendbeam_quick_plan( $key, $a );
	$heads = array(
		'popup'   => __( 'Your pop-up is live', 'sendbeam' ),
		'signups' => __( 'Your sign-up form is live', 'sendbeam' ),
		'contact' => __( 'Your contact form is live', 'sendbeam' ),
		'forms'   => __( 'Your form now adds people to your list', 'sendbeam' ),
		'shop'    => __( 'Your shop is connected', 'sendbeam' ),
		'mail'    => __( 'Your site\'s emails now go through SendBeam', 'sendbeam' ),
		'import'  => __( 'Your subscribers are on their way', 'sendbeam' ),
	);

	echo '<section class="sb-card sb-qa sb-qa--done"><div class="sb-card__body">';
	echo '<p class="sb-qa__crumb"><a href="' . esc_url( sendbeam_quick_url() ) . '">' . esc_html__( '← Quick actions', 'sendbeam' ) . '</a></p>';
	echo '<div class="sb-qa__done-head"><span class="sb-qa__tick" aria-hidden="true"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg></span>';
	echo '<h2 class="sb-qa__title" tabindex="-1" id="sb-qa-done">' . esc_html( $heads[ $key ] ) . '</h2></div>';

	echo '<ul class="sb-qa__plan sb-qa__plan--done">';
	foreach ( $plan as $step ) {
		echo '<li class="is-done">' . esc_html( $step['text'] ) . '</li>';
	}
	echo '</ul>';

	echo '<h3 class="sb-qa__h">' . esc_html__( 'Next', 'sendbeam' ) . '</h3><div class="sb-qa__next">';
	$link = function ( $url, $text, $primary = false, $external = false ) {
		printf(
			'<a class="sb-btn%1$s" href="%2$s"%3$s>%4$s</a>',
			$primary ? ' sb-btn--primary' : '',
			esc_url( $url ),
			$external ? ' target="_blank" rel="noopener"' : '',
			esc_html( $text )
		);
	};

	switch ( $key ) {
		case 'popup':
			if ( 'manual' === $a['trigger'] ) {
				echo '<p>' . esc_html__( 'Put this shortcode wherever the button should be. It opens your pop-up.', 'sendbeam' ) . '</p>';
				echo '<p><code class="sb-qa__code">[sendbeam_popup_button id="' . esc_html( $made['form_id'] ) . '" label="' . esc_html__( 'Join our newsletter', 'sendbeam' ) . '"]</code></p>';
			} else {
				$where = 'url' === $a['where'] && isset( $a['url'] ) ? home_url( $a['url'] ) : home_url( '/' );
				$link( $where, __( 'See it on your site', 'sendbeam' ), true, true );
				echo '<p class="sb-qa__note">' . esc_html__( 'You are signed in, so it shows to you every time. Visitors see it as you chose.', 'sendbeam' ) . '</p>';
			}
			$link( sendbeam_page_url( 'sendbeam-popups' ), __( 'Change it on Pop-ups', 'sendbeam' ) );
			break;

		case 'signups':
			if ( ! empty( $made['page_id'] ) ) {
				$link( get_permalink( (int) $made['page_id'] ), __( 'See the page', 'sendbeam' ), true, true );
			}
			if ( in_array( $a['place'], array( 'posts', 'both' ), true ) ) {
				$posts = get_posts(
					array(
						'numberposts' => 1,
						'post_status' => 'publish',
					)
				);
				if ( $posts ) {
					$link( get_permalink( $posts[0] ), __( 'See it in your latest post', 'sendbeam' ), empty( $made['page_id'] ), true );
				}
			}
			$link( sendbeam_page_url( 'sendbeam-forms' ), __( 'Change it on Forms', 'sendbeam' ) );
			break;

		case 'contact':
			echo '<div class="sb-qa__test" id="sb-qa-test">';
			if ( isset( $state['test'] ) && 'sent' === $state['test'] ) {
				/* translators: %s: email address */
				echo '<p class="sb-qa__ok" role="status">' . esc_html( sprintf( __( 'Test message sent. It should reach %s within a minute.', 'sendbeam' ), $made['notify'] ) ) . '</p>';
			} elseif ( isset( $state['test'] ) ) {
				/* translators: %s: the reason */
				echo '<p class="sb-qa__warn" role="alert">' . esc_html( sprintf( __( 'The test message was not sent: %s', 'sendbeam' ), $state['test'] ) ) . '</p>';
			}
			if ( ! isset( $state['test'] ) || 'sent' !== $state['test'] ) {
				/* translators: %s: email address */
				echo '<p>' . esc_html( sprintf( __( 'Send a message through the form now, to see it arrive at %s.', 'sendbeam' ), $made['notify'] ) ) . '</p>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'sendbeam_quick' );
				echo '<input type="hidden" name="action" value="sendbeam_quick" /><input type="hidden" name="stage" value="test" /><input type="hidden" name="token" value="' . esc_attr( $token ) . '" />';
				echo '<button type="submit" class="sb-btn sb-btn--primary" data-busy="' . esc_attr__( 'Sending…', 'sendbeam' ) . '">' . esc_html__( 'Send a test message', 'sendbeam' ) . '</button></form>';
			}
			echo '</div>';
			if ( ! empty( $made['page_id'] ) ) {
				$link( get_permalink( (int) $made['page_id'] ), __( 'See the page', 'sendbeam' ), false, true );
			} else {
				echo '<p>' . esc_html__( 'Put this shortcode where the form should be, or add the SendBeam Contact block.', 'sendbeam' ) . '</p>';
				echo '<p><code class="sb-qa__code">[sendbeam_contact id="' . esc_html( $made['form_id'] ) . '"]</code></p>';
			}
			$link( sendbeam_page_url( 'sendbeam-forms' ), __( 'See it on Forms', 'sendbeam' ) );
			break;

		case 'forms':
			$forms = sendbeam_quick_plugin_form_list();
			$form  = isset( $forms[ $a['form'] ] ) ? $forms[ $a['form'] ] : null;
			echo '<p>' . esc_html__( 'Send the form once yourself, with the box ticked, and you will see yourself in the list in SendBeam a moment later.', 'sendbeam' ) . '</p>';
			if ( $form ) {
				$edit = array(
					'cf7'     => admin_url( 'admin.php?page=wpcf7&post=' . $form['id'] . '&action=edit' ),
					'wpforms' => admin_url( 'admin.php?page=wpforms-builder&view=fields&form_id=' . $form['id'] ),
					'fluent'  => admin_url( 'admin.php?page=fluent_forms&route=editor&form_id=' . $form['id'] ),
				);
				/* translators: %s: form plugin */
				$link( $edit[ $form['plugin'] ], sprintf( __( 'Open the form in %s', 'sendbeam' ), $form['plugin_label'] ) );
			}
			$link( sendbeam_page_url( 'sendbeam-audience' ), __( 'See it on Audience', 'sendbeam' ) );
			break;

		case 'shop':
			if ( 'yes' === $a['carts'] ) {
				echo '<p>' . esc_html__( 'One more step to remind people about their carts: in SendBeam, create an automation that starts with "Cart left behind". SendBeam sends the reminder; this site tells it when.', 'sendbeam' ) . '</p>';
				$link( sendbeam_app_link( '/automations' ), __( 'Open automations in SendBeam', 'sendbeam' ), true, true );
			}
			$link( sendbeam_page_url( 'sendbeam-ecommerce' ), __( 'Change it on E-commerce', 'sendbeam' ) );
			break;

		case 'mail':
			if ( ! empty( $made['test_to'] ) ) {
				/* translators: %s: email address */
				echo '<p class="sb-qa__ok" role="status">' . esc_html( sprintf( __( 'Test email sent to %s. Check your inbox: it says what it was sent from.', 'sendbeam' ), $made['test_to'] ) ) . '</p>';
			}
			$link( sendbeam_page_url( 'sendbeam-mail' ), __( 'See it on Site email', 'sendbeam' ) );
			break;

		case 'import':
			echo '<p>' . esc_html__( 'Small lists are done already. Bigger ones carry on in the background, a few hundred people a minute, even if you close this page.', 'sendbeam' ) . '</p>';
			$link( sendbeam_page_url( 'sendbeam-audience' ) . '#sendbeam-import', __( 'See the progress', 'sendbeam' ), true );
			break;
	}
	$link( sendbeam_quick_url(), __( 'Back to Quick actions', 'sendbeam' ) );
	echo '</div></div></section>';
}

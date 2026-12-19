<?php
/**
 * The admin shell: SendBeam's own design language inside wp-admin.
 *
 * The product is "Switchboard" — warm paper, hard 1px ink rules, mono labels
 * in caps, and three accent hues that mean something (vermilion = attention,
 * cobalt = forms, moss = healthy). Bringing that here means someone moving
 * between sendbeam.io and this plugin does not feel like they changed product.
 *
 * Fonts are deliberately *not* loaded from Google. WordPress.org expects a
 * plugin's assets to ship with it, remote font loading in wp-admin is a
 * privacy question in the EU, and the mono/sans distinction survives the
 * system fallbacks perfectly well.
 *
 * @package SendBeam
 */

defined( 'ABSPATH' ) || exit;

/**
 * The old tab keys, and the page each one became.
 *
 * Every handler in the plugin redirects to `sendbeam_tab_url( 'overview' )`
 * and friends, and every bookmark anyone made points at
 * `options-general.php?page=sendbeam&tab=X`. Keeping one table of what became
 * what means the move is a change of address rather than a change of
 * behaviour — and the 301 in menu.php reads the same table.
 *
 * @return array<string,string> Old tab key => new page slug.
 */
function sendbeam_tab_pages() {
	return array(
		'overview'  => 'sendbeam',
		'forms'     => 'sendbeam-forms',
		'audience'  => 'sendbeam-audience',
		'popup'     => 'sendbeam-popups',
		'mail'      => 'sendbeam-mail',
		'ecommerce' => 'sendbeam-ecommerce',
		// The Docs tab is gone; the Help page carries what it held.
		'docs'      => 'sendbeam-help',
	);
}

/**
 * URL for what used to be a tab.
 *
 * @param string $tab Tab key.
 * @return string
 */
function sendbeam_tab_url( $tab ) {
	$pages = sendbeam_tab_pages();
	return sendbeam_page_url( isset( $pages[ $tab ] ) ? $pages[ $tab ] : 'sendbeam' );
}

/**
 * The SendBeam app icon: the paper plane on the red rounded square.
 *
 * The same mark as the app, the site and the browser tab, drawn inline so it
 * costs no request. Decorative: the word beside it carries the name.
 *
 * @param int $size Edge in pixels.
 * @return string Safe SVG markup.
 */
function sendbeam_brand_icon( $size = 30 ) {
	$size = (int) $size;
	return '<svg class="sb-icon" aria-hidden="true" focusable="false" width="' . $size . '" height="' . $size . '" viewBox="0 0 64 64">'
		. '<rect width="64" height="64" rx="14" fill="#E2442A"/>'
		. '<g transform="translate(15.5 15.5) scale(1.375)" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">'
		. '<path d="M22 2 11 13"/><path d="m22 2-7 20-4-9-9-4 20-7z"/></g></svg>';
}

/**
 * The section links under the header: every page in the menu, the current
 * one marked. The same pages as the WordPress submenu, in the same order,
 * so the two can never disagree.
 */
function sendbeam_render_sections() {
	$current = sendbeam_current_page();
	echo '<nav class="sb-sections" aria-label="' . esc_attr__( 'SendBeam sections', 'sendbeam' ) . '">';
	foreach ( sendbeam_pages() as $slug => $page ) {
		if ( ! empty( $page['hidden'] ) ) {
			continue;
		}
		printf(
			'<a class="sb-section%1$s" href="%2$s"%3$s>%4$s</a>',
			esc_attr( $slug === $current ? ' is-active' : '' ),
			esc_url( sendbeam_page_url( $slug ) ),
			$slug === $current ? ' aria-current="page"' : '',
			esc_html( $page['menu'] )
		);
	}
	echo '</nav>';
}

/**
 * The branded band at the top of every SendBeam screen.
 *
 * It replaces the visual `<h1>` (the screen-reader one is in the router), and
 * it names the section it is above: a header that says only "SendBeam" on
 * eight different pages tells you the plugin you are in and nothing about
 * where in it you are.
 *
 * @param string $title The section name.
 */
function sendbeam_render_header( $title = '' ) {
	$connection = sendbeam_connection();
	$states     = array(
		'ok'          => array( 'moss', __( 'Connected', 'sendbeam' ) ),
		'no_scope'    => array( 'amber', __( 'Limited key', 'sendbeam' ) ),
		'rejected'    => array( 'vermilion', __( 'Key rejected', 'sendbeam' ) ),
		'unreachable' => array( 'vermilion', __( 'Unreachable', 'sendbeam' ) ),
		'none'        => array( 'ink', __( 'Not connected', 'sendbeam' ) ),
	);
	$state      = isset( $states[ $connection['state'] ] ) ? $states[ $connection['state'] ] : $states['none'];
	?>
	<div class="sb-head">
		<div class="sb-head__brand">
			<?php echo sendbeam_brand_icon( 44 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup built from integers. ?>
			<span class="sb-wordmark">SendBeam</span>
			<?php if ( '' !== $title ) : ?>
				<span class="sb-head__where" aria-hidden="true">/</span>
				<span class="sb-head__title"><?php echo esc_html( $title ); ?></span>
			<?php endif; ?>
		</div>
		<div class="sb-head__right">
			<span class="sb-state sb-state--<?php echo esc_attr( $state[0] ); ?>"><?php echo esc_html( $state[1] ); ?></span>
			<?php sendbeam_header_plan(); ?>
			<a class="sb-btn sb-btn--ghost" href="<?php echo esc_url( sendbeam_app_link() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open SendBeam', 'sendbeam' ); ?></a>
		</div>
		<?php sendbeam_render_sections(); ?>
	</div>
	<?php
}

/**
 * An in-page tab bar, for the one screen that still has tabs.
 *
 * @param array<string,string> $tabs    Key => label.
 * @param string               $current The active key.
 * @param string               $slug    The page the tabs live on.
 * @param string               $label   Accessible name for the nav.
 */
function sendbeam_render_tabs( $tabs, $current, $slug, $label ) {
	echo '<nav class="sb-tabs" aria-label="' . esc_attr( $label ) . '">';
	foreach ( $tabs as $key => $text ) {
		printf(
			'<a class="sb-tab%1$s" href="%2$s"%3$s>%4$s</a>',
			esc_attr( $key === $current ? ' is-active' : '' ),
			esc_url( add_query_arg( 'tab', $key, sendbeam_page_url( $slug ) ) ),
			$key === $current ? ' aria-current="page"' : '',
			esc_html( $text )
		);
	}
	echo '</nav>';
}

/**
 * One admin notice, in core's own markup.
 *
 * `wp_admin_notice()` arrived in WordPress 6.4 and this plugin supports 6.1,
 * so the fallback is not decoration: it is what a third of sites would see.
 * Both paths emit the same classes, because the point of using core's notice
 * is that it looks and behaves like every other notice on the screen —
 * including being dismissible by core's own script.
 *
 * @param string $message     The sentence. Already-escaped HTML.
 * @param string $type        info, success, warning or error.
 * @param bool   $dismissible Whether core's dismiss button is offered.
 */
function sendbeam_notice( $message, $type = 'info', $dismissible = true ) {
	$args = array(
		'type'               => $type,
		'dismissible'        => $dismissible,
		'additional_classes' => array( 'sendbeam-notice' ),
		'paragraph_wrap'     => true,
	);

	if ( function_exists( 'wp_admin_notice' ) ) {
		wp_admin_notice( $message, $args );
		return;
	}

	printf(
		'<div class="notice notice-%1$s sendbeam-notice%2$s"><p>%3$s</p></div>',
		esc_attr( $type ),
		$dismissible ? ' is-dismissible' : '',
		wp_kses_post( $message )
	);
}

/**
 * Open a card.
 *
 * @param string $title  Card heading.
 * @param string $note   Optional muted note on the right.
 * @param string $action Optional single action, right-aligned in the header.
 *                       A card's one secondary action belongs beside its
 *                       title, not adrift at the bottom of its body.
 */
function sendbeam_card_open( $title = '', $note = '', $action = '' ) {
	echo '<section class="sb-card">';
	if ( '' !== $title ) {
		echo '<header class="sb-card__head"><h2>' . esc_html( $title ) . '</h2>';
		if ( '' !== $note ) {
			echo '<span class="sb-note">' . esc_html( $note ) . '</span>';
		}
		if ( '' !== $action ) {
			echo '<span class="sb-card__action">' . wp_kses_post( $action ) . '</span>';
		}
		echo '</header>';
	}
	echo '<div class="sb-card__body">';
}

/** Close a card. */
function sendbeam_card_close() {
	echo '</div></section>';
}

/**
 * The stylesheet. Scoped to .sendbeam-app so nothing leaks into wp-admin.
 *
 * @return string
 */
function sendbeam_admin_css() {
	return '
	/* ── Tokens ───────────────────────────────────────────────────────── */
	.sendbeam-app{--paper:#f6f7f7;--ink:#1d2327;--v:#E2442A;--c:#1F3FBF;--m:#007017;--a:#996800;--ink-60:#50575e;
		--danger:#b32d2e;--rule:#dcdcde;--hair:#f0f0f1;--line:#dcdcde;--field:#8c8f94;--r:8px;
		/* The admin theme colour, so a site that has chosen Midnight or Ocean
		   gets its own primary rather than one this plugin picked. */
		--brand:var(--wp-admin-theme-color,#2271b1);
		--brand-dark:var(--wp-admin-theme-color-darker-10,#135e96);
		margin:20px 20px 0;padding:0 0 28px;color:var(--ink);max-width:none;
		font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Oxygen-Sans,Ubuntu,Cantarell,"Helvetica Neue",sans-serif;}
	.sendbeam-app *{box-sizing:border-box}
	/* Mono is for values a person copies, and for nothing else. */
	.sendbeam-app .sb-mono,.sendbeam-app code,.sendbeam-app pre,.sendbeam-app .sb-copy-field
		{font-family:"Martian Mono",ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-variant-numeric:tabular-nums}

	/* ── The header band ──────────────────────────────────────────────── */
	/* clear, because Screen Options and Help are floated right by core and an
	   unclear block sits beside them at two-thirds width. */
	.sb-head{display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;clear:both;
		padding:16px 22px;background:#fff;color:var(--ink);border:1px solid var(--line);border-radius:var(--r)}
	.sb-head:has(.sb-sections){padding-bottom:0}
	.sb-head__brand{display:flex;align-items:center;gap:10px;min-width:0}
	.sb-icon{display:block;flex:0 0 auto}
	.sb-wordmark{font-weight:700;font-size:24px;letter-spacing:-.02em}
	.sb-head__where{opacity:.45}
	.sb-head__title{font-size:16px;color:var(--ink-60);overflow-wrap:anywhere}
	.sb-head__right{display:flex;align-items:center;gap:12px;flex-wrap:wrap}

	.sb-state{display:inline-flex;align-items:center;gap:6px;font-size:13px;font-weight:500;padding:4px 10px;
		border-radius:999px;color:var(--ink-60);background:var(--hair);line-height:1.4}
	.sb-state::before{content:"";width:7px;height:7px;border-radius:50%;background:#8c8f94;flex:0 0 auto}
	.sb-state--moss{background:#edfaef;color:#00691a} .sb-state--moss::before{background:#00a32a}
	.sb-state--vermilion{background:#fcf0f1;color:var(--danger)} .sb-state--vermilion::before{background:#d63638}
	.sb-state--amber{background:#fcf9e8;color:#7a5200} .sb-state--amber::before{background:#dba617}
	.sb-state-line{display:flex;gap:9px;align-items:baseline;flex-wrap:wrap;margin:0 0 12px}

	/* The sections, as tabs along the foot of the header. They scroll
	   sideways inside the header on a phone rather than widening the page. */
	.sb-sections{flex:1 1 100%;display:flex;gap:22px;overflow-x:auto;margin:6px 0 0;scrollbar-width:none}
	.sb-section{display:inline-flex;align-items:center;min-height:44px;padding:0 2px;white-space:nowrap;
		font-size:14px;color:var(--ink-60);text-decoration:none;border-bottom:3px solid transparent}
	.sb-section:hover{color:var(--ink)}
	.sb-section.is-active{color:var(--ink);font-weight:600;border-bottom-color:var(--brand)}
	.sb-section:focus{box-shadow:none;outline:2px solid var(--brand);outline-offset:-2px}

	/* ── The new look (8 Dec 2026): plan, usage, tiles, cards, welcome ── */
	.sb-head{padding:20px 28px;border-radius:12px}
	.sb-plan{font-size:12px;font-weight:600;padding:4px 10px;border-radius:999px;background:var(--hair)}
	.sendbeam-app .sb-btn.sb-btn--upgrade,.sendbeam-app .sb-btn.sb-btn--upgrade:visited{background:#b3301c;border-color:#b3301c;color:#fff}
	.sendbeam-app .sb-btn.sb-btn--upgrade:hover,.sendbeam-app .sb-btn.sb-btn--upgrade:focus{background:#8f2514;border-color:#8f2514;color:#fff}
	.sb-usage-warn{display:flex;flex-wrap:wrap;align-items:center;gap:14px;margin:22px 0 0;padding:14px 20px;border-radius:12px;background:#fff4e0;border:1px solid #f0d199;color:#5c4410;margin-top:0}
	.sb-usage-warn svg{color:#8a5300;flex:none}
	.sb-usage-warn p{flex:1 1 360px;margin:0;font-size:14px}
	.sb-usage-warn b{color:var(--ink)}
	.sb-wrap>.sb-card:first-child,.sb-usage-warn+.sb-card{margin-top:0}
	.sb-usage-warn+.sb-card{margin-top:18px}
	.sb-meters{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:22px}
	.sb-meter__top{display:flex;justify-content:space-between;gap:8px;font-size:13px}
	.sb-meter__top span:first-child{font-weight:600}
	.sb-meter__bar{display:block;height:10px;border-radius:999px;background:#eceef1;margin-top:8px;overflow:hidden}
	.sb-meter__fill{display:block;height:100%;border-radius:999px;background:#1a7a3a}
	.sb-meter__fill--warn{background:#c77700} .sb-meter__fill--full{background:#b3301c} .sb-meter__fill--set{background:var(--ink)}
	.sb-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;margin:0 0 18px}
	.sb-tile{background:#fff;border:1px solid var(--line);border-radius:12px;padding:16px 20px;display:flex;flex-direction:column;gap:4px}
	.sb-tile__head{display:flex;align-items:center;gap:10px;font-size:13px;font-weight:600;color:var(--ink-60)}
	.sb-tile__fig{font-size:32px;font-weight:700;line-height:1.15;letter-spacing:-.02em}
	.sb-badge-icon{width:34px;height:34px;border-radius:10px;display:inline-grid;place-items:center;flex:none}
	.sb-badge-icon--lg{width:44px;height:44px;border-radius:12px}
	.sb-badge-icon--red{background:#fdeae6;color:#b3301c} .sb-badge-icon--blue{background:#e8f0fe;color:#1f4fbf}
	.sb-badge-icon--green{background:#e6f4ea;color:#1a6a33} .sb-badge-icon--purple{background:#f3ecfd;color:#5b2fb0}
	.sb-badge-icon--amber{background:#fff4e0;color:#8a5300}
	.sb-quick-cards{margin:0 0 20px}
	.sb-quick-cards h2,.sb-howto h2{font-size:16px;font-weight:600;margin:0 0 12px}
	.sb-quick-cards>div{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}
	.sb-qcard{display:flex;flex-direction:column;gap:8px;background:#fff;border:1px solid var(--line);border-radius:12px;padding:20px;color:var(--ink);text-decoration:none}
	a.sb-qcard:hover{border-color:#8c8f94;color:var(--ink)}
	a.sb-qcard:focus{box-shadow:none;outline:2px solid var(--brand);outline-offset:2px}
	.sb-qcard b{font-size:15px}
	.sb-hero{display:flex;flex-wrap:wrap;gap:28px;align-items:center;margin:0 0 22px;padding:36px;border-radius:16px;background:#1d2327;color:#fff}
	.sb-hero__main{flex:1 1 420px;min-width:0}
	.sendbeam-app .sb-hero h2{margin:0 0 12px;color:#fff;font-size:38px;line-height:1.1;font-weight:700;letter-spacing:-.02em}
	.sendbeam-app .sb-hero h2 span{color:#ff8a73}
	.sb-hero__lead{font-size:16px;color:#d3d6db;max-width:56ch;margin:0 0 8px}
	.sb-hero .sb-note,.sb-hero p{color:#d3d6db}
	.sb-hero a:not(.sb-btn){color:#ffb4a5}
	.sb-app{flex:1 1 460px;max-width:560px;display:flex;flex-wrap:wrap;gap:18px;background:#fff;color:var(--ink);border-radius:16px;padding:22px 22px 0;overflow:hidden}
	.sb-app__text{flex:1 1 220px;display:flex;flex-direction:column;gap:12px;padding-bottom:22px}
	.sb-app__kicker{align-self:flex-start;padding:3px 10px;border-radius:999px;background:#fdeae6;color:#b3301c;font-size:12px;font-weight:700}
	.sb-app__title{font-size:22px;line-height:1.2;letter-spacing:-.01em}
	.sb-app ul{margin:0;padding:0;list-style:none;display:flex;flex-direction:column;gap:8px}
	.sb-app li{display:flex;gap:8px;margin:0} .sb-app li svg{color:#1a7a3a;flex:none;margin-top:1px}
	.sb-app__badges{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
	.sb-app__badges img{height:44px;width:auto;display:block}
	.sb-app__qr{display:flex;align-items:center;gap:12px;padding:10px;border:1px solid var(--line);border-radius:12px;font-size:13px;color:var(--ink-60)}
	.sb-app__qr b{color:var(--ink)} .sb-app__qr img{flex:none;display:block}
	.sb-app__phone{flex:0 0 200px;align-self:flex-end;margin:0 auto;height:330px;overflow:hidden}
	.sb-app__phone img{display:block;width:200px;height:auto;border:7px solid #1d2327;border-bottom:0;border-radius:30px 30px 0 0;box-shadow:0 12px 30px rgba(0,0,0,.25)}
	.sb-howto{margin:0 0 20px}
	.sendbeam-app .sb-btn.sb-btn--hero{margin-top:12px;min-height:48px;padding:0 22px;font-size:15px;font-weight:700;background:#e2442a;border-color:#e2442a;color:#fff}
	.sendbeam-app .sb-btn.sb-btn--hero:hover,.sendbeam-app .sb-btn.sb-btn--hero:focus{background:#c23519;border-color:#c23519;color:#fff}
	.sb-hero{align-items:stretch}
	.sb-hero__main{display:flex;flex-direction:column;justify-content:center;align-items:flex-start}
	.sendbeam-app .sb-hero h2 span{display:block}
	.sb-join{scroll-margin-top:48px}
	.sb-join__grid{display:flex;flex-wrap:wrap;gap:28px 40px;align-items:flex-start}
	.sb-join__form{flex:1 1 420px;max-width:600px;min-width:0}
	.sb-join .sb-howto{flex:1 1 320px;margin:0}
	.sb-join .sb-howto ol{grid-template-columns:1fr;gap:12px}
	.sb-join .sb-howto li{border:0;background:var(--paper);padding:14px 16px}
	.sb-join #sendbeam-connect>p:first-child{margin-top:0}
	.sb-scopes-fold{margin:0 0 14px;font-size:13px}
	.sb-scopes-fold summary{cursor:pointer;color:var(--ink-60);min-height:32px;display:inline-flex;align-items:center}
	.sb-scopes-fold[open] summary{margin-bottom:6px}
	.sb-howto ol{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;counter-reset:sbstep}
	.sb-howto li{counter-increment:sbstep;display:grid;grid-template-columns:36px 1fr;column-gap:14px;row-gap:2px;margin:0;background:#fff;border:1px solid var(--line);border-radius:12px;padding:18px}
	.sb-howto li::before{content:counter(sbstep);grid-row:span 2;width:36px;height:36px;border-radius:50%;background:#fdeae6;color:#b3301c;font-weight:700;display:grid;place-items:center}
	.sb-howto li b{font-size:15px}

	/* ── Tabs, on the one screen that still has them ──────────────────── */
	.sb-tabs{display:flex;gap:0;flex-wrap:wrap;background:#fff;border:1px solid var(--line);border-radius:var(--r);overflow:hidden;margin:0 0 18px}
	.sb-tab{display:inline-flex;align-items:center;height:42px;padding:0 18px;text-decoration:none;
		font-size:14px;font-weight:500;color:var(--ink-60);border-bottom:3px solid transparent}
	.sb-tab:hover{color:var(--ink)}
	.sb-tab.is-active{color:var(--ink);font-weight:600;border-bottom-color:var(--brand)}
	.sb-tab:focus{box-shadow:none;outline:2px solid var(--brand);outline-offset:-2px}

	.sb-wrap{padding:22px 0 0}

	/* ── Cards ────────────────────────────────────────────────────────── */
	/* Cards are as tall as what is in them. Stretching them to match the
	   tallest in the row lines their bottom rules up and leaves the shorter
	   one two-thirds empty, which reads as something failing to load. */
	.sb-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:18px;align-items:start;margin-bottom:18px}
	.sb-grid>.sb-card{margin-bottom:0}

	/* Three figures across, each label above its number. */
	.sb-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin:0 0 4px}
	.sb-stats .sb-label{margin-bottom:2px}
	.sb-stats .sb-fig{font-size:30px}
	.sb-stats>div{background:var(--paper);border-radius:var(--r);padding:14px 16px}

	.sb-card{background:#fff;border:1px solid var(--line);border-radius:var(--r);margin:0 0 20px}
	.sb-card__head{display:flex;align-items:baseline;justify-content:space-between;gap:1rem;flex-wrap:wrap;
		padding:16px 22px;border-bottom:1px solid var(--hair)}
	.sb-card__head h2,.sb-card__head h3{margin:0;font-size:16px;font-weight:600;letter-spacing:-.01em;margin-inline-end:auto}
	.sb-card__action{flex:0 0 auto}
	.sb-card__body{padding:18px 22px}
	.sb-note{font-size:13px;color:var(--ink-60)}
	/* A setting that is switched on and cannot act. Amber, not red: nothing
	   is broken, something is simply not connected yet. */
	.sendbeam-app .description.sb-warn{color:var(--ink);border-inline-start:3px solid var(--a);padding-inline-start:10px;margin:6px 0 0}

	/* ── Type ─────────────────────────────────────────────────────────── */
	.sb-label{display:block;font-size:13px;font-weight:600;color:var(--ink);margin:0 0 5px}
	.sb-fig{font-size:30px;font-weight:600;line-height:1;letter-spacing:-.02em;display:block;font-variant-numeric:tabular-nums}
	.sb-bullets{margin:0;padding-inline-start:1.3em;list-style:disc}
	.sb-bullets li{margin:0 0 6px}
	.sb-numbered{margin:0 0 4px;padding-inline-start:1.4em;list-style:decimal}
	.sb-numbered>li{display:list-item;margin:0 0 14px}
	.sb-numbered>li::marker{font-weight:700}

	.sb-chip{display:inline-block;font-size:12px;padding:2px 9px;border-radius:999px;
		border:1px solid var(--rule);background:#fff;font-weight:500}
	.sb-chip--signup{border-color:var(--c);color:var(--c)}
	.sb-chip--contact{border-color:var(--a);color:var(--a)}

	/* ── Buttons ──────────────────────────────────────────────────────── */
	/* Primary is the admin theme colour, so a site running Midnight or Ocean
	   gets a button that belongs to it. Black read as disabled to half the
	   people who saw it, and as a third-party widget to the rest. */
	.sendbeam-app .sb-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;
		min-height:36px;padding:7px 16px;cursor:pointer;font-size:14px;font-weight:600;text-decoration:none;
		border:1px solid var(--brand);border-radius:6px;background:var(--brand);color:#fff;line-height:1.2}
	.sendbeam-app .sb-btn:hover,.sendbeam-app .sb-btn:focus{background:var(--brand-dark);border-color:var(--brand-dark);color:#fff}
	.sendbeam-app .sb-btn:focus{outline:2px solid var(--ink);outline-offset:1px;box-shadow:none}
	.sendbeam-app .sb-btn--primary{background:var(--brand);border-color:var(--brand);color:#fff}
	/* Secondary: an outline in the admin colour. It sits beside a primary without competing. */
	.sendbeam-app .sb-btn--ghost{background:#fff;color:var(--brand);border-color:var(--brand);font-weight:500}
	.sendbeam-app .sb-btn--ghost:hover,.sendbeam-app .sb-btn--ghost:focus{background:#f6f7fe;border-color:var(--brand-dark);color:var(--brand-dark)}
	/* Danger: outlined, never filled. A filled red button beside a filled
	   blue one is a coin toss at a glance. */
	.sendbeam-app .sb-btn--danger{background:#fff;color:var(--danger);border-color:var(--danger)}
	.sendbeam-app .sb-btn--danger:hover,.sendbeam-app .sb-btn--danger:focus{background:var(--danger);border-color:var(--danger);color:#fff}
	.sendbeam-app .sb-btn--small{min-height:30px;padding:0 12px;font-size:13px}
	.sendbeam-app .sb-link{background:none;border:0;padding:0;margin:0;cursor:pointer;
		color:var(--brand);font-size:14px;text-decoration:underline;font-family:inherit}
	.sendbeam-app .sb-link:hover{color:var(--brand-dark)}

	/* ── Fields ───────────────────────────────────────────────────────── */
	/* Label above, always: a label to the left of a field wraps to three
	   lines on a phone and the field ends up a thumb-width wide. */
	.sendbeam-app .sb-field{display:block;margin:0 0 14px}
	.sendbeam-app input[type=text],.sendbeam-app input[type=email],.sendbeam-app input[type=url],
	.sendbeam-app input[type=number],.sendbeam-app input[type=password],.sendbeam-app input[type=search],
	.sendbeam-app select,.sendbeam-app textarea
		{min-height:40px;border:1px solid var(--field);border-radius:6px;background:#fff;
		font-size:14px;padding:0 10px;max-width:100%}
	.sendbeam-app textarea{padding:8px 10px}
	.sendbeam-app input:focus,.sendbeam-app select:focus,.sendbeam-app textarea:focus
		{outline:2px solid var(--brand);outline-offset:-2px;box-shadow:none;border-color:var(--brand)}
	.sendbeam-app .description{font-size:13px;color:var(--ink-60);margin:4px 0 0}
	.sendbeam-app h2{color:var(--ink)}

	/* The Settings API renders label-beside-field; this turns its two columns
	   into one on every width, which is what the rest of the plugin does. */
	.sendbeam-app .form-table,.sendbeam-app .form-table tbody,.sendbeam-app .form-table tr,
	.sendbeam-app .form-table th,.sendbeam-app .form-table td{display:block;width:auto;padding:0}
	.sendbeam-app .form-table th{font-size:13px;font-weight:600;color:var(--ink);padding:0 0 5px}
	.sendbeam-app .form-table td{padding:0 0 18px}
	.sendbeam-app .form-table tr:last-child td{padding-bottom:0}

	/* ── Toggles ──────────────────────────────────────────────────────── */
	/* A switch, because an on/off setting reads as a state rather than as a
	   choice being made now — which is what a tick box says. */
	.sendbeam-app .sb-toggle{display:flex;gap:10px;align-items:flex-start;line-height:1.45;font-size:14px}
	.sendbeam-app .sb-toggle input[type=checkbox]{appearance:none;-webkit-appearance:none;
		flex:0 0 auto;width:38px;height:22px;margin:1px 0 0;border:1px solid var(--field);border-radius:11px;
		background:#fff;position:relative;cursor:pointer;transition:background .12s ease}
	.sendbeam-app .sb-toggle input[type=checkbox]::before{content:"";position:absolute;top:2px;inset-inline-start:2px;
		width:16px;height:16px;border-radius:50%;background:var(--ink-60);margin:0;transition:transform .12s ease}
	.sendbeam-app .sb-toggle input[type=checkbox]:checked{background:var(--brand);border-color:var(--brand)}
	.sendbeam-app .sb-toggle input[type=checkbox]:checked::before{background:#fff;transform:translateX(16px)}
	.rtl .sendbeam-app .sb-toggle input[type=checkbox]:checked::before{transform:translateX(-16px)}
	.sendbeam-app .sb-toggle input[type=checkbox]:disabled{opacity:.5;cursor:not-allowed}
	.sendbeam-app .sb-toggle input[type=checkbox]:focus{outline:2px solid var(--brand);outline-offset:2px;box-shadow:none}
	.sendbeam-app .sb-toggle .sb-note{display:block;margin-top:2px}

	/* ── Tables ───────────────────────────────────────────────────────── */
	/* Sized by its container, never by its content: with inline-size containment
	   a wrapper left at width:auto in a shrink-to-fit context collapsed to 2px on
	   the Overview, and the records vanished while the sentences around them stayed.
	   `contain: inline-size` is what makes the promise of this wrapper true.
	   Without it a table wider than the screen still widens the page in a
	   mobile browser — the wrapper scrolls, and the layout viewport grows to
	   the table anyway, which is the failure this class exists to prevent. */
	.sb-scroll{overflow-x:auto;display:block;width:100%;min-width:0;box-sizing:border-box;margin:0 0 10px;max-width:100%;contain:layout inline-size}
	.sb-scroll>.sb-dns{width:100%}
	.sb-table{width:100%;border-collapse:collapse;border:1px solid var(--line);background:#fff}
	.sb-table th{text-align:start;font-size:13px;color:var(--ink-60);font-weight:600;background:var(--paper);
		padding:10px 12px;border-bottom:1px solid var(--line)}
	.sb-table td{padding:11px 12px;border-bottom:1px solid var(--hair);vertical-align:middle}
	.sb-table tr:last-child td{border-bottom:0}
	.sb-table code{font-size:12px;background:var(--paper);padding:3px 5px;border:1px solid var(--rule);border-radius:4px}

	/* The DNS records. Values are fields rather than text, so they select on
	   focus, scroll rather than wrapping, and copy on click. */
	.sb-dns th{font-size:13px}
	/* Type and Found are as wide as their contents and no wider, so every
	   pixel left over goes to Value — which is the longest string on the
	   screen and the one that used to be clipped a character short of its
	   own end. */
	.sb-dns th:nth-child(1),.sb-dns td.sb-dns__type{width:5em}
	.sb-dns th:nth-child(2),.sb-dns td.sb-dns__host{width:30%}
	.sb-dns th:nth-child(4),.sb-dns td.sb-dns__found{width:9em}
	.sb-dns td{vertical-align:top}

	/* The field a value is copied out of. Height comes from the line box and
	   the padding rather than being pinned: a pinned height on a 12px mono
	   field clips its own descenders, and an underscore in
	   `resend._domainkey` simply disappeared.

	   It wraps at every width, not only on a phone. The Host column is 30% —
	   about 282px at 1280 — and `resend._domainkey.mail.<domain>` is longer
	   than that, so the end of the longest host on the screen was cut off
	   inside the very field the owner is told to read from and compare
	   against what they pasted into their registrar. A textarea is what makes
	   this possible; an input cannot wrap at any width.

	   overflow stays auto rather than hidden so that a browser with no
	   JavaScript, where the fitting script never runs, scrolls to the rest of
	   a wrapped value instead of hiding it. With the script it is sized
	   exactly and no scrollbar appears. */
	.sendbeam-app .sb-copy-field{display:block;width:100%;min-width:0;font-size:12px;line-height:1.5;
		height:auto;min-height:0;padding:6px 8px;cursor:pointer;resize:none;overflow:auto;
		white-space:pre-wrap;word-break:break-all;border:1px solid var(--field);border-radius:6px;background:#fff}
	.sendbeam-app .sb-copy-field.is-copied{border-color:var(--m);outline:2px solid var(--m);outline-offset:-2px}
	.sb-dns__found{white-space:nowrap}
	.sb-verified{margin:0 0 10px;font-weight:600;color:var(--m);display:flex;gap:8px;align-items:center}
	.sb-tick{display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;
		background:var(--m);color:#fff;font-size:11px;flex:0 0 auto;border-radius:50%}
	.sb-granted{list-style:none;margin:0 0 12px;padding:0;font-size:13px;color:var(--ink-60)}
	.sb-granted li{position:relative;padding-inline-start:16px;margin:0 0 4px}
	.sb-granted li::before{content:"\2713";position:absolute;inset-inline-start:0;color:var(--m)}

	/* Recent activity: a row per message, readable at a glance and narrow
	   enough for the column it sits in. */
	.sb-recent{list-style:none;margin:0;padding:0}
	/* One line per message, and it stays one line: a result that wraps under
	   an address reads as a second row. */
	.sb-recent li{display:flex;gap:10px;align-items:baseline;flex-wrap:nowrap;
		padding:8px 0;border-bottom:1px solid var(--hair);font-size:13px}
	.sb-recent li:last-child{border-bottom:0}
	.sb-recent__when{flex:0 0 auto;color:var(--ink-60);font-family:"Martian Mono",ui-monospace,monospace;font-size:11px;white-space:nowrap}
	.sb-recent__short{display:none}
	.sb-recent__who{flex:1 1 auto;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
	.sb-recent__what{flex:0 0 auto;white-space:nowrap}
	.sb-recent__what--ok{color:var(--m)} .sb-recent__what--warn{color:var(--a)}
	.sb-recent__what--bad{color:var(--danger)}

	/* Core list tables: their own look, inside our card, and core\'s phone
	   collapse left alone — it is the thing that makes them work at 393px. */
	.sendbeam-app .wp-list-table{border:1px solid var(--line)}
	/* Core repeats the column names under the last row; on a short list, and
	   above all an empty one, that reads as a second, broken table. */
	.sendbeam-app .wp-list-table tfoot{display:none}
	.sendbeam-app .wp-list-table th,.sendbeam-app .wp-list-table td{font-size:14px}
	.sendbeam-app .search-box{margin:0 0 12px;display:flex;gap:8px;flex-wrap:wrap}
	.sendbeam-app .tablenav{height:auto;margin:10px 0 0;display:flex;gap:8px;align-items:center;flex-wrap:wrap}
	.sendbeam-app .tablenav .actions{padding:0;display:flex;gap:8px;flex-wrap:wrap}

	/* ── Steps and the checklist ──────────────────────────────────────── */
	.sb-steps{list-style:none;margin:0;padding:0}
	.sb-steps>li{display:flex;gap:12px;align-items:flex-start;padding:12px 0;border-bottom:1px solid var(--hair)}
	.sb-steps>li:last-child{border-bottom:0}
	.sb-steps .sb-num{flex:0 0 auto;width:24px;height:24px;display:inline-flex;align-items:center;justify-content:center;
		font-size:12px;font-weight:700;background:#fff;border:2px solid var(--field);border-radius:50%}
	.sb-steps>li.is-done .sb-num{background:var(--m);border-color:var(--m);color:#fff}
	/* Switched on and doing the wrong thing is neither done nor unstarted. */
	.sb-steps li.needs-attention .sb-num{background:var(--a);border-color:var(--a);color:#fff}
	.sb-steps li.needs-attention .sb-step__note{color:var(--ink)}
	.sb-steps strong{display:block;font-size:14px}
	/* Scoped to the note, not to every span in the step: a step now contains a
	   table, buttons and a disclosure, and `.sb-steps span` was greying all of
	   it out and forcing each one onto its own line. */
	.sb-steps .sb-step{flex:1 1 auto;min-width:0}
	.sb-steps .sb-step__note{display:block;font-size:13px;color:var(--ink-60);margin-top:3px}
	.sb-step__panel{margin-top:10px}
	/* The text column of the step is a flex item: without a basis and min-width:0 it shrinks to fit,
	   and anything inside it sized in percent (the records wrapper) shrank with it. */
	.sb-steps .sb-step{flex:1 1 0%;min-width:0;width:auto}
	.sb-step__panel{min-width:0}
	.sb-step__panel>*:first-child{margin-top:0}
	.sb-actions{display:flex;gap:8px;align-items:flex-start;flex-wrap:wrap;margin:10px 0 6px}
	.sb-actions form{margin:0}
	/* A disclosure in the row is as wide as its own contents while shut and
	   takes the row while open, so the confirmation is never a column. */
	.sb-actions>.sb-confirm[open]{flex:1 1 100%}

	/* ── The wizard ───────────────────────────────────────────────────── */
	.sb-rail{display:flex;gap:0;list-style:none;margin:12px 0 0;padding:0;background:#fff;
		border:1px solid var(--line);border-radius:var(--r);overflow:hidden;flex-wrap:wrap}
	.sb-rail__step{display:flex;gap:9px;align-items:center;padding:12px 16px;flex:1 1 auto;min-width:0;
		font-size:13px;color:var(--ink-60);border-inline-end:1px solid var(--hair)}
	.sb-rail__step:last-child{border-inline-end:0}
	.sb-rail__num{flex:0 0 auto;width:22px;height:22px;display:inline-flex;align-items:center;justify-content:center;
		font-size:12px;font-weight:700;border:1px solid currentColor;border-radius:50%}
	.sb-rail__label{overflow-wrap:anywhere}
	.sb-rail__step.is-done{color:var(--m)}
	.sb-rail__step.is-done .sb-rail__num{background:var(--m);border-color:var(--m);color:#fff}
	.sb-rail__step.is-current{color:var(--ink);font-weight:600;background:var(--paper)}
	.sb-rail__step.is-current .sb-rail__num{background:var(--brand);border-color:var(--brand);color:#fff}
	.sb-wizard__count{color:var(--ink-60)}
	.sb-wizard__foot{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:0 0 10px}
	.sb-wizard__note{margin:0}

	/* ── Results and details ──────────────────────────────────────────── */
	.sb-result{border:1px solid var(--line);border-inline-start-width:4px;border-radius:6px;background:#fff;padding:14px 16px;margin:0 0 16px}
	.sb-result--ok{border-inline-start-color:var(--m)}
	.sb-result--bad{border-inline-start-color:var(--danger)}
	.sb-result--warn{border-inline-start-color:var(--a);background:#FDF6E7}
	.sb-result__title{margin:0 0 8px;font-size:16px;font-weight:700;display:flex;gap:8px;align-items:center}
	.sb-result p{margin:0 0 10px}
	.sb-result p:last-child{margin-bottom:0}
	.sb-bundle{background:var(--paper);border:1px solid var(--rule);border-radius:6px;padding:12px;margin:10px 0;
		font-size:12px;line-height:1.5;white-space:pre-wrap;overflow-wrap:anywhere;max-height:34em;overflow:auto}
	.sb-paste>summary{cursor:pointer;font-size:13px;color:var(--ink-60);padding:4px 0}
	.sb-paste>summary:hover{color:var(--ink)}

	/* ── Confirmation, scopes, messages ───────────────────────────────── */
	/* Inline confirmation, as a native disclosure. Nothing of it is rendered
	   until somebody presses the summary, so there is no box to hide after
	   load and nothing flashes on every render — and it needs no script at
	   all, which is what the old shape was carrying the flash to achieve. */
	.sb-confirm{margin:0;position:relative}
	.sendbeam-app .sb-confirm>summary{list-style:none;cursor:pointer}
	.sendbeam-app .sb-confirm>summary::-webkit-details-marker{display:none}
	.sendbeam-app .sb-confirm>summary::marker{content:""}
	/* The summary is the button, and pressing it again is the way out — so
	   its label is the action it would perform next. */
	.sb-confirm__label--open{display:none}
	.sb-confirm[open]>summary .sb-confirm__label--shut{display:none}
	.sb-confirm[open]>summary .sb-confirm__label--open{display:inline}
	.sb-confirm__box{border-inline-start:4px solid var(--danger);border-radius:6px;border-start-start-radius:0;border-end-start-radius:0;background:var(--paper);padding:12px 14px;margin-top:10px}
	.sb-confirm__box p{margin:0 0 10px}
	.sb-confirm__box form{margin:0}

	.sb-msg{padding:11px 14px;border-inline-start:4px solid var(--ink-60);background:#fff;border-top:1px solid var(--line);
		border-inline-end:1px solid var(--line);border-bottom:1px solid var(--line);border-radius:6px;margin:0 0 14px;
		display:flex;gap:12px;align-items:baseline;flex-wrap:wrap}
	.sb-msg--ok{border-inline-start-color:var(--m)} .sb-msg--warn{border-inline-start-color:var(--a)}
	.sendbeam-app .sb-inline-form{display:inline-block;margin:0}.sendbeam-app .sb-when-cats{border:0;margin:14px 0 0;padding:0}.sendbeam-app .sb-catlist{max-height:220px;overflow:auto;border:1px solid #dcdcde;border-radius:6px;padding:8px 10px;margin:6px 0 8px;background:#fff}.sendbeam-app .sb-cat{display:block;padding-top:3px;padding-bottom:3px}.sendbeam-app .sb-placement .sb-move{min-width:32px}
	.sb-msg--bad{border-inline-start-color:var(--danger)}

	.sb-scopes{list-style:none;margin:0 0 14px;padding:0}
	.sb-scopes li{margin:0 0 8px}
	.sb-scope{align-items:flex-start;line-height:1.45}
	/* Core\'s own checked state left exactly alone: core fills the box with
	   the admin theme colour and draws a white tick on it, so forcing the
	   background white made the tick invisible and every ticked permission
	   read as unticked. */
	.sb-scope input[type=checkbox]{margin:2px 0 0;flex:0 0 auto;border-color:var(--field);border-radius:4px;min-height:0}
	.sb-scope input[type=checkbox]:focus{box-shadow:0 0 0 2px var(--brand)}
	.sb-scopes li{padding:0 0 8px;border-bottom:1px solid var(--hair)}
	.sb-scopes li:last-child{border-bottom:0}
	.sb-scope .sb-note{margin-inline-start:4px}
	.sb-inline{display:inline-flex;align-items:center;gap:8px;font-size:14px}
	.sendbeam-app [hidden]{display:none!important}
	/* Server-rendered "not applicable yet", so nothing draws and then goes.
	   !important for the same reason [hidden] above has it: this has to beat
	   every layout rule in the file, whatever the selector. It did not, and
	   the one that mattered was the Settings API reset — `.sendbeam-app
	   .form-table tr` is (0,2,1) against the (0,2,0) here, so the From
	   name, From address and fallback rows on Site email were drawn whether
	   the switch was on or off, which is the exact thing this pattern exists
	   to prevent. A hiding rule that can be out-specified is not one. */
	.sendbeam-app .is-hidden{display:none!important}

	/* A colour field: the hex text box people can type in, and a swatch
	   that opens the system picker. The swatch comes second in the markup so
	   the label still names the text box, and first on screen. */
	.sb-colour{display:flex;gap:8px;align-items:center}
	.sb-colour input[type=text]{flex:1 1 auto;min-width:0;width:100%}
	.sendbeam-app .sb-colour input[type=color]{order:-1;flex:0 0 auto;width:40px;height:40px;padding:3px;
		border:1px solid var(--field);border-radius:6px;background:#fff;cursor:pointer}

	/* ── Pop-up rules ─────────────────────────────────────────────────── */
	/* A rule is a card, like everything else on every other screen. It used
	   to be a grey fieldset with a black legend tag — the one place in the
	   plugin that looked like a different product. */
	.sb-rule .sb-toggle{flex:0 0 auto}
	/* Start-aligned, because each cell is a label above its field: bottom
	   alignment put a label with helper text half a line out from the one
	   beside it. */
	.sb-rule__grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:16px;align-items:start}
	.sb-rule__grid>label{display:block}
	.sb-rule__grid select,.sb-rule__grid input[type=text],.sb-rule__grid input[type=url]{width:100%;max-width:100%}
	.sb-rule__grid .sb-note{display:block;margin-top:4px}
	/* Two fields that belong together, side by side and the same width. */
	.sb-rule__pair{grid-column:1/-1;display:grid;grid-template-columns:1fr 1fr;gap:16px;align-items:start}
	.sb-rule__pair>label{display:block}

	/* ── Help ─────────────────────────────────────────────────────────── */
	.sb-doc h3{font-size:15px;margin:0 0 6px}
	.sb-doc p{margin:0 0 10px;max-width:62ch}
	.sb-doc ul{margin:0 0 10px;margin-inline-start:1.1em;list-style:disc}
	.sb-doc li{margin:4px 0}
	.sb-doc code{font-size:12px;background:var(--paper);padding:2px 5px;border:1px solid var(--rule);border-radius:4px}
	.sb-doc__row{display:flex;gap:12px;align-items:center;justify-content:space-between;
		padding:9px 0;border-bottom:1px solid var(--hair);flex-wrap:wrap}
	.sb-doc__row:last-child{border-bottom:0}
	.sb-doc__row code{flex:1 1 22em;min-width:0;overflow-wrap:anywhere}

	/* ── Screen Options ───────────────────────────────────────────────── */
	/* Core puts its Screen Options tab in a row of its own above the page,
	   on the three screens with a table, and that row pushed the header down
	   12px (50px on a phone) on those tabs only. It is moved into the header
	   instead; until the script has moved it, it takes up no room at all. */
	#screen-meta-links{position:absolute;visibility:hidden}
	.sb-head__right #screen-meta-links.is-placed{position:static;visibility:visible;float:none;margin:0;display:flex}
	.sb-head__right #screen-meta-links .screen-meta-toggle{float:none;position:static;margin:0;height:auto;border:0;background:none;box-shadow:none}
	.sb-head__right #screen-meta-links .show-settings{display:inline-flex;align-items:center;min-height:36px;padding-block:0;padding-inline:14px 12px;
		border:1px solid var(--line);border-radius:var(--r);background:#fff;color:var(--ink-60);font-size:13px;box-shadow:none}
	.sb-head__right #screen-meta-links .show-settings:hover{color:var(--ink);border-color:var(--field)}
	.sb-head__right #screen-meta-links .show-settings:after{position:static;margin-inline-start:4px}

	/* ── Quick actions ────────────────────────────────────────────────── */
	.sb-qa [hidden]{display:none!important}
	.sb-qa .sb-card__body{padding:24px 28px}
	.sb-qa__title{display:flex;align-items:center;gap:10px;font-size:22px;line-height:1.3;margin:0 0 6px;font-weight:600}
	.sb-qa__title:focus{outline:none}
	.sb-qa__title-icon{display:inline-flex;color:var(--v)}
	.sb-qa__lede{font-size:14px;color:var(--ink-60);margin:0 0 20px;max-width:62em}
	.sb-qa__crumb{margin:0 0 12px;font-size:13px}
	.sb-qa__crumb a{text-decoration:none}
	.sb-qa__connect{display:flex;align-items:center;justify-content:space-between;gap:12px 20px;flex-wrap:wrap;
		padding:14px 16px;margin:0 0 18px;border:1px solid var(--line);border-inline-start:3px solid var(--v);border-radius:var(--r);background:var(--paper)}
	.sb-qa__connect p{margin:0}
	.sb-qa__tiles{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:14px;margin:0;padding:0;list-style:none}
	.sb-qa__tiles li{margin:0;display:flex}
	.sb-qa__tile{display:flex;gap:14px;align-items:flex-start;width:100%;padding:16px;border:1px solid var(--line);border-radius:var(--r);
		background:#fff;color:var(--ink);text-decoration:none;transition:border-color .12s,box-shadow .12s}
	a.sb-qa__tile:hover{border-color:var(--brand);box-shadow:0 1px 6px rgba(0,0,0,.06);color:var(--ink)}
	a.sb-qa__tile:focus{outline:2px solid var(--brand);outline-offset:2px;box-shadow:none}
	.sb-qa__tile.is-off{opacity:.55}
	.sb-qa__tile-icon{flex:0 0 auto;display:inline-flex;align-items:center;justify-content:center;width:42px;height:42px;
		border-radius:10px;background:#fdece8;color:var(--v)}
	.sb-qa__tile.is-done .sb-qa__tile-icon{background:#e6f3e8;color:var(--m)}
	.sb-qa__tile-text{display:flex;flex-direction:column;gap:4px;min-width:0}
	.sb-qa__tile-title{font-weight:600;font-size:15px}
	.sb-qa__tile-blurb{font-size:13px;color:var(--ink-60);line-height:1.45}
	.sb-qa__tile-meta{font-size:12px;color:var(--ink-60);margin-top:4px}
	.sb-qa__done-chip{display:inline-block;font-size:11px;font-weight:600;padding:1px 8px;border-radius:999px;background:#e6f3e8;color:var(--m)}
	.sb-qa__foot{font-size:13px;color:var(--ink-60);margin:18px 0 0}
	.sb-qa__rail{display:flex;flex-wrap:wrap;gap:6px 18px;margin:14px 0 22px;padding:0 0 14px;list-style:none;border-bottom:1px solid var(--hair)}
	.sb-qa__rail li{display:flex;align-items:center;gap:7px;margin:0;font-size:13px;color:var(--ink-60)}
	.sb-qa__rail-n{display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;border-radius:50%;
		border:1px solid var(--field);font-size:12px;font-weight:600;background:#fff}
	.sb-qa__rail li.is-past .sb-qa__rail-n{background:var(--m);border-color:var(--m);color:#fff}
	.sb-qa__rail li.is-now{color:var(--ink);font-weight:600}
	.sb-qa__rail li.is-now .sb-qa__rail-n{background:var(--ink);border-color:var(--ink);color:#fff}
	.sb-qa__step{border:0;margin:0 0 8px;padding:0;min-width:0}
	.sb-qa__step-label{font-size:13px;font-weight:600;color:var(--ink-60);padding:0;margin:0 0 12px}
	.sb-qa__form:not(.is-stepped) .sb-qa__step{padding-bottom:18px;border-bottom:1px solid var(--hair);margin-bottom:18px}
	.sb-qa__step-label:focus{outline:none}
	.sb-qa__field{margin:0 0 18px;max-width:46em}
	.sb-qa__field--sub{margin:-6px 0 18px;margin-inline-start:14px;padding:12px 0 2px;padding-inline-start:16px;border-inline-start:2px solid var(--line)}
	.sb-qa__group{border:0;margin:0;padding:0;min-width:0}
	.sb-qa__q{display:block;font-size:16px;font-weight:600;padding:0;margin:0 0 10px;color:var(--ink)}
	.sb-qa__field--sub .sb-qa__q{font-size:14px}
	.sb-qa__opts{display:flex;flex-direction:column;gap:8px}
	.sb-qa__opts--grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr))}
	.sb-qa__opt{display:flex;gap:12px;align-items:flex-start;padding:12px 14px;border:1px solid var(--line);border-radius:var(--r);cursor:pointer;background:#fff}
	.sb-qa__opt:hover{border-color:var(--field)}
	.sb-qa__opt:has(input:checked){border-color:var(--brand);box-shadow:inset 0 0 0 1px var(--brand);background:#f6f9fc}
	.sb-qa__opt:has(input:focus-visible){outline:2px solid var(--brand);outline-offset:2px}
	.sb-qa__opt.is-off{cursor:not-allowed;opacity:.65;background:var(--paper)}
	.sb-qa__opt input{margin:3px 0 0;flex:0 0 auto}
	.sb-qa__opt-text{display:flex;flex-direction:column;gap:3px;min-width:0}
	.sb-qa__opt-label{font-weight:600;font-size:14px;overflow-wrap:anywhere}
	.sb-qa__opt-hint{font-size:13px;color:var(--ink-60);line-height:1.45}
	.sb-qa__rec,.sb-qa__badge{display:inline-block;font-size:11px;font-weight:600;padding:1px 8px;border-radius:999px;vertical-align:1px;margin-inline-start:4px}
	.sb-qa__rec{background:#e6f3e8;color:var(--m)}
	.sb-qa__badge{background:#e8edfb;color:var(--c)}
	.sb-qa__chips{display:flex;flex-wrap:wrap;gap:8px}
	.sb-qa__chip{position:relative;cursor:pointer}
	.sb-qa__chip input{position:absolute;opacity:0;inset:0;margin:0;cursor:pointer}
	.sb-qa__chip span{display:inline-flex;align-items:center;min-height:36px;padding:0 14px;border:1px solid var(--field);border-radius:999px;font-size:13px;background:#fff}
	.sb-qa__chip input:checked+span{background:var(--ink);border-color:var(--ink);color:#fff}
	.sb-qa__chip input:focus-visible+span{outline:2px solid var(--brand);outline-offset:2px}
	.sb-qa__checks{display:flex;flex-direction:column;gap:8px}
	.sb-qa__check{display:flex;gap:8px;align-items:flex-start;font-size:14px}
	.sb-qa__check input{margin-top:2px}
	.sb-qa__field input[type=text],.sb-qa__field input[type=email],.sb-qa__field select{width:100%;max-width:32em;min-height:36px}
	.sb-qa__hint{font-size:13px;color:var(--ink-60);margin:6px 0 0}
	.sb-qa__note{font-size:13px;color:var(--ink-60);margin:0;padding:10px 12px;background:var(--paper);border-radius:6px}
	.sb-qa__warn{font-size:13px;margin:0 0 16px;padding:10px 12px;border-radius:6px;background:#fcf9e8;border:1px solid #f0e2a8;color:#5c4400}
	div.sb-qa__warn p{margin:0 0 8px}div.sb-qa__warn p:last-child{margin-bottom:0}
	.sb-qa__warn--block{background:#fcf0f1;border-color:#f0c8cb;color:#8a1f20}
	.sb-qa__field .sb-qa__warn{margin:0}
	.sb-qa__error{font-size:13px;font-weight:600;color:var(--danger);margin:8px 0 0}
	.sb-qa__field.has-error input[type=text],.sb-qa__field.has-error input[type=email]{border-color:var(--danger)}
	.sb-qa__ok{font-size:14px;margin:0 0 12px;padding:10px 12px;border-radius:6px;background:#e6f3e8;color:#0a4b13}
	.sb-qa__bar{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;margin:20px 0 0;padding:16px 0 0;border-top:1px solid var(--hair)}
	.sb-qa__h{font-size:14px;font-weight:600;margin:22px 0 10px}
	.sb-qa__summary{margin:0;border:1px solid var(--line);border-radius:var(--r)}
	.sb-qa__summary>div{display:grid;grid-template-columns:minmax(9em,13em) 1fr;gap:4px 16px;padding:10px 14px;border-bottom:1px solid var(--hair)}
	.sb-qa__summary>div:last-child{border-bottom:0}
	.sb-qa__summary dt{font-size:13px;color:var(--ink-60);margin:0}
	.sb-qa__summary dd{display:flex;justify-content:space-between;gap:12px;margin:0;font-size:14px}
	.sb-qa__summary dd span{overflow-wrap:anywhere}
	.sb-qa__summary dd a{flex:0 0 auto;font-size:13px}
	.sb-qa__plan{margin:0;padding:0;padding-inline-start:22px}
	.sb-qa__plan li{margin:0 0 6px;font-size:14px}
	.sb-qa__plan--done{list-style:none;padding:0}
	.sb-qa__plan--done li,.sb-qa__plan li.is-done{position:relative}
	.sb-qa__plan--done li{padding-inline-start:26px}
	.sb-qa__plan--done li::before{content:"";position:absolute;inset-inline-start:2px;top:3px;width:14px;height:14px;border-radius:50%;background:var(--m);
		-webkit-mask:none;box-shadow:inset 0 0 0 4px var(--m)}
	.sb-qa__plan--done li::after{content:"";position:absolute;inset-inline-start:7px;top:5px;width:4px;height:7px;border:solid #fff;border-width:0 2px 2px 0;transform:rotate(45deg)}
	.sb-qa__done-head{display:flex;align-items:center;gap:12px;margin:0 0 16px}
	.sb-qa__done-head .sb-qa__title{margin:0}
	.sb-qa__tick{display:inline-flex;align-items:center;justify-content:center;width:44px;height:44px;border-radius:50%;background:#e6f3e8;color:var(--m);flex:0 0 auto}
	.sb-qa__next{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
	.sb-qa__next>p,.sb-qa__next>.sb-qa__test{flex:1 1 100%;margin:0}
	.sb-qa__test form{margin:8px 0 0}
	.sb-qa__code{display:inline-block;padding:6px 10px;background:var(--paper);border:1px solid var(--rule);border-radius:4px;font-size:12px;overflow-wrap:anywhere}

	/* ── Phones ───────────────────────────────────────────────────────── */
	@media (max-width:340px){
		.sb-stats{grid-template-columns:1fr}
	}

	@media (max-width:782px){
		/* Touch sizes. Apple asks for 44pt and Android for 48dp; the buttons
		   on a phone were 26-36px, and the 26px disclosure on the Overview is
		   the first thing an owner reaches for and the one they miss. The
		   padding grows with the height so a wider target is not a taller
		   sliver, and full-width primaries stay full width. */
		.sendbeam-app .sb-btn{min-height:44px;padding:7px 18px}
		/* 44 as well, not 40. This is the group an owner actually presses on
		   a phone — Copy, Remove, Choose, Check now, Set up DNS
		   automatically, Reconnect, Send a test email, and both of the "Yes,
		   …" confirmations — and "small" is about how loud a button is, not
		   about how hard it should be to hit. */
		.sendbeam-app .sb-btn--small{min-height:44px;padding:0 14px}
		/* The confirm\'s summary already wears .sb-btn, so it is covered
		   above; the paste disclosure is a plain summary and is not. */
		.sb-paste>summary{padding:12px 0;min-height:44px;display:flex;align-items:center}
		/* The Settings tab bar is a row of links people navigate with. */
		.sb-tab{height:44px;min-height:44px}
		.sendbeam-app .sb-link{min-height:44px;display:inline-flex;align-items:center}
		.sendbeam-app{margin:10px}
		.sb-head{padding:14px 14px 14px}
		.sb-head:has(.sb-sections){padding-bottom:0}
		.sb-wordmark{font-size:18px}
		.sb-head__right{flex:1 1 100%}
		.sb-sections{margin:2px -14px 0;padding:0 14px;gap:18px}
		.sb-wrap{padding-top:16px}
		.sb-card__body{padding:16px}
		.sb-card__head{padding:14px 16px}
		.sb-rail__step{flex:1 1 100%;border-inline-end:0;border-bottom:1px solid var(--hair);padding:10px 14px}
		.sb-rail__step:last-child{border-bottom:0}
		.sb-wizard__foot .sb-btn{flex:1 1 100%}
		.sb-doc__row code{flex:1 1 100%}
		.sb-rule__pair{grid-template-columns:1fr}
		/* The card header wraps rather than squeezing the title to nothing. */
		.sb-card__head h3{margin-inline-end:0;flex:1 1 100%}
		/* Three single digits still fit across 393px, and stacking them made
		   three numbers occupy half a card. Only a genuinely narrow screen
		   gets the column. */
		.sb-stats{gap:10px}
		.sb-stats .sb-label{font-size:12px}
		.sb-stats .sb-fig{font-size:24px}
		/* The short date, and an address that truncates rather than pushing
		   the result onto its own line. */
		.sb-recent__long{display:none}
		.sb-recent__short{display:inline}
		.sb-recent li{gap:8px}

		/* The records, stacked. Four columns squeezed into 393px gave the
		   host and the value about ninety pixels each, which is enough to
		   read "resend._dc" and nothing else — and reading them is the whole
		   job on this screen. Each record becomes a block: what it is and
		   whether it is live on one line, then the host, then the value,
		   each the full width of the card and each free to wrap. */
		.sb-dns,.sb-dns thead,.sb-dns tbody,.sb-dns tr,.sb-dns td{display:block;width:auto}
		.sb-dns thead{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
		.sb-dns tr{display:grid;grid-template-columns:1fr auto;gap:2px 10px;
			padding:12px;border-bottom:1px solid var(--line)}
		.sb-dns tr:last-child{border-bottom:0}
		/* The desktop column widths are more specific than the `display:block`
		   above, so they have to be undone by name or the host field keeps
		   its 30% and sits at a third of the card. */
		.sb-dns td,.sb-dns td.sb-dns__type,.sb-dns td.sb-dns__host,
		.sb-dns td.sb-dns__found{width:auto;padding:0;border:0}
		.sb-dns td.sb-dns__type{grid-column:1;grid-row:1;font-weight:700;font-size:13px}
		.sb-dns td.sb-dns__found{grid-column:2;grid-row:1;text-align:end}
		.sb-dns td.sb-dns__host,.sb-dns td.sb-dns__value{grid-column:1/-1;margin-top:8px}
		/* The header row is gone, so each field says which one it is. */
		.sb-dns td.sb-dns__host::before,.sb-dns td.sb-dns__value::before{
			content:attr(data-label);display:block;font-size:12px;font-weight:600;color:var(--ink-60);margin:0 0 3px}
	}

	@media (max-width:782px){
		/* On a phone the extra button would wrap the header onto a new row on
		   three tabs only. It sets rows per page, and phone lists page at 25. */
		.sb-head__right #screen-meta-links.is-placed{display:none}
		.sb-qa .sb-card__body{padding:16px}
		.sb-qa__title{font-size:19px}
		.sb-qa__tiles{grid-template-columns:1fr}
		.sb-qa__rail{gap:6px 12px}
		.sb-qa__rail li:not(.is-now) .sb-qa__rail-label{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
		.sb-qa__opts--grid{grid-template-columns:1fr}
		.sb-qa__opt{min-height:44px}
		.sb-qa__chip span{min-height:44px}
		.sb-qa__field--sub{margin-inline-start:4px;padding-inline-start:12px}
		.sb-qa__field input[type=text],.sb-qa__field input[type=email],.sb-qa__field select{min-height:44px;max-width:none}
		.sb-qa__summary>div{grid-template-columns:1fr}
		.sb-qa__bar .sb-btn{flex:1 1 40%}
		.sb-qa__next .sb-btn{flex:1 1 100%}
	}

	/* ── The page foot (includes/footer.php) ─────────────────────────── */
	/* Outside .sendbeam-app (it is the core #wpfooter), so plain values, not the tokens. */
	.sb-foot{text-align:center;margin:0 0 14px;color:#50575e;font-size:13px;line-height:1.6}
	.sb-foot__line{margin:0;font-weight:600;color:#1d2327}
	.sb-foot__links{display:flex;justify-content:center;align-items:center;flex-wrap:wrap;gap:4px 10px;margin-top:2px}
	.sb-foot__links a{color:var(--wp-admin-theme-color,#2271b1)}
	.sb-foot__sep{color:#a7aaad}
	.sb-foot__stars{color:#dba617;text-decoration:none;letter-spacing:1px}
	.sb-foot__stars:hover,.sb-foot__stars:focus{color:#b8860b}
	@media (max-width:782px){.sb-foot{margin-top:8px}.sb-foot__links a{display:inline-block;padding:10px 4px}}
	@media (max-width:782px){.sb-hero{padding:22px}.sb-hero h2{font-size:28px}.sb-app__phone{display:none}.sb-app{padding-bottom:4px}}
	';
}

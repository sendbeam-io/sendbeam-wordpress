<?php
/**
 * The "Forms inside posts" card on the Forms screen (rules from placement.php).
 *
 * @package SendBeam
 */

defined( 'ABSPATH' ) || exit;

/**
 * The rules, in order, and the topic switch.
 */
function sendbeam_inpost_card() {
	$rules = sendbeam_placements();
	echo '<div id="sendbeam-inpost"></div>';
	sendbeam_card_open( __( 'Forms inside posts', 'sendbeam' ), __( 'Added as each post is shown. No post is edited.', 'sendbeam' ) );
	echo '<p class="sb-note" style="margin-top:0">' . esc_html__( 'Choose a form for every post or for some categories, and where it goes. A post gets one form: when several rules match, the one for its own category wins, then the one higher in this list. Posts that already show a SendBeam form, and posts marked "Do not add a sign-up form", are left alone.', 'sendbeam' ) . '</p>';

	echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
	echo '<input type="hidden" name="action" value="sendbeam_save_placements" />';
	wp_nonce_field( 'sendbeam_save_placements' );

	echo '<div id="sb-placements">';
	foreach ( $rules as $i => $rule ) {
		sendbeam_placement_row( $i, $rule );
	}
	echo '</div>';
	echo '<p style="margin-top:14px"><button type="button" class="sb-btn sb-btn--ghost" id="sb-add-placement">' . esc_html__( '+ Add a rule', 'sendbeam' ) . '</button></p>';

	printf(
		'<p><label class="sb-toggle"><input type="checkbox" name="sendbeam_topic_tags" value="1" %1$s /> <span>%2$s</span></label><br /><span class="sb-note">%3$s</span></p>',
		checked( sendbeam_topic_tags_on(), true, false ),
		esc_html__( 'Tag people with the category of the post they signed up from', 'sendbeam' ),
		esc_html__( 'Works for any SendBeam form shown in a post: a block, a shortcode or a rule above. The form needs the "Page topic" tag rule in SendBeam; forms made by Connect or by the Create buttons here already have it.', 'sendbeam' )
	);
	echo '<p><button type="submit" class="sb-btn sb-btn--primary">' . esc_html__( 'Save', 'sendbeam' ) . '</button></p>';
	echo '</form>';

	echo '<template id="sb-placement-template">';
	sendbeam_placement_row( '__i__', sendbeam_placement_defaults() );
	echo '</template>';
	sendbeam_card_close();
}

/**
 * One rule.
 *
 * @param int|string $i    Index, or __i__ for the template.
 * @param array      $rule Rule values.
 */
function sendbeam_placement_row( $i, $rule ) {
	$name      = 'sendbeam_placement[' . $i . ']';
	$choices   = sendbeam_form_choices( 'signup' );
	$number    = is_numeric( $i ) ? (string) ( (int) $i + 1 ) : '__n__';
	$by_parent = array();
	foreach ( get_categories(
		array(
			'hide_empty' => false,
			'orderby'    => 'name',
		)
	) as $cat ) {
		$by_parent[ (int) $cat->parent ][] = $cat;
	}
	?>
	<section class="sb-card sb-rule sb-placement">
		<header class="sb-card__head">
			<h3><?php echo esc_html( sprintf( /* translators: %s: the rule's position in the list */ __( 'Rule %s', 'sendbeam' ), $number ) ); ?></h3>
			<label class="sb-toggle">
				<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( ! empty( $rule['enabled'] ) ); ?> />
				<span><?php esc_html_e( 'Active', 'sendbeam' ); ?></span>
			</label>
			<button type="button" class="sb-btn sb-btn--small sb-btn--ghost sb-move" data-dir="up" aria-label="<?php esc_attr_e( 'Move this rule up', 'sendbeam' ); ?>">&uarr;</button>
			<button type="button" class="sb-btn sb-btn--small sb-btn--ghost sb-move" data-dir="down" aria-label="<?php esc_attr_e( 'Move this rule down', 'sendbeam' ); ?>">&darr;</button>
			<button type="button" class="sb-btn sb-btn--small sb-btn--ghost sb-remove"><?php esc_html_e( 'Remove', 'sendbeam' ); ?></button>
		</header>
		<div class="sb-card__body">
		<div class="sb-rule__grid">
			<label>
				<span class="sb-label"><?php esc_html_e( 'Form', 'sendbeam' ); ?></span>
				<?php if ( null === $choices ) : ?>
					<input type="text" name="<?php echo esc_attr( $name ); ?>[form]" value="<?php echo esc_attr( $rule['form'] ); ?>" placeholder="8f3c1a2e-0000-4000-8000-000000000000" spellcheck="false" class="regular-text code" />
				<?php else : ?>
					<select name="<?php echo esc_attr( $name ); ?>[form]">
						<option value=""><?php esc_html_e( '— choose a form —', 'sendbeam' ); ?></option>
						<?php foreach ( $choices as $id => $label ) : ?>
							<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $rule['form'], $id ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
						<?php if ( '' !== $rule['form'] && ! isset( $choices[ $rule['form'] ] ) ) : ?>
							<option value="<?php echo esc_attr( $rule['form'] ); ?>" selected><?php esc_html_e( 'A form that is not in your workspace any more', 'sendbeam' ); ?></option>
						<?php endif; ?>
					</select>
					<?php if ( '' !== $rule['form'] && sendbeam_form_gone( $rule['form'] ) ) : ?>
						<span class="sb-msg sb-msg--warn" role="status"><?php esc_html_e( 'Not showing: this form is not in the connected workspace. Choose another.', 'sendbeam' ); ?></span>
					<?php endif; ?>
				<?php endif; ?>
			</label>
			<label>
				<span class="sb-label"><?php esc_html_e( 'Posts', 'sendbeam' ); ?></span>
				<select name="<?php echo esc_attr( $name ); ?>[scope]" class="sb-scope">
					<option value="all" <?php selected( $rule['scope'], 'all' ); ?>><?php esc_html_e( 'Every post', 'sendbeam' ); ?></option>
					<option value="cats" <?php selected( $rule['scope'], 'cats' ); ?>><?php esc_html_e( 'Posts in these categories', 'sendbeam' ); ?></option>
				</select>
			</label>
			<label>
				<span class="sb-label"><?php esc_html_e( 'Where', 'sendbeam' ); ?></span>
				<select name="<?php echo esc_attr( $name ); ?>[where]" class="sb-place-where">
					<?php foreach ( sendbeam_placement_wheres() as $k => $v ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $rule['where'], $k ); ?>><?php echo esc_html( $v ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label class="sb-when-after" <?php echo 'after' === $rule['where'] ? '' : 'hidden'; ?>>
				<span class="sb-label"><?php esc_html_e( 'After paragraph', 'sendbeam' ); ?></span>
				<input type="number" min="1" max="50" name="<?php echo esc_attr( $name ); ?>[n]" value="<?php echo esc_attr( (string) $rule['n'] ); ?>" class="small-text" />
				<span class="sb-note"><?php esc_html_e( 'A shorter post gets it at the end.', 'sendbeam' ); ?></span>
			</label>
		</div>
		<fieldset class="sb-when-cats" <?php echo 'cats' === $rule['scope'] ? '' : 'hidden'; ?>>
			<legend class="sb-label"><?php esc_html_e( 'Categories', 'sendbeam' ); ?></legend>
			<div class="sb-catlist">
				<?php sendbeam_category_checklist( $by_parent, 0, 0, $name, array_map( 'intval', (array) $rule['cats'] ) ); ?>
			</div>
			<label class="sb-inline"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[children]" value="1" <?php checked( ! empty( $rule['children'] ) ); ?> /> <?php esc_html_e( 'Include their subcategories', 'sendbeam' ); ?></label>
		</fieldset>
		</div>
	</section>
	<?php
}

/**
 * Categories as nested checkboxes.
 *
 * @param array  $by_parent Parent ID => child terms.
 * @param int    $parent_id Parent to start from.
 * @param int    $depth     Indent level.
 * @param string $name      Field name prefix.
 * @param int[]  $chosen    Ticked IDs.
 */
function sendbeam_category_checklist( $by_parent, $parent_id, $depth, $name, $chosen ) {
	if ( empty( $by_parent[ $parent_id ] ) || $depth > 10 ) {
		return;
	}
	foreach ( $by_parent[ $parent_id ] as $cat ) {
		printf(
			'<label class="sb-cat" style="padding-inline-start:%1$dpx"><input type="checkbox" name="%2$s[cats][]" value="%3$d" %4$s /> %5$s</label>',
			(int) ( $depth * 18 ),
			esc_attr( $name ),
			(int) $cat->term_id,
			checked( in_array( (int) $cat->term_id, $chosen, true ), true, false ),
			esc_html( $cat->name )
		);
		sendbeam_category_checklist( $by_parent, (int) $cat->term_id, $depth + 1, $name, $chosen );
	}
}

<?php
/**
 * PACCC Member Directory -- member portal + logins.
 *
 * Members log in with a WordPress account under a dedicated "PACCC Member" role
 * (no wp-admin access) and edit their OWN record from a front-end page via the
 * [paccc_member_portal] shortcode. Member Number and Certifications are shown
 * read-only -- only administrators change those (from the member edit screen).
 * Members can add CEUs they've completed and remove the ones they added; every
 * other CEU is admin-only. Admins provision and manage the accounts from the
 * settings screen and each member's edit screen.
 */

defined( 'ABSPATH' ) || exit;

const PACCC_MD_ROLE = 'paccc_member';

/* ---------------------------------------------------------------------------
 * Role
 * ------------------------------------------------------------------------ */

/**
 * The member role can do nothing but read (log in). It never gets editing caps;
 * the front-end portal performs the update after verifying ownership.
 */
function paccc_md_register_member_role() {
	add_role( PACCC_MD_ROLE, 'PACCC Member', array( 'read' => true ) );
}

/**
 * Self-heal on load so the role exists after a plugin update (not just a fresh
 * activation). add_role() is a no-op once it exists.
 */
function paccc_md_ensure_member_role() {
	if ( ! wp_roles()->is_role( PACCC_MD_ROLE ) ) {
		paccc_md_register_member_role();
	}
}
add_action( 'init', 'paccc_md_ensure_member_role' );

/* ---------------------------------------------------------------------------
 * User <-> member linking
 * ------------------------------------------------------------------------ */

/**
 * Member post id linked to a user (0 if none / trashed).
 */
function paccc_md_member_post_for_user( $user_id ) {
	$pid = (int) get_user_meta( $user_id, 'paccc_member_post_id', true );
	if ( $pid && PACCC_MD_CPT === get_post_type( $pid ) && 'trash' !== get_post_status( $pid ) ) {
		return $pid;
	}
	return 0;
}

/**
 * WP user id linked to a member post (0 if none).
 */
function paccc_md_user_for_member( $post_id ) {
	return (int) get_post_meta( $post_id, 'paccc_user_id', true );
}

function paccc_md_link_user_member( $user_id, $post_id ) {
	update_post_meta( $post_id, 'paccc_user_id', (int) $user_id );
	update_user_meta( $user_id, 'paccc_member_post_id', (int) $post_id );
}

/* ---------------------------------------------------------------------------
 * Provisioning
 * ------------------------------------------------------------------------ */

function paccc_md_generate_member_username( $m ) {
	$base = '';
	if ( $m->email && is_email( $m->email ) && false !== strpos( $m->email, '@' ) ) {
		$base = sanitize_user( substr( $m->email, 0, strpos( $m->email, '@' ) ), true );
	}
	if ( '' === $base ) {
		$base = sanitize_user( $m->member_name ? $m->member_name : $m->business_name, true );
	}
	if ( '' === $base ) {
		$base = 'member' . $m->member_number;
	}
	$base = strtolower( $base );
	if ( '' === $base ) {
		$base = 'member';
	}
	$user = $base;
	$i    = 1;
	while ( username_exists( $user ) ) {
		$user = $base . $i;
		$i++;
	}
	return $user;
}

/**
 * Create (or link an existing user to) a login for a member post.
 * Returns the user id, or WP_Error. Sends no email.
 */
function paccc_md_provision_member_login( $post_id ) {
	$existing = paccc_md_user_for_member( $post_id );
	if ( $existing && get_userdata( $existing ) ) {
		return $existing;
	}

	$m = paccc_md_get_member( $post_id );
	if ( ! $m ) {
		return new WP_Error( 'paccc_no_member', 'Not a member.' );
	}

	$email = ( $m->email && is_email( $m->email ) ) ? $m->email : '';

	// If a user already has this email, link to it rather than duplicate.
	if ( $email ) {
		$u = get_user_by( 'email', $email );
		if ( $u ) {
			$u->add_role( PACCC_MD_ROLE );
			paccc_md_link_user_member( $u->ID, $post_id );
			return $u->ID;
		}
	}

	$userdata = array(
		'user_login'   => paccc_md_generate_member_username( $m ),
		'user_pass'    => wp_generate_password( 24 ),
		'role'         => PACCC_MD_ROLE,
		'display_name' => $m->business_name ? $m->business_name : $m->member_name,
		'nickname'     => $m->member_name,
	);
	if ( $email ) {
		$userdata['user_email'] = $email;
	}

	$uid = wp_insert_user( $userdata );
	if ( is_wp_error( $uid ) ) {
		return $uid;
	}
	paccc_md_link_user_member( $uid, $post_id );
	return $uid;
}

/* ---------------------------------------------------------------------------
 * Front-end portal
 * ------------------------------------------------------------------------ */

/**
 * The portal page's URL (falls back to the home page).
 */
function paccc_md_portal_url() {
	$pid = (int) get_option( 'paccc_portal_page_id' );
	return $pid ? get_permalink( $pid ) : home_url( '/' );
}

add_shortcode( 'paccc_member_portal', 'paccc_md_portal_shortcode' );
function paccc_md_portal_shortcode( $atts ) {
	// Remember which page hosts the portal (for login / admin redirects).
	if ( ! (int) get_option( 'paccc_portal_page_id' ) && is_singular() && get_the_ID() ) {
		update_option( 'paccc_portal_page_id', (int) get_the_ID() );
	}

	paccc_md_enqueue_frontend( false );

	if ( ! is_user_logged_in() ) {
		ob_start();
		?>
		<div class="paccc-portal paccc-directory-wrap">
			<h2 class="paccc-portal-heading">Member Login</h2>
			<?php wp_login_form( array( 'redirect' => paccc_md_portal_url() ) ); ?>
			<p class="paccc-portal-reset"><a href="<?php echo esc_url( wp_lostpassword_url( paccc_md_portal_url() ) ); ?>">Forgot your password?</a></p>
		</div>
		<?php
		return ob_get_clean();
	}

	$uid     = get_current_user_id();
	$post_id = paccc_md_member_post_for_user( $uid );
	if ( ! $post_id ) {
		return '<div class="paccc-portal paccc-directory-wrap"><p>No member profile is linked to your account yet. Please contact the administrator.</p><p><a href="' . esc_url( wp_logout_url( paccc_md_portal_url() ) ) . '">Log out</a></p></div>';
	}

	$m      = paccc_md_get_member( $post_id );
	$states = paccc_md_states();
	$status = isset( $_GET['paccc_portal'] ) ? sanitize_key( wp_unslash( $_GET['paccc_portal'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

	ob_start();
	?>
	<div class="paccc-portal paccc-directory-wrap">
		<div class="paccc-portal-bar">
			<span>Signed in as <strong><?php echo esc_html( wp_get_current_user()->user_login ); ?></strong></span>
			<a href="<?php echo esc_url( wp_logout_url( paccc_md_portal_url() ) ); ?>">Log out</a>
		</div>

		<?php if ( 'updated' === $status ) : ?>
			<div class="paccc-portal-notice">Your profile was updated.</div>
		<?php elseif ( 'imgerror' === $status ) : ?>
			<div class="paccc-portal-notice paccc-portal-notice-error">Your details were saved, but the image couldn&rsquo;t be uploaded. Please use a JPG, PNG, GIF or WebP under 5&nbsp;MB.</div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="paccc-portal-form" enctype="multipart/form-data">
			<input type="hidden" name="action" value="paccc_md_portal_save" />
			<?php wp_nonce_field( 'paccc_md_portal_save' ); ?>

			<?php $paccc_img = paccc_md_member_image_url( $m->image_id, 'medium' ); ?>
			<div class="paccc-portal-field paccc-portal-image">
				<span class="paccc-portal-imglabel">Logo / Photo</span>
				<?php if ( $paccc_img ) : ?>
					<img src="<?php echo esc_url( $paccc_img ); ?>" alt="" class="paccc-portal-image-preview" />
				<?php endif; ?>
				<input type="file" name="paccc_image" accept="image/jpeg,image/png,image/gif,image/webp" />
				<?php if ( $paccc_img ) : ?>
					<label class="paccc-portal-imgdelete"><input type="checkbox" name="paccc_image_delete" value="1" /> Delete current image</label>
				<?php endif; ?>
				<span class="paccc-portal-note">Upload a JPG, PNG, GIF or WebP (5 MB max). Uploading a new image replaces the current one.</span>
			</div>

			<p class="paccc-portal-field">
				<label for="paccc-portal-business">Business Name</label>
				<input type="text" id="paccc-portal-business" name="business_name" value="<?php echo esc_attr( $m->business_name ); ?>" />
			</p>
			<p class="paccc-portal-field">
				<label for="paccc-portal-name">Member Name</label>
				<input type="text" id="paccc-portal-name" name="member_name" value="<?php echo esc_attr( $m->member_name ); ?>" />
			</p>
			<p class="paccc-portal-field">
				<label for="paccc-portal-addr1">Address 1</label>
				<input type="text" id="paccc-portal-addr1" name="address1" value="<?php echo esc_attr( $m->address1 ); ?>" />
			</p>
			<p class="paccc-portal-field">
				<label for="paccc-portal-addr2">Address 2</label>
				<input type="text" id="paccc-portal-addr2" name="address2" value="<?php echo esc_attr( $m->address2 ); ?>" />
			</p>
			<p class="paccc-portal-field">
				<label for="paccc-portal-city">City</label>
				<input type="text" id="paccc-portal-city" name="city" value="<?php echo esc_attr( $m->city ); ?>" />
			</p>
			<p class="paccc-portal-field">
				<label for="paccc-portal-state">State</label>
				<select id="paccc-portal-state" name="state">
					<option value="">— Select —</option>
					<?php foreach ( $states as $code => $name ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $m->state, $code ); ?>><?php echo esc_html( $name ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p class="paccc-portal-field">
				<label for="paccc-portal-zip">Zip</label>
				<input type="text" id="paccc-portal-zip" name="zip" value="<?php echo esc_attr( $m->zip ); ?>" />
			</p>
			<p class="paccc-portal-field">
				<label for="paccc-portal-website">Website</label>
				<input type="url" id="paccc-portal-website" name="website" value="<?php echo esc_attr( $m->website ); ?>" placeholder="https://example.com" />
			</p>
			<p class="paccc-portal-field">
				<label for="paccc-portal-email">Email</label>
				<input type="email" id="paccc-portal-email" name="email" value="<?php echo esc_attr( $m->email ); ?>" />
			</p>

			<div class="paccc-portal-readonly">
				<p><span class="paccc-portal-rolabel">Member Number</span> <?php echo esc_html( $m->member_number ); ?></p>
				<p><span class="paccc-portal-rolabel">Certification(s)</span> <?php echo $m->certifications ? esc_html( implode( ', ', $m->certifications ) ) : '—'; ?></p>
				<p class="paccc-portal-note">Member Number and Certifications are maintained by PACCC and can only be changed by an administrator.</p>
			</div>

			<p><button type="submit" class="paccc-portal-submit">Save changes</button></p>
		</form>

		<?php
		// The CEU section has its own forms (add / remove), so it sits outside
		// the profile form -- HTML doesn't allow one form inside another.
		paccc_md_render_portal_ceus( $post_id );
		?>
	</div>
	<?php
	return ob_get_clean();
}

/* ---------------------------------------------------------------------------
 * Portal: the member's CEUs -- table, CSV, "Add a CEU", remove own entries
 * ------------------------------------------------------------------------ */

/**
 * The CEU section of the portal. Every CEU on the member is listed (see
 * paccc_md_member_ceu_rows); members can add CEUs they've completed and remove
 * the ones they added. Everything else stays admin-only.
 */
function paccc_md_render_portal_ceus( $post_id ) {
	$rows    = paccc_md_portal_ceu_rows( $post_id );
	$amounts = paccc_ceu_amounts();

	// phpcs:disable WordPress.Security.NonceVerification -- display-only status flags
	$status = isset( $_GET['paccc_ceu'] ) ? sanitize_key( wp_unslash( $_GET['paccc_ceu'] ) ) : '';
	$err    = isset( $_GET['paccc_ceu_err'] ) ? sanitize_key( wp_unslash( $_GET['paccc_ceu_err'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification

	// What the member typed, if the last "Add a CEU" was sent back with an error.
	$form_key = 'paccc_md_ceu_form_' . get_current_user_id();
	$form     = get_transient( $form_key );
	if ( false !== $form ) {
		delete_transient( $form_key );
	}
	$form = ( 'error' === $status && is_array( $form ) ) ? $form : array();
	$val  = static function ( $k ) use ( $form ) {
		return isset( $form[ $k ] ) ? (string) $form[ $k ] : '';
	};

	$errors = array(
		'missing' => 'Program Code, Program Name, Number of CEUs and Date of Completion are required.',
		'email'   => 'That contact email doesn’t look right. Correct it, or leave it blank.',
		'amount'  => 'Choose the number of CEUs from the list.',
		'date'    => 'That Date of Completion doesn’t look right. Enter the date you completed the CEU; it can’t be in the future.',
		'limit'   => sprintf( 'You’ve added the most CEUs allowed here (%d). Please contact PACCC to add more.', PACCC_MD_MEMBER_ADDED_CEU_MAX ),
	);
	$action_url = admin_url( 'admin-post.php' );
	// Plain hidden fields (not wp_nonce_field) so the page doesn't repeat id="_wpnonce" per form.
	$add_nonce    = wp_create_nonce( 'paccc_md_portal_add_ceu' );
	$remove_nonce = wp_create_nonce( 'paccc_md_portal_remove_ceu' );
	?>
	<section class="paccc-portal-ceus" id="paccc-portal-ceus" aria-labelledby="paccc-portal-ceus-heading">
		<div class="paccc-portal-ceus-head">
			<h2 class="paccc-portal-subheading" id="paccc-portal-ceus-heading">CEU(s)<?php echo $rows ? ' (' . (int) count( $rows ) . ')' : ''; ?></h2>
			<?php if ( $rows ) : ?>
				<a class="paccc-portal-submit paccc-portal-download" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'action', 'paccc_md_portal_ceus_csv', $action_url ), 'paccc_md_portal_ceus_csv' ) ); ?>">Download CSV</a>
			<?php endif; ?>
		</div>

		<?php if ( 'added' === $status ) : ?>
			<div class="paccc-portal-notice" role="status">Your CEU was added.</div>
		<?php elseif ( 'removed' === $status ) : ?>
			<div class="paccc-portal-notice" role="status">The CEU was removed.</div>
		<?php elseif ( 'gone' === $status ) : ?>
			<div class="paccc-portal-notice" role="status">That CEU is no longer on your profile.</div>
		<?php elseif ( 'error' === $status ) : ?>
			<div class="paccc-portal-notice paccc-portal-notice-error" role="alert"><?php echo esc_html( isset( $errors[ $err ] ) ? $errors[ $err ] : 'Your CEU couldn’t be added. Please try again.' ); ?></div>
		<?php endif; ?>

		<details class="paccc-portal-addceu" <?php echo 'error' === $status ? 'open' : ''; ?>>
			<summary class="paccc-portal-submit">+ Add a CEU</summary>
			<form method="post" action="<?php echo esc_url( $action_url ); ?>" class="paccc-portal-addceu-form">
				<input type="hidden" name="action" value="paccc_md_portal_add_ceu" />
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $add_nonce ); ?>" />
				<p class="paccc-portal-note">Log a CEU you&rsquo;ve completed. Fields marked <span aria-hidden="true">*</span> are required.</p>
				<div class="paccc-portal-addceu-grid">
					<p class="paccc-portal-field">
						<label for="paccc-ceu-code">Program Code <span class="paccc-portal-req" aria-hidden="true">*</span></label>
						<input type="text" id="paccc-ceu-code" name="ceu_program_code" value="<?php echo esc_attr( $val( 'code' ) ); ?>" maxlength="50" required autocomplete="off" placeholder="e.g. CC260007" />
					</p>
					<p class="paccc-portal-field">
						<label for="paccc-ceu-name">Program Name <span class="paccc-portal-req" aria-hidden="true">*</span></label>
						<input type="text" id="paccc-ceu-name" name="ceu_program_name" value="<?php echo esc_attr( $val( 'name' ) ); ?>" maxlength="200" required autocomplete="off" />
					</p>
					<p class="paccc-portal-field">
						<label for="paccc-ceu-presenter">Presenter</label>
						<input type="text" id="paccc-ceu-presenter" name="ceu_presenter" value="<?php echo esc_attr( $val( 'presenter' ) ); ?>" maxlength="200" />
					</p>
					<p class="paccc-portal-field">
						<label for="paccc-ceu-contact">Contact Person</label>
						<input type="text" id="paccc-ceu-contact" name="ceu_contact_name" value="<?php echo esc_attr( $val( 'contact_name' ) ); ?>" maxlength="200" autocomplete="off" />
					</p>
					<p class="paccc-portal-field">
						<label for="paccc-ceu-email">Contact Email</label>
						<input type="email" id="paccc-ceu-email" name="ceu_contact_email" value="<?php echo esc_attr( $val( 'contact_email' ) ); ?>" maxlength="200" autocomplete="off" />
					</p>
					<p class="paccc-portal-field">
						<label for="paccc-ceu-amount">Number of CEUs <span class="paccc-portal-req" aria-hidden="true">*</span></label>
						<select id="paccc-ceu-amount" name="ceu_amount" required>
							<option value="">— Select —</option>
							<?php foreach ( $amounts as $a ) : ?>
								<option value="<?php echo esc_attr( $a ); ?>" <?php selected( $val( 'amount' ), $a ); ?>><?php echo esc_html( paccc_ceu_format_amount( $a ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p class="paccc-portal-field">
						<label for="paccc-ceu-completed">Date of Completion <span class="paccc-portal-req" aria-hidden="true">*</span></label>
						<input type="date" id="paccc-ceu-completed" name="ceu_completed" value="<?php echo esc_attr( $val( 'completed' ) ); ?>" min="<?php echo esc_attr( PACCC_MD_MEMBER_CEU_EARLIEST ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" required autocomplete="off" />
					</p>
				</div>
				<p><button type="submit" class="paccc-portal-submit">Add CEU</button></p>
			</form>
		</details>

		<?php if ( $rows ) : ?>
			<div class="paccc-portal-table-wrap">
				<table class="paccc-portal-ceu-table">
					<thead>
						<tr>
							<th scope="col">CEU</th>
							<th scope="col">Provider</th>
							<th scope="col">Code</th>
							<th scope="col">Hours / CEUs</th>
							<th scope="col">Completed</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $r ) : ?>
							<tr>
								<td data-label="CEU">
									<?php echo esc_html( '' !== $r['name'] ? $r['name'] : '—' ); ?>
									<?php if ( 'member' === $r['kind'] ) : ?>
										<?php // Under the name (like WordPress row actions) so it never scrolls out of view in a narrow table. ?>
										<form method="post" action="<?php echo esc_url( $action_url ); ?>" class="paccc-portal-ceu-remove-form" onsubmit="return window.confirm('Remove this CEU from your profile?');">
											<input type="hidden" name="action" value="paccc_md_portal_remove_ceu" />
											<input type="hidden" name="ceu_key" value="<?php echo esc_attr( $r['key'] ); ?>" />
											<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $remove_nonce ); ?>" />
											<button type="submit" class="paccc-portal-ceu-remove" aria-label="<?php echo esc_attr( 'Remove ' . ( '' !== $r['name'] ? $r['name'] : $r['code'] ) ); ?>">Remove</button>
										</form>
									<?php endif; ?>
								</td>
								<td data-label="Provider"><?php echo esc_html( $r['provider'] ); ?></td>
								<td data-label="Code"><?php echo esc_html( $r['code'] ); ?></td>
								<td data-label="Hours / CEUs"><?php echo esc_html( $r['hours'] ); ?></td>
								<td data-label="Completed"><?php echo esc_html( $r['date'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php else : ?>
			<p>No CEUs yet.</p>
		<?php endif; ?>

		<p class="paccc-portal-note">CEUs you add are visible only to you and PACCC administrators. You can remove the ones you added; the rest are maintained by PACCC.</p>
	</section>
	<?php
}

/**
 * The member post of the logged-in user, or stop. Members only ever act on
 * their own profile: the member is taken from the login, never the request.
 */
function paccc_md_portal_own_member_or_die() {
	$uid     = get_current_user_id();
	$post_id = paccc_md_member_post_for_user( $uid );
	if ( ! $post_id || paccc_md_user_for_member( $post_id ) !== $uid ) {
		wp_die( 'No member profile is linked to your account.' );
	}
	return $post_id;
}

/** Back to the portal's CEU section with a status flag. */
function paccc_md_portal_ceu_redirect( array $args ) {
	wp_safe_redirect( add_query_arg( $args, paccc_md_portal_url() ) . '#paccc-portal-ceus' );
	exit;
}

/**
 * "Add a CEU" in the portal. Program Code, Program Name, Number of CEUs and
 * Date of Completion are required; Presenter, Contact Person and Contact Email
 * are optional (the email must be valid if given). On an error the typed values
 * are kept for 10 minutes so the form can be shown again filled in.
 */
function paccc_md_portal_add_ceu() {
	if ( ! is_user_logged_in() ) {
		wp_die( 'You must be logged in to do that.' );
	}
	check_admin_referer( 'paccc_md_portal_add_ceu' );
	$post_id = paccc_md_portal_own_member_or_die();

	$field = static function ( $key, $max ) {
		$v = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- verified above
		return trim( mb_substr( $v, 0, $max ) );
	};
	$rec = array(
		'code'          => strtoupper( $field( 'ceu_program_code', 50 ) ), // codes read like CC260007
		'name'          => $field( 'ceu_program_name', 200 ),
		'presenter'     => $field( 'ceu_presenter', 200 ),
		'contact_name'  => $field( 'ceu_contact_name', 200 ),
		'contact_email' => $field( 'ceu_contact_email', 200 ),
		'amount'        => $field( 'ceu_amount', 10 ),
		'completed'     => $field( 'ceu_completed', 10 ), // YYYY-MM-DD from the date box
	);

	$error = '';
	if ( '' === $rec['code'] || '' === $rec['name'] || '' === $rec['amount'] || '' === $rec['completed'] ) {
		$error = 'missing';
	} elseif ( ! in_array( $rec['amount'], paccc_ceu_amounts(), true ) ) {
		$error = 'amount';
	} elseif ( ! paccc_md_valid_ceu_completed( $rec['completed'] ) ) {
		$error = 'date';
	} elseif ( '' !== $rec['contact_email'] ) {
		$email = sanitize_email( $rec['contact_email'] );
		if ( is_email( $email ) ) {
			$rec['contact_email'] = $email;
		} else {
			$error = 'email';
		}
	}

	if ( '' === $error && false === paccc_md_add_member_added_ceu( $post_id, $rec ) ) {
		$error = 'limit';
	}

	if ( '' !== $error ) {
		set_transient( 'paccc_md_ceu_form_' . get_current_user_id(), $rec, 10 * MINUTE_IN_SECONDS );
		paccc_md_portal_ceu_redirect(
			array(
				'paccc_ceu'     => 'error',
				'paccc_ceu_err' => $error,
			)
		);
	}

	// Member-added CEUs are private, so no public page or directory cache changes.
	paccc_md_portal_ceu_redirect( array( 'paccc_ceu' => 'added' ) );
}
add_action( 'admin_post_paccc_md_portal_add_ceu', 'paccc_md_portal_add_ceu' );

/**
 * "Remove" in the portal: members can remove only CEUs they added themselves
 * (the handler only ever touches the member-added list on their own profile).
 */
function paccc_md_portal_remove_ceu() {
	if ( ! is_user_logged_in() ) {
		wp_die( 'You must be logged in to do that.' );
	}
	check_admin_referer( 'paccc_md_portal_remove_ceu' );
	$post_id = paccc_md_portal_own_member_or_die();

	$key     = isset( $_POST['ceu_key'] ) ? sanitize_key( wp_unslash( $_POST['ceu_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- verified above
	$removed = '' !== $key ? paccc_md_remove_member_added_ceus( $post_id, array( $key ) ) : 0;

	paccc_md_portal_ceu_redirect( array( 'paccc_ceu' => $removed ? 'removed' : 'gone' ) );
}
add_action( 'admin_post_paccc_md_portal_remove_ceu', 'paccc_md_portal_remove_ceu' );

/**
 * Save the member's own edits. Only the allowed fields are written -- member
 * number, certifications and CEUs are never touched here.
 */
function paccc_md_portal_save() {
	if ( ! is_user_logged_in() ) {
		wp_die( 'You must be logged in to do that.' );
	}
	check_admin_referer( 'paccc_md_portal_save' );

	$uid     = get_current_user_id();
	$post_id = paccc_md_member_post_for_user( $uid );
	if ( ! $post_id || paccc_md_user_for_member( $post_id ) !== $uid ) {
		wp_die( 'You are not allowed to edit this profile.' );
	}

	$business = isset( $_POST['business_name'] ) ? sanitize_text_field( wp_unslash( $_POST['business_name'] ) ) : '';
	if ( '' !== $business ) {
		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => $business,
			)
		);
	}

	update_post_meta( $post_id, 'paccc_member_name', isset( $_POST['member_name'] ) ? sanitize_text_field( wp_unslash( $_POST['member_name'] ) ) : '' );
	paccc_md_sync_member_slug( $post_id ); // URL follows the member's name
	update_post_meta( $post_id, 'paccc_address1', isset( $_POST['address1'] ) ? sanitize_text_field( wp_unslash( $_POST['address1'] ) ) : '' );
	update_post_meta( $post_id, 'paccc_address2', isset( $_POST['address2'] ) ? sanitize_text_field( wp_unslash( $_POST['address2'] ) ) : '' );
	update_post_meta( $post_id, 'paccc_city', isset( $_POST['city'] ) ? sanitize_text_field( wp_unslash( $_POST['city'] ) ) : '' );

	$states = paccc_md_states();
	$state  = isset( $_POST['state'] ) ? sanitize_text_field( wp_unslash( $_POST['state'] ) ) : '';
	update_post_meta( $post_id, 'paccc_state', isset( $states[ $state ] ) ? $state : '' );

	update_post_meta( $post_id, 'paccc_zip', isset( $_POST['zip'] ) ? sanitize_text_field( wp_unslash( $_POST['zip'] ) ) : '' );

	$website = isset( $_POST['website'] ) ? esc_url_raw( wp_unslash( $_POST['website'] ) ) : '';
	update_post_meta( $post_id, 'paccc_website', $website );

	$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
	update_post_meta( $post_id, 'paccc_email', is_email( $email ) ? $email : '' );

	// Image: delete on request, otherwise upload a new one (which replaces any
	// existing member-owned image). Handled after fields so a bad upload only
	// affects the image, not the rest of the save.
	$img_error = false;
	if ( ! empty( $_POST['paccc_image_delete'] ) ) {
		paccc_md_set_member_image( $post_id, 0 );
	} elseif ( ! empty( $_FILES['paccc_image']['name'] ) ) {
		$res = paccc_md_handle_member_image_upload( $post_id, 'paccc_image' );
		if ( is_wp_error( $res ) ) {
			$img_error = true;
		}
	}

	// A member edited their own profile -- refresh the cached directory list.
	paccc_md_flush_directory_cache();

	$args = array( 'paccc_portal' => $img_error ? 'imgerror' : 'updated' );
	wp_safe_redirect( add_query_arg( $args, paccc_md_portal_url() ) );
	exit;
}
add_action( 'admin_post_paccc_md_portal_save', 'paccc_md_portal_save' );

/**
 * "Download CSV" in the portal: the logged-in member's own CEU table. Members
 * can only ever download their own (the member is taken from the login, never
 * from the request).
 */
function paccc_md_portal_ceus_csv() {
	if ( ! is_user_logged_in() ) {
		wp_die( 'You must be logged in to do that.' );
	}
	check_admin_referer( 'paccc_md_portal_ceus_csv' );

	$uid     = get_current_user_id();
	$post_id = paccc_md_member_post_for_user( $uid );
	if ( ! $post_id || paccc_md_user_for_member( $post_id ) !== $uid ) {
		wp_die( 'No member profile is linked to your account.' );
	}

	if ( ! function_exists( 'paccc_md_csv_open' ) ) {
		require_once PACCC_MD_DIR . 'includes/export.php';
	}
	$m   = paccc_md_get_member( $post_id );
	$out = paccc_md_csv_open( 'paccc-ceus-' . sanitize_file_name( $m && $m->member_number ? $m->member_number : (string) $post_id ) );
	paccc_md_csv_row( $out, array( 'CEU', 'Provider', 'Code', 'Hours / CEUs', 'Completed' ) );
	foreach ( paccc_md_portal_ceu_rows( $post_id ) as $r ) {
		paccc_md_csv_row( $out, array( $r['name'], $r['provider'], $r['code'], $r['hours'], $r['date'] ) );
	}
	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit;
}
add_action( 'admin_post_paccc_md_portal_ceus_csv', 'paccc_md_portal_ceus_csv' );

/* ---------------------------------------------------------------------------
 * Keep members out of wp-admin
 * ------------------------------------------------------------------------ */

function paccc_md_is_portal_member( $user = null ) {
	$user = $user ? $user : wp_get_current_user();
	return $user && $user->exists()
		&& in_array( PACCC_MD_ROLE, (array) $user->roles, true )
		&& ! user_can( $user, 'manage_options' )
		&& ! user_can( $user, 'edit_posts' );
}

function paccc_md_block_member_admin() {
	// admin_init also fires on admin-ajax.php and admin-post.php, which the
	// portal itself uses -- don't redirect those, only real dashboard views.
	if ( wp_doing_ajax() ) {
		return;
	}
	$pagenow = isset( $GLOBALS['pagenow'] ) ? $GLOBALS['pagenow'] : '';
	if ( 'admin-post.php' === $pagenow || 'admin-ajax.php' === $pagenow ) {
		return;
	}
	if ( paccc_md_is_portal_member() ) {
		wp_safe_redirect( paccc_md_portal_url() );
		exit;
	}
}
add_action( 'admin_init', 'paccc_md_block_member_admin' );

function paccc_md_member_admin_bar( $show ) {
	return paccc_md_is_portal_member() ? false : $show;
}
add_filter( 'show_admin_bar', 'paccc_md_member_admin_bar' );

function paccc_md_member_login_redirect( $redirect_to, $requested, $user ) {
	if ( is_a( $user, 'WP_User' ) && paccc_md_is_portal_member( $user ) ) {
		return paccc_md_portal_url();
	}
	return $redirect_to;
}
add_filter( 'login_redirect', 'paccc_md_member_login_redirect', 10, 3 );

/* ---------------------------------------------------------------------------
 * Admin: per-member "Member Login" meta box
 * ------------------------------------------------------------------------ */

function paccc_md_add_login_meta_box() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	add_meta_box( 'paccc_md_login', 'Member Login', 'paccc_md_render_login_meta_box', PACCC_MD_CPT, 'side', 'default' );
}
add_action( 'add_meta_boxes', 'paccc_md_add_login_meta_box' );

function paccc_md_render_login_meta_box( $post ) {
	$uid  = paccc_md_user_for_member( $post->ID );
	$user = $uid ? get_userdata( $uid ) : false;
	$base = admin_url( 'admin-post.php' );
	?>
	<?php if ( $user ) : ?>
		<p>
			<strong>Username:</strong> <?php echo esc_html( $user->user_login ); ?><br />
			<strong>Email:</strong> <?php echo $user->user_email ? esc_html( $user->user_email ) : '<em>none on file</em>'; ?>
		</p>

		<?php if ( $user->user_email ) : ?>
			<p>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'paccc_md_send_reset', 'post' => $post->ID ), $base ), 'paccc_md_login_' . $post->ID ) ); ?>">Send password reset</a>
			</p>
		<?php else : ?>
			<p class="description">No email on file, so a reset link can&rsquo;t be sent. Set a temporary password below, or add an email and save.</p>
		<?php endif; ?>

		<?php
		/*
		 * No <form> here: this box is inside WordPress's post form, and a
		 * nested form breaks the edit screen (its hidden "action" overrides
		 * "editpost", so Update silently stops saving the member). Instead,
		 * "Set password" submits the post form to admin-post.php via
		 * formaction, with its own action value and nonce field.
		 */
		?>
		<input type="hidden" name="paccc_login_nonce" value="<?php echo esc_attr( wp_create_nonce( 'paccc_md_login_' . $post->ID ) ); ?>" />
		<p>
			<label for="paccc-temp-pass"><strong>Set a temporary password</strong></label><br />
			<input type="text" id="paccc-temp-pass" name="temp_password" class="widefat" autocomplete="off" placeholder="Type a password to set" />
		</p>
		<p><button type="submit" class="button" name="action" value="paccc_md_set_temp_password" formaction="<?php echo esc_url( $base ); ?>" formnovalidate>Set password</button></p>
	<?php else : ?>
		<p>No login exists for this member yet.</p>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'paccc_md_create_login', 'post' => $post->ID ), $base ), 'paccc_md_login_' . $post->ID ) ); ?>">Create login</a>
		</p>
		<p class="description">Creates a WordPress account linked to this member. No email is sent; use &ldquo;Send password reset&rdquo; or set a temporary password afterward.</p>
	<?php endif; ?>
	<?php
}

/**
 * Redirect back to a member's edit screen with a status message.
 */
function paccc_md_login_redirect_back( $post_id, $msg ) {
	wp_safe_redirect(
		add_query_arg(
			array( 'paccc_login_msg' => $msg ),
			get_edit_post_link( $post_id, 'url' )
		)
	);
	exit;
}

function paccc_md_handle_create_login() {
	$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
	check_admin_referer( 'paccc_md_login_' . $post_id );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Sorry, you are not allowed to do that.' );
	}
	$res = paccc_md_provision_member_login( $post_id );
	paccc_md_login_redirect_back( $post_id, is_wp_error( $res ) ? 'login_error' : 'login_created' );
}
add_action( 'admin_post_paccc_md_create_login', 'paccc_md_handle_create_login' );

function paccc_md_handle_send_reset() {
	$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
	check_admin_referer( 'paccc_md_login_' . $post_id );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Sorry, you are not allowed to do that.' );
	}
	$uid  = paccc_md_user_for_member( $post_id );
	$user = $uid ? get_userdata( $uid ) : false;
	$msg  = 'reset_error';
	if ( $user && $user->user_email ) {
		$res = retrieve_password( $user->user_login );
		$msg = ( true === $res ) ? 'reset_sent' : 'reset_error';
	}
	paccc_md_login_redirect_back( $post_id, $msg );
}
add_action( 'admin_post_paccc_md_send_reset', 'paccc_md_handle_send_reset' );

function paccc_md_handle_set_temp_password() {
	// Posted with the whole edit form (see paccc_md_render_login_meta_box), so
	// the member comes from WordPress's own post_ID field and the nonce from
	// paccc_login_nonce (the form's _wpnonce belongs to WordPress's Update).
	$post_id = isset( $_POST['post_ID'] ) ? absint( $_POST['post_ID'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- verified next
	check_admin_referer( 'paccc_md_login_' . $post_id, 'paccc_login_nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Sorry, you are not allowed to do that.' );
	}
	$uid  = paccc_md_user_for_member( $post_id );
	$pass = isset( $_POST['temp_password'] ) ? (string) wp_unslash( $_POST['temp_password'] ) : '';
	$msg  = 'temp_error';
	if ( $uid && '' !== trim( $pass ) ) {
		wp_set_password( $pass, $uid );
		$msg = 'temp_set';
	}
	paccc_md_login_redirect_back( $post_id, $msg );
}
add_action( 'admin_post_paccc_md_set_temp_password', 'paccc_md_handle_set_temp_password' );

/**
 * Notices on the member edit screen after a login action.
 */
function paccc_md_login_admin_notice() {
	$screen = get_current_screen();
	if ( ! $screen || PACCC_MD_CPT !== $screen->post_type || 'post' !== $screen->base ) {
		return;
	}
	$msg = isset( $_GET['paccc_login_msg'] ) ? sanitize_key( wp_unslash( $_GET['paccc_login_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$map = array(
		'login_created' => array( 'success', 'Login created for this member.' ),
		'login_error'   => array( 'error', 'The login could not be created (the email may already be in use).' ),
		'reset_sent'    => array( 'success', 'A password-reset email was sent to this member.' ),
		'reset_error'   => array( 'error', 'The password-reset email could not be sent.' ),
		'temp_set'      => array( 'success', 'Temporary password set. Share it with the member securely.' ),
		'temp_error'    => array( 'error', 'The temporary password could not be set.' ),
	);
	if ( isset( $map[ $msg ] ) ) {
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $map[ $msg ][0] ), esc_html( $map[ $msg ][1] ) );
	}
}
add_action( 'admin_notices', 'paccc_md_login_admin_notice' );

/* ---------------------------------------------------------------------------
 * Admin: bulk provisioning (settings screen)
 * ------------------------------------------------------------------------ */

/**
 * The "Member logins" section on the settings screen.
 */
function paccc_md_render_logins_section() {
	global $wpdb;
	$total     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'", PACCC_MD_CPT ) );
	$linked    = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = 'paccc_user_id' AND meta_value <> '0' AND meta_value <> ''" );
	$portal_id = (int) get_option( 'paccc_portal_page_id' );
	?>
	<h2>Member logins</h2>
	<p class="description">
		Give members accounts so they can sign in, edit their own details (everything except Member Number and Certifications)
		and log CEUs they&rsquo;ve completed on the page holding the <code>[paccc_member_portal]</code> shortcode<?php echo $portal_id ? ' (<a href="' . esc_url( get_permalink( $portal_id ) ) . '">' . esc_html( get_the_title( $portal_id ) ) . '</a>)' : '' ; ?>.
		Creating logins sends no email &mdash; use &ldquo;Send password reset&rdquo; or set a temporary password on each member&rsquo;s edit screen.
	</p>
	<p><strong><?php echo esc_html( sprintf( '%d of %d published members have a login.', $linked, $total ) ); ?></strong></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="paccc_md_bulk_provision" />
		<?php wp_nonce_field( 'paccc_md_bulk_provision' ); ?>
		<?php submit_button( 'Create logins for members without one', 'secondary', 'submit', false ); ?>
	</form>
	<?php
}

function paccc_md_handle_bulk_provision() {
	check_admin_referer( 'paccc_md_bulk_provision' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Sorry, you are not allowed to do that.' );
	}

	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	$ids = get_posts(
		array(
			'post_type'   => PACCC_MD_CPT,
			'post_status' => 'publish',
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	);

	$created = 0;
	$failed  = 0;
	foreach ( $ids as $id ) {
		if ( paccc_md_user_for_member( $id ) ) {
			continue;
		}
		$res = paccc_md_provision_member_login( $id );
		if ( is_wp_error( $res ) ) {
			$failed++;
		} else {
			$created++;
		}
	}

	wp_safe_redirect(
		paccc_md_settings_url(
			array(
				'paccc_msg'            => 'logins_created',
				'paccc_logins_created' => $created,
				'paccc_logins_failed'  => $failed,
			)
		)
	);
	exit;
}
add_action( 'admin_post_paccc_md_bulk_provision', 'paccc_md_handle_bulk_provision' );

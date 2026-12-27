<?php
/* Lab: Members — Logic (Admin Manager, CSV Import, 404 Guard, Profile & Shortcode) */

defined( 'ABSPATH' ) || exit;

if ( defined( 'LAB_MEMBERS_LOGIC' ) ) {
	return;
}
define( 'LAB_MEMBERS_LOGIC', true );

define( 'LAB_LOGO_PLACEHOLDER_URL', content_url( 'uploads/2026/12/cropped-brain-stimulation-lab-favicon-clean-high-resolution-300x219.png' ) );

/* ---------- Admin Menu ---------- */
add_action( 'admin_menu', function () {
	add_submenu_page(
		'edit.php?post_type=members',
		'Manage & Import Members',
		'Manage & Import',
		'manage_options',
		'lab-members-manager',
		'lab_render_members_manager_page'
	);
} );

function lab_members_role_options() {
	return array(
		''                   => '— No Role —',
		'pi'                 => 'Principal Investigator',
		'postdoc'            => 'Postdoctoral Researcher',
		'phd'                => 'PhD Student',
		'master'             => 'MSc. Student',
		'research-assistant' => 'Research Assistant',
		'trainee'            => 'Trainee',
	);
}

function lab_members_set_role( $post_id, $slug ) {
	$roles = lab_members_role_options();
	if ( $slug === '' || ! isset( $roles[ $slug ] ) ) {
		wp_set_object_terms( $post_id, array(), 'member_role' );
		return;
	}
	if ( ! term_exists( $slug, 'member_role' ) ) {
		wp_insert_term( $roles[ $slug ], 'member_role', array( 'slug' => $slug ) );
	}
	wp_set_object_terms( $post_id, $slug, 'member_role' );
}

function lab_members_clean_date( $value ) {
	$value = trim( sanitize_text_field( $value ) );
	return strtolower( $value ) === 'present' ? 'Present' : $value;
}

/* ---------- Redirect no_page profiles to 404 ---------- */
add_action( 'template_redirect', function () {
	if ( ! is_singular( 'members' ) ) {
		return;
	}
	$id = (int) get_queried_object_id();
	if ( $id && get_post_meta( $id, 'member_no_page', true ) === '1' ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}
} );

/* ---------- Helpers ---------- */
function lab_p_meta( $id, $field ) {
	$value = get_post_meta( $id, 'member_' . $field, true );
	if ( $value === '' ) {
		$value = get_post_meta( $id, $field, true );
	}
	return is_scalar( $value ) ? trim( (string) $value ) : '';
}

function lab_p_display_name( $id ) {
	$honorific = lab_p_meta( $id, 'honorific' );
	$name      = trim( (string) get_the_title( $id ) );
	return trim( $honorific . ' ' . $name );
}

function lab_p_date_range( $id ) {
	$start = lab_p_meta( $id, 'start_date' );
	$end   = lab_p_meta( $id, 'end_date' );
	if ( $start === '' && $end === '' ) {
		return lab_p_meta( $id, 'years' );
	}
	if ( $end === '' && ! has_term( 'alumni', 'member_status', $id ) ) {
		$end = 'Present';
	}
	if ( $start === '' ) {
		return $end;
	}
	return $end === '' ? $start : $start . ' – ' . $end;
}

function lab_p_placeholder() {
	return '<div class="lbx-media lbx-empty" aria-hidden="true">'
		. '<img src="' . esc_url( LAB_LOGO_PLACEHOLDER_URL ) . '" alt="" loading="lazy" decoding="async">'
		. '</div>';
}

function lab_p_photo( $id ) {
	if ( has_post_thumbnail( $id ) ) {
		return '<div class="lbx-media">' . get_the_post_thumbnail( $id, 'medium_large' ) . '</div>';
	}
	return lab_p_placeholder();
}

function lab_p_section( $title, $value, $class = '' ) {
	if ( $value === '' ) {
		return '';
	}
	$heading = $title === '' ? '' : '<h2>' . esc_html( $title ) . '</h2>';
	return '<section class="' . esc_attr( $class ) . '">' . $heading . wp_kses_post( wpautop( $value ) ) . '</section>';
}

/* ---------- Save & Import ---------- */
function lab_members_save_rows( $rows ) {
	$saved = 0;
	foreach ( $rows as $post_id => $data ) {
		$post_id = absint( $post_id );
		if ( get_post_type( $post_id ) !== 'members' ) {
			continue;
		}
		$data  = wp_unslash( $data );
		$title = sanitize_text_field( $data['name'] ?? '' );
		if ( $title !== '' && $title !== get_post_field( 'post_title', $post_id ) ) {
			wp_update_post( array( 'ID' => $post_id, 'post_title' => $title ) );
		}
		update_post_meta( $post_id, 'member_honorific', sanitize_text_field( $data['honorific'] ?? '' ) );
		lab_members_set_role( $post_id, sanitize_key( $data['role'] ?? '' ) );
		wp_set_object_terms( $post_id, empty( $data['alumni'] ) ? array() : array( 'alumni' ), 'member_status' );
		update_post_meta( $post_id, 'member_no_page', empty( $data['no_page'] ) ? '' : '1' );

		foreach ( array( 'position', 'lab_work' ) as $key ) {
			update_post_meta( $post_id, 'member_' . $key, sanitize_text_field( $data[ $key ] ?? '' ) );
		}
		foreach ( array( 'start_date', 'end_date' ) as $key ) {
			update_post_meta( $post_id, 'member_' . $key, lab_members_clean_date( $data[ $key ] ?? '' ) );
		}
		update_post_meta( $post_id, 'member_email', sanitize_email( $data['email'] ?? '' ) );
		$saved++;
	}
	return $saved;
}

function lab_members_import_csv( $csv, $update_existing ) {
	$csv     = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $csv );
	$lines   = preg_split( '/\r\n|\r|\n/', trim( $csv ) );
	$columns = array( 'honorific', 'name', 'role', 'status', 'position', 'start_date', 'end_date', 'lab_work', 'email', 'no_page' );
	$parse   = static function ( $line ) {
		return array_map( 'trim', array_map( 'strval', str_getcsv( $line, ',', '"', '\\' ) ) );
	};

	$map   = array_flip( $columns );
	$first = array_map( 'strtolower', $parse( $lines[0] ?? '' ) );
	if ( in_array( 'name', $first, true ) || ( $first[0] ?? '' ) === 'honorific' ) {
		$alias = array(
			'title_prefix' => 'honorific',
			'prefix'       => 'honorific',
			'role_slug'    => 'role',
			'work_in_lab'  => 'lab_work',
			'labwork'      => 'lab_work',
			'start'        => 'start_date',
			'end'          => 'end_date',
		);
		foreach ( $first as $i => $col ) {
			$col = $alias[ $col ] ?? $col;
			if ( isset( $map[ $col ] ) ) {
				$map[ $col ] = $i;
			}
		}
		array_shift( $lines );
	}

	$count = array( 'created' => 0, 'updated' => 0, 'skipped' => 0 );
	foreach ( $lines as $line ) {
		if ( trim( $line ) === '' ) {
			continue;
		}
		$cols = $parse( $line );
		$row  = array();
		foreach ( $columns as $key ) {
			$row[ $key ] = sanitize_text_field( $cols[ $map[ $key ] ] ?? '' );
		}
		if ( $row['name'] === '' ) {
			$count['skipped']++;
			continue;
		}

		$found = get_posts( array(
			'post_type'      => 'members',
			'title'          => $row['name'],
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
		) );
		if ( $found && ! $update_existing ) {
			$count['skipped']++;
			continue;
		}
		$post_id = $found ? $found[0] : wp_insert_post( array(
			'post_type'   => 'members',
			'post_title'  => $row['name'],
			'post_status' => 'publish',
		) );
		if ( ! $post_id ) {
			$count['skipped']++;
			continue;
		}
		$count[ $found ? 'updated' : 'created' ]++;

		if ( $row['honorific'] !== '' ) {
			update_post_meta( $post_id, 'member_honorific', $row['honorific'] );
		}
		$role = sanitize_key( $row['role'] );
		if ( $role !== '' && isset( lab_members_role_options()[ $role ] ) ) {
			lab_members_set_role( $post_id, $role );
		}
		if ( strtolower( $row['status'] ) === 'alumni' ) {
			wp_set_object_terms( $post_id, array( 'alumni' ), 'member_status' );
		}
		foreach ( array( 'position', 'lab_work' ) as $key ) {
			if ( $row[ $key ] !== '' ) {
				update_post_meta( $post_id, 'member_' . $key, $row[ $key ] );
			}
		}
		foreach ( array( 'start_date', 'end_date' ) as $key ) {
			if ( $row[ $key ] !== '' ) {
				update_post_meta( $post_id, 'member_' . $key, lab_members_clean_date( $row[ $key ] ) );
			}
		}
		if ( sanitize_email( $row['email'] ) !== '' ) {
			update_post_meta( $post_id, 'member_email', sanitize_email( $row['email'] ) );
		}
		if ( in_array( strtolower( $row['no_page'] ), array( '1', 'yes', 'true' ), true ) ) {
			update_post_meta( $post_id, 'member_no_page', '1' );
		}
	}
	return sprintf( 'Import finished: %d created, %d updated, %d skipped.', $count['created'], $count['updated'], $count['skipped'] );
}

/* ---------- Profile Content Filter ---------- */
add_filter( 'the_content', function ( $content ) {
	if ( ! is_singular( 'members' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	$id = (int) get_queried_object_id();
	if ( get_post_meta( $id, 'member_no_page', true ) === '1' ) {
		return $content;
	}

	$side = lab_p_photo( $id );
	$meta = '<h1 class="lbx-name lbx-no-break">' . esc_html( lab_p_display_name( $id ) ) . '</h1>';

	$role_label = '';
	$roles      = wp_get_post_terms( $id, 'member_role' );
	if ( ! is_wp_error( $roles ) && $roles ) {
		$labels = array();
		$opts   = lab_members_role_options();
		foreach ( $roles as $term ) {
			$labels[] = isset( $opts[ $term->slug ] ) ? $opts[ $term->slug ] : $term->name;
		}
		$role_label = implode( ', ', $labels );
	}
	$dates = lab_p_date_range( $id );
	if ( $role_label !== '' || $dates !== '' ) {
		$role_line = $role_label . ( $dates !== '' ? ( $role_label !== '' ? ' (' . $dates . ')' : $dates ) : '' );
		$meta     .= '<p class="lbx-role">' . esc_html( $role_line ) . '</p>';
	}

	$position = lab_p_meta( $id, 'position' );
	if ( $position !== '' ) {
		$meta .= '<p class="lbx-position">' . esc_html( $position ) . '</p>';
	}

	$email = lab_p_meta( $id, 'email' );
	if ( is_email( $email ) ) {
		$meta .= '<p><a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a></p>';
	}

	$links  = '';
	$labels = array( 'scholar' => 'Google Scholar', 'researchgate' => 'ResearchGate', 'orcid' => 'ORCID', 'github' => 'GitHub', 'linkedin' => 'LinkedIn', 'website' => 'Website' );
	foreach ( $labels as $field => $label ) {
		$url = lab_p_meta( $id, $field );
		if ( $url !== '' ) {
			$links .= '<a class="lbx-link-btn" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $label ) . '</a>';
		}
	}
	$cv = wp_get_attachment_url( (int) lab_p_meta( $id, 'cv' ) );
	if ( $cv ) {
		$links .= '<a class="lbx-link-btn" href="' . esc_url( $cv ) . '">Download CV</a>';
	}
	if ( $links !== '' ) {
		$meta .= '<div class="lbx-links">' . $links . '</div>';
	}

	$side .= '<div class="lbx-side-meta">' . $meta . '</div>';

	$bio = lab_p_meta( $id, 'bio' );
	if ( $bio === '' ) {
		$bio = trim( (string) get_post_field( 'post_content', $id ) );
	}
	$main  = lab_p_section( 'About', $bio, 'lbx-bio' );
	$main .= lab_p_section( 'My role in the lab', lab_p_meta( $id, 'lab_work' ), 'lbx-work' );

	$sections = array(
		'interests' => 'Research interests', 'education' => 'Education', 'research_experience' => 'Research experience',
		'teaching' => 'Teaching', 'work' => 'Work experience', 'publications' => 'Publications',
		'conferences' => 'Conferences', 'grants' => 'Grants', 'awards' => 'Awards',
		'training' => 'Workshops and training', 'skills' => 'Skills', 'languages' => 'Languages',
		'service' => 'Service', 'other' => 'Additional information',
	);
	foreach ( $sections as $field => $title ) {
		$main .= lab_p_section( $title, lab_p_meta( $id, $field ) );
	}

	return '<div class="lbx-profile"><aside>' . $side . '</aside><div class="lbx-main">' . $main . '</div></div>';
}, 20 );

/* ---------- Shortcode: [lab_members] ---------- */
add_shortcode( 'lab_members', function () {
	$titles = array(
		'pi' => 'Principal Investigator', 'postdoc' => 'Postdoctoral Researchers', 'phd' => 'PhD Students',
		'master' => 'MSc. Students', 'research-assistant' => 'Research Assistants', 'trainee' => 'Trainees',
		'other' => 'Members', 'alumni' => 'Alumni',
	);
	$members = get_posts( array( 'post_type' => 'members', 'posts_per_page' => -1, 'post_status' => 'publish' ) );
	$start   = static function ( $id ) {
		$value = lab_p_meta( $id, 'start_date' );
		if ( $value === '' ) {
			$value = lab_p_meta( $id, 'years' );
		}
		return preg_match( '/(19|20)\d{2}/', $value, $m ) ? (int) $m[0] : 9999;
	};
	usort( $members, static function ( $a, $b ) use ( $start ) {
		$diff = $start( $a->ID ) <=> $start( $b->ID );
		return $diff !== 0 ? $diff : strcasecmp( $a->post_title, $b->post_title );
	} );

	$groups = array();
	foreach ( $members as $member ) {
		$slugs = wp_get_post_terms( $member->ID, 'member_role', array( 'fields' => 'slugs' ) );
		$key   = ( ! is_wp_error( $slugs ) && $slugs && isset( $titles[ $slugs[0] ] ) ) ? $slugs[0] : 'other';
		if ( has_term( 'alumni', 'member_status', $member->ID ) ) {
			$key = 'alumni';
		}
		$groups[ $key ][] = $member->ID;
	}

	$html = '<div class="lbx-list">';
	foreach ( $titles as $key => $title ) {
		if ( empty( $groups[ $key ] ) ) {
			continue;
		}
		$html .= '<h2>' . esc_html( $title ) . '</h2><div class="lbx-grid">';
		foreach ( $groups[ $key ] as $id ) {
			$name       = lab_p_display_name( $id );
			$title_text = lab_p_meta( $id, 'position' );
			$date       = lab_p_date_range( $id );

			$lines = '';
			foreach ( array( 'name' => $name, 'title' => $title_text, 'date' => $date ) as $cls => $text ) {
				$extra = $cls === 'name' ? ' lbx-no-break' : '';
				$lines .= '<span class="lbx-line lbx-' . esc_attr( $cls ) . $extra . '" title="' . esc_attr( $text ) . '">'
					. ( $text !== '' ? esc_html( $text ) : '&nbsp;' ) . '</span>';
			}

			$card  = lab_p_photo( $id ) . '<span class="lbx-lines">' . $lines . '</span>';
			$html .= get_post_meta( $id, 'member_no_page', true ) === '1'
				? '<div class="lbx-card lbx-card--static">' . $card . '</div>'
				: '<a class="lbx-card" href="' . esc_url( get_permalink( $id ) ) . '">' . $card . '</a>';
		}
		$html .= '</div>';
	}
	return $html . '</div>';
} );

/* ---------- Admin Page ---------- */
function lab_render_members_manager_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$roles  = lab_members_role_options();
	$notice = '';

	if ( isset( $_POST['lab_members_form'] ) && check_admin_referer( 'lab_save_members_nonce' ) ) {
		if ( ! isset( $_POST['lab_form_end'] ) ) {
			$notice = 'Nothing was changed: the form is larger than PHP max_input_vars.';
		} elseif ( isset( $_POST['lab_trash'] ) || isset( $_POST['lab_delete'] ) ) {
			$done = 0;
			foreach ( array_map( 'absint', (array) ( $_POST['selected_members'] ?? array() ) ) as $id ) {
				if ( get_post_type( $id ) === 'members' && ( isset( $_POST['lab_delete'] ) ? wp_delete_post( $id, true ) : wp_trash_post( $id ) ) ) {
					$done++;
				}
			}
			$notice = sprintf( '%s %d member(s).', isset( $_POST['lab_delete'] ) ? 'Permanently deleted' : 'Trashed', $done );
		} else {
			$notice = sprintf( 'Saved %d member(s).', lab_members_save_rows( (array) ( $_POST['members'] ?? array() ) ) );
		}
	}

	if ( isset( $_POST['lab_import'] ) && check_admin_referer( 'lab_import_csv_nonce' ) ) {
		$csv = wp_unslash( $_POST['csv_paste'] ?? '' );
		if ( ! empty( $_FILES['csv_file']['tmp_name'] ) && is_uploaded_file( $_FILES['csv_file']['tmp_name'] ) ) {
			$csv = file_get_contents( $_FILES['csv_file']['tmp_name'] );
		}
		$notice = lab_members_import_csv( $csv, ! empty( $_POST['update_existing'] ) );
	}

	$search  = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
	$role    = sanitize_key( wp_unslash( $_GET['role'] ?? '' ) );
	$missing = ! empty( $_GET['missing_email'] );
	$args    = array(
		'post_type'      => 'members',
		'posts_per_page' => -1,
		'post_status'    => array( 'publish', 'draft', 'private' ),
		'orderby'        => 'title',
		'order'          => 'ASC',
		's'              => $search,
	);
	if ( $role !== '' ) {
		$args['tax_query'] = array( array( 'taxonomy' => 'member_role', 'field' => 'slug', 'terms' => $role ) );
	}
	$members = get_posts( $args );
	if ( $missing ) {
		$members = array_filter( $members, static function ( $m ) {
			return trim( (string) get_post_meta( $m->ID, 'member_email', true ) ) === '';
		} );
	}
	?>
	<div class="wrap">
		<h1>Manage &amp; Import Members</h1>
		<?php if ( $notice ) : ?><div class="notice notice-info"><p><?php echo esc_html( $notice ); ?></p></div><?php endif; ?>

		<div class="card" style="max-width:none">
			<h2>Bulk CSV Import</h2>
			<p><code>honorific,name,role_slug,status,position,start_date,end_date,lab_work,email,no_page</code></p>
			<form method="post" enctype="multipart/form-data">
				<?php wp_nonce_field( 'lab_import_csv_nonce' ); ?>
				<p><input type="file" name="csv_file" accept=".csv,text/csv"></p>
				<p><textarea name="csv_paste" rows="4" class="large-text code" placeholder="Or paste CSV here"></textarea></p>
				<p><label><input type="checkbox" name="update_existing" value="1"> Update members whose exact name already exists</label></p>
				<button name="lab_import" class="button">Import CSV</button>
			</form>
		</div>

		<form method="get" style="margin:16px 0">
			<input type="hidden" name="post_type" value="members">
			<input type="hidden" name="page" value="lab-members-manager">
			<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Search name">
			<select name="role">
				<option value="">All roles</option>
				<?php foreach ( array_slice( $roles, 1 ) as $slug => $label ) : ?>
					<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $role, $slug ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label><input type="checkbox" name="missing_email" value="1" <?php checked( $missing ); ?>> Missing email only</label>
			<button class="button">Filter</button>
		</form>

		<form method="post">
			<?php wp_nonce_field( 'lab_save_members_nonce' ); ?>
			<input type="hidden" name="lab_members_form" value="1">
			<p>
				<button name="lab_save" class="button button-primary">Save All Changes</button>
				<button name="lab_trash" class="button" onclick="return confirm('Move selected members to Trash?');">Trash Selected</button>
				<button name="lab_delete" class="button" style="color:#b32d2e" onclick="return confirm('Permanently delete selected members?');">Delete Permanently</button>
			</p>
			<table class="widefat striped">
				<thead><tr>
					<th><input type="checkbox" aria-label="Select all" onclick="for (const b of document.querySelectorAll('.lab-pick')) b.checked = this.checked;"></th>
					<th>Honorific</th><th>Name</th><th>Role</th><th>Alumni</th><th>No Page</th><th>Degree / Title</th><th>Start</th><th>End</th><th>Lab work</th><th>Email</th><th>Links</th>
				</tr></thead>
				<tbody>
				<?php foreach ( $members as $member ) :
					$id        = $member->ID;
					$name      = 'members[' . $id . ']';
					$slugs     = wp_get_post_terms( $id, 'member_role', array( 'fields' => 'slugs' ) );
					$mine      = ( ! is_wp_error( $slugs ) && $slugs ) ? $slugs[0] : '';
					$honorific = get_post_meta( $id, 'member_honorific', true );
					$start_val = get_post_meta( $id, 'member_start_date', true );
					if ( $start_val === '' ) {
						$start_val = get_post_meta( $id, 'member_years', true );
					}
					$end_val  = get_post_meta( $id, 'member_end_date', true );
					$position = get_post_meta( $id, 'member_position', true );
					$lab_work = get_post_meta( $id, 'member_lab_work', true );
					$email    = get_post_meta( $id, 'member_email', true );
					?>
					<tr>
						<td><input type="checkbox" class="lab-pick" name="selected_members[]" value="<?php echo esc_attr( $id ); ?>"></td>
						<td><input type="text" style="width:72px" name="<?php echo esc_attr( $name ); ?>[honorific]" value="<?php echo esc_attr( $honorific ); ?>" placeholder="Prof."></td>
						<td><input type="text" style="width:100%" name="<?php echo esc_attr( $name ); ?>[name]" value="<?php echo esc_attr( $member->post_title ); ?>"></td>
						<td><select name="<?php echo esc_attr( $name ); ?>[role]">
							<?php foreach ( $roles as $slug => $label ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $mine, $slug ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select></td>
						<td><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[alumni]" value="1" <?php checked( has_term( 'alumni', 'member_status', $id ) ); ?>></td>
						<td><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[no_page]" value="1" <?php checked( get_post_meta( $id, 'member_no_page', true ), '1' ); ?>></td>
						<td><input type="text" style="width:100%" name="<?php echo esc_attr( $name ); ?>[position]" value="<?php echo esc_attr( $position ); ?>"></td>
						<td><input type="text" style="width:100%" name="<?php echo esc_attr( $name ); ?>[start_date]" value="<?php echo esc_attr( $start_val ); ?>" placeholder="e.g. 2021"></td>
						<td><input type="text" style="width:100%" name="<?php echo esc_attr( $name ); ?>[end_date]" value="<?php echo esc_attr( $end_val ); ?>" placeholder="Present"></td>
						<td><input type="text" style="width:100%" name="<?php echo esc_attr( $name ); ?>[lab_work]" value="<?php echo esc_attr( $lab_work ); ?>"></td>
						<td><input type="text" style="width:100%" name="<?php echo esc_attr( $name ); ?>[email]" value="<?php echo esc_attr( $email ); ?>"></td>
						<td><a href="<?php echo esc_url( get_edit_post_link( $id ) ); ?>">Edit</a> | <a href="<?php echo esc_url( get_permalink( $id ) ); ?>" target="_blank">View</a></td>
					</tr>
				<?php endforeach; ?>
				<?php if ( ! $members ) : ?><tr><td colspan="12">No members match.</td></tr><?php endif; ?>
				</tbody>
			</table>
			<input type="hidden" name="lab_form_end" value="1">
		</form>
	</div>
	<?php
}

<?php
/* Lab: Members — Logic (Admin Manager, CSV Import, 404 Guard, Profile & Shortcode) */

defined( 'ABSPATH' ) || exit;

if ( defined( 'LAB_MEMBERS_LOGIC' ) ) {
	return;
}
define( 'LAB_MEMBERS_LOGIC', true );

define( 'LAB_LOGO_PLACEHOLDER_URL', content_url( 'uploads/2026/12/cropped-brain-stimulation-lab-favicon-clean-high-resolution-300x219.png' ) );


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

// Empty, 2024, 2024-09 or Present
const LAB_DATE_PATTERN = '\d{4}(-(0[1-9]|1[0-2]))?|[Pp]resent';
function lab_valid_date( $value ) {
	return $value === '' || preg_match( '/^(' . LAB_DATE_PATTERN . ')$/D', $value );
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
	// An explicitly cleared profile field must not reveal a legacy value.
	// lab_work is left out: wp-admin saves it empty beside older values that still show.
	$editable = ( isset( LAB_TEXT_FIELDS[$field] ) && 'lab_work' !== $field ) || isset( LAB_ENTRY_SECTIONS[$field] )
		|| isset( LAB_LINK_FIELDS[$field] ) || in_array( $field, [ 'supervisor', 'email', 'position', 'cv' ], true );
	if ( $value === '' && ( ! $editable || ! metadata_exists( 'post', $id, 'member_' . $field ) ) ) {
		$value = get_post_meta( $id, $field, true );
	}
	return is_scalar( $value ) ? trim( (string) $value ) : '';
}

function lab_p_display_name( $id ) {
	$honorific = lab_p_meta( $id, 'honorific' );
	$name      = trim( (string) get_the_title( $id ) );
	return trim( $honorific . ' ' . $name );
}

// Stored as 2024 or 2024-09; anything else is shown as typed
function lab_p_month( $value ) {
	if ( ! preg_match( '/^(\d{4})-(0?[1-9]|1[0-2])$/', $value, $m ) ) {
		return $value;
	}
	return gmdate( 'M Y', gmmktime( 0, 0, 0, (int) $m[2], 1, (int) $m[1] ) );
}

function lab_p_date_range( $id ) {
	$start = lab_p_month( lab_p_meta( $id, 'start_date' ) );
	$end   = lab_p_month( lab_p_meta( $id, 'end_date' ) );
	if ( $start === '' && $end === '' ) {
		return lab_p_meta( $id, 'years' );
	}
	if ( $end === '' && lab_p_meta( $id, 'deceased' ) !== '1' && ! has_term( 'alumni', 'member_status', $id ) ) {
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


// "Programming: Python" reads as a bold subheading
function lab_bold_labels( $text ) {
	return preg_replace( '/(^|>)([^:<>\r\n]{2,40}):(?=\s)/m', '$1<strong>$2:</strong>', $text );
}

function lab_p_section( $title, $value, $class = '', $edit = '' ) {
	if ( $value === '' ) {
		return '';
	}
	$heading = $title === '' ? '' : '<h2>' . esc_html( $title ) . $edit . '</h2>';
	return '<section class="' . esc_attr( $class ) . '">' . $heading . wp_kses_post( wpautop( $value ) ) . '</section>';
}

/* ---------- Save & Import ---------- */

function lab_members_import_csv( $csv, $update_existing ) {
	$csv     = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $csv );
	$lines   = preg_split( '/\r\n|\r|\n/', trim( $csv ) );
	$columns = array( 'honorific', 'name', 'role', 'status', 'position', 'start_date', 'end_date', 'lab_work', 'email', 'public_email', 'no_page' );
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
		if ( sanitize_email( $row['public_email'] ) !== '' ) {
			update_post_meta( $post_id, 'member_email', sanitize_email( $row['public_email'] ) );
		}
		if ( sanitize_email( $row['email'] ) !== '' ) {
			lab_link_login( $post_id, sanitize_email( $row['email'] ) );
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

	return lab_can_edit( $id ) ? lab_profile_editing( $id ) : lab_profile_html( $id );
}, 20 );

function lab_profile_html( $id, $editing = false ) {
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
	foreach ( LAB_LINK_FIELDS as $field => $label ) {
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

	if ( $editing ) {
		$meta .= '<div class="lab-tools">' . lab_edit_button( 'profile', 'Edit profile' )
			. lab_edit_button( 'links', 'Edit links' ) . '</div>';
	}
	$side .= '<div class="lbx-side-meta">' . $meta . '</div>';

	$sections = [
		'bio' => 'About', 'lab_work' => 'My role in the lab', 'thesis' => 'Thesis and supervisor',
		'interests' => 'Research interests',
	] + LAB_ENTRY_SECTIONS;
	unset( $sections['service'] );
	$sections += [ 'skills' => 'Skills', 'languages' => 'Languages', 'service' => 'Service', 'other' => 'Additional information' ];
	$main = $missing = '';
	foreach ( $sections as $field => $title ) {
		$value = lab_p_meta( $id, $field );
		if ( 'bio' === $field && '' === $value && ! metadata_exists( 'post', $id, 'member_bio' ) ) {
			$value = trim( (string) get_post_field( 'post_content', $id ) );
		}
		// "One per line" stays a list after editing in the plain text box
		if ( 'interests' === $field && $value === strip_tags( $value ) && str_contains( $value, "\n" ) ) $value = lab_details_html( $value );
		if ( 'skills' === $field ) $value = lab_bold_labels( $value );
		if ( 'thesis' === $field ) {
			$supervisor = lab_p_meta( $id, 'supervisor' );
			$value      = esc_html( $value );
			if ( $supervisor !== '' ) $value = trim( "$value\n\n<strong>Supervisor:</strong> " . esc_html( $supervisor ) );
		}
		$class = [ 'bio' => 'lbx-bio', 'lab_work' => 'lbx-work' ][$field] ?? '';
		$edit = $editing ? lab_edit_button( $field, 'Edit', $title ) : '';
		$section = isset( LAB_ENTRY_SECTIONS[$field] ) ? lab_entries_html( $id, $field, $title, $edit ) : '';
		$section = $section ?: lab_p_section( $title, $value, $class, $edit );
		if ( $editing && ! $section ) $missing .= lab_edit_button( $field, $title );
		$main .= $section;
	}
	if ( $missing ) {
		$main .= '<details class="lab-missing"><summary>Add a section</summary><div class="lab-tools">' . $missing . '</div></details>';
	}

	$main .= '<p class="lbx-updated">Last updated: ' . esc_html( get_the_modified_date( 'j F Y', $id ) ) . '</p>';

	return '<div class="lbx-profile"><aside>' . $side . '</aside><div class="lbx-main">' . $main . '</div></div>';
}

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


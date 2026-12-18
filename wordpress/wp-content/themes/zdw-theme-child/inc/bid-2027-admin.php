<?php
/**
 * Admin table columns, category/year filtering, authenticated ZIP download
 * (including the 2027 project annotation) and Excel-friendly CSV export
 * for Best in Design (`registrace`) entries.
 */

defined( 'ABSPATH' ) || exit;

// The 2027 intake opened in November 2026. Older entries lack year metadata.
const ZDW_BID_2027_START = '2026-11-01 00:00:00';

function zdw_bid_admin_can_export() {
	return current_user_can( 'edit_others_posts' ) && current_user_can( 'read_private_posts' );
}

/**
 * Replace parent theme's legacy columns & unauthenticated eager ZIP writer
 * with fast, filtered, authenticated 2027-aware admin tools.
 */
add_action( 'init', static function () {
	remove_filter( 'manage_registrace_posts_columns', 'zdw_set_custom_edit_registrace_columns' );
	remove_action( 'manage_registrace_posts_custom_column', 'zdw_custom_registrace_column', 10 );
	remove_action( 'restrict_manage_posts', 'zdw_bid_category_dropdown' );
	remove_action( 'pre_get_posts', 'zdw_bid_category_filter' );
}, 20 );

function zdw_bid_admin_get_meta( $post_id, $key ) {
	if ( function_exists( 'get_field' ) ) {
		$value = get_field( $key, $post_id );
		if ( null !== $value && false !== $value ) {
			return $value;
		}
	}
	return get_post_meta( $post_id, $key, true );
}

function zdw_bid_admin_is_2027_entry( $post_id ) {
	$post = get_post( $post_id );
	return $post && $post->post_date >= ZDW_BID_2027_START;
}

add_filter( 'manage_registrace_posts_columns', static function ( $columns ) {
	$new = array();
	foreach ( $columns as $key => $label ) {
		$new[ $key ] = $label;
		if ( 'title' === $key ) {
			$new['bid_year']     = __( 'Ročník', 'zdw' );
			$new['bid_category'] = __( 'Kategorie', 'zdw' );
			$new['bid_type']     = __( 'Typ', 'zdw' );
			$new['bid_contact']  = __( 'Kontakt', 'zdw' );
			$new['num_files']    = __( 'Soubory', 'zdw' );
			$new['download']     = __( 'Export', 'zdw' );
		}
	}
	return $new;
}, 20 );

add_action( 'manage_registrace_posts_custom_column', static function ( $column, $post_id ) {
	$is_2027 = zdw_bid_admin_is_2027_entry( $post_id );

	switch ( $column ) {
		case 'bid_year':
			if ( $is_2027 ) {
				echo '<strong style="display:inline-block;padding:2px 7px;border-radius:4px;background:#e0e7ff;color:#1e3a8a;">2027</strong>';
			} else {
				echo '<span style="color:#6b7280;">≤ 2026</span>';
			}
			break;

		case 'bid_category':
			$cat = (string) zdw_bid_admin_get_meta( $post_id, 'kategorie' );
			echo '' !== $cat ? esc_html( $cat ) : '—';
			break;

		case 'bid_type':
			$type   = (string) zdw_bid_admin_get_meta( $post_id, 'type' );
			$people = zdw_bid_admin_get_meta( $post_id, 'ucastnici' );
			$count  = is_array( $people ) ? count( $people ) : 0;
			echo esc_html( $type ?: '—' );
			if ( $count > 1 ) {
				echo ' <span style="color:#6b7280;">(' . (int) $count . ')</span>';
			}
			break;

		case 'bid_contact':
			$email = trim( (string) zdw_bid_admin_get_meta( $post_id, 'email' ) );
			$city  = trim( (string) zdw_bid_admin_get_meta( $post_id, 'mesto' ) );
			$ctry  = trim( (string) zdw_bid_admin_get_meta( $post_id, 'zeme' ) );
			if ( '' !== $email ) {
				echo '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>';
			}
			$loc = trim( $city . ( '' !== $city && '' !== $ctry ? ', ' : '' ) . $ctry );
			if ( '' !== $loc ) {
				echo '<br><span style="color:#6b7280;">' . esc_html( $loc ) . '</span>';
			}
			break;

		case 'num_files':
			$poster = zdw_bid_admin_get_meta( $post_id, 'poster' );
			$has_poster = ! empty( $poster ) && ! is_wp_error( $poster );
			if ( $is_2027 ) {
				echo $has_poster ? '1 / 1 PDF' : '<span style="color:#b91c1c;">0 / 1 PDF</span>';
			} else {
				$texts  = zdw_bid_admin_get_meta( $post_id, 'texts' );
				$photos = zdw_bid_admin_get_meta( $post_id, 'photos' );
				$count  = ( $has_poster ? 1 : 0 )
					+ ( ! empty( $texts ) && ! is_wp_error( $texts ) ? 1 : 0 )
					+ ( ! empty( $photos ) && ! is_wp_error( $photos ) ? 1 : 0 );
				echo (int) $count . ' / 3';
			}
			break;

		case 'download':
			if ( ! zdw_bid_admin_can_export() || ! current_user_can( 'edit_post', $post_id ) ) {
				break;
			}
			$url = wp_nonce_url(
				admin_url( 'admin-post.php?action=zdw_bid_export_zip&post_id=' . (int) $post_id ),
				'zdw_bid_export_zip_' . (int) $post_id
			);
			echo '<a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html__( 'Stáhnout ZIP', 'zdw' ) . '</a>';
			break;
	}
}, 20, 2 );

function zdw_bid_admin_active_year() {
	if ( isset( $_GET['bid_year'] ) ) {
		$raw = sanitize_key( wp_unslash( $_GET['bid_year'] ) );
		if ( in_array( $raw, array( '2027', 'legacy', 'all' ), true ) ) {
			return $raw;
		}
		if ( '' === $raw ) {
			return 'all';
		}
	}
	$status = isset( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : '';
	if ( '' !== $status && 'all' !== $status ) {
		return 'all';
	}
	if ( ! empty( $_GET['author'] ) ) {
		return 'all';
	}
	return '2027';
}

function zdw_bid_admin_csv_labels() {
	return array(
		'2027'   => __( 'Exportovat CSV – 2027 (Excel)', 'zdw' ),
		'legacy' => __( 'Exportovat CSV – ≤ 2026 (Excel)', 'zdw' ),
		'all'    => __( 'Exportovat CSV – vše (Excel)', 'zdw' ),
	);
}

/**
 * Put "Ročník 2027" first as the active default view, followed by "Všechny ročníky"
 * and "Starší ≤ 2026", while keeping WordPress status views accessible.
 */
add_filter( 'views_edit-registrace', static function ( $views ) {
	// Let WordPress apply the same private-post visibility rules as the list.
	$current = new WP_Query( array(
		'post_type'      => 'registrace',
		'date_query'     => zdw_bid_admin_dates( '2027' ),
		'fields'         => 'ids',
		'posts_per_page' => 1,
	) );
	$all = new WP_Query( array(
		'post_type'      => 'registrace',
		'fields'         => 'ids',
		'posts_per_page' => 1,
	) );
	$total_count  = $all->found_posts;
	$count_2027   = $current->found_posts;
	$count_legacy = $total_count - $count_2027;

	$status       = isset( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : '';
	$is_year_view = ( '' === $status || 'all' === $status ) && empty( $_GET['author'] );
	$active_year  = zdw_bid_admin_active_year();
	$base_url     = admin_url( 'edit.php?post_type=registrace' );

	$make_link = static function ( $year_key, $label, $count, $is_current ) use ( $base_url ) {
		$url   = add_query_arg( 'bid_year', $year_key, $base_url );
		$attrs = $is_current ? ' class="current" aria-current="page"' : '';
		return sprintf(
			'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
			esc_url( $url ),
			$attrs,
			esc_html( $label ),
			esc_html( number_format_i18n( $count ) )
		);
	};

	unset( $views['all'] );
	$ordered = array(
		'bid_2027'   => $make_link( '2027', __( 'Ročník 2027', 'zdw' ), $count_2027, $is_year_view && '2027' === $active_year ),
		'all'        => $make_link( 'all', __( 'Všechny ročníky', 'zdw' ), $total_count, $is_year_view && 'all' === $active_year ),
		'bid_legacy' => $make_link( 'legacy', __( 'Starší ≤ 2026', 'zdw' ), $count_legacy, $is_year_view && 'legacy' === $active_year ),
	);

	return array_merge( $ordered, $views );
} );

/**
 * Category, year and type filter dropdowns + one-click CSV export button.
 */
add_action( 'restrict_manage_posts', static function ( $post_type ) {
	if ( 'registrace' !== $post_type ) {
		return;
	}

	$selected_year = zdw_bid_admin_active_year();
	$selected_cat  = isset( $_GET['bid_category'] ) ? sanitize_text_field( wp_unslash( $_GET['bid_category'] ) ) : '';
	$selected_type = isset( $_GET['bid_type'] ) ? sanitize_text_field( wp_unslash( $_GET['bid_type'] ) ) : '';

	echo '<select name="bid_year">';
	echo '<option value="2027"' . selected( $selected_year, '2027', false ) . '>' . esc_html__( 'Ročník 2027', 'zdw' ) . '</option>';
	echo '<option value="all"' . selected( $selected_year, 'all', false ) . '>' . esc_html__( 'Všechny ročníky', 'zdw' ) . '</option>';
	echo '<option value="legacy"' . selected( $selected_year, 'legacy', false ) . '>' . esc_html__( 'Starší (≤ 2026)', 'zdw' ) . '</option>';
	echo '</select>';

	echo '<select name="bid_category">';
	echo '<option value="">' . esc_html__( 'Všechny kategorie', 'zdw' ) . '</option>';
	// Reuse the live registration form's choices when that module is installed.
	$categories = function_exists( 'zdw_bid_2027_categories' ) ? zdw_bid_2027_categories()
		: array( 'Product & Industrial Design', 'Fashion Design', 'Communication Design', 'Service Design' );
	foreach ( $categories as $cat ) {
		echo '<option value="' . esc_attr( $cat ) . '"' . selected( $selected_cat, $cat, false ) . '>' . esc_html( $cat ) . '</option>';
	}
	echo '</select>';

	echo '<select name="bid_type">';
	echo '<option value="">' . esc_html__( 'Jednotlivec i Tým', 'zdw' ) . '</option>';
	foreach ( array( 'Jednotlivec', 'Tým' ) as $t ) {
		echo '<option value="' . esc_attr( $t ) . '"' . selected( $selected_type, $t, false ) . '>' . esc_html( $t ) . '</option>';
	}
	echo '</select>';

	if ( ! zdw_bid_admin_can_export() ) {
		return;
	}
	$base_csv_url = add_query_arg( '_wpnonce', wp_create_nonce( 'zdw_bid_export_csv' ), admin_url( 'admin-post.php?action=zdw_bid_export_csv' ) );
	$csv_args     = array_filter(
		array(
			'bid_year'     => $selected_year,
			'bid_category' => $selected_cat,
			'bid_type'     => $selected_type,
		)
	);
	$csv_url      = add_query_arg( $csv_args, $base_csv_url );
	echo '<a id="zdw-bid-export-csv" class="button" style="margin-left:6px;" data-base-url="' . esc_attr( $base_csv_url ) . '" href="' . esc_url( $csv_url ) . '">' . esc_html( zdw_bid_admin_csv_labels()[ $selected_year ] ) . '</a>';
} );

add_action( 'admin_footer-edit.php', static function () {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'registrace' !== $screen->post_type ) {
		return;
	}
	?>
	<script>
	(function () {
		const btn = document.getElementById('zdw-bid-export-csv');
		if (!btn || !btn.dataset.baseUrl) return;
		const yearEl = document.querySelector('select[name="bid_year"]');
		const catEl = document.querySelector('select[name="bid_category"]');
		const typeEl = document.querySelector('select[name="bid_type"]');
		const labels = <?php echo wp_json_encode( zdw_bid_admin_csv_labels(), JSON_HEX_TAG ); ?>;
		const sync = () => {
			const url = new URL(btn.dataset.baseUrl, window.location.origin);
			const year = yearEl ? yearEl.value : '2027';
			const cat = catEl ? catEl.value : '';
			const type = typeEl ? typeEl.value : '';
			if (year) url.searchParams.set('bid_year', year);
			if (cat) url.searchParams.set('bid_category', cat);
			if (type) url.searchParams.set('bid_type', type);
			btn.href = url.toString();
			btn.textContent = labels[year] || labels.all;
		};
		[yearEl, catEl, typeEl].forEach((el) => el && el.addEventListener('change', sync));
		sync();
	})();
	</script>
	<?php
} );

function zdw_bid_admin_dates( $year ) {
	if ( '2027' === $year ) {
		return array( array( 'after' => ZDW_BID_2027_START, 'inclusive' => true ) );
	}
	if ( 'legacy' === $year ) {
		return array( array( 'before' => ZDW_BID_2027_START, 'inclusive' => false ) );
	}
	return array();
}

function zdw_bid_admin_filters( $year ) {
	$args = array();
	$dates = zdw_bid_admin_dates( $year );
	if ( $dates ) {
		$args['date_query'] = $dates;
	}
	foreach ( array( 'bid_category' => 'kategorie', 'bid_type' => 'type' ) as $param => $key ) {
		$value = isset( $_GET[ $param ] ) ? sanitize_text_field( wp_unslash( $_GET[ $param ] ) ) : '';
		if ( '' !== $value ) {
			$args['meta_query'][] = array( 'key' => $key, 'value' => $value );
		}
	}
	return $args;
}

add_action( 'pre_get_posts', static function ( WP_Query $query ) {
	if ( ! is_admin() || ! $query->is_main_query() || 'registrace' !== $query->get( 'post_type' ) ) {
		return;
	}
	foreach ( zdw_bid_admin_filters( zdw_bid_admin_active_year() ) as $key => $filters ) {
		$existing = $query->get( $key );
		$query->set( $key, $existing ? array( $existing, $filters ) : $filters );
	}
} );

function zdw_bid_admin_extract_attachment_paths( $post_id ) {
	$paths = array();
	$add   = static function ( $attachment_ref ) use ( &$paths ) {
		if ( empty( $attachment_ref ) || is_wp_error( $attachment_ref ) ) {
			return;
		}
		$id = is_array( $attachment_ref ) ? (int) ( $attachment_ref['ID'] ?? 0 ) : (int) $attachment_ref;
		if ( $id <= 0 || 'attachment' !== get_post_type( $id ) ) {
			return;
		}
		$file = get_attached_file( $id );
		if ( $file && is_file( $file ) && is_readable( $file ) ) {
			$paths[] = $file;
		}
	};

	$add( zdw_bid_admin_get_meta( $post_id, 'poster' ) );

	foreach ( array( 'photos' => 'photo', 'texts' => 'text' ) as $repeater => $sub ) {
		$items = zdw_bid_admin_get_meta( $post_id, $repeater );
		if ( is_array( $items ) ) {
			foreach ( $items as $item ) {
				if ( is_array( $item ) && isset( $item[ $sub ] ) ) {
					$add( $item[ $sub ] );
				}
			}
		}
	}

	return array_values( array_unique( $paths ) );
}

function zdw_bid_admin_build_entry_texts( $post_id ) {
	$ai_used = (string) zdw_bid_admin_get_meta( $post_id, 'ai_used' );
	$ai_how  = (string) zdw_bid_admin_get_meta( $post_id, 'ai_used_how' );
	if ( '' !== $ai_how ) {
		$ai_used .= ' – ' . $ai_how;
	}

	$fields = array(
		'ID'            => $post_id,
		'Submitted'     => get_post_field( 'post_date', $post_id ),
		'Year'          => zdw_bid_admin_is_2027_entry( $post_id ) ? '2027' : '≤ 2026',
		'Type'          => (string) zdw_bid_admin_get_meta( $post_id, 'type' ),
	);

	$participants = zdw_bid_admin_get_meta( $post_id, 'ucastnici' );
	if ( is_array( $participants ) ) {
		foreach ( $participants as $i => $person ) {
			$suffix = count( $participants ) > 1 ? ' ' . ( $i + 1 ) : '';
			$fields[ 'First name' . $suffix ] = (string) ( $person['jmeno'] ?? '' );
			$fields[ 'Last name' . $suffix ]  = (string) ( $person['prijmeni'] ?? '' );
			$fields[ 'Birthdate' . $suffix ]  = (string) ( $person['datum_narozeni'] ?? '' );
		}
	}

	$extra_map = array(
		'Street'             => 'ulice',
		'City'               => 'mesto',
		'Postcode'           => 'psc',
		'Country'            => 'zeme',
		'E-mail'             => 'email',
		'Telephone number'   => 'telefon',
		'Social / promotion' => 'kontakt_na_propagaci',
		'Student'            => 'student',
		'School name'        => 'nazev_skoly',
		'Field of study'     => 'obor',
		'School city'        => 'mesto_univerzity',
		'School country'     => 'zeme_univerzity',
		'Head of department' => 'vedouci_katedry',
		'Project title'      => 'nazev_prace',
		'Category'           => 'kategorie',
		'Supervisor'         => 'vedouci_prace',
		'Video link'         => 'odkaz_na_video',
		'Heard about BiD'    => 'kde_jste_se_o_best_in_design_dozvedeli',
		'Reason to enter'    => 'motivace',
		'Notes'              => 'notes',
	);
	foreach ( $extra_map as $label => $meta_key ) {
		$val = trim( (string) zdw_bid_admin_get_meta( $post_id, $meta_key ) );
		if ( '' !== $val ) {
			$fields[ $label ] = $val;
		}
	}
	$fields['AI usage'] = $ai_used;

	$info_txt = "\xEF\xBB\xBF";
	foreach ( $fields as $k => $v ) {
		$info_txt .= $k . ': ' . $v . "\n";
	}

	$ann_txt  = "\xEF\xBB\xBF";
	$ann_txt .= "ANNOTATION / ANOTACE\n====================\n\n";
	$ann_blocks = array(
		'MOTIVATION (CZ/SK)'         => 'motivation',
		'MOTIVATION (EN)'            => 'motivation_en',
		'TARGET USER GROUP (CZ/SK)'  => 'target_group',
		'TARGET USER GROUP (EN)'     => 'target_group_en',
		'EXPECTED IMPACT (CZ/SK)'    => 'impact',
		'EXPECTED IMPACT (EN)'       => 'impact_en',
		'PROJECT ANNOTATION (CZ/SK)' => 'project_text_description',
		'PROJECT ANNOTATION (EN)'    => 'project_text_description_en',
	);
	foreach ( $ann_blocks as $heading => $meta_key ) {
		$val = trim( (string) zdw_bid_admin_get_meta( $post_id, $meta_key ) );
		if ( '' !== $val ) {
			$ann_txt .= $heading . ":\n" . $val . "\n\n\n";
		}
	}

	return array(
		'info'       => $info_txt,
		'annotation' => $ann_txt,
	);
}

/**
 * Authenticated on-demand ZIP download for a single `registrace` entry.
 */
add_action( 'admin_post_zdw_bid_export_zip', static function () {
	if ( ! zdw_bid_admin_can_export() ) {
		wp_die( esc_html__( 'Nedostatečná oprávnění.', 'zdw' ), 403 );
	}
	$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
	if ( ! $post_id || 'registrace' !== get_post_type( $post_id ) ) {
		wp_die( esc_html__( 'Přihláška nebyla nalezena.', 'zdw' ), 404 );
	}
	check_admin_referer( 'zdw_bid_export_zip_' . $post_id );
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		wp_die( esc_html__( 'Nedostatečná oprávnění.', 'zdw' ), 403 );
	}

	if ( ! class_exists( 'ZipArchive' ) ) {
		wp_die( esc_html__( 'Na serveru chybí PHP rozšíření ZipArchive.', 'zdw' ), 500 );
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';
	$slug    = sanitize_title( get_the_title( $post_id ) ) ?: ( 'registrace-' . $post_id );
	$tmp_zip = wp_tempnam( $slug . '.zip' );
	if ( ! $tmp_zip ) {
		wp_die( esc_html__( 'Nepodařilo se vytvořit ZIP archiv.', 'zdw' ), 500 );
	}

	// A disconnected client can stop readfile() before normal cleanup runs.
	register_shutdown_function( static function () use ( $tmp_zip ) {
		if ( is_file( $tmp_zip ) ) {
			wp_delete_file( $tmp_zip );
		}
	} );

	$zip = new ZipArchive();
	if ( true !== $zip->open( $tmp_zip, ZipArchive::OVERWRITE ) ) {
		wp_die( esc_html__( 'Nepodařilo se vytvořit ZIP archiv.', 'zdw' ), 500 );
	}

	$texts = zdw_bid_admin_build_entry_texts( $post_id );
	$ok = $zip->addFromString( $slug . '-udaje.txt', $texts['info'] )
		&& $zip->addFromString( $slug . '-anotace.txt', $texts['annotation'] );

	foreach ( zdw_bid_admin_extract_attachment_paths( $post_id ) as $index => $file_path ) {
		$ok = $ok && $zip->addFile( $file_path, ( $index + 1 ) . '-' . basename( $file_path ) );
	}
	if ( ! $zip->close() || ! $ok ) {
		wp_delete_file( $tmp_zip );
		wp_die( esc_html__( 'Nepodařilo se vytvořit ZIP archiv.', 'zdw' ), 500 );
	}

	nocache_headers();
	header( 'Content-Type: application/zip' );
	header( 'Content-Disposition: attachment; filename="' . $slug . '.zip"' );
	header( 'Content-Length: ' . (string) filesize( $tmp_zip ) );
	readfile( $tmp_zip );
	wp_delete_file( $tmp_zip );
	exit;
} );

/**
 * Authenticated CSV export (UTF-8 with BOM, semicolon-delimited for Excel).
 */
add_action( 'admin_post_zdw_bid_export_csv', static function () {
	if ( ! zdw_bid_admin_can_export() ) {
		wp_die( esc_html__( 'Nedostatečná oprávnění.', 'zdw' ), 403 );
	}
	check_admin_referer( 'zdw_bid_export_csv' );

	$year = zdw_bid_admin_active_year();
	$args = array(
		'post_type'      => 'registrace',
		'post_status'    => array( 'private', 'publish' ),
		'posts_per_page' => -1,
		'orderby'        => 'date',
		'order'          => 'DESC',
	);
	$posts = get_posts( $args + zdw_bid_admin_filters( $year ) );

	$filename = 'best-in-design-registrace-' . ( 'all' === $year ? 'vse' : $year ) . '-' . wp_date( 'Y-m-d' ) . '.csv';
	nocache_headers();
	header( 'Content-Type: text/csv; charset=UTF-8' );
	header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" );

	fputcsv(
		$out,
		array(
			'ID', 'Datum', 'Ročník', 'Typ', 'Hlavní autor', 'Datum narození', 'Spoluautoři (všichni)',
			'Město', 'PSČ', 'Země', 'E-mail', 'Telefon', 'Kontakt na propagaci',
			'Student', 'Škola', 'Obor', 'Město školy', 'Země školy',
			'Název práce', 'Kategorie', 'Použití AI', 'AI detail',
			'Kde se dozvěděl/a', 'Motivace k účasti',
			'Motivace tématu (CZ/SK)', 'Cílová skupina (CZ/SK)', 'Dopad (CZ/SK)', 'Anotace k projektu (CZ/SK)',
			'Motivation (EN)', 'Target group (EN)', 'Impact (EN)', 'Project annotation (EN)',
			'Portfolio PDF URL', 'Odkaz na video',
		),
		';', '"', ''
	);

	foreach ( $posts as $post ) {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			continue;
		}
		$pid          = $post->ID;
		$participants = zdw_bid_admin_get_meta( $pid, 'ucastnici' );
		$lead_name    = '';
		$lead_dob     = '';
		$all_authors  = array();
		if ( is_array( $participants ) ) {
			foreach ( $participants as $idx => $p ) {
				$full = trim( ( $p['jmeno'] ?? '' ) . ' ' . ( $p['prijmeni'] ?? '' ) );
				$dob  = (string) ( $p['datum_narozeni'] ?? '' );
				if ( 0 === $idx ) {
					$lead_name = $full;
					$lead_dob  = $dob;
				}
				$all_authors[] = trim( $full . ( '' !== $dob ? ' (' . $dob . ')' : '' ) );
			}
		}

		$poster     = zdw_bid_admin_get_meta( $pid, 'poster' );
		$poster_id  = is_array( $poster ) ? (int) ( $poster['ID'] ?? 0 ) : (int) $poster;
		$poster_url = $poster_id ? (string) wp_get_attachment_url( $poster_id ) : '';

		$row = array(
			$pid,
			$post->post_date,
			zdw_bid_admin_is_2027_entry( $pid ) ? '2027' : '≤ 2026',
			(string) zdw_bid_admin_get_meta( $pid, 'type' ),
			$lead_name,
			$lead_dob,
			implode( ' | ', $all_authors ),
			(string) zdw_bid_admin_get_meta( $pid, 'mesto' ),
			(string) zdw_bid_admin_get_meta( $pid, 'psc' ),
			(string) zdw_bid_admin_get_meta( $pid, 'zeme' ),
			(string) zdw_bid_admin_get_meta( $pid, 'email' ),
			(string) zdw_bid_admin_get_meta( $pid, 'telefon' ),
			(string) zdw_bid_admin_get_meta( $pid, 'kontakt_na_propagaci' ),
			(string) zdw_bid_admin_get_meta( $pid, 'student' ),
			(string) zdw_bid_admin_get_meta( $pid, 'nazev_skoly' ),
			(string) zdw_bid_admin_get_meta( $pid, 'obor' ),
			(string) zdw_bid_admin_get_meta( $pid, 'mesto_univerzity' ),
			(string) zdw_bid_admin_get_meta( $pid, 'zeme_univerzity' ),
			(string) zdw_bid_admin_get_meta( $pid, 'nazev_prace' ),
			(string) zdw_bid_admin_get_meta( $pid, 'kategorie' ),
			(string) zdw_bid_admin_get_meta( $pid, 'ai_used' ),
			(string) zdw_bid_admin_get_meta( $pid, 'ai_used_how' ),
			(string) zdw_bid_admin_get_meta( $pid, 'kde_jste_se_o_best_in_design_dozvedeli' ),
			(string) zdw_bid_admin_get_meta( $pid, 'motivace' ),
			(string) zdw_bid_admin_get_meta( $pid, 'motivation' ),
			(string) zdw_bid_admin_get_meta( $pid, 'target_group' ),
			(string) zdw_bid_admin_get_meta( $pid, 'impact' ),
			(string) zdw_bid_admin_get_meta( $pid, 'project_text_description' ),
			(string) zdw_bid_admin_get_meta( $pid, 'motivation_en' ),
			(string) zdw_bid_admin_get_meta( $pid, 'target_group_en' ),
			(string) zdw_bid_admin_get_meta( $pid, 'impact_en' ),
			(string) zdw_bid_admin_get_meta( $pid, 'project_text_description_en' ),
			$poster_url,
			(string) zdw_bid_admin_get_meta( $pid, 'odkaz_na_video' ),
		);
		// Treat participant-supplied values as text when opened in Excel.
		foreach ( $row as $index => $value ) {
			if ( preg_match( '/^\s*[=+@-]/', (string) $value ) ) {
				$row[ $index ] = "'" . $value;
			}
		}
		fputcsv( $out, $row, ';', '"', '' );
	}

	fclose( $out );
	exit;
} );

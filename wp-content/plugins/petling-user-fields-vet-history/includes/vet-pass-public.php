<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// ΣΕΛΙΔΑ ΕΙΣΟΔΟΥ ΚΤΗΝΙΑΤΡΟΥ (petling.gr/vet) & ΣΥΝΤΟΜΟΙ ΣΥΝΔΕΣΜΟΙ (petling.gr/vet/xxxxxxxx)
add_action( 'init', 'petling_vet_pass_code_portal', 20 );
function petling_vet_pass_code_portal() {
    if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) return;

    $req_uri  = wp_unslash( $_SERVER['REQUEST_URI'] ?? '' );
    $req_path = strtolower( trim( (string) wp_parse_url( $req_uri, PHP_URL_PATH ), '/' ) );

    $is_portal   = ( $req_path === 'vet' );
    $is_short    = false;
    $short_id    = '';
    if ( ! $is_portal && preg_match( '#^vet/([a-z0-9]{6,16})$#', $req_path, $m ) ) {
        $is_short = true;
        $short_id = $m[1];
    }

    if ( ! $is_portal && ! $is_short ) return;

    if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
    nocache_headers();
    header( 'X-Robots-Tag: noindex, nofollow', true );

    // Rate limiting ανά IP
    $client_ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? 'unknown' ) );
    $rl_key    = 'petling_vp_rl_' . substr( hash( 'sha256', $client_ip . wp_salt( 'nonce' ) ), 0, 24 );
    $attempts  = intval( get_transient( $rl_key ) );
    $error     = '';

    // 1. Άμεσο redirect από σύντομο link: petling.gr/vet/k7m9p2x4
    if ( $is_short ) {
        if ( $attempts >= 10 ) {
            $error = 'Πολλές αποτυχημένες προσπάθειες. Παρακαλώ δοκιμάστε ξανά σε 15 λεπτά.';
        } else {
            $target_url = get_transient( 'petling_vp_short_' . $short_id );
            if ( $target_url ) {
                delete_transient( $rl_key );
                wp_safe_redirect( $target_url );
                exit;
            }
            set_transient( $rl_key, $attempts + 1, 15 * MINUTE_IN_SECONDS );
            $error = 'Ο σύνδεσμος Vet Pass έχει λήξει ή δεν είναι έγκυρος (ισχύει για 24 ώρες). Ζητήστε νέο σύνδεσμο ή 6ψήφιο κωδικό από τον κηδεμόνα.';
        }
    }

    // 2. Υποβολή 6ψήφιου κωδικού από τη φόρμα του petling.gr/vet
    if ( $_SERVER['REQUEST_METHOD'] === 'POST' && isset( $_POST['vet_pass_code'] ) ) {
        if ( $attempts >= 5 ) {
            $error = 'Πολλές αποτυχημένες προσπάθειες. Παρακαλώ δοκιμάστε ξανά σε 15 λεπτά.';
        } elseif (
            ! isset( $_POST['vp_portal_nonce'] ) ||
            ! wp_verify_nonce( wp_unslash( $_POST['vp_portal_nonce'] ), 'petling_vp_portal' )
        ) {
            $error = 'Η σελίδα έληξε. Παρακαλώ δοκιμάστε ξανά.';
        } else {
            $raw_code = preg_replace( '/\D/', '', wp_unslash( $_POST['vet_pass_code'] ) );
            if ( strlen( $raw_code ) === 6 ) {
                $target_url = get_transient( 'petling_vp_code_' . $raw_code );
                if ( $target_url ) {
                    delete_transient( $rl_key );
                    wp_safe_redirect( $target_url );
                    exit;
                }
            }
            set_transient( $rl_key, $attempts + 1, 15 * MINUTE_IN_SECONDS );
            $error = 'Ο κωδικός δεν βρέθηκε ή έχει λήξει (ισχύει για 24 ώρες). Ζητήστε νέο κωδικό από τον κηδεμόνα.';
        }
    }

    $home_url  = home_url( '/' );
    $logo_img  = wp_get_attachment_image_src( get_theme_mod( 'custom_logo' ), 'full' );
    $logo_html = $logo_img
        ? '<img src="' . esc_url( $logo_img[0] ) . '" alt="Petling.gr">'
        : '<h1 style="margin:0; font-size:26px; color:#F3F0DF;">Petling</h1>';

    status_header( 200 );
    ?>
    <!DOCTYPE html>
    <html lang="el">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="robots" content="noindex, nofollow">
        <meta name="referrer" content="no-referrer">
        <title>Είσοδος Κτηνιάτρου | Petling Vet Pass</title>
        <link rel="stylesheet" href="<?php echo esc_url( PETLING_VET_FIELDS_URL . 'css/vet-pass.css?ver=' . PETLING_VET_FIELDS_VER ); ?>">
    </head>
    <body>
        <div class="vp-header">
            <a href="<?php echo esc_url( $home_url ); ?>" class="vp-logo-link" title="Επίσκεψη στο Petling.gr"><?php echo $logo_html; ?></a>
            <p>Ψηφιακό Vet Pass</p>
        </div>

        <div class="vp-box">
            <h2>👨‍⚕️ Είσοδος Κτηνιάτρου</h2>
            <p>Εισάγετε τον 6ψήφιο κωδικό που σας έδωσε ο κηδεμόνας για να ανοίξετε το ιατρικό ιστορικό.</p>
            <?php if ( $error ) : ?><div class="vp-err"><?php echo esc_html( $error ); ?></div><?php endif; ?>
            <form method="post" action="<?php echo esc_url( home_url( '/vet' ) ); ?>">
                <?php wp_nonce_field( 'petling_vp_portal', 'vp_portal_nonce' ); ?>
                <input type="text" name="vet_pass_code" class="vp-input" placeholder="000-000" maxlength="7" inputmode="numeric" autocomplete="off" required autofocus>
                <button type="submit" class="vp-btn">Άνοιγμα Ιστορικού &rarr;</button>
            </form>
        </div>

        <div class="vp-shop-strip">
            <p>Ανακαλύψτε το online pet shop της <strong>Petling</strong>:</p>
            <div class="vp-pills">
                <a href="<?php echo esc_url( $home_url ); ?>" class="vp-pill primary">🛍️ Pet Shop</a>
                <a href="<?php echo esc_url( home_url( '/product-category/skylos/skulos-trofi-kai-diaita/' ) ); ?>" class="vp-pill">Τροφές Σκύλου</a>
                <a href="<?php echo esc_url( home_url( '/product-category/gata/gata-trofi-kai-diaita/' ) ); ?>" class="vp-pill">Τροφές Γάτας</a>
                <a href="<?php echo esc_url( home_url( '/product-tag/vet/' ) ); ?>" class="vp-pill">Κτηνιατρικές</a>
                <a href="<?php echo esc_url( home_url( '/product-category/skylos/skulos-lixoudies-kai-sublirwmata/skulos-sublirwmata/' ) ); ?>" class="vp-pill">Συμπληρώματα Σκύλου</a>
                <a href="<?php echo esc_url( home_url( '/product-category/gata/gata-lixoudies-kai-sublirwmata/gata-sublirwmata/' ) ); ?>" class="vp-pill">Συμπληρώματα Γάτας</a>
                <a href="<?php echo esc_url( home_url( '/brands/' ) ); ?>" class="vp-pill">Brands</a>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

add_action( 'init', 'petling_vet_pass_public_interceptor', 20 );
function petling_vet_pass_public_interceptor() {
    if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) return;

    $req_uri = wp_unslash( $_SERVER['REQUEST_URI'] ?? '' );
    if ( strpos( $req_uri, '/vet-pass/' ) === false ) return;

    if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
    nocache_headers();
    header( 'X-Robots-Tag: noindex, nofollow', true );

    $pet_id = sanitize_text_field( wp_unslash( $_GET['pet'] ?? '' ) );
    $time_t = intval( $_GET['t'] ?? 0 );
    $token  = sanitize_text_field( wp_unslash( $_GET['token'] ?? '' ) );

    if ( $time_t <= 0 || ( time() - $time_t ) > DAY_IN_SECONDS ) {
        wp_die( 'Ο σύνδεσμος Vet Pass έχει λήξει (ισχύει για 24 ώρες). Παρακαλώ ζητήστε από τον κηδεμόνα να δημιουργήσει νέο QR Code ή κωδικό.', 'Petling Vet Pass', [ 'response' => 403 ] );
    }
    if ( empty( $pet_id ) || ! preg_match( '/^[a-zA-Z0-9_\-]{3,64}$/', $pet_id ) || empty( $token ) ) {
        wp_die( 'Άκυρος σύνδεσμος. Παρακαλώ σκανάρετε ξανά το QR Code.', 'Petling Vet Pass', [ 'response' => 403 ] );
    }

    $expected_token = petling_crm_generate_vet_pass_token( $pet_id, $time_t );
    if ( ! hash_equals( $expected_token, $token ) ) {
        wp_die( 'Άκυρος σύνδεσμος. Παρακαλώ σκανάρετε ξανά το QR Code.', 'Petling Vet Pass', [ 'response' => 403 ] );
    }

    global $wpdb;
    $parasite_options = petling_crm_get_parasite_options();

    // Εύρεση κατοικιδίου & ιδιοκτήτη
    $results      = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = 'petling_pets' AND meta_value LIKE %s", '%' . $wpdb->esc_like( $pet_id ) . '%' ) );
    $current_pet  = null;
    $pet_owner_id = 0;
    if ( $results ) {
        foreach ( $results as $row ) {
            $pets_array = maybe_unserialize( $row->meta_value );
            if ( is_array( $pets_array ) ) {
                foreach ( $pets_array as $p ) {
                    if ( isset( $p['id'] ) && $p['id'] === $pet_id ) {
                        $current_pet  = $p;
                        $pet_owner_id = intval( $row->user_id );
                        break 2;
                    }
                }
            }
        }
    }
    if ( ! $current_pet ) {
        wp_die( 'Το κατοικίδιο δεν βρέθηκε.', 'Petling Vet Pass', [ 'response' => 404 ] );
    }

    // POST ACTIONS (με έλεγχο υπογραφής ασφαλείας vp_sig)
    if ( $_SERVER['REQUEST_METHOD'] === 'POST' && isset( $_POST['vet_action'] ) ) {
        $act         = sanitize_key( wp_unslash( $_POST['vet_action'] ) );
        $posted_sig  = sanitize_text_field( wp_unslash( $_POST['vp_sig'] ?? '' ) );
        $expected_sg = petling_crm_vet_pass_action_token( $pet_id, $time_t, 'vp_post_' . $act );

        if ( empty( $posted_sig ) || ! hash_equals( $expected_sg, $posted_sig ) ) {
            wp_die( 'Μη έγκυρο αίτημα ασφαλείας. Παρακαλώ ανανεώστε τη σελίδα και δοκιμάστε ξανά.', 'Petling Vet Pass', [ 'response' => 403 ] );
        }

        $edit_id       = intval( $_POST['edit_id'] ?? 0 );
        $raw_inc_date  = sanitize_text_field( wp_unslash( $_POST['incident_date'] ?? '' ) );
        $incident_date = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw_inc_date )
            ? $raw_inc_date . ' ' . wp_date( 'H:i:s' )
            : current_time( 'mysql' );

        if ( $act === 'log_weight' ) {
            $raw_weight = str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST['weight'] ?? '' ) ) );
            $new_weight = is_numeric( $raw_weight ) ? floatval( $raw_weight ) : 0;
            if ( $new_weight > 0 ) {
                $weight_str = rtrim( rtrim( number_format( $new_weight, 2, '.', '' ), '0' ), '.' );
                if ( $edit_id > 0 ) {
                    $wpdb->update(
                        $wpdb->prefix . 'petling_vet_notes',
                        [ 'weight' => $new_weight, 'created_at' => $incident_date ],
                        [ 'id' => $edit_id, 'pet_unique_id' => $pet_id ]
                    );
                } else {
                    $wpdb->insert(
                        $wpdb->prefix . 'petling_vet_notes',
                        [
                            'pet_unique_id' => $pet_id,
                            'weight'        => $new_weight,
                            'vet_comment'   => 'Τακτική Ζύγιση (Ιατρός)',
                            'status'        => 'verified',
                            'created_by'    => 'vet',
                            'created_at'    => $incident_date,
                        ],
                        [ '%s', '%f', '%s', '%s', '%s', '%s' ]
                    );
                }
                $p_arr = get_user_meta( $pet_owner_id, 'petling_pets', true );
                if ( is_array( $p_arr ) ) {
                    foreach ( $p_arr as &$pi ) {
                        if ( isset( $pi['id'] ) && $pi['id'] === $pet_id ) {
                            $pi['weight'] = $weight_str;
                            break;
                        }
                    }
                    unset( $pi );
                    update_user_meta( $pet_owner_id, 'petling_pets', $p_arr );
                }
            }
        } elseif ( $act === 'add_vaccine' ) {
            $v_name = sanitize_text_field( wp_unslash( $_POST['vaccine_name'] ?? '' ) );
            $next   = sanitize_text_field( wp_unslash( $_POST['next_vaccine_date'] ?? '' ) );
            $vet    = sanitize_text_field( wp_unslash( $_POST['vet_name'] ?? '' ) );
            if ( $next !== '' && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $next ) ) $next = '';
            if ( $vet !== '' && ! in_array( $v_name, $parasite_options, true ) ) {
                petling_crm_maybe_add_vet( $pet_owner_id, $vet );
            }

            if ( $edit_id > 0 ) {
                $wpdb->update(
                    $wpdb->prefix . 'petling_vaccines',
                    [ 'vaccine_name' => $v_name, 'next_vaccine_date' => $next, 'vet_name' => $vet ],
                    [ 'id' => $edit_id, 'pet_unique_id' => $pet_id ]
                );
            } else {
                if ( in_array( $v_name, $parasite_options, true ) ) {
                    $wpdb->query( $wpdb->prepare(
                        "DELETE FROM {$wpdb->prefix}petling_vaccines WHERE pet_unique_id = %s AND vaccine_name = %s",
                        $pet_id,
                        $v_name
                    ) );
                }
                $wpdb->insert(
                    $wpdb->prefix . 'petling_vaccines',
                    [
                        'pet_unique_id'     => $pet_id,
                        'vaccine_name'      => $v_name,
                        'date_administered' => wp_date( 'Y-m-d' ),
                        'next_vaccine_date' => $next,
                        'vet_name'          => $vet,
                        'status'            => 'verified',
                        'created_by'        => 'vet',
                    ],
                    [ '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
                );
            }
        } elseif ( in_array( $act, [ 'add_condition', 'add_surgery', 'add_blood' ], true ) ) {
            $next = sanitize_text_field( wp_unslash( $_POST['next_exam_date'] ?? '' ) );
            if ( $next !== '' && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $next ) ) $next = '';

            $next_time = sanitize_text_field( wp_unslash( $_POST['next_exam_time'] ?? '' ) );
            if ( $next_time !== '' && ! preg_match( '/^\d{2}:\d{2}$/', $next_time ) ) $next_time = '';

            $vet     = sanitize_text_field( wp_unslash( $_POST['vet_name'] ?? '' ) );
            $comment = '';

            if ( $act === 'add_condition' ) {
                if ( $vet !== '' ) petling_crm_maybe_add_vet( $pet_owner_id, $vet );

                $nr     = sanitize_text_field( wp_unslash( $_POST['next_exam_reason'] ?? '' ) );
                $m_name = sanitize_text_field( wp_unslash( $_POST['med_name'] ?? '' ) );
                $m_end  = sanitize_text_field( wp_unslash( $_POST['med_end_date'] ?? '' ) );
                $m_dos  = sanitize_textarea_field( wp_unslash( $_POST['med_dosage'] ?? '' ) );
                $v_com  = sanitize_textarea_field( wp_unslash( $_POST['vet_comment'] ?? '' ) );

                $comment = "[CONDITION]\n**Πάθηση:** " . sanitize_text_field( wp_unslash( $_POST['condition_name'] ?? '' ) )
                    . "\n**Κατάσταση:** " . sanitize_text_field( wp_unslash( $_POST['condition_status'] ?? 'Ενεργή / Υπό παρακολούθηση' ) );
                if ( $nr !== '' )     $comment .= "\n**Επόμενο Βήμα:** " . $nr;
                if ( $m_name !== '' ) $comment .= "\n**Φάρμακο:** " . $m_name;
                if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $m_end ) && strtotime( $m_end ) ) {
                    $comment .= "\n**Λήξη Αγωγής:** " . date( 'd/m/Y', strtotime( $m_end ) );
                }
                if ( $m_dos !== '' )  $comment .= "\n**Χορήγηση:**\n" . $m_dos;
                if ( $v_com !== '' )  $comment .= "\n**Σχόλια:**\n" . $v_com;
            } elseif ( $act === 'add_surgery' ) {
                $clinic  = sanitize_text_field( wp_unslash( $_POST['clinic_name'] ?? '' ) );
                $v2      = sanitize_text_field( wp_unslash( $_POST['vet_name_2'] ?? '' ) );
                $nr      = sanitize_text_field( wp_unslash( $_POST['next_exam_reason'] ?? '' ) );
                $s_notes = sanitize_textarea_field( wp_unslash( $_POST['surgery_notes'] ?? '' ) );
                $r_notes = sanitize_textarea_field( wp_unslash( $_POST['recovery_notes'] ?? '' ) );

                if ( $clinic !== '' ) petling_crm_maybe_add_vet( $pet_owner_id, $clinic );

                $comment = "[SURGERY]\n**Επέμβαση:** " . sanitize_text_field( wp_unslash( $_POST['surgery_name'] ?? '' ) )
                    . ( $v2 !== '' ? "\n**Χειρουργός Β':** " . $v2 : '' )
                    . ( $clinic !== '' ? "\n**Κλινική:** " . $clinic : '' )
                    . ( $nr !== '' ? "\n**Επόμενο Βήμα:** " . $nr : '' );
                if ( $s_notes !== '' ) $comment .= "\n**Σχόλια & Αναισθησία:**\n" . $s_notes;
                if ( $r_notes !== '' ) $comment .= "\n**Οδηγίες Αποκατάστασης:**\n" . $r_notes;
            } else {
                // add_blood
                if ( $vet !== '' ) petling_crm_maybe_add_vet( $pet_owner_id, $vet );

                $comment = '[BLOOD]';
                if ( ! empty( $_POST['blood_name'] ) && is_array( $_POST['blood_name'] ) ) {
                    foreach ( $_POST['blood_name'] as $i => $raw_bn ) {
                        $bn = sanitize_text_field( wp_unslash( $raw_bn ) );
                        $bv = sanitize_text_field( wp_unslash( $_POST['blood_value'][ $i ] ?? '' ) );
                        $bl = sanitize_text_field( wp_unslash( $_POST['blood_limit'][ $i ] ?? '' ) );
                        if ( $bn !== '' && $bv !== '' ) {
                            $comment .= "\n- **" . $bn . ":** " . $bv . ( $bl !== '' ? ' (Όριο: ' . $bl . ')' : '' );
                        }
                    }
                }
            }

            if ( $next_time !== '' ) $comment .= "\n**Ώρα Ραντεβού:** " . $next_time;

            if ( $edit_id > 0 ) {
                $wpdb->update(
                    $wpdb->prefix . 'petling_vet_notes',
                    [
                        'vet_comment'    => $comment,
                        'next_exam_date' => $next,
                        'vet_name'       => $vet,
                        'created_at'     => $incident_date,
                    ],
                    [ 'id' => $edit_id, 'pet_unique_id' => $pet_id ]
                );
            } else {
                $wpdb->insert(
                    $wpdb->prefix . 'petling_vet_notes',
                    [
                        'pet_unique_id'  => $pet_id,
                        'vet_comment'    => $comment,
                        'next_exam_date' => $next,
                        'vet_name'       => $vet,
                        'status'         => 'verified',
                        'created_by'     => 'vet',
                        'created_at'     => $incident_date,
                    ],
                    [ '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
                );
            }
        }

        wp_safe_redirect( add_query_arg( 'saved', '1', remove_query_arg( 'saved', $req_uri ) ) );
        exit;
    }

    // GET ACTIONS (SKIP / DELETE — με έλεγχο υπογραφής _vpsig & scoping στο $pet_id)
    if ( isset( $_GET['action'] ) ) {
        $action         = sanitize_key( wp_unslash( $_GET['action'] ) );
        $sig            = sanitize_text_field( wp_unslash( $_GET['_vpsig'] ?? '' ) );
        $allowed_modals = [ 'modal-weight', 'modal-vaccine', 'modal-blood', 'modal-note', 'modal-surgery' ];

        if ( $action === 'skip_next' && isset( $_GET['item_id'], $_GET['type'] ) ) {
            $id          = intval( $_GET['item_id'] );
            $expected_sg = petling_crm_vet_pass_action_token( $pet_id, $time_t, 'skip_next_' . $id );
            if ( ! empty( $sig ) && hash_equals( $expected_sg, $sig ) ) {
                $type = sanitize_key( wp_unslash( $_GET['type'] ) );
                if ( $type === 'vaccine' || $type === 'parasite' ) {
                    $wpdb->update( $wpdb->prefix . 'petling_vaccines', [ 'next_vaccine_date' => '' ], [ 'id' => $id, 'pet_unique_id' => $pet_id ] );
                } else {
                    $wpdb->update( $wpdb->prefix . 'petling_vet_notes', [ 'next_exam_date' => '' ], [ 'id' => $id, 'pet_unique_id' => $pet_id ] );
                }
                $redirect = remove_query_arg( [ 'action', 'item_id', 'type', 'open_modal', 'saved', '_vpsig' ], $req_uri );
                if ( isset( $_GET['open_modal'] ) ) {
                    $open_modal = sanitize_text_field( wp_unslash( $_GET['open_modal'] ) );
                    if ( in_array( $open_modal, $allowed_modals, true ) ) {
                        $redirect = add_query_arg( 'open_modal', $open_modal, $redirect );
                    }
                }
                wp_safe_redirect( $redirect );
                exit;
            }
        }
        if ( $action === 'vet_del_vac' && isset( $_GET['vac_id'] ) ) {
            $vac_id      = intval( $_GET['vac_id'] );
            $expected_sg = petling_crm_vet_pass_action_token( $pet_id, $time_t, 'vet_del_vac_' . $vac_id );
            if ( ! empty( $sig ) && hash_equals( $expected_sg, $sig ) ) {
                $wpdb->delete( $wpdb->prefix . 'petling_vaccines', [ 'id' => $vac_id, 'pet_unique_id' => $pet_id ] );
                wp_safe_redirect( add_query_arg( 'saved', '1', remove_query_arg( [ 'action', 'vac_id', 'saved', '_vpsig' ], $req_uri ) ) );
                exit;
            }
        }
        if ( $action === 'vet_del_note' && isset( $_GET['note_id'] ) ) {
            $note_id     = intval( $_GET['note_id'] );
            $expected_sg = petling_crm_vet_pass_action_token( $pet_id, $time_t, 'vet_del_note_' . $note_id );
            if ( ! empty( $sig ) && hash_equals( $expected_sg, $sig ) ) {
                $wpdb->delete( $wpdb->prefix . 'petling_vet_notes', [ 'id' => $note_id, 'pet_unique_id' => $pet_id ] );
                wp_safe_redirect( add_query_arg( 'saved', '1', remove_query_arg( [ 'action', 'note_id', 'saved', '_vpsig' ], $req_uri ) ) );
                exit;
            }
        }
    }

    // RENDER STANDALONE VIEW
    $home_url  = home_url( '/' );
    $pet_type  = $current_pet['type'] ?? 'dog';
    $is_dog    = ( $pet_type === 'dog' );
    $user_vets = get_user_meta( $pet_owner_id, 'petling_vets', true );
    if ( ! is_array( $user_vets ) ) $user_vets = [];

    $data    = petling_crm_build_timeline_data( $pet_id, true );
    $age_str = petling_crm_format_pet_age( $current_pet['birthday'] ?? '' );

    $neutered_text = '-';
    if ( isset( $current_pet['neutered'] ) && $current_pet['neutered'] === 'yes' ) {
        $nd_ts         = ! empty( $current_pet['neutered_date'] ) ? strtotime( $current_pet['neutered_date'] ) : false;
        $neutered_text = $nd_ts ? date( 'd/m/Y', $nd_ts ) : 'Ναι (Άγνωστη Ημ/νία)';
    }

    $bday_ts      = ! empty( $current_pet['birthday'] ) ? strtotime( $current_pet['birthday'] ) : false;
    $bday_text    = $bday_ts ? date( 'd/m/Y', $bday_ts ) : '-';
    $drive_folder = $current_pet['drive_folder'] ?? '';
    $has_drive    = ( $drive_folder !== '' && preg_match( '#^https?://.+#i', $drive_folder ) );

    $logo_img  = wp_get_attachment_image_src( get_theme_mod( 'custom_logo' ), 'full' );
    $logo_html = $logo_img
        ? '<img src="' . esc_url( $logo_img[0] ) . '" alt="Petling.gr">'
        : '<h1 style="margin:0; font-size:26px; color:#F3F0DF;">Petling</h1>';

    status_header( 200 );
    ?>
    <!DOCTYPE html>
    <html lang="el">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
        <meta name="robots" content="noindex, nofollow">
        <meta name="referrer" content="no-referrer">
        <title>Vet Pass | <?php echo esc_html( $current_pet['name'] ?? '' ); ?></title>
        <link rel="stylesheet" href="<?php echo esc_url( PETLING_VET_FIELDS_URL . 'css/medical-ui.css?ver=' . PETLING_VET_FIELDS_VER ); ?>">
        <link rel="stylesheet" href="<?php echo esc_url( PETLING_VET_FIELDS_URL . 'css/vet-pass.css?ver=' . PETLING_VET_FIELDS_VER ); ?>">
        <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    </head>
    <body>
        <div class="petling-toast-notification" id="petling-toast" style="display:none;">✅ Η αλλαγή αποθηκεύτηκε επιτυχώς!</div>

        <div class="vp-header">
            <a href="<?php echo esc_url( $home_url ); ?>" target="_blank" rel="noopener noreferrer" class="vp-logo-link" title="Επίσκεψη στο Petling.gr (νέα καρτέλα)"><?php echo $logo_html; ?></a>
            <p>Ψηφιακό Vet Pass</p>
            <a href="<?php echo esc_url( $home_url ); ?>" target="_blank" rel="noopener noreferrer" class="vp-header-shop-btn">🛍️ Μετάβαση στο Petling.gr ↗</a>
        </div>

        <div class="info-bar"><strong>Καλώς ήρθατε!</strong> Μπορείτε να ενημερώσετε το ιστορικό απευθείας από εδώ (Ισχύς 24h).</div>

        <div class="container">
            <div class="card">
                <h3 style="margin:0 0 10px 0; color:#43282F; font-size:20px;">
                    <?php echo ( $is_dog ? '🐶' : '🐱' ) . ' ' . esc_html( $current_pet['name'] ?? '' ); ?>
                    <?php if ( $age_str ) echo '<span style="font-size:15px; color:#666; font-weight:normal; margin-left:5px;">(' . esc_html( $age_str ) . ')</span>'; ?>
                </h3>
                <div class="info-row"><span class="info-label">Στειρωμένο:</span> <span><?php echo esc_html( $neutered_text ); ?></span></div>
                <div class="info-row"><span class="info-label">Φυλή:</span> <span><?php echo esc_html( ! empty( $current_pet['breed'] ) ? $current_pet['breed'] : '-' ); ?></span></div>
                <div class="info-row"><span class="info-label">Ημ. Γέννησης:</span> <span><?php echo esc_html( $bday_text ); ?></span></div>
                <?php if ( ! empty( $current_pet['microchip'] ) ) : ?>
                    <div class="info-row"><span class="info-label">Microchip:</span> <span style="font-family:monospace; font-size:14px; font-weight:bold;"><?php echo esc_html( $current_pet['microchip'] ); ?></span></div>
                <?php endif; ?>
                <?php if ( $has_drive ) : ?>
                    <div class="vp-drive-wrap">
                        <a href="<?php echo esc_url( $drive_folder ); ?>" target="_blank" rel="noopener noreferrer" class="vp-drive-btn">
                            📁 Άνοιγμα Φακέλου Εξετάσεων (Cloud) ↗
                        </a>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ( ! empty( $data['upcoming_actions'] ) ) : ?>
                <div class="petling-dashboard-card">
                    <div class="dashboard-header">📋 Πρέπει να γίνουν:</div>
                    <div class="dashboard-list">
                        <?php foreach ( $data['upcoming_actions'] as $act ) :
                            $skip_url   = add_query_arg( [
                                'action'  => 'skip_next',
                                'item_id' => $act['id'],
                                'type'    => $act['type'],
                                '_vpsig'  => petling_crm_vet_pass_action_token( $pet_id, $time_t, 'skip_next_' . $act['id'] ),
                            ], $req_uri );
                            $done_modal = ( $act['type'] === 'vaccine' || $act['type'] === 'parasite' ) ? 'modal-vaccine' : ( $act['type'] === 'blood' ? 'modal-blood' : ( $act['type'] === 'surgery' ? 'modal-surgery' : 'modal-note' ) );
                        ?>
                            <div class="dashboard-item">
                                <div class="dashboard-item-info"><div class="dashboard-item-dot <?php echo esc_attr( $act['status'] ); ?>"></div><div class="dashboard-item-title"><?php echo esc_html( $act['msg'] ); ?></div></div>
                                <div class="dashboard-item-actions">
                                    <a href="<?php echo esc_url( add_query_arg( 'open_modal', $done_modal, $skip_url ) ); ?>" class="dash-action-btn done">✔️ Έγινε</a>
                                    <button type="button" class="dash-action-btn edit" onclick="jQuery('.timeline-item[data-id=\'<?php echo esc_js( $act['id'] ); ?>\'] .edit-timeline-btn').click();">📅 Αλλαγή</button>
                                    <a href="<?php echo esc_url( $skip_url ); ?>" class="dash-action-btn skip" onclick="return confirm('Να σβηστεί η υπενθύμιση;');">✖️</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php
            petling_crm_render_timeline_section( $data, true );
            petling_crm_render_medical_modals( $pet_id, $pet_type, $user_vets, true );
            ?>

            <!-- ΔΙΑΚΡΙΤΙΚΗ ΠΡΟΒΟΛΗ PET SHOP -->
            <div class="vp-footer-shop">
                <h4>🛍️ Τροφές, Συμπληρώματα &amp; Κτηνιατρικές</h4>
                <p>Δείτε τα επιλεγμένα προϊόντα μας για <?php echo $is_dog ? 'σκύλους' : 'γάτες'; ?> — ανοίγει σε νέα καρτέλα ώστε να μη χαθεί το ιστορικό.</p>
                <a href="<?php echo esc_url( $home_url ); ?>" target="_blank" rel="noopener noreferrer" class="vp-footer-cta">Επίσκεψη στο Petling.gr ↗</a>
                <div class="vp-footer-pills">
                    <?php if ( $is_dog ) : ?>
                        <a href="<?php echo esc_url( home_url( '/product-category/skylos/skulos-trofi-kai-diaita/' ) ); ?>" target="_blank" rel="noopener noreferrer" class="vp-footer-pill">🥩 Τροφή &amp; Δίαιτα</a>
                        <a href="<?php echo esc_url( home_url( '/product-category/skylos/skulos-lixoudies-kai-sublirwmata/skulos-sublirwmata/' ) ); ?>" target="_blank" rel="noopener noreferrer" class="vp-footer-pill">💊 Συμπληρώματα</a>
                    <?php else : ?>
                        <a href="<?php echo esc_url( home_url( '/product-category/gata/gata-trofi-kai-diaita/' ) ); ?>" target="_blank" rel="noopener noreferrer" class="vp-footer-pill">🐟 Τροφή &amp; Δίαιτα</a>
                        <a href="<?php echo esc_url( home_url( '/product-category/gata/gata-lixoudies-kai-sublirwmata/gata-sublirwmata/' ) ); ?>" target="_blank" rel="noopener noreferrer" class="vp-footer-pill">💊 Συμπληρώματα</a>
                    <?php endif; ?>
                    <a href="<?php echo esc_url( home_url( '/product-tag/vet/' ) ); ?>" target="_blank" rel="noopener noreferrer" class="vp-footer-pill">🩺 Κτηνιατρικές</a>
                    <a href="<?php echo esc_url( home_url( '/brands/' ) ); ?>" target="_blank" rel="noopener noreferrer" class="vp-footer-pill">⭐ Brands</a>
                </div>
            </div>

            <div class="vp-copyright">
                Παρέχεται δωρεάν από το <a href="<?php echo esc_url( $home_url ); ?>" target="_blank" rel="noopener noreferrer">Petling.gr</a>
            </div>
        </div>
        <script src="<?php echo esc_url( PETLING_VET_FIELDS_URL . 'js/medical-ui.js?ver=' . PETLING_VET_FIELDS_VER ); ?>"></script>
    </body>
    </html>
    <?php
    exit;
}
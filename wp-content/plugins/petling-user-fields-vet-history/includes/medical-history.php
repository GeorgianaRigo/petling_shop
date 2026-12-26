<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'template_redirect', 'petling_crm_handle_vets' );
function petling_crm_handle_vets() {
    if (
        ! isset( $_POST['petling_save_vets'], $_POST['vets_nonce'] ) ||
        ! wp_verify_nonce( wp_unslash( $_POST['vets_nonce'] ), 'petling_vets_nonce' )
    ) {
        return;
    }

    $user_id = get_current_user_id();
    if ( ! $user_id || ! petling_vet_history_has_access( $user_id ) ) return;

    $vets_data = [];
    if ( ! empty( $_POST['vet_name'] ) && is_array( $_POST['vet_name'] ) ) {
        foreach ( $_POST['vet_name'] as $idx => $raw_name ) {
            $v_name = sanitize_text_field( wp_unslash( $raw_name ) );
            if ( empty( trim( $v_name ) ) ) continue;
            $vets_data[] = [
                'name'    => $v_name,
                'email'   => sanitize_email( wp_unslash( $_POST['vet_email'][ $idx ] ?? '' ) ),
                'phone'   => sanitize_text_field( wp_unslash( $_POST['vet_phone'][ $idx ] ?? '' ) ),
                'sos'     => sanitize_text_field( wp_unslash( $_POST['vet_sos'][ $idx ] ?? '' ) ),
                'sos2'    => sanitize_text_field( wp_unslash( $_POST['vet_sos2'][ $idx ] ?? '' ) ),
                'address' => sanitize_text_field( wp_unslash( $_POST['vet_address'][ $idx ] ?? '' ) ),
            ];
            if ( count( $vets_data ) >= 5 ) break;
        }
    }

    update_user_meta( $user_id, 'petling_vets', $vets_data );
    $fallback = wc_get_endpoint_url( 'my-pets', '', wc_get_page_permalink( 'myaccount' ) );
    wp_safe_redirect( add_query_arg( 'saved', '1', wp_get_referer() ?: $fallback ) );
    exit;
}

add_action( 'template_redirect', 'petling_crm_handle_actions' );
function petling_crm_handle_actions() {
    $note_nonces = [
        'petling_condition_nonce' => 'petling_add_condition',
        'petling_surgery_nonce'   => 'petling_add_surgery',
        'petling_blood_nonce'     => 'petling_add_blood',
        'petling_expense_nonce'   => 'petling_add_expense',
    ];

    $has_note_post = false;
    foreach ( $note_nonces as $nk => $na ) {
        if ( isset( $_POST[ $nk ] ) ) {
            $has_note_post = true;
            break;
        }
    }

    if (
        ! isset( $_POST['petling_vaccine_nonce'] ) &&
        ! isset( $_POST['petling_weight_nonce'] ) &&
        ! $has_note_post &&
        ! isset( $_GET['action'] )
    ) {
        return;
    }

    $user_id = get_current_user_id();
    if ( ! $user_id || ! petling_vet_history_has_access( $user_id ) ) return;

    global $wpdb;
    $parasite_options = petling_crm_get_parasite_options();
    $base_my_pets_url = wc_get_endpoint_url( 'my-pets', '', wc_get_page_permalink( 'myaccount' ) );
    $pets             = get_user_meta( $user_id, 'petling_pets', true );
    $pets             = is_array( $pets ) ? $pets : [];
    $user_pet_ids     = [];
    foreach ( $pets as $p ) {
        if ( ! empty( $p['id'] ) ) $user_pet_ids[] = $p['id'];
    }

    // --- ΕΜΒΟΛΙΑ / ΑΠΟΠΑΡΑΣΙΤΩΣΗ ---
    if (
        isset( $_POST['petling_vaccine_nonce'] ) &&
        wp_verify_nonce( wp_unslash( $_POST['petling_vaccine_nonce'] ), 'petling_add_vaccine' )
    ) {
        $pet_id = sanitize_text_field( wp_unslash( $_POST['pet_unique_id'] ?? '' ) );
        if ( ! in_array( $pet_id, $user_pet_ids, true ) ) return;

        $v_name    = sanitize_text_field( wp_unslash( $_POST['vaccine_name'] ?? '' ) );
        $next_date = sanitize_text_field( wp_unslash( $_POST['next_vaccine_date'] ?? '' ) );
        $vet_name  = sanitize_text_field( wp_unslash( $_POST['vet_name'] ?? '' ) );
        $edit_id   = intval( $_POST['edit_id'] ?? 0 );

        if ( $next_date !== '' && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $next_date ) ) $next_date = '';
        if ( ! empty( $vet_name ) && ! in_array( $v_name, $parasite_options, true ) ) {
            petling_crm_maybe_add_vet( $user_id, $vet_name );
        }

        if ( $edit_id > 0 ) {
            $wpdb->update(
                $wpdb->prefix . 'petling_vaccines',
                [ 'vaccine_name' => $v_name, 'next_vaccine_date' => $next_date, 'vet_name' => $vet_name ],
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
                    'next_vaccine_date' => $next_date,
                    'vet_name'          => $vet_name,
                    'status'            => 'verified',
                    'created_by'        => 'owner',
                ],
                [ '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
            );
        }

        $redirect_args = [ 'view' => 'medical', 'pet_id' => $pet_id, 'saved' => '1' ];
        if ( ! empty( $next_date ) && ! petling_crm_is_calendar_synced( $user_id, $pet_id ) && ! petling_crm_was_calendar_prompted( $user_id, $pet_id ) ) {
            petling_crm_mark_calendar_prompted( $user_id, $pet_id );
            $redirect_args['cal_prompt'] = '1';
        }
        wp_safe_redirect( add_query_arg( $redirect_args, $base_my_pets_url ) );
        exit;
    }

    // --- ΠΑΘΗΣΗ & ΑΓΩΓΗ / ΧΕΙΡΟΥΡΓΕΙΟ / ΕΞΕΤΑΣΕΙΣ / ΕΞΟΔΑ ---
    foreach ( $note_nonces as $nonce_key => $nonce_action ) {
        if ( ! isset( $_POST[ $nonce_key ] ) || ! wp_verify_nonce( wp_unslash( $_POST[ $nonce_key ] ), $nonce_action ) ) {
            continue;
        }

        $pet_id = sanitize_text_field( wp_unslash( $_POST['pet_unique_id'] ?? '' ) );
        if ( ! in_array( $pet_id, $user_pet_ids, true ) ) return;

        $raw_inc_date  = sanitize_text_field( wp_unslash( $_POST['incident_date'] ?? '' ) );
        $incident_date = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw_inc_date )
            ? $raw_inc_date . ' ' . wp_date( 'H:i:s' )
            : current_time( 'mysql' );

        $next_exam = sanitize_text_field( wp_unslash( $_POST['next_exam_date'] ?? '' ) );
        if ( $next_exam !== '' && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $next_exam ) ) $next_exam = '';

        $next_time = sanitize_text_field( wp_unslash( $_POST['next_exam_time'] ?? '' ) );
        if ( $next_time !== '' && ! preg_match( '/^\d{2}:\d{2}$/', $next_time ) ) $next_time = '';

        $vet_name = sanitize_text_field( wp_unslash( $_POST['vet_name'] ?? '' ) );
        $edit_id  = intval( $_POST['edit_id'] ?? 0 );

        if ( $nonce_key === 'petling_condition_nonce' ) {
            if ( ! empty( $vet_name ) ) petling_crm_maybe_add_vet( $user_id, $vet_name );

            $c_name      = sanitize_text_field( wp_unslash( $_POST['condition_name'] ?? '' ) );
            $c_status    = sanitize_text_field( wp_unslash( $_POST['condition_status'] ?? 'Ενεργή / Υπό παρακολούθηση' ) );
            $next_reason = sanitize_text_field( wp_unslash( $_POST['next_exam_reason'] ?? '' ) );
            $m_name      = sanitize_text_field( wp_unslash( $_POST['med_name'] ?? '' ) );
            $m_end       = sanitize_text_field( wp_unslash( $_POST['med_end_date'] ?? '' ) );
            $m_dos       = sanitize_textarea_field( wp_unslash( $_POST['med_dosage'] ?? '' ) );
            $v_com       = sanitize_textarea_field( wp_unslash( $_POST['vet_comment'] ?? '' ) );

            $comment = "[CONDITION]\n**Πάθηση:** " . $c_name . "\n**Κατάσταση:** " . $c_status;
            if ( $next_reason ) $comment .= "\n**Επόμενο Βήμα:** " . $next_reason;
            if ( $m_name )      $comment .= "\n**Φάρμακο:** " . $m_name;
            if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $m_end ) && strtotime( $m_end ) ) {
                $comment .= "\n**Λήξη Αγωγής:** " . date( 'd/m/Y', strtotime( $m_end ) );
            }
            if ( $m_dos ) $comment .= "\n**Χορήγηση:**\n" . $m_dos;
            if ( $v_com ) $comment .= "\n**Σχόλια:**\n" . $v_com;
        } elseif ( $nonce_key === 'petling_surgery_nonce' ) {
            $s_name      = sanitize_text_field( wp_unslash( $_POST['surgery_name'] ?? '' ) );
            $clinic      = sanitize_text_field( wp_unslash( $_POST['clinic_name'] ?? '' ) );
            $vet_2       = sanitize_text_field( wp_unslash( $_POST['vet_name_2'] ?? '' ) );
            $next_reason = sanitize_text_field( wp_unslash( $_POST['next_exam_reason'] ?? '' ) );
            $s_notes     = sanitize_textarea_field( wp_unslash( $_POST['surgery_notes'] ?? '' ) );
            $r_notes     = sanitize_textarea_field( wp_unslash( $_POST['recovery_notes'] ?? '' ) );

            if ( ! empty( $clinic ) ) petling_crm_maybe_add_vet( $user_id, $clinic );

            $comment = "[SURGERY]\n**Επέμβαση:** " . $s_name
                . ( $vet_2 ? "\n**Χειρουργός Β':** " . $vet_2 : '' )
                . ( $clinic ? "\n**Κλινική:** " . $clinic : '' )
                . ( $next_reason ? "\n**Επόμενο Βήμα:** " . $next_reason : '' );
            if ( $s_notes !== '' ) $comment .= "\n**Σχόλια & Αναισθησία:**\n" . $s_notes;
            if ( $r_notes !== '' ) $comment .= "\n**Οδηγίες Αποκατάστασης:**\n" . $r_notes;
        } elseif ( $nonce_key === 'petling_blood_nonce' ) {
            if ( ! empty( $vet_name ) ) petling_crm_maybe_add_vet( $user_id, $vet_name );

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
        } else {
            if ( ! empty( $vet_name ) ) petling_crm_maybe_add_vet( $user_id, $vet_name );

            $exp_title = sanitize_text_field( wp_unslash( $_POST['expense_title'] ?? 'Έξοδο' ) );
            $exp_notes = sanitize_textarea_field( wp_unslash( $_POST['expense_notes'] ?? '' ) );
            $comment   = "[EXPENSE]\n**Τίτλος:** " . $exp_title . "\n**Σχόλια:**\n" . $exp_notes;
        }

        if ( ! empty( $next_time ) ) $comment .= "\n**Ώρα Ραντεβού:** " . $next_time;
        $comment = petling_crm_append_costs_block( $comment );

        if ( $edit_id > 0 ) {
            $wpdb->update(
                $wpdb->prefix . 'petling_vet_notes',
                [
                    'vet_comment'    => $comment,
                    'next_exam_date' => $next_exam,
                    'vet_name'       => $vet_name,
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
                    'next_exam_date' => $next_exam,
                    'vet_name'       => $vet_name,
                    'status'         => 'verified',
                    'created_by'     => 'owner',
                    'created_at'     => $incident_date,
                ],
                [ '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
            );
        }

        $redirect_args = [ 'view' => 'medical', 'pet_id' => $pet_id, 'saved' => '1' ];
        if ( ! empty( $next_exam ) && ! petling_crm_is_calendar_synced( $user_id, $pet_id ) && ! petling_crm_was_calendar_prompted( $user_id, $pet_id ) ) {
            petling_crm_mark_calendar_prompted( $user_id, $pet_id );
            $redirect_args['cal_prompt'] = '1';
        }
        wp_safe_redirect( add_query_arg( $redirect_args, $base_my_pets_url ) );
        exit;
    }

    // --- ΖΥΓΙΣΗ ---
    if (
        isset( $_POST['petling_weight_nonce'] ) &&
        wp_verify_nonce( wp_unslash( $_POST['petling_weight_nonce'] ), 'petling_log_weight' )
    ) {
        $pet_id = sanitize_text_field( wp_unslash( $_POST['pet_unique_id'] ?? '' ) );
        if ( ! in_array( $pet_id, $user_pet_ids, true ) ) return;

        $raw_weight    = str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST['weight'] ?? '' ) ) );
        $new_weight    = is_numeric( $raw_weight ) ? floatval( $raw_weight ) : 0;
        $edit_id       = intval( $_POST['edit_id'] ?? 0 );
        $raw_inc_date  = sanitize_text_field( wp_unslash( $_POST['incident_date'] ?? '' ) );
        $incident_date = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw_inc_date )
            ? $raw_inc_date . ' ' . wp_date( 'H:i:s' )
            : current_time( 'mysql' );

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
                        'vet_comment'   => 'Τακτική Ζύγιση (Κηδεμόνας)',
                        'status'        => 'verified',
                        'created_by'    => 'owner',
                        'created_at'    => $incident_date,
                    ],
                    [ '%s', '%f', '%s', '%s', '%s', '%s' ]
                );
            }
            foreach ( $pets as &$p ) {
                if ( isset( $p['id'] ) && $p['id'] === $pet_id ) {
                    $p['weight'] = $weight_str;
                    break;
                }
            }
            unset( $p );
            update_user_meta( $user_id, 'petling_pets', $pets );
        }
        wp_safe_redirect( add_query_arg( [ 'view' => 'medical', 'pet_id' => $pet_id, 'saved' => '1' ], $base_my_pets_url ) );
        exit;
    }

    // --- SKIP & DELETE (με έλεγχο ιδιοκτησίας) ---
    if ( isset( $_GET['action'] ) ) {
        $action         = sanitize_key( wp_unslash( $_GET['action'] ) );
        $allowed_modals = [ 'modal-weight', 'modal-vaccine', 'modal-blood', 'modal-note', 'modal-surgery', 'modal-expense' ];

        if ( $action === 'skip_next' && isset( $_GET['item_id'], $_GET['type'], $_GET['_wpnonce'] ) ) {
            $item_id = intval( $_GET['item_id'] );
            if ( wp_verify_nonce( wp_unslash( $_GET['_wpnonce'] ), 'skip_next_' . $item_id ) ) {
                $type  = sanitize_key( wp_unslash( $_GET['type'] ) );
                $table = ( $type === 'vaccine' || $type === 'parasite' ) ? 'petling_vaccines' : 'petling_vet_notes';
                $col   = ( $type === 'vaccine' || $type === 'parasite' ) ? 'next_vaccine_date' : 'next_exam_date';
                $owner = $wpdb->get_var( $wpdb->prepare( "SELECT pet_unique_id FROM {$wpdb->prefix}{$table} WHERE id = %d", $item_id ) );
                if ( $owner && in_array( $owner, $user_pet_ids, true ) ) {
                    $wpdb->update( $wpdb->prefix . $table, [ $col => '' ], [ 'id' => $item_id ] );
                }
                $redirect = remove_query_arg( [ 'action', 'item_id', 'type', '_wpnonce', 'auto_ics', 'saved', 'cal_prompt' ] );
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

        if ( $action === 'del_vac' && isset( $_GET['vac_id'], $_GET['_wpnonce'] ) ) {
            $vac_id = intval( $_GET['vac_id'] );
            if ( wp_verify_nonce( wp_unslash( $_GET['_wpnonce'] ), 'del_vac_' . $vac_id ) ) {
                $owner = $wpdb->get_var( $wpdb->prepare( "SELECT pet_unique_id FROM {$wpdb->prefix}petling_vaccines WHERE id = %d", $vac_id ) );
                if ( $owner && in_array( $owner, $user_pet_ids, true ) ) {
                    $wpdb->delete( $wpdb->prefix . 'petling_vaccines', [ 'id' => $vac_id ] );
                }
                wp_safe_redirect( remove_query_arg( [ 'action', 'vac_id', '_wpnonce', 'auto_ics', 'saved', 'cal_prompt' ] ) );
                exit;
            }
        }

        if (
            ( $action === 'del_note' && isset( $_GET['note_id'], $_GET['_wpnonce'] ) && wp_verify_nonce( wp_unslash( $_GET['_wpnonce'] ), 'del_note_' . intval( $_GET['note_id'] ) ) ) ||
            ( $action === 'del_weight' && isset( $_GET['weight_id'], $_GET['_wpnonce'] ) && wp_verify_nonce( wp_unslash( $_GET['_wpnonce'] ), 'del_weight_' . intval( $_GET['weight_id'] ) ) )
        ) {
            $id_to_del = ( $action === 'del_note' ) ? intval( $_GET['note_id'] ) : intval( $_GET['weight_id'] );
            $owner     = $wpdb->get_var( $wpdb->prepare( "SELECT pet_unique_id FROM {$wpdb->prefix}petling_vet_notes WHERE id = %d", $id_to_del ) );
            if ( $owner && in_array( $owner, $user_pet_ids, true ) ) {
                $wpdb->delete( $wpdb->prefix . 'petling_vet_notes', [ 'id' => $id_to_del ] );
            }
            wp_safe_redirect( remove_query_arg( [ 'action', 'note_id', 'weight_id', '_wpnonce', 'auto_ics', 'saved', 'cal_prompt' ] ) );
            exit;
        }
    }
}

function petling_crm_render_medical_history( $pet ) {
    $pet_id    = $pet['id'] ?? '';
    $pet_type  = $pet['type'] ?? 'dog';
    $user_id   = get_current_user_id();
    $user_vets = get_user_meta( $user_id, 'petling_vets', true );
    if ( ! is_array( $user_vets ) ) $user_vets = [];

    $data    = petling_crm_build_timeline_data( $pet_id, false );
    $age_str = petling_crm_format_pet_age( $pet['birthday'] ?? '' );

    $weight_display = '';
    if ( ! empty( $pet['weight'] ) ) {
        $w_num          = str_replace( ',', '.', (string) $pet['weight'] );
        $weight_display = is_numeric( $w_num )
            ? rtrim( rtrim( number_format( (float) $w_num, 2, '.', '' ), '0' ), '.' )
            : (string) $pet['weight'];
    }

    $meta_parts = [];
    if ( $age_str ) $meta_parts[] = $age_str;
    if ( $weight_display !== '' ) $meta_parts[] = $weight_display . ' kg';

    $neutered_text = '-';
    if ( isset( $pet['neutered'] ) && $pet['neutered'] === 'yes' ) {
        $nd_ts         = ! empty( $pet['neutered_date'] ) ? strtotime( $pet['neutered_date'] ) : false;
        $neutered_text = $nd_ts ? date( 'd/m/Y', $nd_ts ) : 'Ναι (Άγνωστη Ημ/νία)';
    }

    $vp            = petling_crm_get_or_create_vet_pass( $pet_id );
    $vet_pass_url  = $vp['url'];
    $vet_code_fmt  = $vp['formatted_code'];
    $qr_code_url   = 'https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=' . urlencode( $vet_pass_url );
    $cal_urls      = petling_crm_get_calendar_urls( $pet_id );
    $is_cal_synced = petling_crm_is_calendar_synced( $user_id, $pet_id );
    $profile_url   = wc_get_endpoint_url( 'my-pets', '', wc_get_page_permalink( 'myaccount' ) );

    echo '<a href="' . esc_url( $profile_url ) . '" class="no-loader" style="display:inline-block; margin-bottom:20px; font-weight:bold; color:#8B6139; text-decoration:none;">&larr; Πίσω στα Κατοικίδιά μου</a>';
    ?>
    <div class="petling-header-bar">
        <div class="petling-pet-heading">
            <h2><?php echo ( $pet_type === 'dog' ? '🐶' : '🐱' ) . ' ' . esc_html( $pet['name'] ?? '' ); ?></h2>
            <?php if ( ! empty( $meta_parts ) ) : ?>
                <span class="petling-pet-meta"><?php echo esc_html( implode( ' · ', $meta_parts ) ); ?></span>
            <?php endif; ?>
        </div>
        <div class="petling-header-actions">
            <?php if ( $is_cal_synced ) : ?>
                <button type="button" class="petling-hdr-btn is-synced" onclick="openModal('modal-calendar-sync')" title="Το ημερολόγιο συγχρονίζεται αυτόματα — πατήστε για σύνδεση σε άλλη συσκευή">
                    ✅ Ημερολόγιο
                </button>
            <?php else : ?>
                <button type="button" class="petling-hdr-btn is-outline" onclick="openModal('modal-calendar-sync')">
                    📅 Σύνδεση Ημερολογίου
                </button>
            <?php endif; ?>
            <?php if ( ! empty( $pet['drive_folder'] ) ) : ?>
                <a href="<?php echo esc_url( $pet['drive_folder'] ); ?>" target="_blank" rel="noopener noreferrer" class="petling-hdr-btn is-primary no-loader">
                    📁 Φάκελος Εξετάσεων ↗
                </a>
            <?php else : ?>
                <a href="<?php echo esc_url( $profile_url ); ?>" class="petling-hdr-btn is-dashed no-loader" title="Προσθέστε τον φάκελο Google Drive από το προφίλ του κατοικιδίου">
                    📁 + Σύνδεση Φακέλου
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="petling-loader-overlay" id="petling-global-loader" style="display:none;"><div class="petling-spinner"></div></div>
    <div class="petling-toast-notification" id="petling-toast" style="display:none;">✅ Η αλλαγή αποθηκεύτηκε!</div>

    <?php if ( ! empty( $data['upcoming_actions'] ) ) : ?>
        <div class="petling-dashboard-card">
            <div class="dashboard-header">📋 Πρέπει να γίνουν:<div style="font-size:12px; font-weight:normal; color:#777; margin-top:4px;">Εδώ εμφανίζονται αυτόματα οι επερχόμενες ενέργειες των επόμενων 30 ημερών καθώς και όσες εκκρεμούν.</div></div>
            <div class="dashboard-list">
                <?php foreach ( $data['upcoming_actions'] as $act ) :
                    $skip_url   = wp_nonce_url( add_query_arg( [ 'action' => 'skip_next', 'item_id' => $act['id'], 'type' => $act['type'] ] ), 'skip_next_' . $act['id'] );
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

    <!-- VET PASS -->
    <details id="vet-pass-block" class="petling-accordion" style="background: linear-gradient(135deg, #43282F 0%, #2a191d 100%); border-radius: 12px; padding: 15px 20px; margin-bottom: 20px; color: #fff; box-shadow: 0 5px 15px rgba(67, 40, 47, 0.2);">
        <summary style="font-size: 18px; font-weight: bold; cursor: pointer; outline: none; padding: 5px 0 10px 0; border-bottom: 1px solid rgba(255,255,255,0.1);">🐾 Εμφάνιση ψηφιακού Vet Pass</summary>
        <p style="margin:10px 0 0 0; font-size:12.5px; color:rgba(255,255,255,0.82); line-height:1.45;">
            Μοιραστείτε το ιστορικό με τον κτηνίατρο (ισχύς 24 ώρες): σκανάροντας το QR, δίνοντας τον 6ψήφιο κωδικό στο <strong style="color:#C7B297;">petling.gr/vet</strong> ή στέλνοντας τον σύνδεσμο.
        </p>

        <div class="qr-flex-container" style="margin-top: 15px; display: flex; align-items: center; justify-content: space-between; gap: 15px;">
            <div style="flex: 1; text-align: left;">
                <h3 style="margin: 0; color: #fff; font-size: 20px;"><?php echo ( $pet_type === 'dog' ? '🐶' : '🐱' ) . ' ' . esc_html( $pet['name'] ?? '' ); ?> <?php if ( $age_str ) echo '<span style="font-size:15px; color:#e0e0e0; font-weight:normal;">(' . esc_html( $age_str ) . ')</span>'; ?></h3>
                <p style="margin: 5px 0 0 0; color: #5b9a68; font-size: 13px; font-weight: bold;">Στειρωμένο: <span style="color:#eef7ee; font-weight:normal;"><?php echo esc_html( $neutered_text ); ?></span></p>
                <?php if ( ! empty( $pet['microchip'] ) ) : ?>
                    <div style="margin-top: 10px; background: rgba(255,255,255,0.1); padding: 6px 10px; border-radius: 6px; display: inline-block;">
                        <span style="color: #C7B297; font-size: 10px; display:block;">MICROCHIP</span>
                        <span style="color: #fff; font-weight:bold; font-size: 13px;"><?php echo esc_html( $pet['microchip'] ); ?></span>
                    </div>
                <?php endif; ?>
            </div>
            <div style="background: #fff; padding: 6px; border-radius: 8px; flex-shrink: 0;">
                <img src="<?php echo esc_url( $qr_code_url ); ?>" alt="Vet Pass QR Code" style="width: 85px; height: 85px; display: block;">
            </div>
        </div>

        <div style="margin-top: 15px; padding-top: 12px; border-top: 1px solid rgba(255,255,255,0.15); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
            <div style="background: rgba(255,255,255,0.1); padding: 7px 12px; border-radius: 8px; display: inline-flex; align-items: center; gap: 8px;">
                <span style="font-size: 11.5px; color: rgba(255,255,255,0.75);">petling.gr/vet:</span>
                <strong style="font-size: 16px; letter-spacing: 1.5px; color: #C7B297; font-family: monospace;"><?php echo esc_html( $vet_code_fmt ); ?></strong>
            </div>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <button type="button" class="petling-copy-vetpass" data-url="<?php echo esc_attr( $vet_pass_url ); ?>" style="background: rgba(255,255,255,0.15); color: #fff; border: 1px solid rgba(255,255,255,0.25); padding: 7px 12px; border-radius: 8px; font-size: 12.5px; font-weight: bold; cursor: pointer;">📋 Αντιγραφή</button>
                <button type="button" class="petling-share-vetpass" data-url="<?php echo esc_attr( $vet_pass_url ); ?>" data-name="<?php echo esc_attr( $pet['name'] ?? '' ); ?>" data-code="<?php echo esc_attr( $vet_code_fmt ); ?>" style="background: #C7B297; color: #2b1a1f; border: none; padding: 7px 12px; border-radius: 8px; font-size: 12.5px; font-weight: bold; cursor: pointer;">📤 Αποστολή</button>
            </div>
        </div>
    </details>

    <!-- ΟΙ ΚΤΗΝΙΑΤΡΟΙ ΜΟΥ -->
    <details class="petling-accordion petling-crm-form">
        <summary>👨‍⚕️ Οι Κτηνίατροί μου (Επικοινωνία)</summary>
        <div class="accordion-content">
            <p style="font-size: 13px; color: #666; margin-bottom: 15px;">Προσθέστε έως 5 κτηνιάτρους. Το τηλέφωνό τους θα ενσωματώνεται αυτόματα στις υπενθυμίσεις ραντεβού στο ημερολόγιό σας!</p>
            <form method="post" action="">
                <?php wp_nonce_field( 'petling_vets_nonce', 'vets_nonce' ); ?>
                <input type="hidden" name="petling_save_vets" value="1">
                <div id="vets-repeater-container">
                    <?php foreach ( $user_vets as $v_idx => $v ) :
                        $v_name    = $v['name'] ?? '';
                        $v_email   = $v['email'] ?? '';
                        $v_address = $v['address'] ?? '';
                        $v_phone   = $v['phone'] ?? '';
                        $v_sos     = $v['sos'] ?? '';
                        $v_sos2    = $v['sos2'] ?? '';
                    ?>
                        <div class="vet-block">
                            <div class="vet-view-mode" style="background: #fdfaf5; border: 1px solid #e2d4c0; padding: 15px; border-radius: 8px; margin-bottom: 15px;">
                                <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #e2d4c0; padding-bottom:10px; margin-bottom:10px;">
                                    <h4 style="margin:0; font-size:16px; color:#43282F;"><?php echo esc_html( $v_name ); ?></h4>
                                    <div style="display:flex; gap:10px; align-items:center;">
                                        <button type="button" class="edit-vet-btn" style="background:none; border:none; font-size:16px; cursor:pointer; padding:0;" title="Επεξεργασία">✏️</button>
                                        <button type="button" class="remove-vet-button instant-del-vet" style="background:none; border:none; font-size:16px; cursor:pointer; padding:0;" title="Διαγραφή">🗑️</button>
                                    </div>
                                </div>
                                <?php if ( $v_email !== '' ) : ?><p style="margin:5px 0; font-size:14px;">📧 <a href="mailto:<?php echo esc_attr( $v_email ); ?>" style="color:#333; text-decoration:none;"><?php echo esc_html( $v_email ); ?></a></p><?php endif; ?>
                                <?php if ( $v_address !== '' ) : ?><p style="margin:5px 0; font-size:14px;">🗺️ <a href="https://maps.google.com/?q=<?php echo rawurlencode( $v_address ); ?>" target="_blank" rel="noopener noreferrer" style="color:#333; text-decoration:underline;"><?php echo esc_html( $v_address ); ?></a></p><?php endif; ?>
                                <div style="margin-top:10px; padding-top:10px; border-top:1px dashed #e2d4c0;">
                                    <?php if ( $v_phone !== '' ) : ?><p style="margin:5px 0; font-size:14px;">☎️ <strong><a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $v_phone ) ); ?>" style="color:#333; text-decoration:none;"><?php echo esc_html( $v_phone ); ?></a></strong></p><?php endif; ?>
                                    <?php if ( $v_sos !== '' ) : ?><p style="margin:5px 0; font-size:14px; color:#d63638;">🚨 <strong>SOS 1:</strong> <a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $v_sos ) ); ?>" style="color:#d63638; text-decoration:none;"><strong><?php echo esc_html( $v_sos ); ?></strong></a></p><?php endif; ?>
                                    <?php if ( $v_sos2 !== '' ) : ?><p style="margin:5px 0; font-size:14px; color:#d63638;">🚨 <strong>SOS 2:</strong> <a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $v_sos2 ) ); ?>" style="color:#d63638; text-decoration:none;"><strong><?php echo esc_html( $v_sos2 ); ?></strong></a></p><?php endif; ?>
                                </div>
                            </div>
                            <div class="vet-edit-mode" style="background: #fcfcfc; border: 1px dashed #C7B297; padding: 15px; border-radius: 8px; margin-bottom: 15px; display:none;">
                                <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #e2d4c0; padding-bottom:10px; margin-bottom:15px;">
                                    <h4 style="margin:0; font-size:16px; color:#43282F;">Επεξεργασία Ιατρείου</h4>
                                    <button type="button" class="remove-vet-button" style="background:none; border:none; font-size:16px; cursor:pointer; padding:0;" title="Διαγραφή">🗑️</button>
                                </div>
                                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-bottom: 15px;">
                                    <div><label>Όνομα / Επωνυμία *</label><input type="text" name="vet_name[<?php echo esc_attr( $v_idx ); ?>]" value="<?php echo esc_attr( $v_name ); ?>" required></div>
                                    <div><label>Email</label><input type="email" name="vet_email[<?php echo esc_attr( $v_idx ); ?>]" value="<?php echo esc_attr( $v_email ); ?>"></div>
                                    <div><label>Διεύθυνση / Google Maps</label><input type="text" name="vet_address[<?php echo esc_attr( $v_idx ); ?>]" value="<?php echo esc_attr( $v_address ); ?>"></div>
                                </div>
                                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;">
                                    <div><label>Τηλέφωνο ιατρείου *</label><input type="tel" pattern="[0-9\s\+]*" name="vet_phone[<?php echo esc_attr( $v_idx ); ?>]" value="<?php echo esc_attr( $v_phone ); ?>" required></div>
                                    <div><label>Κινητό SOS 1 (Προαιρετικό)</label><input type="tel" pattern="[0-9\s\+]*" name="vet_sos[<?php echo esc_attr( $v_idx ); ?>]" value="<?php echo esc_attr( $v_sos ); ?>"></div>
                                    <div><label>Κινητό SOS 2 (Προαιρετικό)</label><input type="tel" pattern="[0-9\s\+]*" name="vet_sos2[<?php echo esc_attr( $v_idx ); ?>]" value="<?php echo esc_attr( $v_sos2 ); ?>"></div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div style="display:flex; justify-content:space-between; gap:10px; margin-top:15px;">
                    <button type="button" id="add-vet-button" class="btn-petling" style="background:#f3f4f6; color:#333; border:1px solid #ccc; width:auto; padding:0 20px;">➕ Προσθήκη Ιατρείου</button>
                    <button type="submit" class="btn-petling btn-brown" style="width:auto; padding:0 20px;">Αποθήκευση Στοιχείων</button>
                </div>
            </form>
        </div>
    </details>

    <div id="vet-block-template" style="display:none;">
        <div class="vet-edit-mode" style="background: #fcfcfc; border: 1px dashed #C7B297; padding: 15px; border-radius: 8px; margin-bottom: 15px;">
            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #e2d4c0; padding-bottom:10px; margin-bottom:15px;">
                <h4 style="margin:0; font-size:16px; color:#43282F;">Νέο Ιατρείο</h4>
                <button type="button" class="remove-vet-button" style="background:none; border:none; font-size:16px; cursor:pointer; padding:0;" title="Διαγραφή">🗑️</button>
            </div>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-bottom: 15px;">
                <div><label>Όνομα / Επωνυμία *</label><input type="text" name="vet_name[__VINDEX__]" required></div>
                <div><label>Email</label><input type="email" name="vet_email[__VINDEX__]"></div>
                <div><label>Διεύθυνση / Google Maps</label><input type="text" name="vet_address[__VINDEX__]"></div>
            </div>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;">
                <div><label>Τηλέφωνο ιατρείου *</label><input type="tel" pattern="[0-9\s\+]*" name="vet_phone[__VINDEX__]" required></div>
                <div><label>Κινητό SOS 1</label><input type="tel" pattern="[0-9\s\+]*" name="vet_sos[__VINDEX__]"></div>
                <div><label>Κινητό SOS 2</label><input type="tel" pattern="[0-9\s\+]*" name="vet_sos2[__VINDEX__]"></div>
            </div>
        </div>
    </div>

    <hr style="border:0; border-top: 1px solid #eee; margin: 30px 0;">

    <?php
    petling_crm_render_timeline_section( $data, false );
    ?>

    <!-- Modal: Live Συγχρονισμός Ημερολογίου -->
    <div class="petling-modal-overlay" id="modal-calendar-sync">
        <div class="petling-modal petling-modal-sm">
            <button type="button" class="petling-modal-close" onclick="closeModals()" aria-label="Κλείσιμο">&times;</button>
            <h3 style="margin:0 0 10px 0; padding-right:28px; color:#43282F; font-size:19px;">
                <?php echo $is_cal_synced ? '✅ Συνδεδεμένο Ημερολόγιο' : '📅 Αυτόματες Υπενθυμίσεις'; ?>
            </h3>
            <p class="petling-cal-intro">
                <?php if ( $is_cal_synced ) : ?>
                    Το ημερολόγιο για <strong><?php echo esc_html( $pet['name'] ?? '' ); ?></strong> ενημερώνεται ήδη αυτόματα. Για προσθήκη σε άλλη συσκευή, επιλέξτε παρακάτω:
                <?php else : ?>
                    Συνδέστε το ημερολόγιό σας <strong>μία μόνο φορά</strong>. Εμβόλια, αποπαρασιτώσεις και ραντεβού (ακόμα κι όσα περνάει ο κτηνίατρος) θα ενημερώνονται αυτόματα στο κινητό σας!
                <?php endif; ?>
            </p>
            <div class="petling-cal-actions">
                <a href="<?php echo esc_url( $cal_urls['webcal'], [ 'webcal', 'https', 'http' ] ); ?>" class="petling-cal-btn primary no-loader">🍎 iPhone / Mac</a>
                <a href="<?php echo esc_url( $cal_urls['google'] ); ?>" target="_blank" rel="noopener noreferrer" class="petling-cal-btn google no-loader">📆 Google ↗</a>
                <button type="button" class="petling-cal-btn copy petling-copy-cal" data-url="<?php echo esc_attr( $cal_urls['https'] ); ?>">📋 Αντιγραφή</button>
            </div>
            <details class="petling-cal-help">
                <summary>❓ Πώς λειτουργεί; Δείτε τα απλά βήματα</summary>
                <div class="petling-cal-steps">
                    <ul>
                        <li><strong>iPhone / iPad / Mac:</strong> Πατήστε <em>«iPhone / Mac»</em> και μετά <strong>«Εγγραφή» (Subscribe)</strong>. Έτοιμο!</li>
                        <li><strong>Android / Google Calendar:</strong> Πατήστε <em>«Google»</em> (ή από υπολογιστή: Google Calendar → <em>Άλλα ημερολόγια (+)</em> → <em>Από URL</em> και επικολλήστε τον σύνδεσμο από την <em>«Αντιγραφή»</em>).</li>
                        <li><strong>Άμεση ενημέρωση:</strong> Αν αλλάξετε ώρα ραντεβού και θέλετε να φανεί αμέσως στο iPhone, ανοίξτε το <em>Ημερολόγιο</em> → <em>«Ημερολόγια»</em> κάτω και τραβήξτε την οθόνη προς τα κάτω.</li>
                    </ul>
                </div>
            </details>
            <div style="text-align:center; margin-top:14px;">
                <button type="button" class="petling-cal-dismiss" onclick="closeModals()">
                    <?php echo $is_cal_synced ? 'Κλείσιμο' : 'Όχι τώρα, θα το συνδέσω αργότερα'; ?>
                </button>
            </div>
        </div>
    </div>

    <?php
    petling_crm_render_medical_modals( $pet_id, $pet_type, $user_vets, false );
}
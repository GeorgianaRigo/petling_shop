<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'template_redirect', 'petling_crm_handle_vets' );
function petling_crm_handle_vets() {
    if ( isset( $_POST['petling_save_vets'] ) && wp_verify_nonce( $_POST['vets_nonce'], 'petling_vets_nonce' ) ) {
        $vets_data = [];
        if ( ! empty($_POST['vet_name']) && is_array($_POST['vet_name']) ) {
            foreach ($_POST['vet_name'] as $idx => $v_name) {
                if (empty(trim($v_name))) continue;
                $vets_data[] = [
                    'name'    => sanitize_text_field($v_name),
                    'email'   => sanitize_email($_POST['vet_email'][$idx] ?? ''),
                    'phone'   => sanitize_text_field($_POST['vet_phone'][$idx] ?? ''),
                    'sos'     => sanitize_text_field($_POST['vet_sos'][$idx] ?? ''),
                    'sos2'    => sanitize_text_field($_POST['vet_sos2'][$idx] ?? ''),
                    'address' => sanitize_text_field($_POST['vet_address'][$idx] ?? '')
                ];
            }
        }
        update_user_meta( get_current_user_id(), 'petling_vets', $vets_data );
        wp_safe_redirect( add_query_arg('saved', '1', wp_get_referer()) ); exit;
    }
}

add_action( 'template_redirect', 'petling_crm_handle_actions' );
function petling_crm_handle_actions() {
    global $wpdb;
    $parasite_options = petling_crm_get_parasite_options();

    // --- ΕΜΒΟΛΙΑ ---
    if ( isset( $_POST['petling_vaccine_nonce'] ) && wp_verify_nonce( $_POST['petling_vaccine_nonce'], 'petling_add_vaccine' ) ) {
        $pet_id = sanitize_text_field($_POST['pet_unique_id']); $v_name = sanitize_text_field($_POST['vaccine_name']);
        $next_date = sanitize_text_field($_POST['next_vaccine_date']); $vet_name = sanitize_text_field($_POST['vet_name'] ?? '');
        $edit_id = intval($_POST['edit_id'] ?? 0);
        $pets = get_user_meta(get_current_user_id(), 'petling_pets', true); $p_name = '';
        if (is_array($pets)) { foreach ($pets as $p) { if ($p['id'] === $pet_id) { $p_name = $p['name']; break; } } }
        $generate_ics = false;

        if ($edit_id > 0) {
            $old = $wpdb->get_row( $wpdb->prepare("SELECT next_vaccine_date FROM {$wpdb->prefix}petling_vaccines WHERE id = %d", $edit_id) );
            $wpdb->update( $wpdb->prefix . 'petling_vaccines', [ 'vaccine_name' => $v_name, 'next_vaccine_date' => $next_date, 'vet_name' => $vet_name ], ['id' => $edit_id] );
            $record_id = $edit_id;
            if (!empty($next_date) && (!$old || $old->next_vaccine_date !== $next_date)) $generate_ics = true;
        } else {
            if (in_array($v_name, $parasite_options)) $wpdb->query( $wpdb->prepare("DELETE FROM {$wpdb->prefix}petling_vaccines WHERE pet_unique_id = %s AND vaccine_name = %s", $pet_id, $v_name) );
            $wpdb->insert( $wpdb->prefix . 'petling_vaccines', [ 'pet_unique_id' => $pet_id, 'vaccine_name' => $v_name, 'date_administered' => date('Y-m-d'), 'next_vaccine_date' => $next_date, 'vet_name' => $vet_name, 'status' => 'verified', 'created_by' => 'owner' ], ['%s','%s','%s','%s','%s','%s','%s'] );
            $record_id = $wpdb->insert_id;
            if (!empty($next_date)) $generate_ics = true;
        }
        $redirect_url = add_query_arg( [ 'view' => 'medical', 'pet_id' => $pet_id, 'saved' => '1' ], wc_get_endpoint_url('my-pets') );
        if ($generate_ics) {
            $type_text = in_array($v_name, $parasite_options) ? '🪱 Αποπαρασίτωση' : '💉 Εμβολιασμός';
            $redirect_url = add_query_arg('auto_ics', urlencode(petling_crm_get_ics_link($type_text.': '.$v_name.' ('.$p_name.')', $next_date, $pet_id, $record_id, 'vaccine', '', $vet_name)), $redirect_url);
        }
        wp_safe_redirect($redirect_url); exit;
    }

    // --- ΠΑΘΗΣΗ / ΧΕΙΡΟΥΡΓΕΙΟ / ΑΙΜΑΤΟΛΟΓΙΚΕΣ / ΦΑΡΜΑΚΑ / ΕΞΟΔΑ ---
    $note_nonces = [
        'petling_condition_nonce' => 'petling_add_condition',
        'petling_surgery_nonce'   => 'petling_add_surgery',
        'petling_blood_nonce'     => 'petling_add_blood',
        'petling_med_nonce'       => 'petling_add_med',
        'petling_expense_nonce'   => 'petling_add_expense',
    ];
    foreach ($note_nonces as $nonce_key => $nonce_action) {
        if ( isset($_POST[$nonce_key]) && wp_verify_nonce($_POST[$nonce_key], $nonce_action) ) {
            $incident_date = !empty($_POST['incident_date']) ? sanitize_text_field($_POST['incident_date']) . ' ' . date('H:i:s', current_time('timestamp')) : current_time('mysql');
            $pet_id = sanitize_text_field($_POST['pet_unique_id']);
            $next_exam = sanitize_text_field($_POST['next_exam_date'] ?? '');
            $next_time = sanitize_text_field($_POST['next_exam_time'] ?? '');
            $vet_name = sanitize_text_field($_POST['vet_name'] ?? '');
            $edit_id = intval($_POST['edit_id'] ?? 0);
            $pets = get_user_meta(get_current_user_id(), 'petling_pets', true); $p_name = '';
            if (is_array($pets)) { foreach ($pets as $p) { if ($p['id'] === $pet_id) { $p_name = $p['name']; break; } } }

            $ics_type = 'note'; $ics_title = ''; $ics_context = ''; $ics_clinic = $vet_name;

            if ($nonce_key === 'petling_condition_nonce') {
                $c_name = sanitize_text_field($_POST['condition_name'] ?? ''); $c_status = sanitize_text_field($_POST['condition_status'] ?? 'Ενεργή / Υπό παρακολούθηση');
                $next_reason = sanitize_text_field($_POST['next_exam_reason'] ?? '');
                $m_name = sanitize_text_field($_POST['med_name'] ?? ''); $m_end = sanitize_text_field($_POST['med_end_date'] ?? ''); $m_dos = sanitize_textarea_field($_POST['med_dosage'] ?? '');
                $comment = "[CONDITION]\n**Πάθηση:** " . $c_name . "\n**Κατάσταση:** " . $c_status;
                if ($next_reason) $comment .= "\n**Επόμενο Βήμα:** " . $next_reason;
                if ($m_name) $comment .= "\n**Φάρμακο:** " . $m_name;
                if ($m_end) $comment .= "\n**Λήξη Αγωγής:** " . date('d/m/Y', strtotime($m_end));
                if ($m_dos) $comment .= "\n**Χορήγηση:**\n" . $m_dos;
                $v_com = sanitize_textarea_field($_POST['vet_comment'] ?? '');
                if ($v_com) $comment .= "\n**Σχόλια:**\n" . $v_com;
                $ics_title = $next_reason ? '🩺 '.$next_reason.' ('.$p_name.')' : '🩺 Επανεξέταση: '.$c_name.' ('.$p_name.')'; $ics_context = $next_reason;
            } elseif ($nonce_key === 'petling_surgery_nonce') {
                $s_name = sanitize_text_field($_POST['surgery_name'] ?? ''); $clinic = sanitize_text_field($_POST['clinic_name'] ?? '');
                $vet_2 = sanitize_text_field($_POST['vet_name_2'] ?? ''); $next_reason = sanitize_text_field($_POST['next_exam_reason'] ?? '');
                if (!empty($clinic)) petling_crm_maybe_add_vet(get_current_user_id(), $clinic);
                $comment = "[SURGERY]\n**Επέμβαση:** " . $s_name . ($vet_2 ? "\n**Χειρουργός Β':** " . $vet_2 : '') . ($clinic ? "\n**Κλινική:** " . $clinic : '') . ($next_reason ? "\n**Επόμενο Βήμα:** " . $next_reason : '');
                if (!empty($_POST['surgery_notes'])) $comment .= "\n**Σχόλια & Αναισθησία:**\n" . sanitize_textarea_field($_POST['surgery_notes']);
                if (!empty($_POST['recovery_notes'])) $comment .= "\n**Οδηγίες Αποκατάστασης:**\n" . sanitize_textarea_field($_POST['recovery_notes']);
                $ics_type = 'surgery'; $ics_title = $next_reason ? '🏥 '.$next_reason.' ('.$p_name.')' : '🏥 Επανέλεγχος: '.$s_name.' ('.$p_name.')'; $ics_context = $next_reason; $ics_clinic = $clinic ?: $vet_name;
            } elseif ($nonce_key === 'petling_blood_nonce') {
                $comment = "[BLOOD]";
                if (!empty($_POST['blood_name']) && is_array($_POST['blood_name'])) {
                    foreach ($_POST['blood_name'] as $i => $bn) {
                        $bv = $_POST['blood_value'][$i] ?? ''; $bl = $_POST['blood_limit'][$i] ?? '';
                        if (!empty($bn) && !empty($bv)) $comment .= "\n- **" . sanitize_text_field($bn) . ":** " . sanitize_text_field($bv) . ($bl ? " (Όριο: " . sanitize_text_field($bl) . ")" : '');
                    }
                }
                $ics_type = 'blood'; $ics_title = '🩸 Επανεξέταση Αιματολογικών (' . $p_name . ')';
            } elseif ($nonce_key === 'petling_expense_nonce') {
                $comment = "[EXPENSE]\n**Τίτλος:** " . sanitize_text_field($_POST['expense_title'] ?? 'Έξοδο') . "\n**Σχόλια:**\n" . sanitize_textarea_field($_POST['expense_notes'] ?? '');
            } else {
                $m_name = sanitize_text_field($_POST['med_name']); $m_cond = sanitize_text_field($_POST['med_condition']); $m_end = sanitize_text_field($_POST['med_end_date'] ?? '');
                $comment = "[MED]\n**Φάρμακο:** " . $m_name . "\n**Πάθηση:** " . $m_cond . ($m_end ? "\n**Λήξη Αγωγής:** " . date('d/m/Y', strtotime($m_end)) : '') . "\n**Χορήγηση:**\n" . sanitize_textarea_field($_POST['med_dosage']);
                $ics_type = 'meds'; $ics_title = '🩺 Επανεξέταση μετά από αγωγή (' . $p_name . ')'; $ics_context = $m_cond;
            }

            if ( ! empty( $next_time ) ) $comment .= "\n**Ώρα Ραντεβού:** " . $next_time;
            $comment = petling_crm_append_costs_block( $comment );

            $generate_ics = false;
            if ($edit_id > 0) {
                $old = $wpdb->get_row( $wpdb->prepare("SELECT next_exam_date FROM {$wpdb->prefix}petling_vet_notes WHERE id = %d", $edit_id) );
                $wpdb->update( $wpdb->prefix . 'petling_vet_notes', [ 'vet_comment' => $comment, 'next_exam_date' => $next_exam, 'vet_name' => $vet_name, 'created_at' => $incident_date ], ['id' => $edit_id] );
                $record_id = $edit_id;
                if (!empty($next_exam) && (!$old || $old->next_exam_date !== $next_exam)) $generate_ics = true;
            } else {
                $wpdb->insert( $wpdb->prefix . 'petling_vet_notes', [ 'pet_unique_id' => $pet_id, 'vet_comment' => $comment, 'next_exam_date' => $next_exam, 'vet_name' => $vet_name, 'status' => 'verified', 'created_by' => 'owner', 'created_at' => $incident_date ], ['%s','%s','%s','%s','%s','%s','%s'] );
                $record_id = $wpdb->insert_id;
                if (!empty($next_exam)) $generate_ics = true;
            }

            $redirect_url = add_query_arg( [ 'view' => 'medical', 'pet_id' => $pet_id, 'saved' => '1' ], wc_get_endpoint_url('my-pets') );
            if ($generate_ics) $redirect_url = add_query_arg('auto_ics', urlencode(petling_crm_get_ics_link($ics_title, $next_exam, $pet_id, $record_id, $ics_type, $ics_context, $ics_clinic, $next_time)), $redirect_url);
            wp_safe_redirect($redirect_url); exit;
        }
    }

    // --- ΖΥΓΙΣΗ ---
    if ( isset( $_POST['petling_weight_nonce'] ) && wp_verify_nonce( $_POST['petling_weight_nonce'], 'petling_log_weight' ) ) {
        $pet_id = sanitize_text_field($_POST['pet_unique_id']); $new_weight = sanitize_text_field($_POST['weight']);
        $edit_id = intval($_POST['edit_id'] ?? 0);
        $incident_date = !empty($_POST['incident_date']) ? sanitize_text_field($_POST['incident_date']) . ' ' . date('H:i:s', current_time('timestamp')) : current_time('mysql');
        if (!empty($new_weight)) {
            if ($edit_id > 0) $wpdb->update( $wpdb->prefix . 'petling_vet_notes', [ 'weight' => $new_weight, 'created_at' => $incident_date ], ['id' => $edit_id] );
            else $wpdb->insert( $wpdb->prefix . 'petling_vet_notes', [ 'pet_unique_id' => $pet_id, 'weight' => $new_weight, 'vet_comment' => 'Τακτική Ζύγιση (Κηδεμόνας)', 'status' => 'verified', 'created_by' => 'owner', 'created_at' => $incident_date ], ['%s','%f','%s','%s','%s','%s'] );
            $user_id = get_current_user_id(); $pets_array = get_user_meta($user_id, 'petling_pets', true);
            if (is_array($pets_array)) { foreach ($pets_array as &$p) { if ($p['id'] === $pet_id) { $p['weight'] = $new_weight; break; } } update_user_meta($user_id, 'petling_pets', $pets_array); }
        }
        wp_safe_redirect( add_query_arg( [ 'view' => 'medical', 'pet_id' => $pet_id, 'saved' => '1' ], wc_get_endpoint_url('my-pets') ) ); exit;
    }

    // --- SKIP & DELETE ---
    if ( isset( $_GET['action'] ) ) {
        if ( $_GET['action'] === 'skip_next' && isset($_GET['item_id'], $_GET['type']) && wp_verify_nonce($_GET['_wpnonce'], 'skip_next_' . $_GET['item_id']) ) {
            $item_id = intval($_GET['item_id']);
            if ($_GET['type'] === 'vaccine' || $_GET['type'] === 'parasite') $wpdb->update($wpdb->prefix . 'petling_vaccines', ['next_vaccine_date' => ''], ['id' => $item_id]);
            else $wpdb->update($wpdb->prefix . 'petling_vet_notes', ['next_exam_date' => ''], ['id' => $item_id]);
            $redirect = remove_query_arg(['action', 'item_id', 'type', '_wpnonce', 'auto_ics']);
            if (isset($_GET['open_modal'])) $redirect = add_query_arg('open_modal', sanitize_text_field($_GET['open_modal']), $redirect);
            wp_safe_redirect($redirect); exit;
        }
        if ( $_GET['action'] === 'del_vac' && isset($_GET['vac_id']) && wp_verify_nonce($_GET['_wpnonce'], 'del_vac_' . $_GET['vac_id']) ) {
            $wpdb->delete($wpdb->prefix . 'petling_vaccines', ['id' => intval($_GET['vac_id'])]);
            wp_safe_redirect(remove_query_arg(['action', 'vac_id', '_wpnonce', 'auto_ics'])); exit;
        }
        if ( ($_GET['action'] === 'del_note' && isset($_GET['note_id']) && wp_verify_nonce($_GET['_wpnonce'], 'del_note_' . $_GET['note_id'])) ||
             ($_GET['action'] === 'del_weight' && isset($_GET['weight_id']) && wp_verify_nonce($_GET['_wpnonce'], 'del_weight_' . $_GET['weight_id'])) ) {
            $id_to_del = isset($_GET['note_id']) ? intval($_GET['note_id']) : intval($_GET['weight_id']);
            $wpdb->delete($wpdb->prefix . 'petling_vet_notes', ['id' => $id_to_del]);
            wp_safe_redirect(remove_query_arg(['action', 'note_id', 'weight_id', '_wpnonce', 'auto_ics'])); exit;
        }
    }
}

function petling_crm_render_medical_history( $pet ) {
    $pet_id = $pet['id'] ?? '';
    $user_vets = get_user_meta( get_current_user_id(), 'petling_vets', true );
    if ( ! is_array($user_vets) ) $user_vets = [];

    $data = petling_crm_build_timeline_data( $pet_id, false );
    $age_str = petling_crm_format_pet_age( $pet['birthday'] ?? '' );
    $neutered_text = (isset($pet['neutered']) && $pet['neutered'] === 'yes') ? (!empty($pet['neutered_date']) ? date('d/m/Y', strtotime($pet['neutered_date'])) : 'Ναι (Άγνωστη Ημ/νία)') : '-';

    $vp           = petling_crm_get_or_create_vet_pass( $pet_id );
    $vet_pass_url = $vp['url'];
    $vet_code_fmt = $vp['formatted_code'];
    $qr_code_url  = 'https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=' . urlencode( $vet_pass_url );

    echo '<a href="' . esc_url( remove_query_arg(['view', 'pet_id', 'saved', 'auto_ics']) ) . '" class="no-loader" style="display:inline-block; margin-bottom:20px; font-weight:bold; color:#8B6139; text-decoration:none;">&larr; Πίσω στα Κατοικίδιά μου</a>';
    if (isset($_GET['auto_ics'])) echo '<iframe src="'.esc_url(urldecode($_GET['auto_ics'])).'" style="display:none;"></iframe>';
    ?>
    <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:20px; padding-bottom:12px; border-bottom:2px solid #e2d4c0;">
            <h2 style="margin:0; color:#43282F; font-size:24px; display:flex; align-items:center; gap:8px;">
                <?php echo ($pet['type'] === 'dog' ? '🐶' : '🐱') . ' ' . esc_html($pet['name']); ?>
                <?php if ($age_str) : ?><span style="font-size:15px; font-weight:normal; color:#777;">(<?php echo esc_html($age_str); ?>)</span><?php endif; ?>
            </h2>
            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                <?php if (!empty($pet['drive_folder'])) : ?>
                    <a href="<?php echo esc_url($pet['drive_folder']); ?>" target="_blank" rel="noopener noreferrer" class="no-loader" style="background:#43282F; color:#fff; padding:6px 14px; border-radius:20px; font-size:13px; font-weight:bold; text-decoration:none; display:inline-flex; align-items:center; gap:5px;">
                        📁 Φάκελος Εξετάσεων ↗
                    </a>
                <?php endif; ?>
                <?php if (!empty($pet['weight'])) : ?>
                    <span style="background:#fdfaf5; border:1px solid #e2d4c0; color:#43282F; padding:5px 12px; border-radius:20px; font-size:13px; font-weight:bold;">⚖️ <?php echo esc_html($pet['weight']); ?> kg</span>
                <?php endif; ?>
            </div>
        </div>

    <div class="petling-loader-overlay" id="petling-global-loader" style="display:none;"><div class="petling-spinner"></div></div>
    <div class="petling-toast-notification" id="petling-toast" style="display:none;">✅ Η αλλαγή αποθηκεύτηκε!</div>

    <?php if (!empty($data['upcoming_actions'])) : ?>
        <div class="petling-dashboard-card">
            <div class="dashboard-header">📋 Πρέπει να γίνουν:<div style="font-size:12px; font-weight:normal; color:#777; margin-top:4px;">Εδώ εμφανίζονται αυτόματα οι επερχόμενες ενέργειες των επόμενων 30 ημερών καθώς και όσες εκκρεμούν.</div></div>
            <div class="dashboard-list">
                <?php foreach ($data['upcoming_actions'] as $act) :
                    $skip_url = wp_nonce_url( add_query_arg(['action' => 'skip_next', 'item_id' => $act['id'], 'type' => $act['type']]), 'skip_next_' . $act['id'] );
                    $done_modal = ($act['type'] === 'vaccine' || $act['type'] === 'parasite') ? 'modal-vaccine' : ($act['type'] === 'blood' ? 'modal-blood' : ($act['type'] === 'meds' ? 'modal-meds' : ($act['type'] === 'surgery' ? 'modal-surgery' : 'modal-note')));
                ?>
                    <div class="dashboard-item">
                        <div class="dashboard-item-info"><div class="dashboard-item-dot <?php echo esc_attr($act['status']); ?>"></div><div class="dashboard-item-title"><?php echo esc_html($act['msg']); ?></div></div>
                        <div class="dashboard-item-actions">
                            <a href="<?php echo esc_url(add_query_arg('open_modal', $done_modal, $skip_url)); ?>" class="dash-action-btn done">✔️ Έγινε</a>
                            <button type="button" class="dash-action-btn edit" onclick="jQuery('.timeline-item[data-id=\'<?php echo esc_attr($act['id']); ?>\'] .edit-timeline-btn').click();">📅 Αλλαγή</button>
                            <a href="<?php echo esc_url($skip_url); ?>" class="dash-action-btn skip" onclick="return confirm('Να σβηστεί η υπενθύμιση;');">✖️</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- VET PASS -->
    <details id="vet-pass-block" class="petling-accordion" style="background: linear-gradient(135deg, #43282F 0%, #2a191d 100%); border-radius: 12px; padding: 15px 20px; margin-bottom: 30px; color: #fff; box-shadow: 0 5px 15px rgba(67, 40, 47, 0.2);">
        <summary style="font-size: 18px; font-weight: bold; cursor: pointer; outline: none; padding: 5px 0 10px 0; border-bottom: 1px solid rgba(255,255,255,0.1);">🐾 Εμφάνιση ψηφιακού Vet Pass</summary>
        <p style="margin:10px 0 0 0; font-size:12.5px; color:rgba(255,255,255,0.82); line-height:1.45;">
            Μοιραστείτε το ιστορικό με τον κτηνίατρο (ισχύς 24 ώρες): σκανάροντας το QR, δίνοντας τον 6ψήφιο κωδικό στο <strong style="color:#C7B297;">petling.gr/vet</strong> ή στέλνοντας τον σύνδεσμο.
        </p>

        <div class="qr-flex-container" style="margin-top: 15px; display: flex; align-items: center; justify-content: space-between; gap: 15px;">
            <div style="flex: 1; text-align: left;">
                <h3 style="margin: 0; color: #fff; font-size: 20px;"><?php echo ($pet['type'] === 'dog' ? '🐶' : '🐱') . ' ' . esc_html($pet['name']); ?> <?php if ($age_str) echo '<span style="font-size:15px; color:#e0e0e0; font-weight:normal;">('.$age_str.')</span>'; ?></h3>
                <p style="margin: 5px 0 0 0; color: #5b9a68; font-size: 13px; font-weight: bold;">Στειρωμένο: <span style="color:#eef7ee; font-weight:normal;"><?php echo $neutered_text; ?></span></p>
                <?php if(!empty($pet['microchip'])): ?>
                    <div style="margin-top: 10px; background: rgba(255,255,255,0.1); padding: 6px 10px; border-radius: 6px; display: inline-block;">
                        <span style="color: #C7B297; font-size: 10px; display:block;">MICROCHIP</span>
                        <span style="color: #fff; font-weight:bold; font-size: 13px;"><?php echo esc_html($pet['microchip']); ?></span>
                    </div>
                <?php endif; ?>
            </div>
            <div style="background: #fff; padding: 6px; border-radius: 8px; flex-shrink: 0;">
                <img src="<?php echo esc_url($qr_code_url); ?>" alt="Vet Pass QR Code" style="width: 85px; height: 85px; display: block;">
            </div>
        </div>

        <div style="margin-top: 15px; padding-top: 12px; border-top: 1px solid rgba(255,255,255,0.15); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
            <div style="background: rgba(255,255,255,0.1); padding: 7px 12px; border-radius: 8px; display: inline-flex; align-items: center; gap: 8px;">
                <span style="font-size: 11.5px; color: rgba(255,255,255,0.75);">petling.gr/vet:</span>
                <strong style="font-size: 16px; letter-spacing: 1.5px; color: #C7B297; font-family: monospace;"><?php echo esc_html( $vet_code_fmt ); ?></strong>
            </div>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <button type="button" class="petling-copy-vetpass" data-url="<?php echo esc_attr( $vet_pass_url ); ?>" style="background: rgba(255,255,255,0.15); color: #fff; border: 1px solid rgba(255,255,255,0.25); padding: 7px 12px; border-radius: 8px; font-size: 12.5px; font-weight: bold; cursor: pointer;">📋 Αντιγραφή</button>
                <button type="button" class="petling-share-vetpass" data-url="<?php echo esc_attr( $vet_pass_url ); ?>" data-name="<?php echo esc_attr( $pet['name'] ); ?>" data-code="<?php echo esc_attr( $vet_code_fmt ); ?>" style="background: #C7B297; color: #2b1a1f; border: none; padding: 7px 12px; border-radius: 8px; font-size: 12.5px; font-weight: bold; cursor: pointer;">📤 Αποστολή</button>
            </div>
        </div>
    </details>

    <!-- ΟΙ ΚΤΗΝΙΑΤΡΟΙ ΜΟΥ -->
    <details class="petling-accordion petling-crm-form">
        <summary>👨‍⚕️ Οι Κτηνίατροί μου (Επικοινωνία)</summary>
        <div class="accordion-content">
            <p style="font-size: 13px; color: #666; margin-bottom: 15px;">Προσθέστε έως 5 κτηνιάτρους. Το τηλέφωνό τους θα ενσωματώνεται αυτόματα στις υπενθυμίσεις ραντεβού στο ημερολόγιό σας!</p>
            <form method="post" action="">
                <?php wp_nonce_field('petling_vets_nonce', 'vets_nonce'); ?>
                <input type="hidden" name="petling_save_vets" value="1">
                <div id="vets-repeater-container">
                    <?php foreach ($user_vets as $v_idx => $v) : ?>
                        <div class="vet-block">
                            <div class="vet-view-mode" style="background: #fdfaf5; border: 1px solid #e2d4c0; padding: 15px; border-radius: 8px; margin-bottom: 15px;">
                                <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #e2d4c0; padding-bottom:10px; margin-bottom:10px;">
                                    <h4 style="margin:0; font-size:16px; color:#43282F;"><?php echo esc_html($v['name']); ?></h4>
                                    <div style="display:flex; gap:10px; align-items:center;">
                                        <button type="button" class="edit-vet-btn" style="background:none; border:none; font-size:16px; cursor:pointer; padding:0;" title="Επεξεργασία">✏️</button>
                                        <button type="button" class="remove-vet-button instant-del-vet" style="background:none; border:none; font-size:16px; cursor:pointer; padding:0;" title="Διαγραφή">🗑️</button>
                                    </div>
                                </div>
                                <?php if(!empty($v['email'])): ?><p style="margin:5px 0; font-size:14px;">📧 <a href="mailto:<?php echo esc_attr($v['email']); ?>" style="color:#333; text-decoration:none;"><?php echo esc_html($v['email']); ?></a></p><?php endif; ?>
                                <?php if(!empty($v['address'])): ?><p style="margin:5px 0; font-size:14px;">🗺️ <a href="https://maps.google.com/?q=<?php echo urlencode($v['address']); ?>" target="_blank" style="color:#333; text-decoration:underline;"><?php echo esc_html($v['address']); ?></a></p><?php endif; ?>
                                <div style="margin-top:10px; padding-top:10px; border-top:1px dashed #e2d4c0;">
                                    <?php if(!empty($v['phone'])): ?><p style="margin:5px 0; font-size:14px;">☎️ <strong><a href="tel:<?php echo esc_attr(str_replace(' ', '', $v['phone'])); ?>" style="color:#333; text-decoration:none;"><?php echo esc_html($v['phone']); ?></a></strong></p><?php endif; ?>
                                    <?php if(!empty($v['sos'])): ?><p style="margin:5px 0; font-size:14px; color:#d63638;">🚨 <strong>SOS 1:</strong> <a href="tel:<?php echo esc_attr(str_replace(' ', '', $v['sos'])); ?>" style="color:#d63638; text-decoration:none;"><strong><?php echo esc_html($v['sos']); ?></strong></a></p><?php endif; ?>
                                    <?php if(!empty($v['sos2'])): ?><p style="margin:5px 0; font-size:14px; color:#d63638;">🚨 <strong>SOS 2:</strong> <a href="tel:<?php echo esc_attr(str_replace(' ', '', $v['sos2'])); ?>" style="color:#d63638; text-decoration:none;"><strong><?php echo esc_html($v['sos2']); ?></strong></a></p><?php endif; ?>
                                </div>
                            </div>
                            <div class="vet-edit-mode" style="background: #fcfcfc; border: 1px dashed #C7B297; padding: 15px; border-radius: 8px; margin-bottom: 15px; display:none;">
                                <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #e2d4c0; padding-bottom:10px; margin-bottom:15px;">
                                    <h4 style="margin:0; font-size:16px; color:#43282F;">Επεξεργασία Ιατρείου</h4>
                                    <button type="button" class="remove-vet-button" style="background:none; border:none; font-size:16px; cursor:pointer; padding:0;" title="Διαγραφή">🗑️</button>
                                </div>
                                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-bottom: 15px;">
                                    <div><label>Όνομα / Επωνυμία *</label><input type="text" name="vet_name[<?php echo $v_idx; ?>]" value="<?php echo esc_attr($v['name']); ?>" required></div>
                                    <div><label>Email</label><input type="email" name="vet_email[<?php echo $v_idx; ?>]" value="<?php echo esc_attr($v['email'] ?? ''); ?>"></div>
                                    <div><label>Διεύθυνση / Google Maps</label><input type="text" name="vet_address[<?php echo $v_idx; ?>]" value="<?php echo esc_attr($v['address']); ?>"></div>
                                </div>
                                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;">
                                    <div><label>Τηλέφωνο ιατρείου *</label><input type="tel" pattern="[0-9\s\+]*" name="vet_phone[<?php echo $v_idx; ?>]" value="<?php echo esc_attr($v['phone']); ?>" required></div>
                                    <div><label>Κινητό SOS 1 (Προαιρετικό)</label><input type="tel" pattern="[0-9\s\+]*" name="vet_sos[<?php echo $v_idx; ?>]" value="<?php echo esc_attr($v['sos']); ?>"></div>
                                    <div><label>Κινητό SOS 2 (Προαιρετικό)</label><input type="tel" pattern="[0-9\s\+]*" name="vet_sos2[<?php echo $v_idx; ?>]" value="<?php echo esc_attr($v['sos2'] ?? ''); ?>"></div>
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
    petling_crm_render_medical_modals( $pet_id, $pet['type'], $user_vets, false );
}
<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// ΣΕΛΙΔΑ ΕΙΣΟΔΟΥ ΚΤΗΝΙΑΤΡΟΥ: petling.gr/vet
add_action( 'template_redirect', 'petling_vet_pass_code_portal', 5 );
function petling_vet_pass_code_portal() {
    $req_path = trim( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );
    if ( $req_path !== 'vet' ) return;

    $error = '';
    if ( $_SERVER['REQUEST_METHOD'] === 'POST' && isset( $_POST['vet_pass_code'] ) ) {
        $raw_code = preg_replace( '/\D/', '', $_POST['vet_pass_code'] );
        if ( strlen( $raw_code ) === 6 ) {
            $target_url = get_transient( 'petling_vp_code_' . $raw_code );
            if ( $target_url ) {
                wp_redirect( $target_url );
                exit;
            }
        }
        $error = 'Ο κωδικός δεν βρέθηκε ή έχει λήξει (ισχύει για 24 ώρες). Ζητήστε νέο κωδικό από τον κηδεμόνα.';
    }

    $logo_img  = wp_get_attachment_image_src( get_theme_mod( 'custom_logo' ), 'full' );
    $logo_html = $logo_img ? '<img src="' . esc_url( $logo_img[0] ) . '" alt="Petling Logo" style="max-height:55px; margin-bottom:8px;">' : '<h1 style="margin:0; font-size:26px; color:#F3F0DF;">Petling</h1>';
    status_header( 200 );
    ?>
    <!DOCTYPE html>
    <html lang="el">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Είσοδος Κτηνιάτρου | Petling Vet Pass</title>
        <style>
            body { background:#f3f4f6; font-family:-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; margin:0; color:#333; min-height:100vh; display:flex; flex-direction:column; }
            .vp-header { background:#43282F; color:#fff; padding:25px 20px 18px; text-align:center; border-bottom:5px solid #C7B297; }
            .vp-header p { margin:5px 0 0; color:#C7B297; font-size:14px; text-transform:uppercase; letter-spacing:1px; }
            .vp-box { background:#fff; max-width:420px; width:90%; margin:40px auto; padding:30px 25px; border-radius:14px; box-shadow:0 8px 25px rgba(0,0,0,0.06); text-align:center; box-sizing:border-box; }
            .vp-box h2 { margin:0 0 8px; color:#43282F; font-size:20px; }
            .vp-box p { margin:0 0 22px; color:#666; font-size:14px; line-height:1.45; }
            .vp-input { width:100%; box-sizing:border-box; padding:14px; font-size:24px; text-align:center; letter-spacing:4px; font-family:monospace; font-weight:bold; border:2px solid #e2d4c0; border-radius:10px; color:#43282F; margin-bottom:15px; outline:none; }
            .vp-input:focus { border-color:#43282F; }
            .vp-btn { width:100%; padding:14px; background:#43282F; color:#fff; border:none; border-radius:10px; font-size:16px; font-weight:bold; cursor:pointer; }
            .vp-btn:hover { background:#2a191d; }
            .vp-err { background:#fbe9e7; color:#b71c1c; border:1px solid #f5c6cb; padding:10px 12px; border-radius:8px; font-size:13px; margin-bottom:15px; }
        </style>
    </head>
    <body>
        <div class="vp-header"><?php echo $logo_html; ?><p>Ψηφιακο Vet Pass</p></div>
        <div class="vp-box">
            <h2>👨‍⚕️ Είσοδος Κτηνιάτρου</h2>
            <p>Εισάγετε τον 6ψήφιο κωδικό που σας έδωσε ο κηδεμόνας για να ανοίξετε το ιατρικό ιστορικό.</p>
            <?php if ( $error ) : ?><div class="vp-err"><?php echo esc_html( $error ); ?></div><?php endif; ?>
            <form method="post" action="">
                <input type="text" name="vet_pass_code" class="vp-input" placeholder="000-000" maxlength="7" inputmode="numeric" autocomplete="off" required autofocus>
                <button type="submit" class="vp-btn">Άνοιγμα Ιστορικού &rarr;</button>
            </form>
        </div>
    </body>
    </html>
    <?php
    exit;
}

add_action( 'template_redirect', 'petling_vet_pass_public_interceptor' );
function petling_vet_pass_public_interceptor() {
    if ( strpos( $_SERVER['REQUEST_URI'], '/vet-pass/' ) === false ) return;

    $pet_id = sanitize_text_field( $_GET['pet'] ?? '' );
    $time_t = intval( $_GET['t'] ?? 0 );
    $token  = sanitize_text_field( $_GET['token'] ?? '' );

    if ( time() - $time_t > 86400 ) wp_die( 'Ο σύνδεσμος Vet Pass έχει λήξει (ισχύει για 24 ώρες). Παρακαλώ ζητήστε από τον κηδεμόνα να δημιουργήσει νέο QR Code.', 'Petling Vet Pass' );
    if ( empty($pet_id) || empty($token) || $token !== md5($pet_id . $time_t . wp_salt()) ) wp_die( 'Άκυρος σύνδεσμος. Παρακαλώ σκανάρετε ξανά το QR Code.', 'Petling Vet Pass' );

    global $wpdb;
    $parasite_options = petling_crm_get_parasite_options();

    // Εύρεση κατοικιδίου & ιδιοκτήτη
    $results = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = 'petling_pets' AND meta_value LIKE %s", '%' . $wpdb->esc_like($pet_id) . '%' ) );
    $current_pet = null; $pet_owner_id = 0;
    if ($results) {
        foreach ($results as $row) {
            $pets_array = maybe_unserialize($row->meta_value);
            if (is_array($pets_array)) {
                foreach ($pets_array as $p) { if (isset($p['id']) && $p['id'] === $pet_id) { $current_pet = $p; $pet_owner_id = $row->user_id; break 2; } }
            }
        }
    }
    if ( ! $current_pet ) wp_die( 'Το κατοικίδιο δεν βρέθηκε.', 'Petling Vet Pass' );

    // POST ACTIONS
    if ( $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['vet_action']) ) {
        $act = $_POST['vet_action'];
        $edit_id = intval($_POST['edit_id'] ?? 0);
        $incident_date = !empty($_POST['incident_date']) ? sanitize_text_field($_POST['incident_date']) . ' ' . date('H:i:s', current_time('timestamp')) : current_time('mysql');

        if ( $act === 'log_weight' ) {
            $w = sanitize_text_field($_POST['weight']);
            if ($edit_id > 0) $wpdb->update($wpdb->prefix . 'petling_vet_notes', ['weight' => $w, 'created_at' => $incident_date], ['id' => $edit_id]);
            else $wpdb->insert($wpdb->prefix . 'petling_vet_notes', ['pet_unique_id' => $pet_id, 'weight' => $w, 'vet_comment' => 'Τακτική Ζύγιση (Ιατρός)', 'status' => 'verified', 'created_by' => 'vet', 'created_at' => $incident_date], ['%s','%f','%s','%s','%s','%s']);
            $p_arr = get_user_meta($pet_owner_id, 'petling_pets', true);
            if (is_array($p_arr)) { foreach ($p_arr as &$pi) { if ($pi['id'] === $pet_id) { $pi['weight'] = $w; break; } } update_user_meta($pet_owner_id, 'petling_pets', $p_arr); }
        } elseif ( $act === 'add_vaccine' ) {
            $v_name = sanitize_text_field($_POST['vaccine_name']); $next = sanitize_text_field($_POST['next_vaccine_date']); $vet = sanitize_text_field($_POST['vet_name'] ?? '');
            if ($edit_id > 0) $wpdb->update($wpdb->prefix . 'petling_vaccines', ['vaccine_name' => $v_name, 'next_vaccine_date' => $next, 'vet_name' => $vet], ['id' => $edit_id]);
            else {
                if (in_array($v_name, $parasite_options)) $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}petling_vaccines WHERE pet_unique_id = %s AND vaccine_name = %s", $pet_id, $v_name));
                $wpdb->insert($wpdb->prefix . 'petling_vaccines', ['pet_unique_id' => $pet_id, 'vaccine_name' => $v_name, 'date_administered' => date('Y-m-d'), 'next_vaccine_date' => $next, 'vet_name' => $vet, 'status' => 'verified', 'created_by' => 'vet'], ['%s','%s','%s','%s','%s','%s','%s']);
            }
        } else {
            $next = sanitize_text_field($_POST['next_exam_date'] ?? ''); $next_time = sanitize_text_field($_POST['next_exam_time'] ?? '');
            $vet = sanitize_text_field($_POST['vet_name'] ?? ''); $comment = '';
            if ( $act === 'add_condition' ) {
                $nr = sanitize_text_field($_POST['next_exam_reason'] ?? '');
                $m_name = sanitize_text_field($_POST['med_name'] ?? ''); $m_end = sanitize_text_field($_POST['med_end_date'] ?? ''); $m_dos = sanitize_textarea_field($_POST['med_dosage'] ?? '');
                $comment = "[CONDITION]\n**Πάθηση:** " . sanitize_text_field($_POST['condition_name'] ?? '') . "\n**Κατάσταση:** " . sanitize_text_field($_POST['condition_status'] ?? 'Ενεργή / Υπό παρακολούθηση');
                if ($nr) $comment .= "\n**Επόμενο Βήμα:** " . $nr;
                if ($m_name) $comment .= "\n**Φάρμακο:** " . $m_name;
                if ($m_end) $comment .= "\n**Λήξη Αγωγής:** " . date('d/m/Y', strtotime($m_end));
                if ($m_dos) $comment .= "\n**Χορήγηση:**\n" . $m_dos;
                $v_com = sanitize_textarea_field($_POST['vet_comment'] ?? '');
                if ($v_com) $comment .= "\n**Σχόλια:**\n" . $v_com;
            } elseif ( $act === 'add_surgery' ) {
                $clinic = sanitize_text_field($_POST['clinic_name'] ?? ''); $v2 = sanitize_text_field($_POST['vet_name_2'] ?? ''); $nr = sanitize_text_field($_POST['next_exam_reason'] ?? '');
                if (!empty($clinic)) petling_crm_maybe_add_vet($pet_owner_id, $clinic);
                $comment = "[SURGERY]\n**Επέμβαση:** " . sanitize_text_field($_POST['surgery_name'] ?? '') . ($v2 ? "\n**Χειρουργός Β':** " . $v2 : '') . ($clinic ? "\n**Κλινική:** " . $clinic : '') . ($nr ? "\n**Επόμενο Βήμα:** " . $nr : '');
                if (!empty($_POST['surgery_notes'])) $comment .= "\n**Σχόλια & Αναισθησία:**\n" . sanitize_textarea_field($_POST['surgery_notes']);
                if (!empty($_POST['recovery_notes'])) $comment .= "\n**Οδηγίες Αποκατάστασης:**\n" . sanitize_textarea_field($_POST['recovery_notes']);
            } elseif ( $act === 'add_med' ) {
                $end = sanitize_text_field($_POST['med_end_date'] ?? '');
                $comment = "[MED]\n**Φάρμακο:** " . sanitize_text_field($_POST['med_name']) . "\n**Πάθηση:** " . sanitize_text_field($_POST['med_condition']) . ($end ? "\n**Λήξη Αγωγής:** " . date('d/m/Y', strtotime($end)) : '') . "\n**Χορήγηση:**\n" . sanitize_textarea_field($_POST['med_dosage']);
            } elseif ( $act === 'add_blood' ) {
                $comment = "[BLOOD]";
                if (!empty($_POST['blood_name']) && is_array($_POST['blood_name'])) {
                    foreach ($_POST['blood_name'] as $i => $bn) {
                        $bv = $_POST['blood_value'][$i] ?? ''; $bl = $_POST['blood_limit'][$i] ?? '';
                        if (!empty($bn) && !empty($bv)) $comment .= "\n- **" . sanitize_text_field($bn) . ":** " . sanitize_text_field($bv) . ($bl ? " (Όριο: " . sanitize_text_field($bl) . ")" : '');
                    }
                }
            }
            if ( ! empty( $next_time ) ) $comment .= "\n**Ώρα Ραντεβού:** " . $next_time;

            if ($edit_id > 0) $wpdb->update($wpdb->prefix . 'petling_vet_notes', ['vet_comment' => $comment, 'next_exam_date' => $next, 'vet_name' => $vet, 'created_at' => $incident_date], ['id' => $edit_id]);
            else $wpdb->insert($wpdb->prefix . 'petling_vet_notes', ['pet_unique_id' => $pet_id, 'vet_comment' => $comment, 'next_exam_date' => $next, 'vet_name' => $vet, 'status' => 'verified', 'created_by' => 'vet', 'created_at' => $incident_date], ['%s','%s','%s','%s','%s','%s','%s']);
        }
        wp_redirect( add_query_arg('saved', '1', remove_query_arg('saved', $_SERVER['REQUEST_URI'])) ); exit;
    }

    // GET ACTIONS (SKIP / DELETE)
    if ( isset($_GET['action']) ) {
        if ( $_GET['action'] === 'skip_next' && isset($_GET['item_id'], $_GET['type']) ) {
            $id = intval($_GET['item_id']);
            if ($_GET['type'] === 'vaccine' || $_GET['type'] === 'parasite') $wpdb->update($wpdb->prefix . 'petling_vaccines', ['next_vaccine_date' => ''], ['id' => $id]);
            else $wpdb->update($wpdb->prefix . 'petling_vet_notes', ['next_exam_date' => ''], ['id' => $id]);
            $redirect = remove_query_arg(['action', 'item_id', 'type', 'open_modal', 'saved']);
            if (isset($_GET['open_modal'])) $redirect = add_query_arg('open_modal', sanitize_text_field($_GET['open_modal']), $redirect);
            wp_redirect($redirect); exit;
        }
        if ( $_GET['action'] === 'vet_del_vac' && isset($_GET['vac_id']) ) { $wpdb->delete($wpdb->prefix . 'petling_vaccines', ['id' => intval($_GET['vac_id'])]); wp_redirect(add_query_arg('saved', '1', remove_query_arg(['action', 'vac_id', 'saved']))); exit; }
        if ( $_GET['action'] === 'vet_del_note' && isset($_GET['note_id']) ) { $wpdb->delete($wpdb->prefix . 'petling_vet_notes', ['id' => intval($_GET['note_id'])]); wp_redirect(add_query_arg('saved', '1', remove_query_arg(['action', 'note_id', 'saved']))); exit; }
    }

    // RENDER STANDALONE VIEW
    $user_vets = get_user_meta($pet_owner_id, 'petling_vets', true);
    $data = petling_crm_build_timeline_data($pet_id, true);
    $age_str = petling_crm_format_pet_age($current_pet['birthday'] ?? '');
    $neutered_text = (isset($current_pet['neutered']) && $current_pet['neutered'] === 'yes') ? (!empty($current_pet['neutered_date']) ? date('d/m/Y', strtotime($current_pet['neutered_date'])) : 'Ναι (Άγνωστη Ημ/νία)') : '-';
    $logo_img = wp_get_attachment_image_src(get_theme_mod('custom_logo'), 'full');
    $logo_html = $logo_img ? '<img src="'.esc_url($logo_img[0]).'" alt="Petling Logo" style="max-height:55px; margin-bottom:5px;">' : '<h1 style="margin:0; font-size:26px; color:#F3F0DF;">Petling</h1>';
    ?>
    <!DOCTYPE html>
    <html lang="el">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
        <title>Vet Pass | <?php echo esc_html($current_pet['name']); ?></title>
        <link rel="stylesheet" href="<?php echo esc_url( PETLING_VET_FIELDS_URL . 'css/medical-ui.css?ver=' . PETLING_VET_FIELDS_VER ); ?>">
        <style>
            body { background-color: #f3f4f6; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; color: #333; }
            .header { background: #43282F; color: #fff; padding: 25px 20px 15px; text-align: center; border-bottom: 5px solid #C7B297; }
            .header p { margin: 5px 0 0 0; color: #C7B297; font-size: 15px; text-transform: uppercase; letter-spacing: 1px; }
            .info-bar { background: #eef7ee; color: #333; font-size: 13px; padding: 15px; text-align: center; border-bottom: 1px solid #5b9a68; }
            .container { padding: 15px; max-width: 600px; margin: 0 auto; padding-bottom: 120px; }
            .card { background: #fff; border-radius: 12px; padding: 20px; margin-bottom: 20px; box-shadow: 0 4px 10px rgba(0,0,0,0.05); }
            .info-row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px dashed #eee; }
            .info-row:last-child { border-bottom: none; }
            .info-label { font-weight: bold; color: #666; }
        </style>
        <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    </head>
    <body>
        <div class="petling-toast-notification" id="petling-toast" style="display:none;">✅ Η αλλαγή αποθηκεύτηκε επιτυχώς!</div>
        <div class="header"><?php echo $logo_html; ?><p>Ψηφιακο Vet Pass</p></div>
        <div class="info-bar"><strong>Καλώς ήρθατε!</strong> Μπορείτε να ενημερώσετε το ιστορικό απευθείας από εδώ (Ισχύς 24h).</div>

        <div class="container">
            <div class="card">
                <h3 style="margin:0 0 10px 0; color:#43282F; font-size:20px;">
                    <?php echo ($current_pet['type'] === 'dog' ? '🐶' : '🐱') . ' ' . esc_html($current_pet['name']); ?>
                    <?php if ($age_str) echo '<span style="font-size:15px; color:#666; font-weight:normal; margin-left:5px;">('.$age_str.')</span>'; ?>
                </h3>
                <div class="info-row"><span class="info-label">Στειρωμένο:</span> <span><?php echo $neutered_text; ?></span></div>
                <div class="info-row"><span class="info-label">Φυλή:</span> <span><?php echo esc_html($current_pet['breed'] ?: '-'); ?></span></div>
                <div class="info-row"><span class="info-label">Ημ. Γέννησης:</span> <span><?php echo esc_html($current_pet['birthday'] ? date('d/m/Y', strtotime($current_pet['birthday'])) : '-'); ?></span></div>
                <?php if(!empty($current_pet['microchip'])): ?><div class="info-row"><span class="info-label">Microchip:</span> <span style="font-family:monospace; font-size:14px; font-weight:bold;"><?php echo esc_html($current_pet['microchip']); ?></span></div><?php endif; ?>
                    <?php if(!empty($current_pet['drive_folder'])): ?>
                    <div style="margin-top:15px; padding-top:12px; border-top:1px dashed #eee;">
                        <a href="<?php echo esc_url($current_pet['drive_folder']); ?>" target="_blank" rel="noopener noreferrer" style="display:block; text-align:center; background:#43282F; color:#fff; padding:10px 15px; border-radius:8px; font-size:14px; font-weight:bold; text-decoration:none;">
                            📁 Άνοιγμα Φακέλου Εξετάσεων (Cloud) ↗
                        </a>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (!empty($data['upcoming_actions'])) : ?>
                <div class="petling-dashboard-card">
                    <div class="dashboard-header">📋 Πρέπει να γίνουν:</div>
                    <div class="dashboard-list">
                        <?php foreach ($data['upcoming_actions'] as $act) :
                            $skip_url = add_query_arg(['action' => 'skip_next', 'item_id' => $act['id'], 'type' => $act['type']]);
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

            <?php
            petling_crm_render_timeline_section( $data, true );
            petling_crm_render_medical_modals( $pet_id, $current_pet['type'], $user_vets, true );
            ?>
        </div>
        <script src="<?php echo esc_url( PETLING_VET_FIELDS_URL . 'js/medical-ui.js?ver=' . PETLING_VET_FIELDS_VER ); ?>"></script>
    </body>
    </html>
    <?php
    exit;
}
<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function petling_crm_get_parasite_options() {
    return [
        'Εξωπαράσιτα (Ψύλλοι/Τσιμπούρια/Σκνίπες)',
        'Ενδοπαράσιτα (Σκουλήκια εντέρου/καρδιάς)',
        'Combo (Εσωτερικά & Εξωτερικά)'
    ];
}

function petling_crm_get_vaccine_options( $pet_type ) {
    if ( $pet_type === 'dog' ) {
        return [ 'Παρβοϊός / Μόρβα / Ηπατίτιδα (Core)', 'Λύσσα (Core)', 'Λεπτοσπείρωση (Core)', 'Βήχας Κυνοκομείου (Non-core)', 'Νόσος Lyme (Non-core)', 'Γρίπη Σκύλων (Non-core)', 'Άλλο' ];
    }
    return [ 'Τριπλό: FPV/FHV/FCV (Core)', 'Λύσσα (Core)', 'Λευχαιμία - FeLV (Core)', 'Χλαμυδίαση (Non-core)', 'Ανοσοανεπάρκεια - FIV (Non-core)', 'Άλλο' ];
}

function petling_crm_maybe_add_vet( $user_id, $clinic_name ) {
    $clinic_name = trim( sanitize_text_field( $clinic_name ) );
    if ( empty( $clinic_name ) || ! $user_id ) return;

    $saved_vets = get_user_meta( $user_id, 'petling_vets', true );
    if ( ! is_array( $saved_vets ) ) $saved_vets = [];

    foreach ( $saved_vets as $sv ) {
        if ( ! empty( $sv['name'] ) && mb_strtolower( trim( $sv['name'] ), 'UTF-8' ) === mb_strtolower( $clinic_name, 'UTF-8' ) ) {
            return;
        }
    }

    if ( count( $saved_vets ) < 5 ) {
        $saved_vets[] = [ 'name' => $clinic_name, 'email' => '', 'phone' => '', 'sos' => '', 'sos2' => '', 'address' => '' ];
        update_user_meta( $user_id, 'petling_vets', $saved_vets );
    }
}

add_action( 'template_redirect', 'petling_crm_generate_ics' );
function petling_crm_generate_ics() {
    if ( isset( $_GET['petling_ics'] ) && $_GET['petling_ics'] == '1' ) {
        $title = isset($_GET['title']) ? sanitize_text_field(stripslashes(urldecode($_GET['title']))) : 'Ραντεβού Petling';
        $date  = isset($_GET['date']) ? sanitize_text_field($_GET['date']) : '';
        $desc  = isset($_GET['desc']) ? sanitize_text_field(stripslashes(urldecode($_GET['desc']))) : '';
        $uid   = isset($_GET['uid']) ? sanitize_text_field($_GET['uid']) : uniqid() . '@petling.gr';
        
        if ( empty($date) ) return;
        $start = date('Ymd', strtotime($date));
        $end   = date('Ymd', strtotime($date . ' +1 day'));
        $stamp = date('Ymd\THis\Z');
        
        $ics_content = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Petling CRM//NONSGML v1.0//EN\r\nCALSCALE:GREGORIAN\r\nBEGIN:VEVENT\r\nUID:" . $uid . "\r\nDTSTAMP:" . $stamp . "\r\nDTSTART;VALUE=DATE:" . $start . "\r\nDTEND;VALUE=DATE:" . $end . "\r\nSUMMARY:" . $title . "\r\nDESCRIPTION:" . str_replace("\n", "\\n", $desc) . "\r\nBEGIN:VALARM\r\nACTION:DISPLAY\r\nDESCRIPTION:Υπενθύμιση Petling\r\nTRIGGER:-P1D\r\nEND:VALARM\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="petling-reminder.ics"');
        echo $ics_content;
        exit;
    }
}

function petling_crm_get_ics_link( $title, $date, $pet_id, $record_id, $type, $extra_context = '', $specific_clinic = '' ) {
    if ( empty( $date ) || $date === '0000-00-00' || strtotime($date) <= 0 ) return '';
    $user_id = get_current_user_id();
    $saved_vets = get_user_meta($user_id, 'petling_vets', true);
    $vet_contact_str = '';

    if ( ! empty( $specific_clinic ) ) {
        $vet_contact_str = $specific_clinic;
        if ( is_array( $saved_vets ) ) {
            foreach ( $saved_vets as $sv ) {
                if ( ! empty( $sv['name'] ) && mb_strtolower( trim( $sv['name'] ), 'UTF-8' ) === mb_strtolower( trim( $specific_clinic ), 'UTF-8' ) ) {
                    if ( ! empty( $sv['phone'] ) ) { $vet_contact_str .= ' στο ' . $sv['phone']; }
                    break;
                }
            }
        }
    } elseif ( is_array( $saved_vets ) && ! empty( $saved_vets[0]['name'] ) ) {
        $vet_contact_str = $saved_vets[0]['name'];
        if ( ! empty( $saved_vets[0]['phone'] ) ) { $vet_contact_str .= ' στο ' . $saved_vets[0]['phone']; }
    }
    
    $deep_link = add_query_arg( ['view' => 'medical', 'pet_id' => $pet_id], wc_get_endpoint_url( 'my-pets', '', wc_get_page_permalink( 'myaccount' ) ) );
    
    if ($type === 'meds') {
        $details = "Υπενθύμιση από το Petling:\nΤο κατοικίδιό σας ολοκλήρωσε την αγωγή για: " . $extra_context . ".\nΕπικοινωνήστε με: " . ($vet_contact_str ?: 'τον κτηνίατρό σας') . " για ραντεβού / επανεξέταση.\n\nΕνημέρωση Ιστορικού:\n" . $deep_link;
    } elseif ($type === 'surgery' || $type === 'note') {
        $reason_line = !empty($extra_context) ? "\nΣκοπός ραντεβού: " . $extra_context . "." : "";
        $details = "Υπενθύμιση από το Petling:" . $reason_line . "\nΚλινική / Κτηνίατρος: " . ($vet_contact_str ?: 'ο κτηνίατρός σας') . ".\n\nΕνημέρωση Ιστορικού:\n" . $deep_link;
    } else {
        $details = "Υπενθύμιση από το Petling:\nΚλινική / Κτηνίατρος: " . ($vet_contact_str ?: 'ο κτηνίατρός σας') . ".\n\nΕνημέρωση Ιστορικού:\n" . $deep_link;
    }
    
    $uid = md5( $pet_id . '_' . $type . '_' . $record_id ) . '@petling.gr';
    return add_query_arg( [ 'petling_ics' => '1', 'title' => urlencode($title), 'date' => $date, 'desc' => urlencode($details), 'uid' => $uid ], site_url() );
}

function petling_crm_build_timeline_data( $pet_id, $is_vet_pass = false ) {
    global $wpdb;
    $parasite_options = petling_crm_get_parasite_options();
    $all_records = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}petling_vaccines WHERE pet_unique_id = %s ORDER BY date_administered DESC", $pet_id ) );
    $vet_notes   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}petling_vet_notes WHERE pet_unique_id = %s ORDER BY created_at DESC", $pet_id ) );

    $timeline = []; $upcoming_actions = []; $chart_labels = []; $chart_data = []; $weights_for_chart = [];
    $today_obj = new DateTime('today', wp_timezone());

    foreach ($all_records as $rec) {
        $is_parasite = in_array($rec->vaccine_name, $parasite_options);
        $type = $is_parasite ? 'parasite' : 'vaccine';
        $timeline[] = [
            'type' => $type, 'icon' => ($is_parasite ? '🪱' : '💉'), 'date' => $rec->date_administered, 'title' => $rec->vaccine_name,
            'desc' => $rec->vet_name ? 'Σκεύασμα/Κτηνίατρος: ' . $rec->vet_name : '',
            'next' => $rec->next_vaccine_date, 'next_reason' => '', 'id' => $rec->id, 'delete_action' => 'del_vac',
            'raw_comment' => '', 'raw_vet' => $rec->vet_name, 'raw_weight' => ''
        ];
        if (!empty($rec->next_vaccine_date) && $rec->next_vaccine_date !== '0000-00-00') {
            $next_obj = new DateTime($rec->next_vaccine_date, wp_timezone());
            $diff = $today_obj->diff($next_obj)->days; $invert = $today_obj->diff($next_obj)->invert;
            if ($invert && $diff <= 180) { $upcoming_actions[] = ['status' => 'red', 'msg' => 'Έληξε: ' . $rec->vaccine_name, 'type' => $type, 'id' => $rec->id]; }
            elseif (!$invert && $diff <= 30) { $upcoming_actions[] = ['status' => 'orange', 'msg' => 'Σε '.$diff.' μέρες: ' . $rec->vaccine_name, 'type' => $type, 'id' => $rec->id]; }
        }
    }

    foreach ($vet_notes as $note) {
        if (!empty($note->weight)) {
            $timeline[] = [
                'type' => 'weight', 'icon' => '⚖️', 'date' => $note->created_at, 'title' => 'Ζύγιση: ' . $note->weight . ' kg',
                'desc' => '', 'next' => '', 'next_reason' => '', 'id' => $note->id, 'delete_action' => $is_vet_pass ? 'del_note' : 'del_weight',
                'raw_comment' => '', 'raw_vet' => '', 'raw_weight' => $note->weight
            ];
            $weights_for_chart[] = ['date' => $note->created_at, 'weight' => $note->weight];
        } else {
            $note_type = 'note'; $title = 'Πάθηση / Επίσκεψη'; $next_reason_extracted = '';
            if (strpos($note->vet_comment, '[BLOOD]') !== false) {
                $note_type = 'blood'; $title = 'Αιματολογικές / Εξετάσεις';
                $html_desc = preg_replace('/\*\*(.*?)\*\*/', '<strong>$1</strong>', str_replace('[BLOOD]', '', $note->vet_comment));
                $timeline[] = [ 'type' => 'blood', 'icon' => '🩸', 'date' => $note->created_at, 'title' => $title, 'desc' => nl2br(trim($html_desc)) . ($note->vet_name ? '<br><small style="color:#888; display:inline-block; margin-top:5px;">Κτηνίατρος: ' . esc_html($note->vet_name) . '</small>' : ''), 'next' => $note->next_exam_date, 'next_reason' => '', 'id' => $note->id, 'delete_action' => 'del_note', 'raw_comment' => $note->vet_comment, 'raw_vet' => $note->vet_name, 'raw_weight' => '' ];
            } elseif (strpos($note->vet_comment, '[MED]') !== false) {
                $note_type = 'meds'; $title = 'Φαρμακευτική Αγωγή';
                $desc = str_replace('[MED]', '', $note->vet_comment);
                $html_desc = preg_replace_callback('/\*\*Λήξη Αγωγής:\*\* ([\d-]+)/', function($m) { return '**Λήξη Αγωγής:** ' . date('d/m/Y', strtotime($m[1])); }, $desc);
                $html_desc = preg_replace('/\*\*(.*?)\*\*/', '<strong>$1</strong>', $html_desc);
                $timeline[] = [ 'type' => 'meds', 'icon' => '💊', 'date' => $note->created_at, 'title' => $title, 'desc' => nl2br(trim($html_desc)) . ($note->vet_name ? '<br><small style="color:#888; display:inline-block; margin-top:5px;">Κτηνίατρος: ' . esc_html($note->vet_name) . '</small>' : ''), 'next' => $note->next_exam_date, 'next_reason' => '', 'id' => $note->id, 'delete_action' => 'del_note', 'raw_comment' => $note->vet_comment, 'raw_vet' => $note->vet_name, 'raw_weight' => '' ];
            } elseif (strpos($note->vet_comment, '[SURGERY]') !== false) {
                $note_type = 'surgery';
                $desc = str_replace('[SURGERY]', '', $note->vet_comment);
                if (preg_match('/\*\*Επέμβαση:\*\*\s*(.+)/u', $desc, $m)) { $title = trim($m[1]); $desc = preg_replace('/\*\*Επέμβαση:\*\*\s*.+\R?/u', '', $desc, 1); }
                if (preg_match('/\*\*Επόμενο Βήμα:\*\*\s*(.+)/u', $desc, $m)) { $next_reason_extracted = trim($m[1]); $desc = preg_replace('/\*\*Επόμενο Βήμα:\*\*\s*.+\R?/u', '', $desc, 1); }
                $html_desc = preg_replace('/\*\*(.*?)\*\*/', '<strong>$1</strong>', $desc);
                $timeline[] = [ 'type' => 'surgery', 'icon' => '🏥', 'date' => $note->created_at, 'title' => $title, 'desc' => nl2br(trim($html_desc)) . ($note->vet_name ? '<br><small style="color:#888; display:inline-block; margin-top:5px;">Χειρουργός: ' . esc_html($note->vet_name) . '</small>' : ''), 'next' => $note->next_exam_date, 'next_reason' => $next_reason_extracted, 'id' => $note->id, 'delete_action' => 'del_note', 'raw_comment' => $note->vet_comment, 'raw_vet' => $note->vet_name, 'raw_weight' => '' ];
            } elseif (strpos($note->vet_comment, '[CONDITION]') !== false) {
                $note_type = 'note';
                $desc = str_replace('[CONDITION]', '', $note->vet_comment);
                if (preg_match('/\*\*Πάθηση:\*\*\s*(.+)/u', $desc, $m)) { $title = trim($m[1]); $desc = preg_replace('/\*\*Πάθηση:\*\*\s*.+\R?/u', '', $desc, 1); }
                if (preg_match('/\*\*Επόμενο Βήμα:\*\*\s*(.+)/u', $desc, $m)) { $next_reason_extracted = trim($m[1]); $desc = preg_replace('/\*\*Επόμενο Βήμα:\*\*\s*.+\R?/u', '', $desc, 1); }
                $badge_html = '';
                if (preg_match('/\*\*Κατάσταση:\*\*\s*(.+)/u', $desc, $m)) {
                    $st = trim($m[1]);
                    $is_done = (mb_strpos($st, 'Ολοκληρώθηκε') !== false);
                    $badge_html = '<span style="display:inline-block; font-size:11px; font-weight:bold; padding:2px 8px; border-radius:12px; background:'.($is_done ? '#e6f4ea' : '#fff5e6').'; color:'.($is_done ? '#2e663a' : '#b47400').'; margin-bottom:6px;">'.esc_html($st).'</span><br>';
                    $desc = preg_replace('/\*\*Κατάσταση:\*\*\s*.+\R?/u', '', $desc, 1);
                }
                $desc = preg_replace('/\*\*Σχόλια:\*\*\R?/u', '', $desc, 1);
                $html_desc = preg_replace('/\*\*(.*?)\*\*/', '<strong>$1</strong>', $desc);
                $timeline[] = [ 'type' => 'note', 'icon' => '🩺', 'date' => $note->created_at, 'title' => $title, 'desc' => $badge_html . nl2br(trim($html_desc)) . ($note->vet_name ? '<br><small style="color:#888; display:inline-block; margin-top:5px;">Κτηνίατρος: ' . esc_html($note->vet_name) . '</small>' : ''), 'next' => $note->next_exam_date, 'next_reason' => $next_reason_extracted, 'id' => $note->id, 'delete_action' => 'del_note', 'raw_comment' => $note->vet_comment, 'raw_vet' => $note->vet_name, 'raw_weight' => '' ];
            } else {
                $timeline[] = [ 'type' => 'note', 'icon' => '🩺', 'date' => $note->created_at, 'title' => 'Πάθηση / Επίσκεψη', 'desc' => nl2br(esc_html($note->vet_comment)) . ($note->vet_name ? '<br><small style="color:#888;">Κτηνίατρος: ' . esc_html($note->vet_name) . '</small>' : ''), 'next' => $note->next_exam_date, 'next_reason' => '', 'id' => $note->id, 'delete_action' => 'del_note', 'raw_comment' => $note->vet_comment, 'raw_vet' => $note->vet_name, 'raw_weight' => '' ];
            }

            if (!empty($note->next_exam_date) && $note->next_exam_date !== '0000-00-00') {
                $next_obj = new DateTime($note->next_exam_date, wp_timezone());
                $diff = $today_obj->diff($next_obj)->days; $invert = $today_obj->diff($next_obj)->invert;
                $label_prefix = ($note_type === 'surgery') ? '🏥 ' : (($note_type === 'note') ? '🩺 ' : '');
                $action_label = !empty($next_reason_extracted) ? ($label_prefix . $next_reason_extracted) : ($label_prefix . 'Επανεξέταση');
                if ($invert && $diff <= 180) { $upcoming_actions[] = ['status' => 'red', 'msg' => $action_label . ' (έληξε!)', 'type' => $note_type, 'id' => $note->id]; }
                elseif (!$invert && $diff <= 30) { $upcoming_actions[] = ['status' => 'orange', 'msg' => $action_label . ' σε '.$diff.' μέρες', 'type' => $note_type, 'id' => $note->id]; }
            }
        }
    }

    usort($timeline, function($a, $b) { return strtotime($b['date']) - strtotime($a['date']); });
    usort($weights_for_chart, function($a, $b) { return strtotime($a['date']) - strtotime($b['date']); });
    foreach ($weights_for_chart as $w) { $chart_labels[] = date('d/m/y', strtotime($w['date'])); $chart_data[] = $w['weight']; }

    return compact('timeline', 'upcoming_actions', 'chart_labels', 'chart_data');
}

function petling_crm_format_pet_age( $birthday ) {
    if ( empty( $birthday ) ) return '';
    try {
        $today = new DateTime('today', wp_timezone());
        $diff = (new DateTime($birthday))->diff($today);
        if ( $diff->y > 0 ) return $diff->y . ' ετών';
        if ( $diff->m > 0 ) return $diff->m . ' μηνών';
        return 'Νεογέννητο';
    } catch (Exception $e) { return ''; }
}

function petling_crm_render_timeline_section( $data, $is_vet_pass = false ) {
    $today_date_str = date('Y-m-d');
    $timeline = $data['timeline'];
    ?>
    <div class="petling-filters">
        <div class="petling-chip active" data-filter="all">🐾 Όλα</div>
        <div class="petling-chip" data-filter="weight">⚖️ Βάρος</div>
        <div class="petling-chip" data-filter="vaccine">💉 Εμβόλια</div>
        <div class="petling-chip" data-filter="parasite">🪱 Αποπαρασίτωση</div>
        <div class="petling-chip" data-filter="meds">💊 Φάρμακα</div>
        <div class="petling-chip" data-filter="blood">🩸 Εξετάσεις</div>
        <div class="petling-chip" data-filter="note">🩺 Παθήσεις</div>
        <div class="petling-chip" data-filter="surgery">🏥 Χειρουργεία</div>
    </div>

    <div id="petling-filter-cta" style="display:none; margin-bottom:20px;">
        <button type="button" id="petling-filter-cta-btn" class="btn-petling btn-brown" style="width:auto; padding:8px 18px; font-size:14px; border-radius:8px; cursor:pointer;"></button>
    </div>

    <div id="weight-chart-container" data-labels="<?php echo esc_attr( wp_json_encode($data['chart_labels']) ); ?>" data-weights="<?php echo esc_attr( wp_json_encode($data['chart_data']) ); ?>" style="display: none; background: #fff; padding: 15px; border: 1px solid #eee; border-radius: 12px; margin-bottom: 25px;">
        <canvas id="weightChart" height="200"></canvas>
    </div>

    <?php if (empty($timeline)): ?>
        <p style="color:#888; font-style:italic; text-align:center; padding:30px;">Δεν υπάρχουν ακόμα εγγραφές. Πατήστε το <b>+</b> κάτω δεξιά για να ξεκινήσετε!</p>
    <?php else: ?>
        <div class="petling-timeline">
            <?php $current_year = ''; foreach ($timeline as $item):
                $item_year = date('Y', strtotime($item['date']));
                if ($item_year !== $current_year) { $current_year = $item_year; echo '<div class="timeline-year-divider">' . $current_year . '</div>'; }
            ?>
                <div class="timeline-item" data-type="<?php echo esc_attr($item['type']); ?>" data-id="<?php echo esc_attr($item['id']); ?>" data-raw-date="<?php echo date('Y-m-d', strtotime($item['date'])); ?>" data-raw-next="<?php echo esc_attr($item['next']); ?>" data-vet="<?php echo esc_attr($item['raw_vet']); ?>" data-weight="<?php echo esc_attr($item['raw_weight']); ?>" data-title="<?php echo esc_attr($item['title']); ?>">
                    <div class="raw-comment" style="display:none;"><?php echo esc_html($item['raw_comment']); ?></div>
                    <div class="timeline-icon"><?php echo $item['icon']; ?></div>
                    <div class="timeline-date"><?php echo date('d/m/Y', strtotime($item['date'])); ?></div>
                    <h4 class="timeline-title"><?php echo esc_html($item['title']); ?></h4>
                    <?php if (!empty($item['desc'])): ?><p class="timeline-desc"><?php echo $item['desc']; ?></p><?php endif; ?>
                    <?php if (!empty($item['next']) && $item['next'] !== '0000-00-00'):
                        $reason_suffix = !empty($item['next_reason']) ? ' (' . esc_html($item['next_reason']) . ')' : '';
                        if ($item['next'] < $today_date_str): ?>
                            <div class="timeline-next-past">📅 Είχε οριστεί: <?php echo date('d/m/Y', strtotime($item['next'])) . $reason_suffix; ?></div>
                        <?php else: ?>
                            <div class="timeline-next">📅 Επόμενο: <?php echo date('d/m/Y', strtotime($item['next'])) . $reason_suffix; ?></div>
                        <?php endif;
                    endif; ?>
                    <div style="position:absolute; top:10px; right:15px; display:flex; gap:10px; align-items:center;">
                        <a href="#" class="copy-timeline-btn" style="color:#43282F; text-decoration:none; font-size:16px;" title="Αντιγραφή">📋</a>
                        <a href="#" class="edit-timeline-btn" style="color:#5b9a68; text-decoration:none; font-size:16px;" title="Επεξεργασία">✏️</a>
                        <?php
                        $id_key = $item['delete_action'] === 'del_weight' ? 'weight_id' : ($item['delete_action'] === 'del_vac' ? 'vac_id' : 'note_id');
                        if ($is_vet_pass) {
                            $del_url = add_query_arg( ['action' => 'vet_' . $item['delete_action'], $id_key => $item['id']] );
                        } else {
                            $del_url = wp_nonce_url( add_query_arg( ['action' => $item['delete_action'], $id_key => $item['id']] ), $item['delete_action'] . '_' . $item['id'] );
                        }
                        ?>
                        <a href="<?php echo esc_url($del_url); ?>" class="no-loader" onclick="return confirm('Είστε σίγουροι; Η εγγραφή θα διαγραφεί οριστικά.');" style="color:#e62121; text-decoration:none; font-size:20px; line-height:0.9;" title="Διαγραφή">&times;</a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif;
}
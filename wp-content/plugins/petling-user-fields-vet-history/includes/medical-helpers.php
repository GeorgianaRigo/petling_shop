<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function petling_crm_get_parasite_options() {
    return [ 'Εξωπαράσιτα (Ψύλλοι/Τσιμπούρια/Σκνίπες)', 'Ενδοπαράσιτα (Σκουλήκια εντέρου/καρδιάς)', 'Combo (Εσωτερικά & Εξωτερικά)' ];
}

function petling_crm_get_vaccine_options( $pet_type ) {
    if ( $pet_type === 'dog' ) return [ 'Παρβοϊός / Μόρβα / Ηπατίτιδα (Core)', 'Λύσσα (Core)', 'Λεπτοσπείρωση (Core)', 'Βήχας Κυνοκομείου (Non-core)', 'Νόσος Lyme (Non-core)', 'Γρίπη Σκύλων (Non-core)', 'Άλλο' ];
    return [ 'Τριπλό: FPV/FHV/FCV (Core)', 'Λύσσα (Core)', 'Λευχαιμία - FeLV (Core)', 'Χλαμυδίαση (Non-core)', 'Ανοσοανεπάρκεια - FIV (Non-core)', 'Άλλο' ];
}

function petling_crm_maybe_add_vet( $user_id, $clinic_name ) {
    $clinic_name = trim( sanitize_text_field( $clinic_name ) );
    if ( empty( $clinic_name ) || ! $user_id ) return;
    $saved_vets = get_user_meta( $user_id, 'petling_vets', true );
    if ( ! is_array( $saved_vets ) ) $saved_vets = [];
    foreach ( $saved_vets as $sv ) {
        if ( ! empty( $sv['name'] ) && mb_strtolower( trim( $sv['name'] ), 'UTF-8' ) === mb_strtolower( $clinic_name, 'UTF-8' ) ) return;
    }
    if ( count( $saved_vets ) < 5 ) {
        $saved_vets[] = [ 'name' => $clinic_name, 'email' => '', 'phone' => '', 'sos' => '', 'sos2' => '', 'address' => '' ];
        update_user_meta( $user_id, 'petling_vets', $saved_vets );
    }
}

function petling_crm_append_costs_block( $comment ) {
    if ( empty( $_POST['cost_label'] ) || ! is_array( $_POST['cost_label'] ) ) return $comment;
    $lines = [];
    foreach ( $_POST['cost_label'] as $i => $lbl ) {
        $lbl  = str_replace( '|', '-', sanitize_text_field( wp_unslash( $lbl ) ) );
        $amt  = floatval( str_replace( ',', '.', wp_unslash( $_POST['cost_amount'][ $i ] ?? '0' ) ) );
        $note = str_replace( '|', '-', sanitize_text_field( wp_unslash( $_POST['cost_note'][ $i ] ?? '' ) ) );
        if ( ! empty( $lbl ) && $amt > 0 ) {
            $line = '- ' . $lbl . ' | ' . number_format( $amt, 2, '.', '' );
            if ( ! empty( $note ) ) $line .= ' | ' . $note;
            $lines[] = $line;
        }
    }
    if ( ! empty( $lines ) ) {
        $comment .= "\n[COSTS]\n" . implode( "\n", $lines );
    }
    return $comment;
}

// ========================================================
// LIVE ΣΥΝΔΡΟΜΗ ΗΜΕΡΟΛΟΓΙΟΥ (webcal://) ΑΝΑ ΚΑΤΟΙΚΙΔΙΟ
// ========================================================
function petling_crm_is_calendar_synced( $user_id, $pet_id ) {
    if ( ! $user_id || ! $pet_id ) return false;
    $synced = get_user_meta( $user_id, 'petling_cal_synced', true );
    return is_array( $synced ) && ! empty( $synced[ $pet_id ] );
}

function petling_crm_mark_calendar_synced( $user_id, $pet_id ) {
    if ( ! $user_id || ! $pet_id ) return;
    $synced = get_user_meta( $user_id, 'petling_cal_synced', true );
    if ( ! is_array( $synced ) ) $synced = [];
    if ( empty( $synced[ $pet_id ] ) || ( time() - intval( $synced[ $pet_id ] ) ) > HOUR_IN_SECONDS ) {
        $synced[ $pet_id ] = time();
        update_user_meta( $user_id, 'petling_cal_synced', $synced );
    }
}

function petling_crm_was_calendar_prompted( $user_id, $pet_id ) {
    if ( ! $user_id || ! $pet_id ) return false;
    $prompted = get_user_meta( $user_id, 'petling_cal_prompted', true );
    return is_array( $prompted ) && ! empty( $prompted[ $pet_id ] );
}

function petling_crm_mark_calendar_prompted( $user_id, $pet_id ) {
    if ( ! $user_id || ! $pet_id ) return;
    $prompted = get_user_meta( $user_id, 'petling_cal_prompted', true );
    if ( ! is_array( $prompted ) ) $prompted = [];
    if ( empty( $prompted[ $pet_id ] ) ) {
        $prompted[ $pet_id ] = time();
        update_user_meta( $user_id, 'petling_cal_prompted', $prompted );
    }
}

function petling_crm_get_calendar_token( $pet_id ) {
    return substr( hash_hmac( 'sha256', 'petling_cal_' . $pet_id, wp_salt( 'auth' ) ), 0, 32 );
}

function petling_crm_get_calendar_urls( $pet_id ) {
    $token      = petling_crm_get_calendar_token( $pet_id );
    $https_url  = add_query_arg(
        [
            'petling_cal' => '1',
            'pet'         => rawurlencode( $pet_id ),
            'key'         => $token,
        ],
        home_url( '/' )
    );
    $webcal_url = preg_replace( '#^https?://#i', 'webcal://', $https_url );
    $google_url = 'https://calendar.google.com/calendar/r?cid=' . rawurlencode( $webcal_url );

    return [
        'https'  => $https_url,
        'webcal' => $webcal_url,
        'google' => $google_url,
    ];
}

add_action( 'template_redirect', 'petling_crm_serve_calendar_feed', 5 );
function petling_crm_serve_calendar_feed() {
    if ( ! isset( $_GET['petling_cal'] ) || $_GET['petling_cal'] !== '1' ) return;

    if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
    nocache_headers();
    header( 'X-Robots-Tag: noindex, nofollow', true );

    $pet_id = sanitize_text_field( wp_unslash( $_GET['pet'] ?? '' ) );
    $key    = sanitize_text_field( wp_unslash( $_GET['key'] ?? '' ) );

    if (
        empty( $pet_id ) ||
        ! preg_match( '/^[a-zA-Z0-9_\-]{3,64}$/', $pet_id ) ||
        empty( $key ) ||
        ! hash_equals( petling_crm_get_calendar_token( $pet_id ), $key )
    ) {
        status_header( 403 );
        exit( 'Forbidden' );
    }

    global $wpdb;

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
        status_header( 404 );
        exit( 'Not Found' );
    }

    // Αυτόματη ανίχνευση ότι ο χρήστης συνέδεσε το ημερολόγιο
    petling_crm_mark_calendar_synced( $pet_owner_id, $pet_id );

    $pet_name         = $current_pet['name'] ?? 'Κατοικίδιο';
    $saved_vets       = get_user_meta( $pet_owner_id, 'petling_vets', true );
    $saved_vets       = is_array( $saved_vets ) ? $saved_vets : [];
    $parasite_options = petling_crm_get_parasite_options();
    $tz               = wp_timezone();
    $tz_name          = wp_timezone_string();
    $stamp            = gmdate( 'Ymd\THis\Z' );
    $seq              = max( 1, time() - 1700000000 );

    $deep_link = add_query_arg(
        [ 'view' => 'medical', 'pet_id' => $pet_id ],
        wc_get_endpoint_url( 'my-pets', '', wc_get_page_permalink( 'myaccount' ) )
    );

    $resolve_vet = function( $specific_clinic ) use ( $saved_vets ) {
        $specific_clinic = trim( (string) $specific_clinic );
        if ( $specific_clinic !== '' ) {
            $out = $specific_clinic;
            foreach ( $saved_vets as $sv ) {
                if ( ! empty( $sv['name'] ) && mb_strtolower( trim( $sv['name'] ), 'UTF-8' ) === mb_strtolower( $specific_clinic, 'UTF-8' ) ) {
                    if ( ! empty( $sv['phone'] ) ) $out .= ' (' . $sv['phone'] . ')';
                    break;
                }
            }
            return $out;
        }
        if ( ! empty( $saved_vets[0]['name'] ) ) {
            $out = $saved_vets[0]['name'];
            if ( ! empty( $saved_vets[0]['phone'] ) ) $out .= ' (' . $saved_vets[0]['phone'] . ')';
            return $out;
        }
        return '';
    };

    $ics_escape = function( $val ) {
        return str_replace(
            [ '\\', ';', ',', "\r\n", "\r", "\n" ],
            [ '\\\\', '\\;', '\\,', '\\n', '\\n', '\\n' ],
            (string) $val
        );
    };

    $events = [];

    // 1. Εμβόλια & Αποπαρασιτώσεις
    $vaccines = $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}petling_vaccines WHERE pet_unique_id = %s AND next_vaccine_date IS NOT NULL AND next_vaccine_date != '' AND next_vaccine_date != '0000-00-00'",
        $pet_id
    ) );

    foreach ( $vaccines as $rec ) {
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $rec->next_vaccine_date ) ) continue;
        try {
            $dt_day  = new DateTime( $rec->next_vaccine_date, $tz );
            $dt_next = clone $dt_day;
            $dt_next->modify( '+1 day' );
        } catch ( Exception $e ) { continue; }

        $is_parasite = in_array( $rec->vaccine_name, $parasite_options, true );
        $prefix      = $is_parasite ? '🪱 Αποπαρασίτωση: ' : '💉 Εμβολιασμός: ';
        $title       = $prefix . $rec->vaccine_name . ' (' . $pet_name . ')';
        $vet_str     = $resolve_vet( $rec->vet_name );
        $desc        = 'Υπενθύμιση Petling για ' . $pet_name . ".\n"
            . ( $vet_str ? 'Κτηνίατρος / Σκεύασμα: ' . $vet_str . "\n" : '' )
            . "\nΙατρικό Ιστορικό:\n" . $deep_link;

        $uid = md5( $pet_id . '_vaccine_' . $rec->id ) . '@petling.gr';

        $events[] = "BEGIN:VEVENT\r\n"
            . "UID:" . $uid . "\r\n"
            . "DTSTAMP:" . $stamp . "\r\n"
            . "LAST-MODIFIED:" . $stamp . "\r\n"
            . "SEQUENCE:" . $seq . "\r\n"
            . "STATUS:CONFIRMED\r\n"
            . "DTSTART;VALUE=DATE:" . $dt_day->format( 'Ymd' ) . "\r\n"
            . "DTEND;VALUE=DATE:" . $dt_next->format( 'Ymd' ) . "\r\n"
            . "SUMMARY:" . $ics_escape( $title ) . "\r\n"
            . "DESCRIPTION:" . $ics_escape( $desc ) . "\r\n"
            . "BEGIN:VALARM\r\nACTION:DISPLAY\r\nDESCRIPTION:Υπενθύμιση Petling\r\nTRIGGER:-P1D\r\nEND:VALARM\r\n"
            . "END:VEVENT";
    }

    // 2. Παθήσεις, Χειρουργεία & Εξετάσεις
    $notes = $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}petling_vet_notes WHERE pet_unique_id = %s AND next_exam_date IS NOT NULL AND next_exam_date != '' AND next_exam_date != '0000-00-00'",
        $pet_id
    ) );

    foreach ( $notes as $note ) {
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $note->next_exam_date ) ) continue;
        $raw = (string) $note->vet_comment;
        if ( strpos( $raw, '[EXPENSE]' ) !== false ) continue;

        // Αφαίρεση εξόδων για ιδιωτικότητα
        if ( ( $cpos = strpos( $raw, '[COSTS]' ) ) !== false ) {
            $raw = trim( substr( $raw, 0, $cpos ) );
        }

        $appt_time   = '';
        $next_reason = '';
        $clinic_ref  = $note->vet_name;

        if ( preg_match( '/\*\*Ώρα Ραντεβού:\*\*\s*(\d{2}:\d{2})/u', $raw, $m ) ) $appt_time = $m[1];
        if ( preg_match( '/\*\*Επόμενο Βήμα:\*\*\s*(.+)/u', $raw, $m ) )        $next_reason = trim( $m[1] );

        if ( strpos( $raw, '[SURGERY]' ) !== false ) {
            $s_name = preg_match( '/\*\*Επέμβαση:\*\*\s*(.+)/u', $raw, $m ) ? trim( $m[1] ) : 'Χειρουργείο';
            if ( preg_match( '/\*\*Κλινική:\*\*\s*(.+)/u', $raw, $m ) ) $clinic_ref = trim( $m[1] );
            $title = $next_reason ? '🏥 ' . $next_reason . ' (' . $pet_name . ')' : '🏥 Επανέλεγχος: ' . $s_name . ' (' . $pet_name . ')';
        } elseif ( strpos( $raw, '[BLOOD]' ) !== false ) {
            $title = '🩸 Επανεξέταση Αιματολογικών (' . $pet_name . ')';
        } elseif ( strpos( $raw, '[CONDITION]' ) !== false ) {
            $c_name = preg_match( '/\*\*Πάθηση:\*\*\s*(.+)/u', $raw, $m ) ? trim( $m[1] ) : 'Επίσκεψη';
            $title  = $next_reason ? '🩺 ' . $next_reason . ' (' . $pet_name . ')' : '🩺 Επανεξέταση: ' . $c_name . ' (' . $pet_name . ')';
        } else {
            $title = $next_reason ? '🩺 ' . $next_reason . ' (' . $pet_name . ')' : '🩺 Επανεξέταση (' . $pet_name . ')';
        }

        $vet_str = $resolve_vet( $clinic_ref );
        $desc    = 'Υπενθύμιση Petling για ' . $pet_name . ".\n"
            . ( $next_reason ? 'Σκοπός: ' . $next_reason . "\n" : '' )
            . ( $vet_str ? 'Κλινική / Κτηνίατρος: ' . $vet_str . "\n" : '' )
            . "\nΙατρικό Ιστορικό:\n" . $deep_link;

        try {
            if ( $appt_time !== '' ) {
                $dt_start = new DateTime( $note->next_exam_date . ' ' . $appt_time, $tz );
                $dt_end   = clone $dt_start;
                $dt_end->modify( '+1 hour' );
                $dt_start->setTimezone( new DateTimeZone( 'UTC' ) );
                $dt_end->setTimezone( new DateTimeZone( 'UTC' ) );
                $date_lines = 'DTSTART:' . $dt_start->format( 'Ymd\THis\Z' ) . "\r\nDTEND:" . $dt_end->format( 'Ymd\THis\Z' );
                $alarms     = "BEGIN:VALARM\r\nACTION:DISPLAY\r\nDESCRIPTION:Υπενθύμιση Petling\r\nTRIGGER:-P1D\r\nEND:VALARM\r\n"
                            . "BEGIN:VALARM\r\nACTION:DISPLAY\r\nDESCRIPTION:Ραντεβού σε 2 ώρες\r\nTRIGGER:-PT2H\r\nEND:VALARM";
            } else {
                $dt_day  = new DateTime( $note->next_exam_date, $tz );
                $dt_next = clone $dt_day;
                $dt_next->modify( '+1 day' );
                $date_lines = 'DTSTART;VALUE=DATE:' . $dt_day->format( 'Ymd' ) . "\r\nDTEND;VALUE=DATE:" . $dt_next->format( 'Ymd' );
                $alarms     = "BEGIN:VALARM\r\nACTION:DISPLAY\r\nDESCRIPTION:Υπενθύμιση Petling\r\nTRIGGER:-P1D\r\nEND:VALARM";
            }
        } catch ( Exception $e ) { continue; }

        $uid = md5( $pet_id . '_note_' . $note->id ) . '@petling.gr';

        $events[] = "BEGIN:VEVENT\r\n"
            . "UID:" . $uid . "\r\n"
            . "DTSTAMP:" . $stamp . "\r\n"
            . "LAST-MODIFIED:" . $stamp . "\r\n"
            . "SEQUENCE:" . $seq . "\r\n"
            . "STATUS:CONFIRMED\r\n"
            . $date_lines . "\r\n"
            . "SUMMARY:" . $ics_escape( $title ) . "\r\n"
            . "DESCRIPTION:" . $ics_escape( $desc ) . "\r\n"
            . $alarms . "\r\n"
            . "END:VEVENT";
    }

    $cal_lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Petling CRM//Live Calendar v1.5//EN',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
        'X-WR-CALNAME:' . $ics_escape( '🐾 Petling - ' . $pet_name ),
        'X-WR-CALDESC:' . $ics_escape( 'Εμβόλια, αποπαρασιτώσεις & ραντεβού για ' . $pet_name ),
        'REFRESH-INTERVAL;VALUE=DURATION:PT1H',
        'X-PUBLISHED-TTL:PT1H',
    ];
    if ( $tz_name && strpos( $tz_name, '/' ) !== false ) {
        $cal_lines[] = 'X-WR-TIMEZONE:' . $tz_name;
    }

    $ics_output = implode( "\r\n", $cal_lines ) . "\r\n";
    if ( ! empty( $events ) ) {
        $ics_output .= implode( "\r\n", $events ) . "\r\n";
    }
    $ics_output .= "END:VCALENDAR\r\n";

    status_header( 200 );
    header( 'Content-Type: text/calendar; charset=utf-8' );
    header( 'Content-Disposition: inline; filename="petling-calendar.ics"' );
    echo $ics_output;
    exit;
}

function petling_crm_build_timeline_data( $pet_id, $is_vet_pass = false ) {
    global $wpdb;
    $parasite_options = petling_crm_get_parasite_options();
    $all_records      = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}petling_vaccines WHERE pet_unique_id = %s ORDER BY date_administered DESC", $pet_id ) );
    $vet_notes        = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}petling_vet_notes WHERE pet_unique_id = %s ORDER BY created_at DESC", $pet_id ) );

    $timeline            = [];
    $upcoming_actions    = [];
    $chart_labels        = [];
    $chart_data          = [];
    $weights_for_chart   = [];
    $total_expenses_all  = 0;
    $total_expenses_year = 0;
    $current_year_num    = wp_date( 'Y' );
    $today_obj           = new DateTime( 'today', wp_timezone() );

    $format_bold_safe = function( $text ) {
        return preg_replace( '/\*\*(.*?)\*\*/', '<strong>$1</strong>', esc_html( trim( $text ) ) );
    };

    $convert_iso_med_end = function( $text ) {
        return preg_replace_callback( '/\*\*Λήξη Αγωγής:\*\*\s*(\d{4}-\d{2}-\d{2})/u', function( $m ) {
            $ts = strtotime( $m[1] );
            return $ts ? '**Λήξη Αγωγής:** ' . date( 'd/m/Y', $ts ) : $m[0];
        }, $text );
    };

    foreach ( $all_records as $rec ) {
        $is_parasite = in_array( $rec->vaccine_name, $parasite_options, true );
        $type        = $is_parasite ? 'parasite' : 'vaccine';
        $timeline[]  = [
            'type'          => $type,
            'icon'          => $is_parasite ? '🪱' : '💉',
            'date'          => $rec->date_administered,
            'title'         => $rec->vaccine_name,
            'desc'          => $rec->vet_name ? 'Σκεύασμα/Κτηνίατρος: ' . esc_html( $rec->vet_name ) : '',
            'next'          => $rec->next_vaccine_date,
            'next_time'     => '',
            'next_reason'   => '',
            'cost_total'    => 0,
            'cost_html'     => '',
            'id'            => $rec->id,
            'delete_action' => 'del_vac',
            'raw_comment'   => '',
            'raw_vet'       => $rec->vet_name,
            'raw_weight'    => '',
        ];

        if ( ! empty( $rec->next_vaccine_date ) && $rec->next_vaccine_date !== '0000-00-00' ) {
            try {
                $next_obj = new DateTime( $rec->next_vaccine_date, wp_timezone() );
                $interval = $today_obj->diff( $next_obj );
                $diff     = $interval->days;
                $invert   = $interval->invert;
                if ( $invert && $diff <= 180 ) {
                    $upcoming_actions[] = [ 'status' => 'red', 'msg' => 'Έληξε: ' . $rec->vaccine_name, 'type' => $type, 'id' => $rec->id ];
                } elseif ( ! $invert && $diff <= 30 ) {
                    $upcoming_actions[] = [ 'status' => 'orange', 'msg' => 'Σε ' . $diff . ' μέρες: ' . $rec->vaccine_name, 'type' => $type, 'id' => $rec->id ];
                }
            } catch ( Exception $e ) { /* skip invalid date */ }
        }
    }

    foreach ( $vet_notes as $note ) {
        if ( $note->weight !== null && $note->weight !== '' && floatval( $note->weight ) > 0 ) {
            $timeline[] = [
                'type'          => 'weight',
                'icon'          => '⚖️',
                'date'          => $note->created_at,
                'title'         => 'Ζύγιση: ' . $note->weight . ' kg',
                'desc'          => '',
                'next'          => '',
                'next_time'     => '',
                'next_reason'   => '',
                'cost_total'    => 0,
                'cost_html'     => '',
                'id'            => $note->id,
                'delete_action' => $is_vet_pass ? 'del_note' : 'del_weight',
                'raw_comment'   => '',
                'raw_vet'       => '',
                'raw_weight'    => $note->weight,
            ];
            $weights_for_chart[] = [ 'date' => $note->created_at, 'weight' => $note->weight ];
            continue;
        }

        // Ιδιωτικότητα: Μεμονωμένα έξοδα δεν φαίνονται στο Vet Pass
        if ( $is_vet_pass && strpos( $note->vet_comment, '[EXPENSE]' ) !== false ) continue;

        // Εξαγωγή & αφαίρεση [COSTS]
        $raw_full        = $note->vet_comment;
        $clean_comment   = $raw_full;
        $cost_total      = 0;
        $cost_items_html = '';

        if ( ( $cpos = strpos( $raw_full, '[COSTS]' ) ) !== false ) {
            $clean_comment = trim( substr( $raw_full, 0, $cpos ) );
            if ( ! $is_vet_pass ) {
                $cost_part = trim( substr( $raw_full, $cpos + 7 ) );
                $c_list    = [];
                foreach ( explode( "\n", $cost_part ) as $cl ) {
                    if ( preg_match( '/^- (.+?)\s*\|\s*([\d.,]+)(?:\s*\|\s*(.+))?$/u', trim( $cl ), $cm ) ) {
                        $amt         = floatval( str_replace( ',', '.', $cm[2] ) );
                        $cost_total += $amt;
                        $note_part   = ! empty( $cm[3] ) ? ' – <em>' . esc_html( trim( $cm[3] ) ) . '</em>' : '';
                        $c_list[]    = esc_html( trim( $cm[1] ) ) . ': ' . number_format( $amt, 2, ',', '.' ) . '€' . $note_part;
                    }
                }
                if ( $cost_total > 0 ) {
                    $total_expenses_all += $cost_total;
                    if ( date( 'Y', strtotime( $note->created_at ) ) == $current_year_num ) {
                        $total_expenses_year += $cost_total;
                    }
                    $cost_items_html = '<div class="timeline-cost-badge">💶 ' . number_format( $cost_total, 2, ',', '.' ) . '€ <span style="font-weight:normal; opacity:0.85;">(' . implode( ' · ', $c_list ) . ')</span></div>';
                }
            }
        }

        // Εξαγωγή ώρας ραντεβού
        $next_time_extracted = '';
        if ( preg_match( '/\*\*Ώρα Ραντεβού:\*\*\s*(\d{2}:\d{2})/u', $clean_comment, $tm ) ) {
            $next_time_extracted = $tm[1];
            $clean_comment       = preg_replace( '/\*\*Ώρα Ραντεβού:\*\*\s*.+\R?/u', '', $clean_comment, 1 );
        }

        $note_type             = 'note';
        $title                 = 'Πάθηση / Επίσκεψη';
        $next_reason_extracted = '';
        $desc_html             = '';

        if ( strpos( $clean_comment, '[EXPENSE]' ) !== false ) {
            $note_type = 'expense';
            $title     = 'Έξοδο';
            $icon      = '💶';
            $desc      = str_replace( '[EXPENSE]', '', $clean_comment );
            if ( preg_match( '/\*\*Τίτλος:\*\*\s*(.+)/u', $desc, $m ) ) {
                $title = trim( $m[1] );
                $desc  = preg_replace( '/\*\*Τίτλος:\*\*\s*.+\R?/u', '', $desc, 1 );
            }
            $desc      = preg_replace( '/\*\*Σχόλια:\*\*\R?/u', '', $desc, 1 );
            $desc_html = nl2br( esc_html( trim( $desc ) ) ) . ( $note->vet_name ? '<br><small style="color:#888; display:inline-block; margin-top:5px;">Κτηνίατρος/Κλινική: ' . esc_html( $note->vet_name ) . '</small>' : '' );
        } elseif ( strpos( $clean_comment, '[BLOOD]' ) !== false ) {
            $note_type = 'blood';
            $title     = 'Εξετάσεις';
            $icon      = '🩸';
            $desc      = str_replace( '[BLOOD]', '', $clean_comment );
            $desc_html = nl2br( $format_bold_safe( $desc ) ) . ( $note->vet_name ? '<br><small style="color:#888; display:inline-block; margin-top:5px;">Κτηνίατρος: ' . esc_html( $note->vet_name ) . '</small>' : '' );
        } elseif ( strpos( $clean_comment, '[MED]' ) !== false ) {
            $note_type = 'note';
            $title     = 'Φαρμακευτική Αγωγή';
            $icon      = '💊';
            $desc      = $convert_iso_med_end( str_replace( '[MED]', '', $clean_comment ) );
            $desc_html = nl2br( $format_bold_safe( $desc ) ) . ( $note->vet_name ? '<br><small style="color:#888; display:inline-block; margin-top:5px;">Κτηνίατρος: ' . esc_html( $note->vet_name ) . '</small>' : '' );
        } elseif ( strpos( $clean_comment, '[SURGERY]' ) !== false ) {
            $note_type = 'surgery';
            $icon      = '🏥';
            $desc      = str_replace( '[SURGERY]', '', $clean_comment );
            if ( preg_match( '/\*\*Επέμβαση:\*\*\s*(.+)/u', $desc, $m ) ) {
                $title = trim( $m[1] );
                $desc  = preg_replace( '/\*\*Επέμβαση:\*\*\s*.+\R?/u', '', $desc, 1 );
            }
            if ( preg_match( '/\*\*Επόμενο Βήμα:\*\*\s*(.+)/u', $desc, $m ) ) {
                $next_reason_extracted = trim( $m[1] );
                $desc                  = preg_replace( '/\*\*Επόμενο Βήμα:\*\*\s*.+\R?/u', '', $desc, 1 );
            }
            $surgeon_top = $note->vet_name ? '<strong>Χειρουργός:</strong> ' . esc_html( $note->vet_name ) . '<br>' : '';
            $desc_html   = $surgeon_top . nl2br( $format_bold_safe( $desc ) );
        } elseif ( strpos( $clean_comment, '[CONDITION]' ) !== false ) {
            $note_type = 'note';
            $icon      = '🩺';
            $desc      = $convert_iso_med_end( str_replace( '[CONDITION]', '', $clean_comment ) );
            if ( preg_match( '/\*\*Πάθηση:\*\*\s*(.+)/u', $desc, $m ) ) {
                $title = trim( $m[1] );
                $desc  = preg_replace( '/\*\*Πάθηση:\*\*\s*.+\R?/u', '', $desc, 1 );
            }
            if ( preg_match( '/\*\*Επόμενο Βήμα:\*\*\s*(.+)/u', $desc, $m ) ) {
                $next_reason_extracted = trim( $m[1] );
                $desc                  = preg_replace( '/\*\*Επόμενο Βήμα:\*\*\s*.+\R?/u', '', $desc, 1 );
            }
            $badge_html = '';
            if ( preg_match( '/\*\*Κατάσταση:\*\*\s*(.+)/u', $desc, $m ) ) {
                $st         = trim( $m[1] );
                $is_done    = ( mb_strpos( $st, 'Ολοκληρώθηκε' ) !== false );
                $badge_html = '<span style="display:inline-block; font-size:11px; font-weight:bold; padding:2px 8px; border-radius:12px; background:' . ( $is_done ? '#e6f4ea' : '#fff5e6' ) . '; color:' . ( $is_done ? '#2e663a' : '#b47400' ) . '; margin-bottom:6px;">' . esc_html( $st ) . '</span><br>';
                $desc       = preg_replace( '/\*\*Κατάσταση:\*\*\s*.+\R?/u', '', $desc, 1 );
            }
            if ( strpos( $desc, '**Χορήγηση:**' ) === false ) {
                $desc = preg_replace( '/\*\*Σχόλια:\*\*\R?/u', '', $desc, 1 );
            }
            $desc_html = $badge_html . nl2br( $format_bold_safe( $desc ) ) . ( $note->vet_name ? '<br><small style="color:#888; display:inline-block; margin-top:5px;">Κτηνίατρος: ' . esc_html( $note->vet_name ) . '</small>' : '' );
        } else {
            $icon      = '🩺';
            $desc_html = nl2br( esc_html( $clean_comment ) ) . ( $note->vet_name ? '<br><small style="color:#888;">Κτηνίατρος: ' . esc_html( $note->vet_name ) . '</small>' : '' );
        }

        $timeline[] = [
            'type'          => $note_type,
            'icon'          => $icon,
            'date'          => $note->created_at,
            'title'         => $title,
            'desc'          => $desc_html,
            'next'          => $note->next_exam_date,
            'next_time'     => $next_time_extracted,
            'next_reason'   => $next_reason_extracted,
            'cost_total'    => $cost_total,
            'cost_html'     => $cost_items_html,
            'id'            => $note->id,
            'delete_action' => 'del_note',
            'raw_comment'   => $is_vet_pass ? $clean_comment : $raw_full,
            'raw_vet'       => $note->vet_name,
            'raw_weight'    => '',
        ];

        if ( ! empty( $note->next_exam_date ) && $note->next_exam_date !== '0000-00-00' ) {
            try {
                $next_obj     = new DateTime( $note->next_exam_date, wp_timezone() );
                $interval     = $today_obj->diff( $next_obj );
                $diff         = $interval->days;
                $invert       = $interval->invert;
                $label_prefix = ( $note_type === 'surgery' ) ? '🏥 ' : ( ( $note_type === 'note' ) ? '🩺 ' : '' );
                $action_label = ! empty( $next_reason_extracted ) ? ( $label_prefix . $next_reason_extracted ) : ( $label_prefix . 'Επανεξέταση' );
                if ( $invert && $diff <= 180 ) {
                    $upcoming_actions[] = [ 'status' => 'red', 'msg' => $action_label . ' (έληξε!)', 'type' => $note_type, 'id' => $note->id ];
                } elseif ( ! $invert && $diff <= 30 ) {
                    $upcoming_actions[] = [ 'status' => 'orange', 'msg' => $action_label . ' σε ' . $diff . ' μέρες', 'type' => $note_type, 'id' => $note->id ];
                }
            } catch ( Exception $e ) { /* skip invalid date */ }
        }
    }

    usort( $timeline, function( $a, $b ) { return strtotime( $b['date'] ) - strtotime( $a['date'] ); } );
    usort( $weights_for_chart, function( $a, $b ) { return strtotime( $a['date'] ) - strtotime( $b['date'] ); } );
    foreach ( $weights_for_chart as $w ) {
        $chart_labels[] = date( 'd/m/y', strtotime( $w['date'] ) );
        $chart_data[]   = $w['weight'];
    }

    return compact( 'timeline', 'upcoming_actions', 'chart_labels', 'chart_data', 'total_expenses_all', 'total_expenses_year' );
}

function petling_crm_format_pet_age( $birthday ) {
    if ( empty( $birthday ) ) return '';
    try {
        $diff = ( new DateTime( $birthday, wp_timezone() ) )->diff( new DateTime( 'today', wp_timezone() ) );
        if ( $diff->y > 0 ) return $diff->y . ' ετών';
        if ( $diff->m > 0 ) return $diff->m . ' μηνών';
        return 'Νεογέννητο';
    } catch ( Exception $e ) { return ''; }
}

function petling_crm_render_timeline_section( $data, $is_vet_pass = false ) {
    $today_date_str = wp_date( 'Y-m-d' );
    $timeline       = $data['timeline'];
    $vp_pet         = $is_vet_pass ? sanitize_text_field( wp_unslash( $_GET['pet'] ?? '' ) ) : '';
    $vp_time        = $is_vet_pass ? intval( $_GET['t'] ?? 0 ) : 0;
    ?>
    <div class="petling-filters">
        <div class="petling-chip active" data-filter="all">🐾 Όλα</div>
        <div class="petling-chip" data-filter="weight">⚖️ Βάρος</div>
        <div class="petling-chip" data-filter="vaccine">💉 Εμβόλια</div>
        <div class="petling-chip" data-filter="parasite">🪱 Αποπαρασίτωση</div>
        <div class="petling-chip" data-filter="blood">🩸 Εξετάσεις</div>
        <div class="petling-chip" data-filter="note">🩺 Παθήσεις &amp; Αγωγές</div>
        <div class="petling-chip" data-filter="surgery">🏥 Χειρουργεία</div>
        <?php if ( ! $is_vet_pass ) : ?><div class="petling-chip" data-filter="expenses">💶 Έξοδα</div><?php endif; ?>
    </div>

    <div id="petling-filter-cta" style="display:none; margin-bottom:20px;">
        <button type="button" id="petling-filter-cta-btn" class="btn-petling btn-brown" style="width:auto; padding:8px 18px; font-size:14px; border-radius:8px; cursor:pointer;"></button>
    </div>

    <?php if ( ! $is_vet_pass ) : ?>
        <div id="petling-expenses-summary" class="petling-expenses-summary">
            <div class="petling-expenses-summary-grid">
                <div class="petling-exp-box">
                    <div class="petling-exp-label">Σύνολο <?php echo wp_date( 'Y' ); ?></div>
                    <div class="petling-exp-val"><?php echo number_format( $data['total_expenses_year'], 2, ',', '.' ); ?> €</div>
                </div>
                <div class="petling-exp-box">
                    <div class="petling-exp-label">Γενικό Σύνολο</div>
                    <div class="petling-exp-val"><?php echo number_format( $data['total_expenses_all'], 2, ',', '.' ); ?> €</div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div id="weight-chart-container" data-labels="<?php echo esc_attr( wp_json_encode( $data['chart_labels'] ) ); ?>" data-weights="<?php echo esc_attr( wp_json_encode( $data['chart_data'] ) ); ?>" style="display: none; background: #fff; padding: 15px; border: 1px solid #eee; border-radius: 12px; margin-bottom: 25px;">
        <canvas id="weightChart" height="200"></canvas>
    </div>

    <?php if ( empty( $timeline ) ) : ?>
        <p style="color:#888; font-style:italic; text-align:center; padding:30px;">Δεν υπάρχουν ακόμα εγγραφές. Πατήστε το <b>+</b> κάτω δεξιά για να ξεκινήσετε!</p>
    <?php else : ?>
        <div class="petling-timeline">
            <?php
            $current_year = '';
            foreach ( $timeline as $item ) :
                $item_year = date( 'Y', strtotime( $item['date'] ) );
                if ( $item_year !== $current_year ) {
                    $current_year = $item_year;
                    echo '<div class="timeline-year-divider">' . esc_html( $current_year ) . '</div>';
                }
            ?>
                <div class="timeline-item" data-type="<?php echo esc_attr( $item['type'] ); ?>" data-has-cost="<?php echo $item['cost_total'] > 0 ? '1' : '0'; ?>" data-id="<?php echo esc_attr( $item['id'] ); ?>" data-raw-date="<?php echo esc_attr( date( 'Y-m-d', strtotime( $item['date'] ) ) ); ?>" data-raw-next="<?php echo esc_attr( $item['next'] ); ?>" data-vet="<?php echo esc_attr( $item['raw_vet'] ); ?>" data-weight="<?php echo esc_attr( $item['raw_weight'] ); ?>" data-title="<?php echo esc_attr( $item['title'] ); ?>">
                    <div class="raw-comment" style="display:none;"><?php echo esc_html( $item['raw_comment'] ); ?></div>
                    <div class="timeline-icon"><?php echo $item['icon']; ?></div>
                    <div class="timeline-date"><?php echo esc_html( date( 'd/m/Y', strtotime( $item['date'] ) ) ); ?></div>
                    <h4 class="timeline-title"><?php echo esc_html( $item['title'] ); ?></h4>
                    <?php if ( ! empty( $item['desc'] ) ) : ?><p class="timeline-desc"><?php echo $item['desc']; ?></p><?php endif; ?>
                    <?php if ( ! empty( $item['cost_html'] ) ) echo $item['cost_html']; ?>
                    <?php if ( ! empty( $item['next'] ) && $item['next'] !== '0000-00-00' ) :
                        $time_suffix   = ! empty( $item['next_time'] ) ? ', ' . esc_html( $item['next_time'] ) : '';
                        $reason_suffix = ! empty( $item['next_reason'] ) ? ' (' . esc_html( $item['next_reason'] ) . ')' : '';
                        if ( $item['next'] < $today_date_str ) : ?>
                            <div class="timeline-next-past">📅 Είχε οριστεί: <?php echo esc_html( date( 'd/m/Y', strtotime( $item['next'] ) ) ) . $time_suffix . $reason_suffix; ?></div>
                        <?php else : ?>
                            <div class="timeline-next">📅 Επόμενο: <?php echo esc_html( date( 'd/m/Y', strtotime( $item['next'] ) ) ) . $time_suffix . $reason_suffix; ?></div>
                        <?php endif;
                    endif; ?>
                    <div style="position:absolute; top:10px; right:15px; display:flex; gap:10px; align-items:center;">
                        <a href="#" class="copy-timeline-btn" style="color:#43282F; text-decoration:none; font-size:16px;" title="Αντιγραφή">📋</a>
                        <a href="#" class="edit-timeline-btn" style="color:#5b9a68; text-decoration:none; font-size:16px;" title="Επεξεργασία">✏️</a>
                        <?php
                        $id_key = $item['delete_action'] === 'del_weight' ? 'weight_id' : ( $item['delete_action'] === 'del_vac' ? 'vac_id' : 'note_id' );
                        if ( $is_vet_pass ) {
                            $vp_action = 'vet_' . $item['delete_action'];
                            $del_url   = add_query_arg( [
                                'action' => $vp_action,
                                $id_key  => $item['id'],
                                '_vpsig' => petling_crm_vet_pass_action_token( $vp_pet, $vp_time, $vp_action . '_' . $item['id'] ),
                            ] );
                        } else {
                            $del_url = wp_nonce_url(
                                add_query_arg( [ 'action' => $item['delete_action'], $id_key => $item['id'] ] ),
                                $item['delete_action'] . '_' . $item['id']
                            );
                        }
                        ?>
                        <a href="<?php echo esc_url( $del_url ); ?>" class="no-loader" onclick="return confirm('Είστε σίγουροι; Η εγγραφή θα διαγραφεί οριστικά.');" style="color:#e62121; text-decoration:none; font-size:20px; line-height:0.9;" title="Διαγραφή">&times;</a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif;
}

// ========================================================
// VET PASS TOKENS (HMAC-SHA256) & SHORT LINKS
// ========================================================
function petling_crm_generate_vet_pass_token( $pet_id, $timestamp ) {
    return hash_hmac( 'sha256', 'petling_vp|' . $pet_id . '|' . intval( $timestamp ), wp_salt( 'auth' ) );
}

function petling_crm_vet_pass_action_token( $pet_id, $timestamp, $action_context ) {
    return substr(
        hash_hmac( 'sha256', 'petling_vp_act|' . $pet_id . '|' . intval( $timestamp ) . '|' . $action_context, wp_salt( 'nonce' ) ),
        0,
        32
    );
}

function petling_crm_get_or_create_vet_pass( $pet_id ) {
    $pet_key = 'petling_vp3_pet_' . substr( hash( 'sha256', (string) $pet_id ), 0, 24 );
    $cached  = get_transient( $pet_key );

    if (
        is_array( $cached ) &&
        ! empty( $cached['code'] ) &&
        ! empty( $cached['short_id'] ) &&
        ! empty( $cached['short_url'] ) &&
        ! empty( $cached['url'] ) &&
        get_transient( 'petling_vp_code_' . $cached['code'] ) !== false &&
        get_transient( 'petling_vp_short_' . $cached['short_id'] ) !== false
    ) {
        return $cached;
    }

    $current_time = time();
    $token        = petling_crm_generate_vet_pass_token( $pet_id, $current_time );
    $url          = site_url( '/vet-pass/?pet=' . rawurlencode( $pet_id ) . '&t=' . $current_time . '&token=' . $token );

    // 6ψήφιος κωδικός (για υπαγόρευση στο petling.gr/vet)
    do {
        try {
            $num = random_int( 100000, 999999 );
        } catch ( Exception $e ) {
            $num = wp_rand( 100000, 999999 );
        }
        $code = str_pad( (string) $num, 6, '0', STR_PAD_LEFT );
    } while ( get_transient( 'petling_vp_code_' . $code ) !== false );

    // Σύντομος, ασφαλής 8ψήφιος κωδικός URL (π.χ. https://petling.gr/vet/k7m9p2x4)
    $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
    $max_idx  = strlen( $alphabet ) - 1;
    do {
        $short_id = '';
        for ( $i = 0; $i < 8; $i++ ) {
            try {
                $idx = random_int( 0, $max_idx );
            } catch ( Exception $e ) {
                $idx = wp_rand( 0, $max_idx );
            }
            $short_id .= $alphabet[ $idx ];
        }
    } while ( get_transient( 'petling_vp_short_' . $short_id ) !== false );

    $short_url = home_url( '/vet/' . $short_id );

    $data = [
        'url'            => $url,
        'short_id'       => $short_id,
        'short_url'      => $short_url,
        'code'           => $code,
        'formatted_code' => substr( $code, 0, 3 ) . '-' . substr( $code, 3, 3 ),
    ];

    set_transient( $pet_key, $data, DAY_IN_SECONDS );
    set_transient( 'petling_vp_code_' . $code, $url, DAY_IN_SECONDS );
    set_transient( 'petling_vp_short_' . $short_id, $url, DAY_IN_SECONDS );

    return $data;
}
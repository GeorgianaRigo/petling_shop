<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// =========================================================================
// 1. ΕΛΕΓΧΟΣ ΠΡΟΣΒΑΣΗΣ & ΚΑΤΑΣΤΑΣΗΣ ΧΡΗΣΤΗ
// =========================================================================
function petling_vet_history_get_settings() {
    return [
        'mode'            => get_option( 'petling_vet_history_access_mode', 'selected' ), // selected | all | monetized
        'trial_days'      => max( 0, intval( get_option( 'petling_vet_trial_days', 30 ) ) ),
        'min_order'       => max( 0, floatval( get_option( 'petling_vet_min_order_amount', 25 ) ) ),
        'pass_product_id' => max( 0, intval( get_option( 'petling_vet_pass_product_id', 0 ) ) ),
    ];
}

function petling_vet_history_get_access_status( $user_id, $init_trial = false ) {
    $denied = [
        'has_access'  => false,
        'can_see_tab' => false,
        'state'       => 'denied',
        'expires_at'  => 0,
        'days_left'   => 0,
        'label'       => 'Χωρίς πρόσβαση',
    ];

    if ( ! $user_id ) return $denied;

    $user = get_userdata( $user_id );
    if ( ! $user ) return $denied;

    // 1. Διαχειριστές: πάντα ενεργοί
    if ( user_can( $user, 'manage_options' ) ) {
        return [
            'has_access'  => true,
            'can_see_tab' => true,
            'state'       => 'admin',
            'expires_at'  => 0,
            'days_left'   => 0,
            'label'       => '👑 Διαχειριστής',
        ];
    }

    // 2. Χειροκίνητο κλείδωμα από Admin (ισχύει σε όλες τις λειτουργίες)
    $manual_status = get_user_meta( $user_id, 'petling_vet_access_status', true );
    if ( $manual_status === 'blocked' ) {
        return [
            'has_access'  => false,
            'can_see_tab' => false,
            'state'       => 'blocked',
            'expires_at'  => 0,
            'days_left'   => 0,
            'label'       => '⛔ Κλειδωμένος',
        ];
    }

    // 3. Χειροκίνητο Μόνιμο VIP από Admin
    if ( $manual_status === 'vip' ) {
        return [
            'has_access'  => true,
            'can_see_tab' => true,
            'state'       => 'vip',
            'expires_at'  => 0,
            'days_left'   => 0,
            'label'       => '⭐ Μόνιμο VIP',
        ];
    }

    $settings = petling_vet_history_get_settings();
    $mode     = $settings['mode'];

    // 4. Ενεργή χρονική πρόσβαση (από παραγγελία, αγορά Pass ή +1 έτος από Admin)
    $until = intval( get_user_meta( $user_id, 'petling_vet_access_until', true ) );
    if ( $until > time() ) {
        $days_left = max( 1, (int) ceil( ( $until - time() ) / DAY_IN_SECONDS ) );
        return [
            'has_access'  => true,
            'can_see_tab' => true,
            'state'       => 'active',
            'expires_at'  => $until,
            'days_left'   => $days_left,
            'label'       => '✅ Ενεργό έως ' . wp_date( 'd/m/Y', $until ),
        ];
    }

    // 5. Λειτουργία: Δωρεάν για όλους
    if ( $mode === 'all' ) {
        return [
            'has_access'  => true,
            'can_see_tab' => true,
            'state'       => 'free_all',
            'expires_at'  => 0,
            'days_left'   => 0,
            'label'       => '🌍 Δωρεάν (Live)',
        ];
    }

    // 6. Λειτουργία: Beta (Επιλεγμένα Emails)
    if ( $mode === 'selected' ) {
        if ( ! empty( $user->user_email ) ) {
            $allowed_raw = get_option( 'petling_vet_history_allowed_emails', '' );
            $allowed     = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) $allowed_raw ) ) );
            if ( in_array( strtolower( $user->user_email ), array_map( 'strtolower', $allowed ), true ) ) {
                return [
                    'has_access'  => true,
                    'can_see_tab' => true,
                    'state'       => 'beta_allowed',
                    'expires_at'  => 0,
                    'days_left'   => 0,
                    'label'       => '🧪 Beta (Email)',
                ];
            }
        }
        return [
            'has_access'  => false,
            'can_see_tab' => false,
            'state'       => 'beta_denied',
            'expires_at'  => 0,
            'days_left'   => 0,
            'label'       => '🔒 Εκτός Beta',
        ];
    }

    // 7. Λειτουργία: Εμπορικό Μοντέλο (Trial + Νέες Παραγγελίες / Ετήσιο Pass)
    $trial_days = $settings['trial_days'];
    if ( $trial_days > 0 ) {
        $trial_start = intval( get_user_meta( $user_id, 'petling_vet_trial_start', true ) );
        if ( $trial_start <= 0 ) {
            if ( $init_trial ) {
                $trial_start = time();
                update_user_meta( $user_id, 'petling_vet_trial_start', $trial_start );
            } else {
                return [
                    'has_access'  => true,
                    'can_see_tab' => true,
                    'state'       => 'trial_ready',
                    'expires_at'  => 0,
                    'days_left'   => $trial_days,
                    'label'       => '⏳ Δοκιμαστικό (' . $trial_days . ' ημ. διαθέσιμες)',
                ];
            }
        }

        $trial_end = $trial_start + ( $trial_days * DAY_IN_SECONDS );
        if ( $trial_end > time() ) {
            $days_left = max( 1, (int) ceil( ( $trial_end - time() ) / DAY_IN_SECONDS ) );
            return [
                'has_access'  => true,
                'can_see_tab' => true,
                'state'       => 'trial',
                'expires_at'  => $trial_end,
                'days_left'   => $days_left,
                'label'       => '⏳ Δοκιμαστικό (' . $days_left . ' ημ. ακόμα)',
            ];
        }
    }

    return [
        'has_access'  => false,
        'can_see_tab' => true,
        'state'       => 'expired',
        'expires_at'  => $until,
        'days_left'   => 0,
        'label'       => '⌛ Έληξε',
    ];
}

function petling_vet_history_has_access( $user_id ) {
    $status = petling_vet_history_get_access_status( $user_id, false );
    return ! empty( $status['has_access'] );
}

function petling_vet_history_can_see_tab( $user_id ) {
    $status = petling_vet_history_get_access_status( $user_id, false );
    return ! empty( $status['can_see_tab'] );
}

function petling_vet_pass_already_covered( $user_id ) {
    if ( ! $user_id ) return false;
    $st = petling_vet_history_get_access_status( $user_id, false );
    return in_array( $st['state'], [ 'admin', 'vip', 'active' ], true );
}

// =========================================================================
// 2. ΑΥΤΟΜΑΤΟ ΞΕΚΛΕΙΔΩΜΑ ΑΠΟ ΝΕΕΣ ΠΑΡΑΓΓΕΛΙΕΣ WOOCOMMERCE
// =========================================================================
add_action( 'woocommerce_order_status_processing', 'petling_vet_history_grant_on_order', 20 );
add_action( 'woocommerce_order_status_completed', 'petling_vet_history_grant_on_order', 20 );
function petling_vet_history_grant_on_order( $order_id ) {
    if ( ! function_exists( 'wc_get_order' ) ) return;
    $order = wc_get_order( $order_id );
    if ( ! $order || ! is_a( $order, 'WC_Order' ) ) return;

    if ( $order->get_meta( '_petling_vet_pass_granted' ) === 'yes' ) return;

    $user_id = $order->get_user_id();
    if ( ! $user_id && $order->get_billing_email() ) {
        $u = get_user_by( 'email', $order->get_billing_email() );
        if ( $u ) $user_id = $u->ID;
    }
    if ( ! $user_id ) return;

    // Αν ο χρήστης έχει κλειδωθεί χειροκίνητα από Admin, δεν ξεκλειδώνει αυτόματα
    if ( get_user_meta( $user_id, 'petling_vet_access_status', true ) === 'blocked' ) return;

    $settings        = petling_vet_history_get_settings();
    $pass_product_id = $settings['pass_product_id'];
    $min_order       = $settings['min_order'];

    $bought_pass = false;
    if ( $pass_product_id > 0 ) {
        foreach ( $order->get_items() as $item ) {
            if ( method_exists( $item, 'get_product_id' ) && intval( $item->get_product_id() ) === $pass_product_id ) {
                $bought_pass = true;
                break;
            }
        }
    }

    $products_total = (float) $order->get_total() - (float) $order->get_shipping_total() - (float) $order->get_shipping_tax();
    $qualifies_shop = ( $min_order > 0 && $products_total >= $min_order );

    if ( ! $bought_pass && ! $qualifies_shop ) return;

    $current_until = intval( get_user_meta( $user_id, 'petling_vet_access_until', true ) );
    if ( $bought_pass ) {
        $base_ts   = max( time(), $current_until );
        $new_until = $base_ts + YEAR_IN_SECONDS;
        $note_msg  = 'Petling Vet Pass: Ενεργοποιήθηκε ετήσια πρόσβαση (αγορά Pass) έως ' . wp_date( 'd/m/Y', $new_until ) . '.';
    } else {
        $new_until = max( $current_until, time() + YEAR_IN_SECONDS );
        $note_msg  = 'Petling Vet Pass: Ξεκλειδώθηκε δωρεάν πρόσβαση 12 μηνών (παραγγελία ≥ ' . number_format( $min_order, 0 ) . '€) έως ' . wp_date( 'd/m/Y', $new_until ) . '.';
    }

    update_user_meta( $user_id, 'petling_vet_access_until', $new_until );
    $order->update_meta_data( '_petling_vet_pass_granted', 'yes' );
    $order->save();
    $order->add_order_note( $note_msg );
}

// =========================================================================
// 2B. ΕΛΕΓΧΟΣ ΣΤΗ ΣΕΛΙΔΑ ΠΡΟΪΟΝΤΟΣ & ΚΑΛΑΘΙΟΥ (ΛΟΓΑΡΙΑΣΜΟΣ ΠΡΩΤΑ)
// =========================================================================
add_action( 'woocommerce_single_product_summary', 'petling_vet_pass_auth_gate_notice', 29 );
function petling_vet_pass_auth_gate_notice() {
    if ( ! function_exists( 'is_product' ) || ! is_product() ) return;
    global $product;
    if ( ! $product || ! is_a( $product, 'WC_Product' ) ) return;

    $settings = petling_vet_history_get_settings();
    if ( $settings['pass_product_id'] <= 0 || (int) $product->get_id() !== (int) $settings['pass_product_id'] ) {
        return;
    }

    if ( ! is_user_logged_in() ) {
        $return_url = get_permalink( $product->get_id() );
        $account_id = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'myaccount' ) : 0;
        $base_acc   = $account_id > 0 ? get_permalink( $account_id ) : home_url( '/my-account/' );
        $login_url  = add_query_arg( 'redirect_to', rawurlencode( $return_url ), $base_acc );

        echo '<div class="woocommerce-info" style="margin:14px 0; padding:14px 16px; border-radius:8px;">';
        echo '<strong>Απαιτείται λογαριασμός Petling:</strong> Συνδέσου ή δημιούργησε λογαριασμό πρώτα, ώστε η ετήσια πρόσβαση να συνδεθεί με το προφίλ σου.';
        echo '<div style="margin-top:10px;"><a class="button alt" href="' . esc_url( $login_url ) . '">Σύνδεση ή Εγγραφή πρώτα</a></div>';
        echo '</div>';
        return;
    }

    $user_id = get_current_user_id();
    if ( petling_vet_pass_already_covered( $user_id ) ) {
        $st = petling_vet_history_get_access_status( $user_id, false );
        echo '<div class="woocommerce-message" style="margin:14px 0; padding:14px 16px; border-radius:8px;">';
        echo '<strong>Έχεις ήδη ενεργή πρόσβαση:</strong> ' . esc_html( $st['label'] ) . '. Δεν χρειάζεται νέα αγορά όσο ισχύει.';
        echo '</div>';
    }
}

add_filter( 'woocommerce_is_purchasable', 'petling_vet_pass_is_purchasable', 20, 2 );
function petling_vet_pass_is_purchasable( $purchasable, $product ) {
    if ( ! $purchasable || ! $product || ! is_a( $product, 'WC_Product' ) ) return $purchasable;
    $settings = petling_vet_history_get_settings();
    if ( $settings['pass_product_id'] <= 0 || (int) $product->get_id() !== (int) $settings['pass_product_id'] ) {
        return $purchasable;
    }

    if ( ! is_user_logged_in() ) {
        return false;
    }
    if ( petling_vet_pass_already_covered( get_current_user_id() ) ) {
        return false;
    }
    return true;
}

add_filter( 'woocommerce_add_to_cart_validation', 'petling_vet_pass_validate_cart', 20, 3 );
function petling_vet_pass_validate_cart( $passed, $product_id, $quantity ) {
    $settings = petling_vet_history_get_settings();
    if ( $settings['pass_product_id'] <= 0 || (int) $product_id !== (int) $settings['pass_product_id'] ) {
        return $passed;
    }

    if ( ! is_user_logged_in() ) {
        wc_add_notice( 'Συνδέσου ή δημιούργησε λογαριασμό πρώτα για να αποκτήσεις το Ψηφιακό Βιβλιάριο Υγείας.', 'error' );
        return false;
    }

    if ( petling_vet_pass_already_covered( get_current_user_id() ) ) {
        wc_add_notice( 'Έχεις ήδη ενεργή ετήσια ή VIP πρόσβαση στο Ιστορικό & Vet Pass.', 'notice' );
        return false;
    }

    return $passed;
}

// =========================================================================
// 3. ΚΑΘΑΡΙΣΜΟΣ ΙΑΤΡΙΚΩΝ ΔΕΔΟΜΕΝΩΝ (Χειροκίνητα ή κατά τη διαγραφή χρήστη)
// =========================================================================
function petling_vet_history_wipe_user_medical_data( $user_id ) {
    global $wpdb;
    $user_id = intval( $user_id );
    if ( $user_id <= 0 ) return;

    $pets = get_user_meta( $user_id, 'petling_pets', true );
    if ( is_array( $pets ) ) {
        foreach ( $pets as $p ) {
            if ( ! empty( $p['id'] ) ) {
                $pet_id = sanitize_text_field( $p['id'] );
                $wpdb->delete( $wpdb->prefix . 'petling_vaccines', [ 'pet_unique_id' => $pet_id ], [ '%s' ] );
                $wpdb->delete( $wpdb->prefix . 'petling_vet_notes', [ 'pet_unique_id' => $pet_id ], [ '%s' ] );
                delete_transient( 'petling_vp3_pet_' . substr( hash( 'sha256', (string) $pet_id ), 0, 24 ) );
            }
        }
    }

    $meta_keys = [
        'petling_pets',
        'petling_vets',
        'petling_cal_synced',
        'petling_cal_prompted',
        'petling_vet_access_status',
        'petling_vet_access_until',
        'petling_vet_trial_start',
    ];
    foreach ( $meta_keys as $mk ) {
        delete_user_meta( $user_id, $mk );
    }
}

add_action( 'delete_user', 'petling_vet_history_wipe_user_medical_data' );

// =========================================================================
// 4. ΥΠΟΜΕΝΟΥ & ΣΕΛΙΔΑ ΔΙΑΧΕΙΡΙΣΗΣ ΣΤΟ WP ADMIN
// =========================================================================
add_action( 'admin_menu', 'petling_vet_history_admin_menu', 99 );
function petling_vet_history_admin_menu() {
    add_submenu_page(
        'petling-main',
        'Ιστορικό & Vet Pass',
        'Ιστορικό / Vet Pass',
        'manage_options',
        'petling-vet-history-access',
        'petling_vet_history_settings_page'
    );
}

function petling_vet_history_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;

    $notice_msg = '';

    // Α. Αποθήκευση Γενικών Ρυθμίσεων
    if ( isset( $_POST['petling_vet_history_save'] ) && check_admin_referer( 'petling_vet_history_nonce' ) ) {
        $mode = isset( $_POST['access_mode'] ) ? sanitize_key( wp_unslash( $_POST['access_mode'] ) ) : 'selected';
        if ( ! in_array( $mode, [ 'selected', 'all', 'monetized' ], true ) ) {
            $mode = 'selected';
        }
        update_option( 'petling_vet_history_access_mode', $mode );

        if ( isset( $_POST['allowed_emails'] ) ) {
            update_option( 'petling_vet_history_allowed_emails', sanitize_textarea_field( wp_unslash( $_POST['allowed_emails'] ) ) );
        }
        if ( isset( $_POST['trial_days'] ) ) {
            update_option( 'petling_vet_trial_days', max( 0, min( 365, intval( $_POST['trial_days'] ) ) ) );
        }
        if ( isset( $_POST['min_order_amount'] ) ) {
            $raw_min = str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST['min_order_amount'] ) ) );
            update_option( 'petling_vet_min_order_amount', max( 0, floatval( $raw_min ) ) );
        }
        if ( isset( $_POST['pass_product_id'] ) ) {
            update_option( 'petling_vet_pass_product_id', max( 0, intval( $_POST['pass_product_id'] ) ) );
        }

        $notice_msg = 'Οι ρυθμίσεις πρόσβασης αποθηκεύτηκαν επιτυχώς.';
    }

    // Β. Ενέργειες σε συγκεκριμένο χρήστη (+1 Έτος / VIP / Κλείδωμα / Ξεκλείδωμα / Καθαρισμός)
    if ( isset( $_POST['petling_vp_user_action'], $_POST['target_user_id'] ) && check_admin_referer( 'petling_vp_user_mgmt' ) ) {
        $target_uid = intval( $_POST['target_user_id'] );
        $act        = sanitize_key( wp_unslash( $_POST['petling_vp_user_action'] ) );
        $target_usr = get_userdata( $target_uid );

        if ( $target_usr && ! user_can( $target_usr, 'manage_options' ) ) {
            if ( $act === 'grant_year' ) {
                delete_user_meta( $target_uid, 'petling_vet_access_status' );
                $curr  = intval( get_user_meta( $target_uid, 'petling_vet_access_until', true ) );
                $until = max( time(), $curr ) + YEAR_IN_SECONDS;
                update_user_meta( $target_uid, 'petling_vet_access_until', $until );
                $notice_msg = 'Ενεργοποιήθηκε πρόσβαση έως ' . wp_date( 'd/m/Y', $until ) . ' για ' . $target_usr->user_email . '.';
            } elseif ( $act === 'grant_vip' ) {
                update_user_meta( $target_uid, 'petling_vet_access_status', 'vip' );
                $notice_msg = 'Ο χρήστης ' . $target_usr->user_email . ' ορίστηκε ως Μόνιμο VIP.';
            } elseif ( $act === 'block_user' ) {
                update_user_meta( $target_uid, 'petling_vet_access_status', 'blocked' );
                $notice_msg = 'Κλειδώθηκε η πρόσβαση στο Ιστορικό & Vet Pass για ' . $target_usr->user_email . '.';
            } elseif ( $act === 'unblock_user' ) {
                delete_user_meta( $target_uid, 'petling_vet_access_status' );
                $notice_msg = 'Ξεκλειδώθηκε ο χρήστης ' . $target_usr->user_email . '.';
            } elseif ( $act === 'wipe_data' ) {
                petling_vet_history_wipe_user_medical_data( $target_uid );
                $notice_msg = 'Διαγράφηκαν όλα τα δεδομένα κατοικιδίων και το ιατρικό ιστορικό του ' . $target_usr->user_email . ' (ο λογαριασμός e-shop παρέμεινε ενεργός).';
            }
        }
    }

    $settings       = petling_vet_history_get_settings();
    $current_mode   = $settings['mode'];
    $current_emails = get_option( 'petling_vet_history_allowed_emails', '' );

    // Αναζήτηση & Λίστα Χρηστών
    $search = isset( $_GET['vp_search'] ) ? sanitize_text_field( wp_unslash( $_GET['vp_search'] ) ) : '';
    $filter = isset( $_GET['vp_filter'] ) ? sanitize_key( wp_unslash( $_GET['vp_filter'] ) ) : 'all';
    $paged  = max( 1, intval( $_GET['vp_paged'] ?? 1 ) );
    $limit  = 25;

    $query_args = [
        'number'  => $limit,
        'offset'  => ( $paged - 1 ) * $limit,
        'orderby' => 'registered',
        'order'   => 'DESC',
    ];
    if ( $search !== '' ) {
        $query_args['search']         = '*' . $search . '*';
        $query_args['search_columns'] = [ 'user_login', 'user_email', 'display_name' ];
    }
    if ( $filter === 'vip' ) {
        $query_args['meta_key']   = 'petling_vet_access_status';
        $query_args['meta_value'] = 'vip';
    } elseif ( $filter === 'blocked' ) {
        $query_args['meta_key']   = 'petling_vet_access_status';
        $query_args['meta_value'] = 'blocked';
    } elseif ( $filter === 'has_pets' ) {
        $query_args['meta_key']     = 'petling_pets';
        $query_args['meta_compare'] = 'EXISTS';
    } elseif ( $filter === 'active_paid' ) {
        $query_args['meta_query'] = [
            [
                'key'     => 'petling_vet_access_until',
                'value'   => time(),
                'compare' => '>',
                'type'    => 'NUMERIC',
            ],
        ];
    }

    $user_query  = new WP_User_Query( $query_args );
    $users_list  = $user_query->get_results();
    $total_users = $user_query->get_total();
    $total_pages = max( 1, (int) ceil( $total_users / $limit ) );
    $base_url    = admin_url( 'admin.php?page=petling-vet-history-access' );
    ?>
    <div class="wrap">
        <h1 class="wp-heading-inline">Διαχείριση Πρόσβασης — Ιστορικό &amp; Vet Pass</h1>
        <hr class="wp-header-end">

        <?php if ( $notice_msg !== '' ) : ?>
            <div class="notice notice-success is-dismissible"><p><strong><?php echo esc_html( $notice_msg ); ?></strong></p></div>
        <?php endif; ?>

        <!-- ΕΝΟΤΗΤΑ 1: ΡΥΘΜΙΣΕΙΣ ΠΡΟΣΒΑΣΗΣ -->
        <form method="post" action="" style="background:#fff; padding:22px 24px; border:1px solid #ccd0d4; border-radius:8px; max-width:820px; margin-top:16px;">
            <?php wp_nonce_field( 'petling_vet_history_nonce' ); ?>

            <h2 style="margin-top:0; color:#43282F; font-size:17px;">⚙️ Τρόπος Λειτουργίας</h2>

            <label style="display:block; padding:12px 14px; border:1px solid <?php echo $current_mode === 'selected' ? '#C7B297' : '#ddd'; ?>; background:<?php echo $current_mode === 'selected' ? '#fdfaf5' : '#fff'; ?>; border-radius:6px; margin-bottom:10px; cursor:pointer;">
                <input type="radio" name="access_mode" value="selected" class="petling-access-radio" <?php checked( $current_mode, 'selected' ); ?> style="margin-right:8px;">
                <strong>🔒 Μόνο σε επιλεγμένα Emails (Beta)</strong>
                <span style="display:block; margin-left:24px; margin-top:3px; color:#666; font-size:13px;">Πρόσβαση μόνο στους Διαχειριστές, στα emails της λίστας και σε όσους εγκρίνετε χειροκίνητα από τον πίνακα χρηστών.</span>
            </label>

            <label style="display:block; padding:12px 14px; border:1px solid <?php echo $current_mode === 'all' ? '#5b9a68' : '#ddd'; ?>; background:<?php echo $current_mode === 'all' ? '#eef7ee' : '#fff'; ?>; border-radius:6px; margin-bottom:10px; cursor:pointer;">
                <input type="radio" name="access_mode" value="all" class="petling-access-radio" <?php checked( $current_mode, 'all' ); ?> style="margin-right:8px;">
                <strong>🌍 Δωρεάν σε όλους τους εγγεγραμμένους χρήστες</strong>
                <span style="display:block; margin-left:24px; margin-top:3px; color:#666; font-size:13px;">Ανοιχτό δωρεάν σε όλους (εκτός από όσους έχετε κλειδώσει χειροκίνητα).</span>
            </label>

            <label style="display:block; padding:12px 14px; border:1px solid <?php echo $current_mode === 'monetized' ? '#43282F' : '#ddd'; ?>; background:<?php echo $current_mode === 'monetized' ? '#f7f2f3' : '#fff'; ?>; border-radius:6px; margin-bottom:16px; cursor:pointer;">
                <input type="radio" name="access_mode" value="monetized" class="petling-access-radio" <?php checked( $current_mode, 'monetized' ); ?> style="margin-right:8px;">
                <strong>💳 Εμπορικό Μοντέλο (Δοκιμαστικό + Δωρεάν με παραγγελία ή Ετήσιο Pass)</strong>
                <span style="display:block; margin-left:24px; margin-top:3px; color:#666; font-size:13px;">Δωρεάν δοκιμή για κάθε νέο χρήστη, αυτόματη δωρεάν επέκταση 12 μηνών με κάθε νέα παραγγελία από το ποσό που ορίζετε ή αγορά του εικονικού Ετήσιου Pass.</span>
            </label>

            <!-- Πεδία για Beta -->
            <div id="petling-allowed-emails-wrap" style="display:<?php echo $current_mode === 'selected' ? 'block' : 'none'; ?>; padding-top:14px; border-top:1px dashed #e2d4c0; margin-bottom:14px;">
                <label for="allowed_emails" style="font-weight:bold; display:block; margin-bottom:6px;">Επιτρεπόμενα Emails Πελατών (ένα ανά γραμμή):</label>
                <textarea name="allowed_emails" id="allowed_emails" rows="6" style="width:100%; border:1px solid #ddd; font-family:monospace; padding:10px;" placeholder="pelatis1@example.com&#10;pelatis2@example.com"><?php echo esc_textarea( $current_emails ); ?></textarea>
            </div>

            <!-- Πεδία για Εμπορικό Μοντέλο -->
            <div id="petling-monetized-wrap" style="display:<?php echo $current_mode === 'monetized' ? 'block' : 'none'; ?>; padding:16px; background:#fdfaf5; border:1px solid #e2d4c0; border-radius:6px; margin-bottom:14px;">
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:16px;">
                    <div>
                        <label for="trial_days" style="font-weight:bold; display:block; margin-bottom:5px;">⏳ Ημέρες Δωρεάν Δοκιμής</label>
                        <input type="number" id="trial_days" name="trial_days" min="0" max="365" value="<?php echo esc_attr( $settings['trial_days'] ); ?>" style="width:100%;">
                        <p class="description">Προεπιλογή: 30 μέρες (0 = χωρίς trial).</p>
                    </div>
                    <div>
                        <label for="min_order_amount" style="font-weight:bold; display:block; margin-bottom:5px;">🛒 Ελάχιστη Παραγγελία (€)</label>
                        <input type="number" step="0.5" id="min_order_amount" name="min_order_amount" min="0" value="<?php echo esc_attr( $settings['min_order'] ); ?>" style="width:100%;">
                        <p class="description">Ποσό προϊόντων (χωρίς μεταφορικά) για δώρο 12 μήνες.</p>
                    </div>
                    <div>
                        <label for="pass_product_id" style="font-weight:bold; display:block; margin-bottom:5px;">💳 ID Προϊόντος Ετήσιου Pass</label>
                        <input type="number" id="pass_product_id" name="pass_product_id" min="0" value="<?php echo esc_attr( $settings['pass_product_id'] ); ?>" style="width:100%;">
                        <p class="description">
                            <?php
                            if ( $settings['pass_product_id'] > 0 ) {
                                $prod_title = get_the_title( $settings['pass_product_id'] );
                                echo $prod_title ? '✅ Συνδεδεμένο: <strong>' . esc_html( $prod_title ) . '</strong>' : '⚠️ Δεν βρέθηκε προϊόν με αυτό το ID.';
                            } else {
                                echo 'Φτιάξτε ένα απλό εικονικό προϊόν (π.χ. 9,90€) και βάλτε εδώ το ID του.';
                            }
                            ?>
                        </p>
                    </div>
                </div>
            </div>

            <p style="margin-top:16px; margin-bottom:0;"><?php submit_button( 'Αποθήκευση Ρυθμίσεων', 'primary', 'petling_vet_history_save', false ); ?></p>
        </form>

        <!-- ΕΝΟΤΗΤΑ 2: ΔΙΑΧΕΙΡΙΣΗ ΧΡΗΣΤΩΝ -->
        <div style="background:#fff; padding:22px 24px; border:1px solid #ccd0d4; border-radius:8px; margin-top:24px;">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:16px;">
                <h2 style="margin:0; color:#43282F; font-size:17px;">👥 Διαχείριση Χρηστών (<?php echo intval( $total_users ); ?>)</h2>
                <form method="get" action="" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                    <input type="hidden" name="page" value="petling-vet-history-access">
                    <select name="vp_filter">
                        <option value="all" <?php selected( $filter, 'all' ); ?>>Όλοι οι χρήστες</option>
                        <option value="has_pets" <?php selected( $filter, 'has_pets' ); ?>>Έχουν κατοικίδιο</option>
                        <option value="active_paid" <?php selected( $filter, 'active_paid' ); ?>>Ενεργοί (12μηνο)</option>
                        <option value="vip" <?php selected( $filter, 'vip' ); ?>>⭐ Μόνιμο VIP</option>
                        <option value="blocked" <?php selected( $filter, 'blocked' ); ?>>⛔ Κλειδωμένοι</option>
                    </select>
                    <input type="search" name="vp_search" value="<?php echo esc_attr( $search ); ?>" placeholder="Αναζήτηση email ή ονόματος..." style="min-width:220px;">
                    <button type="submit" class="button">Αναζήτηση</button>
                    <?php if ( $search !== '' || $filter !== 'all' ) : ?>
                        <a href="<?php echo esc_url( $base_url ); ?>" class="button">Καθαρισμός</a>
                    <?php endif; ?>
                </form>
            </div>

            <table class="widefat striped" style="border-radius:6px; overflow:hidden;">
                <thead>
                    <tr>
                        <th>Χρήστης</th>
                        <th style="width:110px;">Κατοικίδια</th>
                        <th style="width:230px;">Κατάσταση Πρόσβασης</th>
                        <th>Ενέργειες Διαχείρισης</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ( empty( $users_list ) ) : ?>
                    <tr><td colspan="4" style="text-align:center; padding:20px; color:#777;">Δεν βρέθηκαν χρήστες με αυτά τα κριτήρια.</td></tr>
                <?php else : foreach ( $users_list as $u ) :
                    $st         = petling_vet_history_get_access_status( $u->ID, false );
                    $pets       = get_user_meta( $u->ID, 'petling_pets', true );
                    $pets_count = is_array( $pets ) ? count( $pets ) : 0;
                    $is_admin   = user_can( $u, 'manage_options' );
                    $is_blocked = ( $st['state'] === 'blocked' );
                    $is_vip     = ( $st['state'] === 'vip' );

                    $badge_bg  = '#eef7ee';
                    $badge_col = '#2e663a';
                    if ( in_array( $st['state'], [ 'blocked', 'expired', 'beta_denied', 'denied' ], true ) ) {
                        $badge_bg  = '#fbe9e7';
                        $badge_col = '#a11212';
                    } elseif ( in_array( $st['state'], [ 'trial', 'trial_ready' ], true ) ) {
                        $badge_bg  = '#fff5e6';
                        $badge_col = '#9a6100';
                    } elseif ( $st['state'] === 'vip' || $st['state'] === 'admin' ) {
                        $badge_bg  = '#f4edf0';
                        $badge_col = '#43282F';
                    }
                ?>
                    <tr>
                        <td>
                            <strong><?php echo esc_html( $u->display_name ); ?></strong><br>
                            <span style="color:#666; font-size:12.5px;"><?php echo esc_html( $u->user_email ); ?></span>
                        </td>
                        <td>
                            <?php echo $pets_count > 0 ? '🐾 ' . intval( $pets_count ) : '<span style="color:#aaa;">—</span>'; ?>
                        </td>
                        <td>
                            <span style="display:inline-block; padding:4px 10px; border-radius:999px; font-size:12px; font-weight:600; background:<?php echo esc_attr( $badge_bg ); ?>; color:<?php echo esc_attr( $badge_col ); ?>;">
                                <?php echo esc_html( $st['label'] ); ?>
                            </span>
                        </td>
                        <td>
                            <?php if ( $is_admin ) : ?>
                                <span style="color:#888; font-size:12.5px;">Πάντα ενεργός (Διαχειριστής)</span>
                            <?php else : ?>
                                <div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
                                    <form method="post" action="" style="display:inline;">
                                        <?php wp_nonce_field( 'petling_vp_user_mgmt' ); ?>
                                        <input type="hidden" name="target_user_id" value="<?php echo esc_attr( $u->ID ); ?>">
                                        <button type="submit" name="petling_vp_user_action" value="grant_year" class="button button-small">✅ +1 Έτος</button>
                                    </form>

                                    <?php if ( ! $is_vip ) : ?>
                                        <form method="post" action="" style="display:inline;">
                                            <?php wp_nonce_field( 'petling_vp_user_mgmt' ); ?>
                                            <input type="hidden" name="target_user_id" value="<?php echo esc_attr( $u->ID ); ?>">
                                            <button type="submit" name="petling_vp_user_action" value="grant_vip" class="button button-small">⭐ Μόνιμο VIP</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ( $is_blocked ) : ?>
                                        <form method="post" action="" style="display:inline;">
                                            <?php wp_nonce_field( 'petling_vp_user_mgmt' ); ?>
                                            <input type="hidden" name="target_user_id" value="<?php echo esc_attr( $u->ID ); ?>">
                                            <button type="submit" name="petling_vp_user_action" value="unblock_user" class="button button-small">🔓 Ξεκλείδωμα</button>
                                        </form>
                                    <?php else : ?>
                                        <form method="post" action="" style="display:inline;" onsubmit="return confirm('Να κλειδωθεί η πρόσβαση στο Ιστορικό & Vet Pass για αυτόν τον χρήστη;');">
                                            <?php wp_nonce_field( 'petling_vp_user_mgmt' ); ?>
                                            <input type="hidden" name="target_user_id" value="<?php echo esc_attr( $u->ID ); ?>">
                                            <button type="submit" name="petling_vp_user_action" value="block_user" class="button button-small" style="color:#a11212; border-color:#e5b4b4;">⛔ Κλείδωμα</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ( $pets_count > 0 ) : ?>
                                        <form method="post" action="" style="display:inline;" onsubmit="return confirm('ΠΡΟΣΟΧΗ: Θα διαγραφούν ΟΡΙΣΤΙΚΑ τα κατοικίδια και όλο το ιατρικό ιστορικό αυτού του χρήστη (ο λογαριασμός e-shop θα μείνει ενεργός). Συνέχεια;');">
                                            <?php wp_nonce_field( 'petling_vp_user_mgmt' ); ?>
                                            <input type="hidden" name="target_user_id" value="<?php echo esc_attr( $u->ID ); ?>">
                                            <button type="submit" name="petling_vp_user_action" value="wipe_data" class="button button-small" style="color:#888;">🗑️ Καθαρισμός</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>

            <?php if ( $total_pages > 1 ) : ?>
                <div class="tablenav bottom" style="margin-top:12px;">
                    <div class="tablenav-pages">
                        <?php
                        echo wp_kses_post( paginate_links( [
                            'base'      => add_query_arg( 'vp_paged', '%#%' ),
                            'format'    => '',
                            'current'   => $paged,
                            'total'     => $total_pages,
                            'prev_text' => '&laquo;',
                            'next_text' => '&raquo;',
                        ] ) );
                        ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
    (function() {
        var radios = document.querySelectorAll('.petling-access-radio');
        var emailWrap = document.getElementById('petling-allowed-emails-wrap');
        var monWrap   = document.getElementById('petling-monetized-wrap');
        function syncPanels() {
            var checked = document.querySelector('.petling-access-radio:checked');
            var val = checked ? checked.value : 'selected';
            if (emailWrap) emailWrap.style.display = (val === 'selected') ? 'block' : 'none';
            if (monWrap)   monWrap.style.display   = (val === 'monetized') ? 'block' : 'none';
        }
        radios.forEach(function(r) { r.addEventListener('change', syncPanels); });
    })();
    </script>
    <?php
}
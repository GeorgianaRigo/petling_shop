<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// 1. Έλεγχος πρόσβασης (όλοι οι χρήστες ή επιλεγμένα emails)
function petling_vet_history_has_access( $user_id ) {
    if ( ! $user_id ) return false;

    $user = get_userdata( $user_id );
    if ( ! $user ) return false;

    // Οι Διαχειριστές βλέπουν πάντα τη λειτουργία
    if ( user_can( $user, 'manage_options' ) ) return true;

    // Αν είναι ενεργό για όλους τους εγγεγραμμένους χρήστες
    $access_mode = get_option( 'petling_vet_history_access_mode', 'selected' );
    if ( $access_mode === 'all' ) return true;

    if ( empty( $user->user_email ) ) return false;

    // Παίρνουμε τα επιτρεπόμενα emails από τη ΒΔ
    $allowed_emails_raw = get_option( 'petling_vet_history_allowed_emails', '' );
    $allowed_emails     = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) $allowed_emails_raw ) ) );

    return in_array( strtolower( $user->user_email ), array_map( 'strtolower', $allowed_emails ), true );
}

// 2. Προσθήκη Υπομενού στο Κεντρικό "Petling" Menu
add_action( 'admin_menu', 'petling_vet_history_admin_menu', 99 );
function petling_vet_history_admin_menu() {
    // Το 'petling-main' είναι το slug του Petling Core System
    add_submenu_page(
        'petling-main',
        'Ιστορικό & Vet Pass',
        'Ιστορικό / Vet Pass',
        'manage_options',
        'petling-vet-history-access',
        'petling_vet_history_settings_page'
    );
}

// 3. Η σελίδα Ρυθμίσεων στο Admin
function petling_vet_history_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;

    if ( isset( $_POST['petling_vet_history_save'] ) && check_admin_referer( 'petling_vet_history_nonce' ) ) {
        $mode = isset( $_POST['access_mode'] ) ? sanitize_key( wp_unslash( $_POST['access_mode'] ) ) : 'selected';
        if ( ! in_array( $mode, [ 'selected', 'all' ], true ) ) {
            $mode = 'selected';
        }
        update_option( 'petling_vet_history_access_mode', $mode );

        if ( isset( $_POST['allowed_emails'] ) ) {
            $emails = sanitize_textarea_field( wp_unslash( $_POST['allowed_emails'] ) );
            update_option( 'petling_vet_history_allowed_emails', $emails );
        }

        echo '<div class="notice notice-success is-dismissible"><p><strong>Αποθηκεύτηκε!</strong> Οι ρυθμίσεις πρόσβασης ενημερώθηκαν.</p></div>';
    }

    $current_mode   = get_option( 'petling_vet_history_access_mode', 'selected' );
    $current_emails = get_option( 'petling_vet_history_allowed_emails', '' );
    $is_all         = ( $current_mode === 'all' );
    ?>
    <div class="wrap">
        <h1 class="wp-heading-inline">Διαχείριση Πρόσβασης - Ιστορικό &amp; Vet Pass</h1>
        <hr class="wp-header-end">

        <?php if ( $is_all ) : ?>
            <div class="notice notice-success" style="padding:15px; border-left-color:#5b9a68; margin-top:20px;">
                <h3 style="margin-top:0; color:#2e663a;">🌍 Ενεργό για όλους τους χρήστες (Live)</h3>
                <p style="margin-bottom:0;">Η ενότητα <strong>«Τα Κατοικίδιά μου»</strong>, το Ιατρικό Ιστορικό και το Vet Pass είναι ορατά σε <strong>όλους τους εγγεγραμμένους πελάτες</strong> του e-shop.</p>
            </div>
        <?php else : ?>
            <div class="notice notice-info" style="padding:15px; border-left-color:#C7B297; margin-top:20px;">
                <h3 style="margin-top:0; color:#43282F;">🔒 Περιορισμένη Πρόσβαση (Beta)</h3>
                <p style="margin-bottom:0;">Η λειτουργία είναι ορατή μόνο στους <strong>Διαχειριστές</strong> και στα emails πελατών που έχετε προσθέσει στην παρακάτω λίστα.</p>
            </div>
        <?php endif; ?>

        <form method="post" action="" style="background:#fff; padding:24px; border:1px solid #ccd0d4; border-radius:6px; max-width:650px; margin-top:15px;">
            <?php wp_nonce_field( 'petling_vet_history_nonce' ); ?>

            <p style="font-weight:bold; font-size:14px; color:#43282F; margin-top:0; margin-bottom:12px;">Ποιοι έχουν πρόσβαση;</p>

            <label style="display:block; padding:12px 14px; border:1px solid <?php echo ! $is_all ? '#C7B297' : '#ddd'; ?>; background:<?php echo ! $is_all ? '#fdfaf5' : '#fff'; ?>; border-radius:6px; margin-bottom:10px; cursor:pointer;">
                <input type="radio" name="access_mode" value="selected" class="petling-access-radio" <?php checked( $current_mode, 'selected' ); ?> style="margin-right:8px;">
                <strong>🔒 Μόνο σε επιλεγμένα Emails (Beta)</strong>
                <span style="display:block; margin-left:24px; margin-top:4px; color:#666; font-size:13px;">Πρόσβαση μόνο στους Διαχειριστές και στα emails που θα ορίσετε παρακάτω.</span>
            </label>

            <label style="display:block; padding:12px 14px; border:1px solid <?php echo $is_all ? '#5b9a68' : '#ddd'; ?>; background:<?php echo $is_all ? '#eef7ee' : '#fff'; ?>; border-radius:6px; margin-bottom:18px; cursor:pointer;">
                <input type="radio" name="access_mode" value="all" class="petling-access-radio" <?php checked( $current_mode, 'all' ); ?> style="margin-right:8px;">
                <strong>🌍 Σε όλους τους εγγεγραμμένους χρήστες (Live)</strong>
                <span style="display:block; margin-left:24px; margin-top:4px; color:#666; font-size:13px;">Εμφανίζεται αυτόματα σε όλους τους συνδεδεμένους πελάτες του e-shop.</span>
            </label>

            <div id="petling-allowed-emails-wrap" style="display:<?php echo $is_all ? 'none' : 'block'; ?>; padding-top:14px; border-top:1px dashed #e2d4c0;">
                <label for="allowed_emails" style="font-weight:bold; display:block; margin-bottom:8px;">Επιτρεπόμενα Emails Πελατών (ένα ανά γραμμή):</label>
                <textarea name="allowed_emails" id="allowed_emails" rows="10" style="width:100%; border:1px solid #ddd; font-family:monospace; padding:10px;" placeholder="pelatis1@example.com&#10;pelatis2@example.com"><?php echo esc_textarea( $current_emails ); ?></textarea>
                <p class="description">Ο χρήστης πρέπει να είναι εγγεγραμμένος στο e-shop με αυτό το email. (Οι Διαχειριστές έχουν πάντα πρόσβαση.)</p>
            </div>

            <p style="margin-top:20px; margin-bottom:0;"><?php submit_button( 'Αποθήκευση Ρυθμίσεων', 'primary', 'petling_vet_history_save', false ); ?></p>
        </form>
    </div>

    <script>
    (function() {
        var radios = document.querySelectorAll('.petling-access-radio');
        var wrap   = document.getElementById('petling-allowed-emails-wrap');
        if (!wrap) return;
        radios.forEach(function(r) {
            r.addEventListener('change', function() {
                wrap.style.display = (this.value === 'all' && this.checked) ? 'none' : 'block';
            });
        });
    })();
    </script>
    <?php
}
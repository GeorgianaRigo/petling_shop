<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// 1. Έλεγχος πρόσβασης για «Οι Συνταγές μου» (όλοι οι χρήστες ή επιλεγμένα emails)
function ptl_recipes_has_access( $user_id = 0 ) {
    if ( ! $user_id ) $user_id = get_current_user_id();
    if ( ! $user_id ) return false;

    $user = get_userdata( $user_id );
    if ( ! $user ) return false;

    // Οι Διαχειριστές βλέπουν πάντα τη λειτουργία
    if ( user_can( $user, 'manage_options' ) ) return true;

    // Αν είναι ενεργό για όλους τους εγγεγραμμένους χρήστες
    $access_mode = get_option( 'ptl_recipes_access_mode', 'selected' );
    if ( $access_mode === 'all' ) return true;

    if ( empty( $user->user_email ) ) return false;

    $default_emails     = "georgianarig@gmail.com\nmanolakouvet@gmail.com";
    $allowed_emails_raw = get_option( 'ptl_recipes_allowed_emails', $default_emails );
    $allowed_emails     = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) $allowed_emails_raw ) ) );

    return in_array( strtolower( $user->user_email ), array_map( 'strtolower', $allowed_emails ), true );
}

// 2. Υπομενού στο κεντρικό "Petling" Admin Menu
add_action( 'admin_menu', 'ptl_recipes_admin_menu', 99 );
function ptl_recipes_admin_menu() {
    add_submenu_page(
        'petling-main',
        'Πρόσβαση - Οι Συνταγές μου',
        'Οι Συνταγές μου',
        'manage_options',
        'petling-recipes-access',
        'ptl_recipes_settings_page'
    );
}

// 3. Σελίδα Ρυθμίσεων Πρόσβασης στο Admin (ίδια με το Ιστορικό / Vet Pass)
function ptl_recipes_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;

    if ( isset( $_POST['ptl_recipes_access_save'] ) && check_admin_referer( 'ptl_recipes_access_nonce' ) ) {
        $mode = isset( $_POST['recipes_access_mode'] ) ? sanitize_key( wp_unslash( $_POST['recipes_access_mode'] ) ) : 'selected';
        if ( ! in_array( $mode, [ 'selected', 'all' ], true ) ) {
            $mode = 'selected';
        }
        update_option( 'ptl_recipes_access_mode', $mode );

        if ( isset( $_POST['recipes_allowed_emails'] ) ) {
            $emails = sanitize_textarea_field( wp_unslash( $_POST['recipes_allowed_emails'] ) );
            update_option( 'ptl_recipes_allowed_emails', $emails );
        }

        echo '<div class="notice notice-success is-dismissible"><p><strong>Αποθηκεύτηκε!</strong> Οι ρυθμίσεις πρόσβασης για «Οι Συνταγές μου» ενημερώθηκαν.</p></div>';
    }

    $default_emails = "georgianarig@gmail.com\nmanolakouvet@gmail.com";
    $current_mode   = get_option( 'ptl_recipes_access_mode', 'selected' );
    $current_emails = get_option( 'ptl_recipes_allowed_emails', $default_emails );
    $is_all         = ( $current_mode === 'all' );
    ?>
    <div class="wrap">
        <h1 class="wp-heading-inline">Διαχείριση Πρόσβασης - Οι Συνταγές μου</h1>
        <hr class="wp-header-end">

        <?php if ( $is_all ) : ?>
            <div class="notice notice-success" style="padding:15px; border-left-color:#5b9a68; margin-top:20px;">
                <h3 style="margin-top:0; color:#2e663a;">🌍 Ενεργό για όλους τους χρήστες (Live)</h3>
                <p style="margin-bottom:0;">Η ενότητα <strong>«Οι Συνταγές μου»</strong> στον λογαριασμό πελάτη είναι ορατή σε <strong>όλους τους εγγεγραμμένους χρήστες</strong> του e-shop.</p>
            </div>
        <?php else : ?>
            <div class="notice notice-info" style="padding:15px; border-left-color:#C7B297; margin-top:20px;">
                <h3 style="margin-top:0; color:#43282F;">🔒 Περιορισμένη Πρόσβαση (Beta)</h3>
                <p style="margin-bottom:0;">Το κουμπί <strong>«Οι Συνταγές μου»</strong> είναι ορατό μόνο στους <strong>Διαχειριστές</strong> και στα emails πελατών που έχετε προσθέσει στην παρακάτω λίστα.</p>
            </div>
        <?php endif; ?>

        <form method="post" action="" style="background:#fff; padding:24px; border:1px solid #ccd0d4; border-radius:6px; max-width:650px; margin-top:15px;">
            <?php wp_nonce_field( 'ptl_recipes_access_nonce' ); ?>

            <p style="font-weight:bold; font-size:14px; color:#43282F; margin-top:0; margin-bottom:12px;">Ποιοι βλέπουν την ενότητα «Οι Συνταγές μου»;</p>

            <label style="display:block; padding:12px 14px; border:1px solid <?php echo ! $is_all ? '#C7B297' : '#ddd'; ?>; background:<?php echo ! $is_all ? '#fdfaf5' : '#fff'; ?>; border-radius:6px; margin-bottom:10px; cursor:pointer;">
                <input type="radio" name="recipes_access_mode" value="selected" class="ptl-recipes-access-radio" <?php checked( $current_mode, 'selected' ); ?> style="margin-right:8px;">
                <strong>🔒 Μόνο σε επιλεγμένα Emails (Beta)</strong>
                <span style="display:block; margin-left:24px; margin-top:4px; color:#666; font-size:13px;">Ορατό μόνο στους Διαχειριστές και στα emails που θα ορίσετε παρακάτω.</span>
            </label>

            <label style="display:block; padding:12px 14px; border:1px solid <?php echo $is_all ? '#5b9a68' : '#ddd'; ?>; background:<?php echo $is_all ? '#eef7ee' : '#fff'; ?>; border-radius:6px; margin-bottom:18px; cursor:pointer;">
                <input type="radio" name="recipes_access_mode" value="all" class="ptl-recipes-access-radio" <?php checked( $current_mode, 'all' ); ?> style="margin-right:8px;">
                <strong>🌍 Σε όλους τους εγγεγραμμένους χρήστες (Live)</strong>
                <span style="display:block; margin-left:24px; margin-top:4px; color:#666; font-size:13px;">Εμφανίζεται αυτόματα σε όλους τους συνδεδεμένους πελάτες του e-shop.</span>
            </label>

            <div id="ptl-recipes-emails-wrap" style="display:<?php echo $is_all ? 'none' : 'block'; ?>; padding-top:14px; border-top:1px dashed #e2d4c0;">
                <label for="recipes_allowed_emails" style="font-weight:bold; display:block; margin-bottom:8px;">Επιτρεπόμενα Emails Πελατών (ένα ανά γραμμή):</label>
                <textarea name="recipes_allowed_emails" id="recipes_allowed_emails" rows="10" style="width:100%; border:1px solid #ddd; font-family:monospace; padding:10px;" placeholder="pelatis1@example.com&#10;pelatis2@example.com"><?php echo esc_textarea( $current_emails ); ?></textarea>
                <p class="description">Ο χρήστης πρέπει να είναι εγγεγραμμένος στο e-shop με αυτό το email. (Οι Διαχειριστές έχουν πάντα πρόσβαση.)</p>
            </div>

            <p style="margin-top:20px; margin-bottom:0;"><?php submit_button( 'Αποθήκευση Ρυθμίσεων', 'primary', 'ptl_recipes_access_save', false ); ?></p>
        </form>
    </div>

    <script>
    (function() {
        var radios = document.querySelectorAll('.ptl-recipes-access-radio');
        var wrap   = document.getElementById('ptl-recipes-emails-wrap');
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

// 4. Προσθήκη στο μενού του WooCommerce My Account
add_filter( 'woocommerce_account_menu_items', 'ptl_recipes_menu_item', 20 );
function ptl_recipes_menu_item( $items ) {
    if ( ! ptl_recipes_has_access() ) { return $items; }

    $new_items = array( 'diatrofi-link' => '👨‍🍳 Οι Συνταγές μου' );
    foreach ( $items as $key => $value ) {
        if ( $key === 'diatrofi-link' ) continue;
        $new_items[ $key ] = $value;
    }
    return $new_items;
}

add_filter( 'woocommerce_get_endpoint_url', 'ptl_custom_recipes_link', 10, 4 );
function ptl_custom_recipes_link( $url, $endpoint, $value, $permalink ) {
    if ( $endpoint === 'diatrofi-link' ) { $url = home_url( '/diatrofi/' ); }
    return $url;
}

add_shortcode( 'petling_user_dashboard', 'ptl_custom_user_dashboard_shortcode' );
function ptl_custom_user_dashboard_shortcode() {
    if ( ! is_user_logged_in() ) {
        return '<div style="background:#fffaf1; padding:30px; text-align:center; border:2px dashed #C7B297; border-radius:12px;"><h3>🔒 Απαιτείται Σύνδεση</h3><p>Παρακαλώ συνδεθείτε για να δείτε το προσωπικό σας προφίλ.</p><a href="' . wp_login_url( get_permalink() ) . '" class="button" style="background:#43282F; color:#fff;">Σύνδεση</a></div>';
    }

    wp_enqueue_style( 'ptl-dashboard-css', PTL_CORE_URL . 'assets/css/dashboard.css', array(), PTL_CORE_VERSION );
    wp_enqueue_script( 'ptl-dashboard-js', PTL_CORE_URL . 'assets/js/dashboard.js', array(), PTL_CORE_VERSION, true );

    $current_user = wp_get_current_user();
    $user_id      = $current_user->ID;
    $logo_url     = wp_get_attachment_image_url( get_theme_mod( 'custom_logo' ), 'full' );
    if ( empty( $logo_url ) ) { $logo_url = home_url( '/wp-content/uploads/logo.png' ); }

    $supp_map = function_exists( 'ptl_get_yoggies_supplements_map' ) ? ptl_get_yoggies_supplements_map() : array();

    $suf_p1    = " <span style='font-size:11px; color:#888;'>(βραστό, χωρίς πέτσα/κόκκαλα)</span>";
    $suf_c1    = " <span style='font-size:11px; color:#888;'>(μαγειρεμένο)</span>";
    $suf_c2    = " <span style='font-size:11px; color:#888;'>(βραστά, πουρέ, χωρίς φλούδα)</span>";
    $suf_veg   = " <span style='font-size:11px; color:#888;'>(βραστά, πολτοποιημένα)</span>";
    $suf_fruit = " <span style='font-size:11px; color:#888;'>(τεμαχισμένο, χωρίς φλούδα/κουκούτσια)</span>";
    $suf_oil   = " <span style='font-size:11px; color:#888;'>(στο τέλος)</span>";

    $pdf_suf_p1    = " <span style='font-size:12px; color:#666;'>(βραστό, χωρίς πέτσα/κόκκαλα)</span>";
    $pdf_suf_c1    = " <span style='font-size:12px; color:#666;'>(μαγειρεμένο)</span>";
    $pdf_suf_c2    = " <span style='font-size:12px; color:#666;'>(βραστά, πουρέ, χωρίς φλούδα)</span>";
    $pdf_suf_veg   = " <span style='font-size:12px; color:#666;'>(βραστά, πολτοποιημένα)</span>";
    $pdf_suf_fruit = " <span style='font-size:12px; color:#666;'>(τεμαχισμένο, χωρίς φλούδα/κουκούτσια)</span>";
    $pdf_suf_oil   = " <span style='font-size:12px; color:#666;'>(στο τέλος)</span>";

    ob_start();
    ?>
    <div class="ptl-dash-container">
        <div class="ptl-dash-menu">
            <button class="ptl-tab-btn active" onclick="ptlSwitchTab('nutrition', this)">🥣 Διατροφή</button>
            <a href="<?php echo esc_url( home_url( '/ti-mageireuw-simera/' ) ); ?>" class="ptl-menu-link">➕ Νέα Συνταγή</a>
            <button class="ptl-tab-btn" onclick="ptlSwitchTab('events', this)">🗓️ Σεμινάρια &amp; Events</button>
        </div>

        <div class="ptl-dash-content">
            <div id="tab-nutrition" class="ptl-tab-pane active">
                <div class="ptl-filter-bar">
                    <h3 style="margin:0; color:#43282F;">Οι Συνταγές μου</h3>
                    <div>
                        <select id="ptl-protein-filter" onchange="ptlFilterRecipes()">
                            <option value="all">Όλες οι Πρωτεΐνες</option>
                            <option value="Κοτόπουλο">Κοτόπουλο</option>
                            <option value="Γαλοπούλα">Γαλοπούλα</option>
                            <option value="Αρνί">Αρνί</option>
                            <option value="Μοσχάρι">Μοσχάρι</option>
                            <option value="Χοιρινό">Χοιρινό</option>
                            <option value="Κουνέλι">Κουνέλι</option>
                            <option value="Πάπια">Πάπια</option>
                            <option value="Πέρκα">Πέρκα</option>
                            <option value="Τσιπούρα">Τσιπούρα</option>
                            <option value="Λαβράκι">Λαβράκι</option>
                            <option value="Μπακαλιάρος">Μπακαλιάρος</option>
                            <option value="Σολομός">Σολομός</option>
                            <option value="Σαρδέλα">Σαρδέλα</option>
                        </select>
                    </div>
                </div>

                <div id="ptl-recipes-list">
                <?php
                $recipes = new WP_Query( array(
                    'post_type'      => 'ptl_quiz_lead',
                    'post_status'    => 'publish',
                    'posts_per_page' => -1,
                    'orderby'        => 'date',
                    'order'          => 'DESC',
                    'meta_query'     => array(
                        array( 'key' => 'ptl_user_id', 'value' => $user_id, 'compare' => '=' ),
                        array( 'key' => 'ptl_lead_type', 'value' => 'HOME_COOKED_RECIPE', 'compare' => '=' )
                    )
                ) );

                if ( $recipes->have_posts() ) {
                    $recipe_counter  = 1;
                    $printed_recipes = 0;
                    $stage_map = array( 'puppy' => 'Κουτάβι', 'adult' => 'Ενήλικο', 'senior' => 'Ηλικιωμένο' );
                    $neut_map  = array( 'yes' => 'Στειρωμένο', 'no' => 'Μη Στειρωμένο' );
                    $act_map   = array( 'low' => 'Χαμηλή Δραστηριότητα', 'medium' => 'Κανονική Δραστηριότητα', 'high' => 'Υψηλή Δραστηριότητα' );

                    while ( $recipes->have_posts() ) {
                        $recipes->the_post();
                        $post_id = get_the_ID();
                        if ( get_post_meta( $post_id, 'ptl_locked_recipe', true ) === 'yes' ) { continue; }

                        $recipe_data_json = get_post_meta( $post_id, 'ptl_recipe_data', true );
                        $result_text      = get_post_meta( $post_id, 'ptl_lead_result', true );
                        $recipe_date      = get_the_date( 'd/m/Y' );

                        if ( strpos( $result_text, 'VET' ) !== false ) { continue; }

                        if ( $recipe_data_json ) {
                            $printed_recipes++;
                            $data        = json_decode( $recipe_data_json, true );
                            $protein     = $data['p1'] ?? 'Ειδική';
                            $total_g     = isset( $data['total_g'] ) ? floatval( $data['total_g'] ) : 300;
                            $veg_str     = is_array( $data['veggies'] ) ? implode( ' & ', $data['veggies'] ) : ( $data['veggies'] ?? '' );
                            $p_name      = ! empty( $data['pet_name'] ) ? esc_html( $data['pet_name'] ) : 'τον σκύλο σας';
                            $p_weight    = isset( $data['pet_weight'] ) ? floatval( $data['pet_weight'] ) : '-';
                            $p_stage     = $stage_map[ $data['pet_stage'] ?? '' ] ?? 'Ενήλικο';
                            $p_neut      = $neut_map[ $data['pet_neutered'] ?? '' ] ?? 'Μη Στειρωμένο';
                            $p_act       = $act_map[ $data['pet_activity'] ?? '' ] ?? 'Κανονική Δραστηριότητα';
                            $focus_goals = ! empty( $data['focus_goals'] ) && is_array( $data['focus_goals'] ) ? $data['focus_goals'] : array();

                            $pet_profile_text = "{$p_stage}, {$p_neut} ({$p_weight} kg) - {$p_act}";
                            $title_text       = "Συνταγή για τον/την {$p_name} (με {$protein})";

                            if ( function_exists( 'ptl_format_gram_range' ) ) {
                                $r_tot = ptl_format_gram_range( $total_g );
                                $r_p1  = ptl_format_gram_range( $total_g * 0.50 );
                                $r_p2  = ptl_format_gram_range( $total_g * 0.05 );
                                $r_c1  = ptl_format_gram_range( $total_g * 0.15 );
                                $r_c2  = ptl_format_gram_range( $total_g * 0.10 );
                                $r_vg  = ptl_format_gram_range( $total_g * 0.13 );
                                $r_fr  = ptl_format_gram_range( $total_g * 0.05 );
                                $r_ol  = ptl_format_gram_range( $total_g * 0.02 );
                            } else {
                                $r_tot = round( $total_g ) . 'γρ';
                                $r_p1  = round( $total_g * 0.50 ) . 'γρ';
                                $r_p2  = round( $total_g * 0.05 ) . 'γρ';
                                $r_c1  = round( $total_g * 0.15 ) . 'γρ';
                                $r_c2  = round( $total_g * 0.10 ) . 'γρ';
                                $r_vg  = round( $total_g * 0.13 ) . 'γρ';
                                $r_fr  = round( $total_g * 0.05 ) . 'γρ';
                                $r_ol  = round($total_g * 0.02 ) . 'γρ';
                            }

                            // ΚΑΡΤΑ ΠΡΟΦΙΛ
                            echo '<div class="ptl-recipe-card" data-protein="' . esc_attr( $protein ) . '">';
                            echo '<div class="ptl-recipe-header" onclick="ptlToggleCard(this)">';
                            echo '<span class="ptl-recipe-title" style="flex:1;">🥩 ' . esc_html( $title_text ) . '</span>';
                            echo '<div style="display:flex; align-items:center; gap:8px;"><span style="font-size:12px; color:#888;">' . $recipe_date . '</span><span class="ptl-recipe-arrow">▼</span></div>';
                            echo '</div><div class="ptl-recipe-body">';
                            echo '<p style="font-size:12px; color:#666; margin:0 0 15px 0; font-style:italic;">Εξατομικευμένη για: ' . esc_html( $pet_profile_text ) . '</p>';
                            echo '<p style="font-size:14px; font-weight:bold; color:#43282F; border-bottom:1px solid #e0d5c1; padding-bottom:5px;">Ημερήσια Ποσότητα: ' . esc_html( $r_tot ) . '</p>';
                            echo '<ul style="list-style:none; padding:5px 0 10px 0; margin:0 0 15px 0; font-size:14px;">';
                            echo '<li style="padding:4px 0; border-bottom:1px solid #eee;">🥩 <strong>' . esc_html( $r_p1 ) . '</strong> ' . esc_html( $data['p1'] ) .$suf_p1 . '</li>';
                            echo '<li style="padding:4px 0; border-bottom:1px solid #eee;">🥚 <strong>' . esc_html( $r_p2 ) . '</strong> ' . esc_html( $data['p2'] ) . '</li>';
                            echo '<li style="padding:4px 0; border-bottom:1px solid #eee;">🌾 <strong>' . esc_html( $r_c1 ) . '</strong> ' . esc_html( $data['c1'] ) .$suf_c1 . '</li>';
                            echo '<li style="padding:4px 0; border-bottom:1px solid #eee;">🥔 <strong>' . esc_html( $r_c2 ) . '</strong> ' . esc_html( $data['c2'] ) .$suf_c2 . '</li>';
                            echo '<li style="padding:4px 0; border-bottom:1px solid #eee;">🥦 <strong>' . esc_html( $r_vg ) . '</strong> ' . esc_html( $veg_str ) .$suf_veg . '</li>';
                            echo '<li style="padding:4px 0; border-bottom:1px solid #eee;">🍎 <strong>' . esc_html( $r_fr ) . '</strong> ' . esc_html( $data['fruit'] ) .$suf_fruit . '</li>';
                            echo '<li style="padding:4px 0;">🫒 <strong>' . esc_html( $r_ol ) . '</strong> ' . esc_html( $data['oil'] ) .$suf_oil . '</li>';
                            echo '</ul>';

                            // ΣΥΜΠΛΗΡΩΜΑΤΑ YOGGIES ΣΤΟ ΠΡΟΦΙΛ
                            if ( ! empty( $focus_goals ) && ! empty( $supp_map ) ) {
                                echo '<div style="background:#f2f8f3; border-left:4px solid #3B6E4C; padding:12px 15px; border-radius:6px; margin-bottom:16px;">';
                                echo '<p style="margin:0 0 8px 0; font-size:13px; font-weight:bold; color:#3B6E4C;">🌿 Προτεινόμενα Συμπληρώματα Yoggies (για πιο πλήρη συνταγή):</p>';
                                foreach ( $focus_goals as$g_key ) {
                                    if ( empty( $supp_map[$g_key ] ) ) continue;
                                    $s = $supp_map[$g_key ];
                                    echo '<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; padding:6px 0; border-bottom:1px dashed #cfe2d3; font-size:13px;">';
                                    echo '<div style="flex:1; min-width:200px;"><strong>' . esc_html( $s['label'] ) . ':</strong> ' . esc_html( $s['name'] ) . '<br><span style="font-size:11px; color:#666;">' . esc_html( $s['note'] ) . '</span></div>';
                                    echo '<a href="' . esc_url( $s['url'] ) . '" target="_blank" rel="noopener" style="background:#3B6E4C; color:#fff; padding:5px 12px; border-radius:4px; text-decoration:none; font-size:12px; font-weight:bold; white-space:nowrap;">Δες το προϊόν &rarr;</a>';
                                    echo '</div>';
                                }
                                echo '</div>';
                            }

                            echo '<button class="button" style="background:#43282F; color:#fff; border:none; padding:8px 16px; border-radius:6px; cursor:pointer;" onclick="ptlDownloadPDF(\'pdf-content-' . $recipe_counter . '\')">🖨️ Λήψη σε PDF / Εκτύπωση</button>';
                            echo '</div></div>';

                            // ΠΕΡΙΕΧΟΜΕΝΟ PDF
                            echo '<div id="pdf-content-' . $recipe_counter . '" style="display:none;">';
                            echo '<div style="text-align:center; border-bottom:2px solid #C7B297; padding-bottom:12px; margin-bottom:16px;">';
                            echo '<img src="' . esc_url( $logo_url ) . '" style="display:block; margin:0 auto 8px auto; max-width:200px; height:auto;" alt="Petling Logo">';
                            echo '<h2 style="color:#43282F; margin:0; font-size:21px;">Σπιτική Συνταγή Σκύλου</h2>';
                            echo '<p style="color:#666; margin:4px 0 0 0; font-size:12px;">Εξατομικευμένο πρόγραμμα από το Petling</p></div>';
                            echo '<h3 style="color:#43282F; margin:0 0 6px 0; font-size:17px;">Προτεινόμενο Γεύμα για τον/την ' . esc_html( $p_name ) . ' (με ' . esc_html( $data['p1'] ) . ')</h3>';
                            echo '<p style="font-size:12px; color:#555; margin:0 0 8px 0; font-style:italic;">Προφίλ: ' . esc_html( $pet_profile_text ) . '</p>';
                            echo '<p style="font-size:14px; font-weight:bold; margin:0 0 12px 0; padding-bottom:4px; border-bottom:1px solid #C7B297; display:inline-block;">Συνολική Ημερήσια Ποσότητα: ' . esc_html( $r_tot ) . '</p>';
                            echo '<ul style="list-style:none; padding:0; margin:0 0 18px 0; font-size:14px; color:#333;">';
                            echo '<li style="padding:6px 0; border-bottom:1px solid #eee;">🥩 <strong>' . esc_html( $r_p1 ) . '</strong> ' . esc_html( $data['p1'] ) .$pdf_suf_p1 . '</li>';
                            echo '<li style="padding:6px 0; border-bottom:1px solid #eee;">🥚 <strong>' . esc_html( $r_p2 ) . '</strong> ' . esc_html( $data['p2'] ) . '</li>';
                            echo '<li style="padding:6px 0; border-bottom:1px solid #eee;">🌾 <strong>' . esc_html( $r_c1 ) . '</strong> ' . esc_html( $data['c1'] ) .$pdf_suf_c1 . '</li>';
                            echo '<li style="padding:6px 0; border-bottom:1px solid #eee;">🥔 <strong>' . esc_html( $r_c2 ) . '</strong> ' . esc_html( $data['c2'] ) .$pdf_suf_c2 . '</li>';
                            echo '<li style="padding:6px 0; border-bottom:1px solid #eee;">🥦 <strong>' . esc_html( $r_vg ) . '</strong> ' . esc_html( $veg_str ) .$pdf_suf_veg . '</li>';
                            echo '<li style="padding:6px 0; border-bottom:1px solid #eee;">🍎 <strong>' . esc_html( $r_fr ) . '</strong> ' . esc_html( $data['fruit'] ) .$pdf_suf_fruit . '</li>';
                            echo '<li style="padding:6px 0;">🫒 <strong>' . esc_html( $r_ol ) . '</strong> ' . esc_html( $data['oil'] ) .$pdf_suf_oil . '</li>';
                            echo '</ul>';

                            // ΣΥΜΠΛΗΡΩΜΑΤΑ YOGGIES ΣΤΟ PDF
                            if ( ! empty( $focus_goals ) && ! empty( $supp_map ) ) {
                                echo '<div style="padding:12px 14px; background:#f2f8f3; border-left:4px solid #3B6E4C; border-radius:4px; margin-bottom:18px;">';
                                echo '<h4 style="margin:0 0 6px 0; color:#3B6E4C; font-size:14px;">🌿 Προτεινόμενα Συμπληρώματα Yoggies (Διαθέσιμα στο petling.gr)</h4>';
                                foreach ( $focus_goals as$g_key ) {
                                    if ( empty( $supp_map[$g_key ] ) ) continue;
                                    $s = $supp_map[$g_key ];
                                    echo '<p style="margin:0 0 4px 0; font-size:12px; line-height:1.4; color:#333;"><strong>' . esc_html( $s['label'] ) . ':</strong> ' . esc_html( $s['name'] ) . ' <span style="color:#666;">(' . esc_html( $s['note'] ) . ')</span></p>';
                                }
                                echo '</div>';
                            }

                            echo '<div style="padding:12px 14px; background:#fffaf1; border-left:4px solid #d63638; border-radius:4px; margin-bottom:18px;"><h4 style="margin:0 0 4px 0; color:#d63638; font-size:14px;">⚠️ Σημαντική Επιστημονική Επισήμανση</h4><p style="font-size:11.5px; line-height:1.45; color:#555; margin:0;">Οι ποσότητες είναι ενδεικτικές και ενδέχεται να χρειαστούν προσαρμογή. Η συγκεκριμένη διατροφή <strong>δεν πρέπει να εφαρμόζεται εφ’ όρου ζωής χωρίς επίβλεψη</strong>.</p></div>';
                            echo '<div style="text-align:right;"><p style="margin:0; font-size:13px; color:#333;"><strong>Δρ. Σταυριάννα Μανωλάκου</strong></p><p style="margin:0; font-size:11.5px; color:#666;">Κτηνίατρος - Ειδική Διατροφολόγος</p></div></div>';
                            $recipe_counter++;
                        }
                    }
                    wp_reset_postdata();
                    if ( $printed_recipes === 0 ) { echo '<p>Δεν έχετε δημιουργήσει ακόμα κάποια συνταγή.</p>'; }
                } else {
                    echo '<p>Δεν έχετε δημιουργήσει ακόμα κάποια συνταγή.</p>';
                }
                ?>
                </div>
                <div class="ptl-pager" id="ptl-pager-controls"></div>
            </div>

            <div id="tab-events" class="ptl-tab-pane">
                <h3 style="margin-top:0; color:#43282F;">Σεμινάρια &amp; Αποκλειστικά Events</h3>
                <div class="ptl-event-card">
                    <h4 style="color:#C7B297; margin-bottom:5px;">Προσεχώς...</h4>
                    <p>Μείνετε συντονισμένοι! Ετοιμάζουμε αποκλειστικά Q&amp;A webinars και σεμινάρια διατροφής με την <strong>Δρ. Σταυριάννα Μανωλάκου</strong>.</p>
                </div>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// 1. ΔΗΜΙΟΥΡΓΙΑ ΝΕΟΥ ENDPOINT (TAB) ΣΤΟ WOOCOMMERCE
add_action( 'init', 'petling_vet_history_add_endpoint' );
function petling_vet_history_add_endpoint() {
    add_rewrite_endpoint( 'my-pets', EP_ROOT | EP_PAGES );
}

// 1Β. ΦΟΡΤΩΣΗ CSS ΓΙΑ ΤΗ ΜΠΑΡΑ ΠΛΟΗΓΗΣΗΣ & ΤΙΣ ΚΑΡΤΕΣ ΤΟΥ "Ο ΛΟΓΑΡΙΑΣΜΟΣ ΜΟΥ"
add_action( 'wp_enqueue_scripts', 'petling_crm_enqueue_account_nav_css', 30 );
function petling_crm_enqueue_account_nav_css() {
    if ( function_exists( 'is_account_page' ) && is_account_page() && is_user_logged_in() ) {
        wp_enqueue_style(
            'petling-my-account-nav',
            PETLING_VET_FIELDS_URL . 'css/my-account-nav.css',
            [],
            PETLING_VET_FIELDS_VER
        );
    }
}

// 2. ΣΕΙΡΑ ΜΕΝΟΥ ΣΤΟ "Ο ΛΟΓΑΡΙΑΣΜΟΣ ΜΟΥ": Τα Κατοικίδιά μου + Οι Συνταγές μου ΠΡΩΤΑ
add_filter( 'woocommerce_account_menu_items', 'petling_vet_history_add_menu_item', 99 );
function petling_vet_history_add_menu_item( $items ) {
    $user_id = get_current_user_id();

    $custom_top = [];
    if ( petling_vet_history_can_see_tab( $user_id ) ) {
        $custom_top['my-pets'] = '🐾 Τα Κατοικίδιά μου';
    }
    if ( isset( $items['diatrofi-link'] ) ) {
        $custom_top['diatrofi-link'] = $items['diatrofi-link'];
        unset( $items['diatrofi-link'] );
    }

    unset( $items['my-pets'] );

    $logout = '';
    if ( isset( $items['customer-logout'] ) ) {
        $logout = $items['customer-logout'];
        unset( $items['customer-logout'] );
    }

    $ordered = $custom_top + $items;
    if ( $logout !== '' ) {
        $ordered['customer-logout'] = $logout;
    }

    return $ordered;
}

// 2Β. ΚΑΡΤΕΣ ΓΡΗΓΟΡΗΣ ΠΡΟΣΒΑΣΗΣ ΣΤΟΝ ΠΙΝΑΚΑ ΕΛΕΓΧΟΥ (DASHBOARD)
add_action( 'woocommerce_account_dashboard', 'petling_crm_render_account_dashboard_cards', 5 );
function petling_crm_render_account_dashboard_cards() {
    $user_id = get_current_user_id();
    if ( ! $user_id ) return;

    $access       = petling_vet_history_get_access_status( $user_id, false );
    $show_pets    = ! empty( $access['can_see_tab'] );
    $show_recipes = function_exists( 'ptl_recipes_has_access' ) && ptl_recipes_has_access( $user_id );

    if ( ! $show_pets && ! $show_recipes ) return;

    $account_url = wc_get_page_permalink( 'myaccount' );
    $pets_url    = wc_get_endpoint_url( 'my-pets', '', $account_url );
    $orders_url  = wc_get_endpoint_url( 'orders', '', $account_url );
    $recipes_url = home_url( '/diatrofi/' );

    // Preview κατοικιδίων
    $pets_preview = 'Προσθέστε το πρώτο σας κατοικίδιο';
    $pets_btn_txt = 'Προσθήκη Κατοικιδίου &rarr;';
    if ( $show_pets ) {
        if ( $access['state'] === 'expired' ) {
            $pets_preview = '🔒 Η δοκιμαστική περίοδος έληξε';
            $pets_btn_txt = 'Ενεργοποίηση Πρόσβασης &rarr;';
        } else {
            $pets = get_user_meta( $user_id, 'petling_pets', true );
            if ( is_array( $pets ) && ! empty( $pets ) ) {
                $labels = [];
                foreach ( array_slice( $pets, 0, 3 ) as $p ) {
                    $emoji    = ( ( $p['type'] ?? 'dog' ) === 'cat' ) ? '🐱' : '🐶';
                    $labels[] = $emoji . ' ' . ( $p['name'] ?? 'Κατοικίδιο' );
                }
                if ( count( $pets ) > 3 ) {
                    $labels[] = '+' . ( count( $pets ) - 3 );
                }
                $pets_preview = implode( ' · ', $labels );
                $pets_btn_txt = 'Δείτε τα Κατοικίδια &rarr;';
            }
        }
    }

    // Preview συνταγών
    $recipes_preview = 'Δημιουργήστε την πρώτη σας συνταγή';
    if ( $show_recipes ) {
        $recipe_ids = get_posts( [
            'post_type'      => 'ptl_quiz_lead',
            'post_status'    => 'publish',
            'posts_per_page' => 50,
            'fields'         => 'ids',
            'meta_query'     => [
                [ 'key' => 'ptl_user_id', 'value' => $user_id, 'compare' => '=' ],
                [ 'key' => 'ptl_lead_type', 'value' => 'HOME_COOKED_RECIPE', 'compare' => '=' ],
            ],
        ] );
        $active_count = 0;
        foreach ( $recipe_ids as $rid ) {
            if ( get_post_meta( $rid, 'ptl_locked_recipe', true ) === 'yes' ) continue;
            $res = (string) get_post_meta( $rid, 'ptl_lead_result', true );
            if ( strpos( $res, 'VET' ) !== false ) continue;
            if ( get_post_meta( $rid, 'ptl_recipe_data', true ) ) $active_count++;
        }
        if ( $active_count === 1 ) {
            $recipes_preview = '🥣 1 αποθηκευμένη συνταγή';
        } elseif ( $active_count > 1 ) {
            $recipes_preview = '🥣 ' . $active_count . ' αποθηκευμένες συνταγές';
        }
    }

    // Preview τελευταίας παραγγελίας
    $order_preview = 'Δεν υπάρχουν ακόμα παραγγελίες';
    if ( function_exists( 'wc_get_orders' ) ) {
        $last_orders = wc_get_orders( [
            'customer_id' => $user_id,
            'limit'       => 1,
            'orderby'     => 'date',
            'order'       => 'DESC',
        ] );
        if ( ! empty( $last_orders ) ) {
            $o             = $last_orders[0];
            $status_label  = wc_get_order_status_name( $o->get_status() );
            $order_preview = 'Τελευταία #' . $o->get_order_number() . ' · ' . $status_label;
        }
    }
    ?>
    <div class="petling-dash-cards">
        <?php if ( $show_pets ) : ?>
            <div class="petling-dash-card is-featured">
                <div class="petling-dash-card-icon">🐾</div>
                <h3>Τα Κατοικίδιά μου</h3>
                <p>Ιατρικό ιστορικό, εμβόλια &amp; ψηφιακό Vet Pass</p>
                <div class="petling-dash-card-meta"><?php echo esc_html( $pets_preview ); ?></div>
                <a href="<?php echo esc_url( $pets_url ); ?>" class="petling-dash-card-btn primary"><?php echo $pets_btn_txt; ?></a>
            </div>
        <?php endif; ?>

        <?php if ( $show_recipes ) : ?>
            <div class="petling-dash-card">
                <div class="petling-dash-card-icon">👨‍🍳</div>
                <h3>Οι Συνταγές μου</h3>
                <p>Εξατομικευμένη σπιτική διατροφή</p>
                <div class="petling-dash-card-meta"><?php echo esc_html( $recipes_preview ); ?></div>
                <a href="<?php echo esc_url( $recipes_url ); ?>" class="petling-dash-card-btn secondary">Δείτε τις Συνταγές &rarr;</a>
            </div>
        <?php endif; ?>

        <div class="petling-dash-card">
            <div class="petling-dash-card-icon">📦</div>
            <h3>Οι Παραγγελίες μου</h3>
            <p>Παρακολούθηση &amp; ιστορικό αγορών</p>
            <div class="petling-dash-card-meta"><?php echo esc_html( $order_preview ); ?></div>
            <a href="<?php echo esc_url( $orders_url ); ?>" class="petling-dash-card-btn outline">Δείτε τις Παραγγελίες &rarr;</a>
        </div>
    </div>
    <?php
}

// HELPER: Κάρτα Ανανέωσης Πρόσβασης όταν λήξει το δοκιμαστικό / 12μηνο
function petling_crm_render_renewal_gate() {
    $settings   = petling_vet_history_get_settings();
    $min_order  = $settings['min_order'];
    $pass_id    = $settings['pass_product_id'];
    $shop_url   = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
    $pass_url   = '';
    $pass_price = '9,90€';

    if ( $pass_id > 0 && function_exists( 'wc_get_product' ) ) {
        $prod = wc_get_product( $pass_id );
        if ( $prod && $prod->is_purchasable() ) {
            $pass_url = add_query_arg( 'add-to-cart', $pass_id, wc_get_cart_url() );
            if ( $prod->get_price() !== '' ) {
                $pass_price = number_format( (float) $prod->get_price(), 2, ',', '.' ) . '€';
            }
        }
    }
    ?>
    <div style="background:#fdfaf5; border:1.5px solid #e2d4c0; border-radius:14px; padding:28px 24px; max-width:660px; margin:10px auto; text-align:center;">
        <div style="font-size:38px; margin-bottom:8px;">🐾</div>
        <h2 style="margin:0 0 10px 0; color:#43282F; font-size:22px;">Ενεργοποιήστε ξανά το Ιατρικό Ιστορικό &amp; Vet Pass</h2>
        <p style="margin:0 0 22px 0; color:#555; font-size:14.5px; line-height:1.6;">
            Όλες οι καταχωρίσεις, τα εμβόλια και τα δεδομένα του κατοικιδίου σας είναι <strong>απόλυτα ασφαλή</strong>. Επιλέξτε έναν από τους δύο τρόπους για να ξεκλειδώσετε <strong>12 μήνες πλήρους πρόσβασης</strong>:
        </p>

        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:14px; text-align:left; margin-bottom:18px;">
            <?php if ( $min_order > 0 ) : ?>
                <div style="background:#ffffff; border:2px solid #43282F; border-radius:12px; padding:18px; display:flex; flex-direction:column; justify-content:space-between;">
                    <div>
                        <span style="display:inline-block; background:#eef7ee; color:#2e663a; font-size:11px; font-weight:700; padding:3px 9px; border-radius:999px; margin-bottom:8px;">ΠΙΟ ΔΗΜΟΦΙΛΕΣ · ΔΩΡΕΑΝ</span>
                        <h3 style="margin:0 0 6px 0; color:#43282F; font-size:16px;">🛒 Με μια παραγγελία από <?php echo esc_html( number_format( $min_order, 0 ) ); ?>€</h3>
                        <p style="margin:0 0 14px 0; font-size:13px; color:#555; line-height:1.5;">Κάντε την επόμενη παραγγελία σας σε τροφές, λιχουδιές ή περιποίηση και το Vet Pass ξεκλειδώνει <strong>αυτόματα ΔΩΡΕΑΝ για 12 μήνες</strong>.</p>
                    </div>
                    <a href="<?php echo esc_url( $shop_url ); ?>" class="btn-petling btn-brown no-loader" style="display:block; text-align:center; background:#43282F; color:#fff; text-decoration:none; padding:11px 14px; border-radius:8px; font-weight:700;">Μετάβαση στο Pet Shop &rarr;</a>
                </div>
            <?php endif; ?>

            <?php if ( $pass_url !== '' ) : ?>
                <div style="background:#ffffff; border:1.5px solid #C7B297; border-radius:12px; padding:18px; display:flex; flex-direction:column; justify-content:space-between;">
                    <div>
                        <span style="display:inline-block; background:#f5ecdf; color:#6b4e33; font-size:11px; font-weight:700; padding:3px 9px; border-radius:999px; margin-bottom:8px;">ΧΩΡΙΣ ΑΥΤΟΜΑΤΗ ΑΝΑΝΕΩΣΗ</span>
                        <h3 style="margin:0 0 6px 0; color:#43282F; font-size:16px;">💳 Ετήσιο Vet Pass (<?php echo esc_html( $pass_price ); ?> / έτος)</h3>
                        <p style="margin:0 0 14px 0; font-size:13px; color:#555; line-height:1.5;">Ενεργοποιήστε μόνο το ψηφιακό βιβλιάριο, τις υπενθυμίσεις ημερολογίου και το Vet Pass για 12 μήνες, χωρίς δέσμευση.</p>
                    </div>
                    <a href="<?php echo esc_url( $pass_url ); ?>" class="btn-petling btn-brown no-loader" style="display:block; text-align:center; background:#C7B297; color:#2b1a1f; text-decoration:none; padding:11px 14px; border-radius:8px; font-weight:700;">Ενεργοποίηση (<?php echo esc_html( $pass_price ); ?>) &rarr;</a>
                </div>
            <?php endif; ?>
        </div>

        <p style="margin:0; font-size:12.5px; color:#777;">
            Έχετε κάνει ήδη παραγγελία ή χρειάζεστε βοήθεια; Καλέστε μας στο <strong>6906247427</strong> ή στείλτε στο <strong>info@pet-ling.com</strong>.
        </p>
    </div>
    <?php
}

// HELPER: Διακριτική μπάρα κατάστασης πρόσβασης (μόνο σε Εμπορικό Μοντέλο)
function petling_crm_render_access_banner( $access ) {
    $settings = petling_vet_history_get_settings();
    if ( $settings['mode'] !== 'monetized' ) return;

    if ( $access['state'] === 'trial' ) {
        $min_order = $settings['min_order'];
        $shop_url  = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
        ?>
        <div style="background:#fdfaf5; border:1px solid #e2d4c0; border-radius:10px; padding:10px 14px; margin-bottom:18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; font-size:13px; color:#43282F;">
            <span>⏳ <strong>Δωρεάν δοκιμή:</strong> απομένουν <strong><?php echo intval( $access['days_left'] ); ?> μέρες</strong><?php if ( $min_order > 0 ) : ?> — με μια παραγγελία από <?php echo esc_html( number_format( $min_order, 0 ) ); ?>€ συνεχίζει <strong>δωρεάν για 12 μήνες</strong>!<?php endif; ?></span>
            <?php if ( $min_order > 0 ) : ?>
                <a href="<?php echo esc_url( $shop_url ); ?>" class="no-loader" style="color:#43282F; font-weight:700; text-decoration:underline; white-space:nowrap;">Δείτε το Pet Shop &rarr;</a>
            <?php endif; ?>
        </div>
        <?php
    } elseif ( $access['state'] === 'active' && ! empty( $access['expires_at'] ) ) {
        ?>
        <div style="background:#eef7ee; border:1px solid #c3e2c8; border-radius:10px; padding:8px 14px; margin-bottom:18px; font-size:12.5px; color:#2e663a; display:inline-block;">
            ✅ <strong>Ενεργό Vet Pass</strong> έως <?php echo esc_html( wp_date( 'd/m/Y', $access['expires_at'] ) ); ?>
        </div>
        <?php
    }
}

// HELPER: Πεδίο Google Drive / Cloud με φιλικό οδηγό 4 βημάτων & live δοκιμή
function petling_crm_render_drive_field( $index, $value = '' ) {
    $has_valid = ( ! empty( $value ) && preg_match( '#^https?://.+#i', $value ) );
    $show_warn = ( ! empty( $value ) && ! $has_valid );
    ?>
    <div class="petling-drive-box">
        <label>
            📁 Φάκελος Εξετάσεων <span style="font-weight:normal; color:#777;">(Προαιρετικό – Google Drive, iCloud, Dropbox)</span>
        </label>
        <p class="petling-drive-intro">
            Κρατήστε εδώ όλες τις εξετάσεις, PDF και φωτογραφίες του κατοικιδίου σας μαζεμένες. Θα μπορείτε να τις ανοίγετε με 1 κλικ από το ιστορικό και να τις βλέπει κι ο κτηνίατρος.
        </p>

        <input type="text" class="petling-drive-input" name="pet_drive_folder[<?php echo esc_attr( $index ); ?>]" placeholder="Επικολλήστε εδώ τον σύνδεσμο του φακέλου (π.χ. https://drive.google.com/...)" value="<?php echo esc_attr( $value ); ?>">

        <div class="petling-drive-feedback">
            <span class="petling-drive-warn" style="display: <?php echo $show_warn ? 'inline' : 'none'; ?>;">
                ⚠️ Ο σύνδεσμος πρέπει να ξεκινά με <strong>https://</strong> — βεβαιωθείτε ότι πατήσατε «Αντιγραφή συνδέσμου».
            </span>
            <a href="<?php echo $has_valid ? esc_url( $value ) : '#'; ?>" target="_blank" rel="noopener noreferrer" class="petling-drive-test no-loader" style="display: <?php echo $has_valid ? 'inline-flex' : 'none'; ?>;">
                🔍 Δοκιμή συνδέσμου (ανοίγει σε νέα καρτέλα) ↗
            </a>
        </div>

        <details class="petling-drive-help">
            <summary>❓ Δεν ξέρετε πώς; Δείτε τα 4 απλά βήματα</summary>
            <div class="petling-drive-steps">
                <ol>
                    <li>Ανοίξτε το <strong>Google Drive</strong> (από κινητό ή υπολογιστή), πατήστε <strong>«+ Νέο» → «Νέος φάκελος»</strong> και ονομάστε τον π.χ. με το όνομα του κατοικιδίου σας.</li>
                    <li>Μέσα σε αυτόν τον φάκελο θα ανεβάζετε όποτε θέλετε τις εξετάσεις, τις ακτινογραφίες ή τις αποδείξεις.</li>
                    <li>Πατήστε τις <strong>τρεις τελείες (⋮)</strong> δίπλα στον φάκελο → <strong>«Κοινοποίηση»</strong>.</li>
                    <li>Πατήστε <strong>«Αντιγραφή συνδέσμου»</strong>, κάντε <strong>Επικόλληση</strong> στο πεδίο παραπάνω και πατήστε <strong>«Αποθήκευση Αλλαγών»</strong>.</li>
                </ol>
                <div class="petling-drive-alert">
                    <strong>⚠️ Πολύ σημαντικό βήμα:</strong> Στη «Γενική πρόσβαση» επιλέξτε <strong>«Όποιος διαθέτει τον σύνδεσμο»</strong> και δίπλα <strong>«Αναγνώστης»</strong>.<br>
                    Έτσι ο κτηνίατρος θα μπορεί να <em>βλέπει</em> τις εξετάσεις (χωρίς να μπορεί να σβήσει ή να αλλάξει κάτι) και δεν θα σας ζητάει άδεια.
                </div>
                <p class="petling-drive-note">
                    💡 Χρησιμοποιείτε iCloud ή Dropbox; Δουλεύει ακριβώς με τον ίδιο τρόπο! Αν δεν θέλετε τώρα, μπορείτε απλά να το αφήσετε κενό.
                </p>
            </div>
        </details>
    </div>
    <?php
}

// 3. ΕΜΦΑΝΙΣΗ ΠΕΡΙΕΧΟΜΕΝΟΥ ΣΤΟ ΝΕΟ TAB
add_action( 'woocommerce_account_my-pets_endpoint', 'petling_vet_history_endpoint_content' );
function petling_vet_history_endpoint_content() {
    $user_id = get_current_user_id();
    $access  = petling_vet_history_get_access_status( $user_id, true );

    if ( ! $access['has_access'] ) {
        if ( $access['state'] === 'expired' ) {
            petling_crm_render_renewal_gate();
        } else {
            echo '<p>Δεν έχετε πρόσβαση σε αυτή τη λειτουργία.</p>';
        }
        return;
    }

    if ( isset( $_GET['view'] ) && $_GET['view'] === 'medical' && ! empty( $_GET['pet_id'] ) ) {
        $target_pet_id = sanitize_text_field( wp_unslash( $_GET['pet_id'] ) );
        $pets          = get_user_meta( $user_id, 'petling_pets', true );
        if ( is_array( $pets ) ) {
            foreach ( $pets as $pet ) {
                if ( isset( $pet['id'] ) && $pet['id'] === $target_pet_id ) {
                    petling_crm_render_access_banner( $access );
                    petling_crm_render_medical_history( $pet );
                    return;
                }
            }
        }
    }

    petling_crm_render_access_banner( $access );

    if ( isset( $_GET['saved'] ) && $_GET['saved'] === '1' ) {
        echo '<div class="woocommerce-message" role="alert">Τα στοιχεία των κατοικιδίων αποθηκεύτηκαν επιτυχώς!</div>';
    }

    $pets = get_user_meta( $user_id, 'petling_pets', true );
    if ( ! is_array( $pets ) ) { $pets = []; }
    $reminder_interval = get_user_meta( $user_id, 'petling_order_reminder_interval', true ) ?: 'no';

    $today         = wp_date( 'Y-m-d' );
    $min_date      = wp_date( 'Y-m-d', strtotime( '-30 years' ) );
    $energy_levels = [ 'low' => 'Χαμηλή', 'medium' => 'Μέτρια', 'high' => 'Υψηλή' ];
    $breeds        = [
        'amstaff' => 'American Staffordshire Terrier (Amstaff)', 'beagle' => 'Beagle', 'boxer' => 'Boxer', 'chihuahua' => 'Chihuahua', 'cocker_spaniel' => 'Cocker Spaniel', 'dachshund' => 'Dachshund (Λουκάνικο)', 'doberman' => 'Doberman', 'french_bulldog' => 'French Bulldog', 'german_shepherd' => 'German Shepherd (Γερμανικός Ποιμενικός)', 'golden_retriever' => 'Golden Retriever', 'griffon' => 'Griffon', 'jack_russell' => 'Jack Russell Terrier', 'kane_korso' => 'Cane Corso', 'labrador_retriever' => 'Labrador Retriever', 'maltese' => 'Maltese', 'poodle' => 'Poodle (Κανίς)', 'pomeranian' => 'Pomeranian', 'pug' => 'Pug', 'rottweiler' => 'Rottweiler', 'setter' => 'Setter', 'shih_tzu' => 'Shih Tzu', 'siberian_husky' => 'Siberian Husky', 'westie' => 'West Highland White Terrier (Westie)', 'yorkshire_terrier' => 'Yorkshire Terrier', 'greek_harehound' => 'Ελληνικός Ιχνηλάτης', 'greek_shepherd' => 'Ελληνικός Ποιμενικός', 'kokoni' => 'Κοκόνι', 'imichano_dog' => 'Ημίαιμο (Σκύλος)',
        'aegean' => 'Aegean (Γάτα του Αιγαίου)', 'bengal' => 'Bengal', 'birman' => 'Birman', 'british_shorthair' => 'British Shorthair', 'maine_coon' => 'Maine Coon', 'persian' => 'Persian (Περσίας)', 'ragdoll' => 'Ragdoll', 'siamese' => 'Siamese (Σιάμ)', 'sphynx' => 'Sphynx', 'imichani_cat' => 'Ημίαιμη (Γάτα)',
        'other' => 'Άλλη Φυλή',
    ];
    asort( $breeds );

    $health_issues = [
        'allergies'        => [ 'label' => 'Αλλεργίες (Δερματικές/Τροφικές)', 'target' => 'both' ],
        'gastrointestinal' => [ 'label' => 'Γαστρεντερικές Ευαισθησίες', 'target' => 'both' ],
        'arthritis'        => [ 'label' => 'Αρθρίτιδα / Οστεοαρθρίτιδα', 'target' => 'both' ],
        'urinary'          => [ 'label' => 'Ουρολογικά (π.χ. Κρυσταλλουρία, FLUTD)', 'target' => 'both' ],
        'kidney'           => [ 'label' => 'Νεφρική Ανεπάρκεια', 'target' => 'both' ],
        'dental'           => [ 'label' => 'Οδοντικά Προβλήματα / Ουλίτιδα', 'target' => 'both' ],
        'heart'            => [ 'label' => 'Καρδιοπάθειες / Φύσημα', 'target' => 'both' ],
        'obesity'          => [ 'label' => 'Παχυσαρκία', 'target' => 'both' ],
        'thyroid_diabetes' => [ 'label' => 'Θυρεοειδής / Διαβήτης', 'target' => 'both' ],
        'leishmaniasis'    => [ 'label' => 'Λεϊσμανίαση (Καλαζάρ)', 'target' => 'dog' ],
        'ehrlichiosis'     => [ 'label' => 'Ερλιχίωση (από τσιμπούρια)', 'target' => 'dog' ],
        'heartworm'        => [ 'label' => 'Διροφιλαρίωση (Σκουλήκι καρδιάς)', 'target' => 'dog' ],
        'dysplasia'        => [ 'label' => 'Δυσπλασία (Ισχίου/Αγκώνα)', 'target' => 'dog' ],
        'ear_infections'   => [ 'label' => 'Συχνές Ωτίτιδες', 'target' => 'dog' ],
        'fiv_felv'         => [ 'label' => 'FIV / FeLV (AIDS / Λευχαιμία)', 'target' => 'cat' ],
        'fip'              => [ 'label' => 'FIP (Λοιμώδης Περιτονίτιδα)', 'target' => 'cat' ],
        'cat_flu'          => [ 'label' => 'Χρόνια Καταρροή / Ρινοτραχειίτιδα', 'target' => 'cat' ],
    ];
    ?>

    <div class="petling-loader-overlay" id="petling-global-loader" style="display: none;">
        <div class="petling-spinner"></div>
        <p>Αποθήκευση...</p>
    </div>

    <form method="post" action="" class="petling-crm-form" id="petling-main-form">
        <?php wp_nonce_field( 'petling_save_pets_action', 'petling_save_pets_nonce' ); ?>
        <input type="hidden" name="petling_force_save" value="1">

        <?php if ( current_user_can( 'manage_options' ) ) : ?>
            <div style="background: #eef7ee; border: 2px solid #5b9a68; padding: 20px; border-radius: 8px; margin-bottom: 30px; text-align: center; position: relative;">
                <label style="font-size: 1.1em; font-weight: bold; color: #333; display:block; margin-bottom: 10px; text-align:center;">🔔 Υπενθύμιση Αναπλήρωσης 🐾</label>
                <p style="font-size: 0.95em; color: #555; margin-bottom: 15px;">Επιλέξτε κάθε πότε θέλετε να σας θυμίζουμε να ανανεώσετε τα αποθέματα σας:</p>
                <select name="petling_order_reminder_interval" id="petling_reminder_dropdown" style="max-width: 300px; margin: 0 auto; display: block;">
                    <option value="no" <?php selected( $reminder_interval, 'no' ); ?>>Όχι, ευχαριστώ</option>
                    <option value="15" <?php selected( $reminder_interval, '15' ); ?>>Κάθε 15 μέρες</option>
                    <option value="30" <?php selected( $reminder_interval, '30' ); ?>>Κάθε 1 Μήνα (30 μέρες)</option>
                    <option value="45" <?php selected( $reminder_interval, '45' ); ?>>Κάθε 1.5 Μήνα (45 μέρες)</option>
                    <option value="60" <?php selected( $reminder_interval, '60' ); ?>>Κάθε 2 Μήνες (60 μέρες)</option>
                </select>
            </div>
        <?php endif; ?>

        <h2 style="color: #43282F; margin-bottom: 10px;">Τα Κατοικίδιά μου 🐾</h2>

        <div class="pet-tabs-nav">
            <?php if ( ! empty( $pets ) ) : foreach ( $pets as $index => $pet ) :
                $tab_name         = ! empty( $pet['name'] ) ? $pet['name'] : 'Ζώο ' . ( $index + 1 );
                $tab_emoji        = ( ( $pet['type'] ?? 'dog' ) === 'cat' ) ? '🐱' : '🐶';
                $active_tab_class = ( $index === 0 ) ? 'is-active' : '';
            ?>
                <button type="button" class="pet-tab-btn <?php echo esc_attr( $active_tab_class ); ?>" data-tab="<?php echo esc_attr( $index ); ?>">
                    <?php echo esc_html( $tab_emoji . ' ' . $tab_name ); ?>
                </button>
            <?php endforeach; endif; ?>
            <button type="button" id="petling-add-pet-tab" class="pet-tab-btn pet-tab-add">＋ Προσθήκη Ζώου</button>
        </div>

        <!-- EMPTY STATE -->
        <div id="petling-empty-state" class="petling-empty-state" style="display: <?php echo empty( $pets ) ? 'block' : 'none'; ?>;">
            <div style="font-size:38px; margin-bottom:10px;">🐾</div>
            <h3 style="margin:0 0 8px 0; color:#43282F;">Δεν έχετε προσθέσει ακόμα κατοικίδιο</h3>
            <p style="margin:0 0 18px 0; color:#666; font-size:14px;">Προσθέστε το πρώτο σας κατοικίδιο για να ενεργοποιήσετε το Ιατρικό Ιστορικό, τις υπενθυμίσεις εμβολίων και το ψηφιακό Vet Pass.</p>
            <button type="button" id="petling-empty-add-btn" class="btn-petling btn-brown" style="width:auto; padding:10px 24px;">＋ Προσθήκη Πρώτου Κατοικιδίου</button>
        </div>

        <div id="pet-repeater-container">
            <?php if ( ! empty( $pets ) ) : foreach ( $pets as $index => $pet ) :
                $p_id     = $pet['id'] ?? uniqid( 'pet_' );
                $p_name   = $pet['name'] ?? '';
                $p_type   = $pet['type'] ?? 'dog';
                $p_bday   = $pet['birthday'] ?? '';
                $p_energy = $pet['energy'] ?? '';
                $p_weight = $pet['weight'] ?? '';
                $p_micro  = $pet['microchip'] ?? '';
                $p_drive  = $pet['drive_folder'] ?? '';
                $p_dfood  = $pet['daily_food'] ?? '';
                $p_calc   = $pet['calc_food'] ?? 'no';
                $p_neut   = $pet['neutered'] ?? 'no';
                $p_ndate  = $pet['neutered_date'] ?? '';
                $p_health = ( isset( $pet['health'] ) && is_array( $pet['health'] ) ) ? $pet['health'] : [];
                $p_notes  = $pet['health_notes'] ?? '';
                $p_breed  = $pet['breed'] ?? '';

                $display_style = ( $index === 0 ) ? 'block' : 'none';
            ?>
                <div class="pet-block" id="pet-block-<?php echo esc_attr( $index ); ?>" style="display: <?php echo esc_attr( $display_style ); ?>;">
                    <div class="pet-block-header">
                        <?php if ( ! empty( $p_id ) && strpos( $p_id, 'pet_' ) !== false ) :
                            $medical_url = add_query_arg(
                                [ 'view' => 'medical', 'pet_id' => $p_id ],
                                wc_get_endpoint_url( 'my-pets', '', wc_get_page_permalink( 'myaccount' ) )
                            );
                        ?>
                            <div class="petling-medical-btn-wrapper">
                                <a href="<?php echo esc_url( $medical_url ); ?>" class="btn-petling btn-green no-loader" style="width: 100%; max-width: 300px; margin: 0 auto; display: block;">💉 Ιατρικό Ιστορικό &amp; Εμβόλια &rarr;</a>
                            </div>
                        <?php endif; ?>
                        <h4 class="pet-block-title">Κατοικίδιο: <?php echo esc_html( $p_name ); ?></h4>
                    </div>

                    <input type="hidden" name="pet_id[<?php echo esc_attr( $index ); ?>]" value="<?php echo esc_attr( $p_id ); ?>">

                    <div class="petling-grid">
                        <div><label>Όνομα *</label><input type="text" name="pet_name[<?php echo esc_attr( $index ); ?>]" class="pet-name-input" value="<?php echo esc_attr( $p_name ); ?>" required></div>
                        <div><label>Τύπος *</label><select name="pet_type[<?php echo esc_attr( $index ); ?>]" class="pet-type-select" required><option value="dog" <?php selected( $p_type, 'dog' ); ?>>Σκύλος</option><option value="cat" <?php selected( $p_type, 'cat' ); ?>>Γάτα</option></select></div>
                        <div><label>Ημερομηνία Γέννησης 🎉 *</label><input type="date" name="pet_birthday[<?php echo esc_attr( $index ); ?>]" value="<?php echo esc_attr( $p_bday ); ?>" required max="<?php echo esc_attr( $today ); ?>" min="<?php echo esc_attr( $min_date ); ?>"></div>
                        <div><label>Επίπεδο Ενέργειας</label><select name="pet_energy[<?php echo esc_attr( $index ); ?>]"><option value="">— Επιλέξτε —</option><?php foreach ( $energy_levels as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '" ' . selected( $p_energy, $key, false ) . '>' . esc_html( $label ) . '</option>'; } ?></select></div>
                        <div><label>Φυλή</label><select name="pet_breed[<?php echo esc_attr( $index ); ?>]"><option value="">— Επιλέξτε —</option><?php foreach ( $breeds as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '" ' . selected( $p_breed, $key, false ) . '>' . esc_html( $label ) . '</option>'; } ?></select></div>
                        <div><label>Βάρος (κιλά)</label><input type="number" step="0.01" min="0" name="pet_weight[<?php echo esc_attr( $index ); ?>]" placeholder="π.χ. 25.5" value="<?php echo esc_attr( $p_weight ); ?>"></div>
                        <div><label>Αριθμός Microchip</label><input type="text" name="pet_microchip[<?php echo esc_attr( $index ); ?>]" placeholder="15ψήφιος κωδικός" value="<?php echo esc_attr( $p_micro ); ?>" pattern="^\d{15}$" title="Το Microchip πρέπει να αποτελείται ακριβώς από 15 νούμερα"></div>
                        <?php petling_crm_render_drive_field( $index, $p_drive ); ?>
                    </div>

                    <div style="background: #fdfaf5; border: 1px solid #e2d4c0; padding: 15px; border-radius: 6px; margin-bottom: 20px;">
                        <label style="color: #8a6a43;">Ημερήσια Κατανάλωση Τροφής (σε γραμμάρια)</label>
                        <div style="display: flex; align-items: center; gap: 10px; margin-top: 8px; flex-wrap: wrap;">
                            <input type="number" name="pet_daily_food[<?php echo esc_attr( $index ); ?>]" placeholder="π.χ. 250" value="<?php echo esc_attr( $p_dfood ); ?>" style="max-width: 120px; margin: 0 !important;" min="0">
                            <span style="color:#555; font-weight:bold;">γρ.</span>
                            <label class="checkbox-label" style="display: inline-flex; align-items: center; font-size: 0.95em; cursor: pointer; margin: 0;">
                                <input type="hidden" name="pet_calc_food[<?php echo esc_attr( $index ); ?>]" value="no">
                                <input type="checkbox" name="pet_calc_food[<?php echo esc_attr( $index ); ?>]" value="yes" <?php checked( $p_calc, 'yes' ); ?> style="margin-right: 8px; width: auto; min-height: auto;">
                                🛒 Αγοράζω την τροφή του από το Petling
                            </label>
                        </div>
                    </div>

                    <div class="custom-checkbox-wrapper" style="flex-wrap: wrap;">
                        <label style="width: 100%;">
                            <input type="hidden" name="pet_neutered[<?php echo esc_attr( $index ); ?>]" value="no">
                            <input type="checkbox" name="pet_neutered[<?php echo esc_attr( $index ); ?>]" value="yes" class="pet-neutered-toggle" <?php checked( $p_neut, 'yes' ); ?>>
                            Το κατοικίδιο είναι στειρωμένο
                        </label>
                        <div class="neutered-date-box" style="width: 100%; display: <?php echo ( $p_neut === 'yes' ) ? 'block' : 'none'; ?>; margin-top: 10px; padding-top: 10px; border-top: 1px dashed #ddd;">
                            <label style="font-size: 13px; color: #555;">Ημερομηνία Στείρωσης (Προαιρετικό)</label>
                            <input type="date" name="pet_neutered_date[<?php echo esc_attr( $index ); ?>]" value="<?php echo esc_attr( $p_ndate ); ?>" max="<?php echo esc_attr( $today ); ?>" style="max-width: 250px;">
                        </div>
                    </div>

                    <div style="margin-bottom: 20px;">
                        <label>Προβλήματα Υγείας</label>
                        <div class="health-issues-container">
                            <?php foreach ( $health_issues as $key => $data ) : ?>
                                <label class="health-issue-item" data-animal="<?php echo esc_attr( $data['target'] ); ?>"><input type="checkbox" name="pet_health[<?php echo esc_attr( $index ); ?>][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $p_health, true ) ); ?>> <span><?php echo esc_html( $data['label'] ); ?></span></label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div style="margin-bottom: 15px;">
                        <label>Σημειώσεις</label>
                        <textarea name="pet_health_notes[<?php echo esc_attr( $index ); ?>]" rows="2"><?php echo esc_textarea( $p_notes ); ?></textarea>
                    </div>

                    <div style="text-align:right; border-top:1px dashed #eee; padding-top:12px;">
                        <button type="button" class="remove-pet-button petling-subtle-remove">🗑️ Αφαίρεση κατοικιδίου</button>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>

        <button type="submit" id="petling-main-save-btn" class="btn-petling btn-brown" name="save_pets_data" value="Save" style="width: 100%; font-size: 18px; padding: 15px; display: <?php echo empty( $pets ) ? 'none' : 'block'; ?>;">Αποθήκευση Αλλαγών</button>

        <!-- STICKY SAVE BAR -->
        <div id="petling-sticky-save-bar" class="petling-sticky-save">
            <span style="font-size:13.5px;">Έχετε μη αποθηκευμένες αλλαγές</span>
            <button type="submit" name="save_pets_data" value="Save">💾 Αποθήκευση</button>
        </div>
    </form>

    <!-- TEMPLATE ΓΙΑ ΤΗ JAVASCRIPT -->
    <div id="pet-block-template" style="display:none;">
        <input type="hidden" name="pet_id[__INDEX__]" value="">
        <div class="petling-grid">
            <div><label>Όνομα *</label><input type="text" name="pet_name[__INDEX__]" class="pet-name-input" placeholder="Όνομα ζώου" required></div>
            <div><label>Τύπος *</label><select name="pet_type[__INDEX__]" class="pet-type-select" required><option value="dog">Σκύλος</option><option value="cat">Γάτα</option></select></div>
            <div><label>Ημερομηνία Γέννησης 🎉 *</label><input type="date" name="pet_birthday[__INDEX__]" required max="<?php echo esc_attr( $today ); ?>" min="<?php echo esc_attr( $min_date ); ?>"></div>
            <div><label>Επίπεδο Ενέργειας</label><select name="pet_energy[__INDEX__]"><option value="">— Επιλέξτε —</option><?php foreach ( $energy_levels as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>'; } ?></select></div>
            <div><label>Φυλή</label><select name="pet_breed[__INDEX__]"><option value="">— Επιλέξτε —</option><?php foreach ( $breeds as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>'; } ?></select></div>
            <div><label>Βάρος (κιλά)</label><input type="number" step="0.01" min="0" name="pet_weight[__INDEX__]"></div>
            <div><label>Αριθμός Microchip</label><input type="text" name="pet_microchip[__INDEX__]" pattern="^\d{15}$" title="Το Microchip πρέπει να αποτελείται ακριβώς από 15 νούμερα"></div>
            <?php petling_crm_render_drive_field( '__INDEX__' ); ?>
        </div>

        <div style="background: #fdfaf5; border: 1px solid #e2d4c0; padding: 15px; border-radius: 6px; margin-bottom: 20px; margin-top: 15px;">
            <label style="color: #8a6a43;">Ημερήσια Κατανάλωση Τροφής (σε γραμμάρια)</label>
            <div style="display: flex; align-items: center; gap: 10px; margin-top: 8px; flex-wrap: wrap;">
                <input type="number" name="pet_daily_food[__INDEX__]" placeholder="π.χ. 250" style="max-width: 120px; margin: 0 !important;" min="0">
                <span style="color:#555; font-weight:bold;">γρ.</span>
                <label class="checkbox-label" style="display: inline-flex; align-items: center; font-size: 0.95em; cursor: pointer; margin: 0;">
                    <input type="hidden" name="pet_calc_food[__INDEX__]" value="no">
                    <input type="checkbox" name="pet_calc_food[__INDEX__]" value="yes" style="margin-right: 8px; width: auto; min-height: auto;"> 🛒 Αγοράζω την τροφή του από το Petling
                </label>
            </div>
        </div>

        <div class="custom-checkbox-wrapper" style="flex-wrap: wrap;">
            <label style="width: 100%;">
                <input type="hidden" name="pet_neutered[__INDEX__]" value="no">
                <input type="checkbox" name="pet_neutered[__INDEX__]" value="yes" class="pet-neutered-toggle">
                Το κατοικίδιο είναι στειρωμένο
            </label>
            <div class="neutered-date-box" style="width: 100%; display: none; margin-top: 10px; padding-top: 10px; border-top: 1px dashed #ddd;">
                <label style="font-size: 13px; color: #555;">Ημερομηνία Στείρωσης (Προαιρετικό)</label>
                <input type="date" name="pet_neutered_date[__INDEX__]" max="<?php echo esc_attr( $today ); ?>" style="max-width: 250px;">
            </div>
        </div>

        <div style="margin-bottom: 20px;">
            <label>Προβλήματα Υγείας</label>
            <div class="health-issues-container">
                <?php foreach ( $health_issues as $key => $data ) : ?>
                    <label class="health-issue-item" data-animal="<?php echo esc_attr( $data['target'] ); ?>"><input type="checkbox" name="pet_health[__INDEX__][]" value="<?php echo esc_attr( $key ); ?>"> <span><?php echo esc_html( $data['label'] ); ?></span></label>
                <?php endforeach; ?>
            </div>
        </div>

        <div style="margin-bottom: 15px;">
            <label>Σημειώσεις</label>
            <textarea name="pet_health_notes[__INDEX__]" rows="2"></textarea>
        </div>

        <div style="text-align:right; border-top:1px dashed #eee; padding-top:12px;">
            <button type="button" class="remove-pet-button petling-subtle-remove">🗑️ Αφαίρεση κατοικιδίου</button>
        </div>
    </div>
    <?php
}

// 4. ΑΠΟΘΗΚΕΥΣΗ ΔΕΔΟΜΕΝΩΝ ΑΠΟ ΤΟ ΝΕΟ TAB
add_action( 'init', 'petling_vet_history_save_data' );
function petling_vet_history_save_data() {
    if (
        isset( $_POST['petling_force_save'], $_POST['petling_save_pets_nonce'] ) &&
        wp_verify_nonce( wp_unslash( $_POST['petling_save_pets_nonce'] ), 'petling_save_pets_action' )
    ) {
        $user_id = get_current_user_id();
        if ( ! petling_vet_history_has_access( $user_id ) ) return;

        if ( current_user_can( 'manage_options' ) && isset( $_POST['petling_order_reminder_interval'] ) ) {
            update_user_meta(
                $user_id,
                'petling_order_reminder_interval',
                sanitize_text_field( wp_unslash( $_POST['petling_order_reminder_interval'] ) )
            );
        }

        $pets_data = [];
        if ( ! empty( $_POST['pet_name'] ) && is_array( $_POST['pet_name'] ) ) {
            foreach ( $_POST['pet_name'] as $index => $raw_name ) {
                $name = sanitize_text_field( wp_unslash( $raw_name ) );
                if ( empty( trim( $name ) ) ) continue;

                $posted_id   = sanitize_text_field( wp_unslash( $_POST['pet_id'][ $index ] ?? '' ) );
                $final_id    = ! empty( $posted_id ) ? $posted_id : uniqid( 'pet_' );
                $raw_drive   = trim( wp_unslash( $_POST['pet_drive_folder'][ $index ] ?? '' ) );
                $clean_drive = ( $raw_drive !== '' && preg_match( '#^https?://.+#i', $raw_drive ) ) ? esc_url_raw( $raw_drive, [ 'http', 'https' ] ) : '';

                $pets_data[] = [
                    'id'            => $final_id,
                    'name'          => $name,
                    'type'          => sanitize_text_field( wp_unslash( $_POST['pet_type'][ $index ] ?? 'dog' ) ),
                    'birthday'      => sanitize_text_field( wp_unslash( $_POST['pet_birthday'][ $index ] ?? '' ) ),
                    'energy'        => sanitize_text_field( wp_unslash( $_POST['pet_energy'][ $index ] ?? '' ) ),
                    'breed'         => sanitize_text_field( wp_unslash( $_POST['pet_breed'][ $index ] ?? '' ) ),
                    'weight'        => sanitize_text_field( wp_unslash( $_POST['pet_weight'][ $index ] ?? '' ) ),
                    'microchip'     => sanitize_text_field( wp_unslash( $_POST['pet_microchip'][ $index ] ?? '' ) ),
                    'drive_folder'  => $clean_drive,
                    'daily_food'    => sanitize_text_field( wp_unslash( $_POST['pet_daily_food'][ $index ] ?? '' ) ),
                    'calc_food'     => sanitize_text_field( wp_unslash( $_POST['pet_calc_food'][ $index ] ?? 'no' ) ),
                    'neutered'      => sanitize_text_field( wp_unslash( $_POST['pet_neutered'][ $index ] ?? 'no' ) ),
                    'neutered_date' => sanitize_text_field( wp_unslash( $_POST['pet_neutered_date'][ $index ] ?? '' ) ),
                    'health'        => isset( $_POST['pet_health'][ $index ] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['pet_health'][ $index ] ) ) : [],
                    'health_notes'  => sanitize_textarea_field( wp_unslash( $_POST['pet_health_notes'][ $index ] ?? '' ) ),
                ];
            }
        }
        update_user_meta( $user_id, 'petling_pets', $pets_data );

        wp_safe_redirect(
            add_query_arg(
                'saved',
                '1',
                wc_get_endpoint_url( 'my-pets', '', wc_get_page_permalink( 'myaccount' ) )
            )
        );
        exit;
    }
}
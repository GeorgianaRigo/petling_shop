<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function petling_crm_render_costs_box() { ?>
    <div class="petling-costs-box">
        <label style="margin-bottom:8px; color:#43282F;">💶 Έξοδα (Προαιρετικό)</label>
        <div class="costs-repeater-container"></div>
        <button type="button" class="add-cost-row-btn" style="background:none; border:1px dashed #C7B297; color:#43282F; padding:7px; width:100%; border-radius:6px; font-weight:bold; cursor:pointer; font-size:13px;">+ Προσθήκη Εξόδου</button>
    </div>
<?php }

function petling_crm_render_medical_modals( $pet_id, $pet_type, $user_vets, $is_vet_pass = false ) {
    $parasite_options = petling_crm_get_parasite_options();
    $vaccine_options  = petling_crm_get_vaccine_options( $pet_type );
    $min_future_date  = date('Y-m-d');
    $btn_class        = $is_vet_pass ? 'btn-brown' : 'btn-petling btn-brown';
    $btn_save_cal     = $is_vet_pass ? 'Αποθήκευση' : 'Αποθήκευση &amp; Ημερολόγιο';
    ?>

    <datalist id="saved_vets_list">
        <?php if (is_array($user_vets)) { foreach ($user_vets as $uv) { if (!empty($uv['name'])) echo '<option value="' . esc_attr($uv['name']) . '">'; } } ?>
    </datalist>

    <!-- FAB & MENU -->
    <div class="petling-fab-menu" id="fab-menu">
        <button class="fab-btn" onclick="openModal('modal-weight')">⚖️ + Βάρος</button>
        <button class="fab-btn" onclick="openModal('modal-vaccine')">💉 + Εμβόλιο / Αποπαρασίτωση</button>
        <button class="fab-btn" onclick="openModal('modal-blood')">🩸 + Εξετάσεις</button>
        <button class="fab-btn" onclick="openModal('modal-note')">🩺 + Πάθηση / Αγωγή</button>
        <button class="fab-btn" onclick="openModal('modal-surgery')">🏥 + Χειρουργείο</button>
        <?php if ( ! $is_vet_pass ) : ?><button class="fab-btn" onclick="openModal('modal-expense')">💶 + Έξοδο</button><?php endif; ?>
    </div>
    <button class="petling-fab" id="main-fab">+</button>

    <!-- Modal: Βάρος -->
    <div class="petling-modal-overlay" id="modal-weight">
        <div class="petling-modal"><button class="petling-modal-close" onclick="closeModals()">&times;</button>
            <h3 style="margin-top:0; color:#43282F;" class="modal-title-dynamic">⚖️ Προσθήκη Βάρους</h3>
            <form method="post" action="">
                <?php if ($is_vet_pass) : ?><input type="hidden" name="vet_action" value="log_weight"><?php else : wp_nonce_field('petling_log_weight', 'petling_weight_nonce'); ?><input type="hidden" name="pet_unique_id" value="<?php echo esc_attr($pet_id); ?>"><?php endif; ?>
                <input type="hidden" name="edit_id" value="">
                <label>Ημερομηνία *</label><input type="date" name="incident_date" required value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>">
                <label>Βάρος (kg) *</label><input type="number" step="0.01" min="0" name="weight" required>
                <button type="submit" class="<?php echo $btn_class; ?>" style="width:100%;">Αποθήκευση</button>
            </form>
        </div>
    </div>

    <!-- Modal: Εμβόλια -->
    <div class="petling-modal-overlay" id="modal-vaccine">
        <div class="petling-modal"><button class="petling-modal-close" onclick="closeModals()">&times;</button>
            <h3 style="margin-top:0; color:#43282F;" class="modal-title-dynamic">💉 Εμβόλιο/Αποπαρασίτωση</h3>
            <form method="post" action="">
                <?php if ($is_vet_pass) : ?><input type="hidden" name="vet_action" value="add_vaccine"><?php else : wp_nonce_field('petling_add_vaccine', 'petling_vaccine_nonce'); ?><input type="hidden" name="pet_unique_id" value="<?php echo esc_attr($pet_id); ?>"><?php endif; ?>
                <input type="hidden" name="edit_id" value="">
                <label>Τύπος / Εμβόλιο *</label>
                <select name="vaccine_name" required>
                    <optgroup label="Αποπαρασίτωση"><?php foreach($parasite_options as $option) echo '<option value="'.$option.'">'.$option.'</option>'; ?></optgroup>
                    <optgroup label="Εμβολιασμός"><?php foreach($vaccine_options as $option) echo '<option value="'.$option.'">'.$option.'</option>'; ?></optgroup>
                </select>
                <label>Σκεύασμα / Κτηνίατρος (Προαιρετικό)</label>
                <input type="text" name="vet_name" list="saved_vets_list" placeholder="Επιλέξτε ή πληκτρολογήστε..." autocomplete="off">
                <label style="color:#d63638;">Επόμενη Δόση 📅 *</label><input type="date" name="next_vaccine_date" min="<?php echo $min_future_date; ?>" required>
                <button type="submit" class="<?php echo $btn_class; ?>" style="width:100%;"><?php echo $btn_save_cal; ?></button>
            </form>
        </div>
    </div>

    <!-- Modal: Πάθηση / Αγωγή -->
    <div class="petling-modal-overlay" id="modal-note">
        <div class="petling-modal"><button class="petling-modal-close" onclick="closeModals()">&times;</button>
            <h3 style="margin-top:0; color:#43282F;" class="modal-title-dynamic">🩺 Νέα Πάθηση / Αγωγή</h3>
            <form method="post" action="">
                <?php if ($is_vet_pass) : ?><input type="hidden" name="vet_action" value="add_condition"><?php else : wp_nonce_field('petling_add_condition', 'petling_condition_nonce'); ?><input type="hidden" name="pet_unique_id" value="<?php echo esc_attr($pet_id); ?>"><?php endif; ?>
                <input type="hidden" name="edit_id" value="">
                <label>Πάθηση / Αιτία *</label><input type="text" name="condition_name" required placeholder="π.χ. Ουρολοίμωξη, Ωτίτιδα, Κάταγμα">
                <div style="display:flex; gap:10px; margin-bottom:15px; width:100%; align-items:flex-start;">
                    <div style="flex:1; min-width:0;"><label>Ημερομηνία *</label><input type="date" name="incident_date" required value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" style="margin-bottom:0;"></div>
                    <div style="flex:1; min-width:0;"><label>Κατάσταση</label>
                        <select name="condition_status" style="margin-bottom:0;">
                            <option value="Ενεργή / Υπό παρακολούθηση">Ενεργή / Υπό παρακολούθηση</option>
                            <option value="Ολοκληρώθηκε">Ολοκληρώθηκε</option>
                        </select>
                    </div>
                </div>
                <label>Κτηνίατρος (Προαιρετικό)</label><input type="text" name="vet_name" list="saved_vets_list" placeholder="Επιλέξτε ή πληκτρολογήστε..." autocomplete="off">
                <label>Συμπτώματα / Διάγνωση &amp; Σχόλια Ιατρού</label><textarea name="vet_comment" rows="2" placeholder="Περιγραφή, ευρήματα, οδηγίες..."></textarea>

                <div class="petling-costs-box">
                    <label style="margin-bottom:8px; color:#43282F;">💊 Φαρμακευτική Αγωγή (Προαιρετικό)</label>
                    <div style="display:flex; gap:10px; margin-bottom:10px; width:100%; align-items:flex-start;">
                        <div style="flex:1.4; min-width:0;"><label>Φάρμακο / Ουσία</label><input type="text" name="med_name" placeholder="π.χ. Augmentin 500" style="margin-bottom:0;"></div>
                        <div style="flex:1; min-width:0;"><label>Λήξη Αγωγής</label><input type="date" name="med_end_date" style="margin-bottom:0;"></div>
                    </div>
                    <label>Οδηγίες Χορήγησης</label><textarea name="med_dosage" rows="2" placeholder="π.χ. Μισό χάπι πρωί - βράδυ με φαγητό" style="margin-bottom:0;"></textarea>
                </div>

                <div style="display:flex; gap:10px; margin-bottom:15px; width:100%; align-items:flex-start;">
                    <div style="flex:1.2; min-width:0;"><label style="color:#d63638;">Επόμενο Ραντεβού 📅</label><input type="date" name="next_exam_date" min="<?php echo $min_future_date; ?>" style="margin-bottom:0;"></div>
                    <div style="flex:0.8; min-width:0;"><label>Ώρα</label><input type="time" name="next_exam_time" style="margin-bottom:0;"></div>
                    <div style="flex:1.2; min-width:0;"><label>Τι πρέπει να γίνει</label><input type="text" name="next_exam_reason" placeholder="π.χ. Έλεγχος ούρων" style="margin-bottom:0;"></div>
                </div>
                <?php if ( ! $is_vet_pass ) petling_crm_render_costs_box(); ?>
                <button type="submit" class="<?php echo $btn_class; ?>" style="width:100%;"><?php echo $btn_save_cal; ?></button>
            </form>
        </div>
    </div>
    
    <!-- Modal: Αιματολογικές -->
    <div class="petling-modal-overlay" id="modal-blood">
        <div class="petling-modal"><button class="petling-modal-close" onclick="closeModals()">&times;</button>
            <h3 style="margin-top:0; color:#43282F;" class="modal-title-dynamic">🩸 Αιματολογικές (Δείκτες)</h3>
            <form method="post" action="" id="blood-form">
                <?php if ($is_vet_pass) : ?><input type="hidden" name="vet_action" value="add_blood"><?php else : wp_nonce_field('petling_add_blood', 'petling_blood_nonce'); ?><input type="hidden" name="pet_unique_id" value="<?php echo esc_attr($pet_id); ?>"><?php endif; ?>
                <input type="hidden" name="edit_id" value="">
                <div style="display:flex; gap:10px; margin-bottom:15px; width:100%; align-items:flex-start;">
                    <div style="flex:1; min-width:0;"><label>Ημερομηνία Εξέτασης *</label><input type="date" name="incident_date" required value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" style="margin-bottom:0;"></div>
                    <div style="flex:1; min-width:0;"><label>Εργαστήριο/Κτηνίατρος</label><input type="text" name="vet_name" list="saved_vets_list" placeholder="Επιλέξτε ή πληκτρολογήστε..." autocomplete="off" style="margin-bottom:0;"></div>
                </div>
                <label>Δείκτες εκτός ορίων:</label>
                <div style="display:flex; gap:10px; margin-bottom:5px; font-weight:bold; font-size:13px; color:#555; padding-right: 34px;">
                    <div style="flex:2.5;">Εξέταση</div><div style="flex:1;">Αποτέλεσμα</div><div style="flex:1;">Όρια</div>
                </div>
                <div id="blood-markers-container"></div>
                <button type="button" id="add-blood-marker" style="margin-bottom:15px; margin-top:5px; background:none; border:1px dashed #C7B297; color:#43282F; padding:8px; width:100%; border-radius:6px; font-weight:bold; cursor:pointer;">+ Προσθήκη Δείκτη</button>
                <div style="display:flex; gap:10px; margin-bottom:15px; width:100%; align-items:flex-start;">
                    <div style="flex:1.5; min-width:0;"><label style="color:#d63638;">Επανεξέταση 📅</label><input type="date" name="next_exam_date" min="<?php echo $min_future_date; ?>" style="margin-bottom:0;"></div>
                    <div style="flex:1; min-width:0;"><label>Ώρα (Προαιρετικό)</label><input type="time" name="next_exam_time" style="margin-bottom:0;"></div>
                </div>
                <?php if ( ! $is_vet_pass ) petling_crm_render_costs_box(); ?>
                <button type="submit" class="<?php echo $btn_class; ?>" style="width:100%;"><?php echo $btn_save_cal; ?></button>
            </form>
        </div>
    </div>

    <!-- Modal: Πάθηση / Επίσκεψη -->
    <div class="petling-modal-overlay" id="modal-note">
        <div class="petling-modal"><button class="petling-modal-close" onclick="closeModals()">&times;</button>
            <h3 style="margin-top:0; color:#43282F;" class="modal-title-dynamic">🩺 Νέα Πάθηση / Επίσκεψη</h3>
            <form method="post" action="">
                <?php if ($is_vet_pass) : ?><input type="hidden" name="vet_action" value="add_condition"><?php else : wp_nonce_field('petling_add_condition', 'petling_condition_nonce'); ?><input type="hidden" name="pet_unique_id" value="<?php echo esc_attr($pet_id); ?>"><?php endif; ?>
                <input type="hidden" name="edit_id" value="">
                <label>Πάθηση / Αιτία *</label><input type="text" name="condition_name" required placeholder="π.χ. Ουρολοίμωξη, Ωτίτιδα, Κάταγμα">
                <div style="display:flex; gap:10px; margin-bottom:15px; width:100%; align-items:flex-start;">
                    <div style="flex:1; min-width:0;"><label>Ημερομηνία *</label><input type="date" name="incident_date" required value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" style="margin-bottom:0;"></div>
                    <div style="flex:1; min-width:0;"><label>Κατάσταση</label>
                        <select name="condition_status" style="margin-bottom:0;">
                            <option value="Ενεργή / Υπό παρακολούθηση">Ενεργή / Υπό παρακολούθηση</option>
                            <option value="Ολοκληρώθηκε">Ολοκληρώθηκε</option>
                        </select>
                    </div>
                </div>
                <label>Κτηνίατρος (Προαιρετικό)</label><input type="text" name="vet_name" list="saved_vets_list" placeholder="Επιλέξτε ή πληκτρολογήστε..." autocomplete="off">
                <label>Συμπτώματα / Διάγνωση &amp; Σχόλια Ιατρού *</label><textarea name="vet_comment" required rows="3" placeholder="Περιγραφή, ευρήματα, οδηγίες..."></textarea>
                <div style="display:flex; gap:10px; margin-bottom:15px; width:100%; align-items:flex-start;">
                    <div style="flex:1.2; min-width:0;"><label style="color:#d63638;">Επόμενο Ραντεβού 📅</label><input type="date" name="next_exam_date" min="<?php echo $min_future_date; ?>" style="margin-bottom:0;"></div>
                    <div style="flex:0.8; min-width:0;"><label>Ώρα</label><input type="time" name="next_exam_time" style="margin-bottom:0;"></div>
                    <div style="flex:1.2; min-width:0;"><label>Τι πρέπει να γίνει</label><input type="text" name="next_exam_reason" placeholder="π.χ. Έλεγχος ούρων" style="margin-bottom:0;"></div>
                </div>
                <?php if ( ! $is_vet_pass ) petling_crm_render_costs_box(); ?>
                <button type="submit" class="<?php echo $btn_class; ?>" style="width:100%;"><?php echo $btn_save_cal; ?></button>
            </form>
        </div>
    </div>

    <!-- Modal: Χειρουργείο -->
    <div class="petling-modal-overlay" id="modal-surgery">
        <div class="petling-modal"><button class="petling-modal-close" onclick="closeModals()">&times;</button>
            <h3 style="margin-top:0; color:#43282F;" class="modal-title-dynamic">🏥 Νέο Χειρουργείο</h3>
            <form method="post" action="">
                <?php if ($is_vet_pass) : ?><input type="hidden" name="vet_action" value="add_surgery"><?php else : wp_nonce_field('petling_add_surgery', 'petling_surgery_nonce'); ?><input type="hidden" name="pet_unique_id" value="<?php echo esc_attr($pet_id); ?>"><?php endif; ?>
                <input type="hidden" name="edit_id" value="">
                <label>Είδος Επέμβασης *</label><input type="text" name="surgery_name" required placeholder="π.χ. Στείρωση, Αφαίρεση μορφώματος, Οστεοσύνθεση">
                <label>Ημερομηνία Επέμβασης *</label><input type="date" name="incident_date" required value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>">
                <div style="display:flex; gap:10px; margin-bottom:15px; width:100%; align-items:flex-start;">
                    <div style="flex:1; min-width:0;"><label>Χειρουργός Κτηνίατρος</label><input type="text" name="vet_name" list="saved_vets_list" placeholder="Όνομα ιατρού" autocomplete="off" style="margin-bottom:0;"></div>
                    <div style="flex:1; min-width:0;"><label>Χειρουργός Κτηνίατρος Β'</label><input type="text" name="vet_name_2" list="saved_vets_list" placeholder="Προαιρετικό" autocomplete="off" style="margin-bottom:0;"></div>
                </div>
                <label>Κλινική / Κτηνιατρείο</label>
                <select class="clinic-select" style="margin-bottom:10px;">
                    <option value="">— Επιλέξτε κλινική —</option>
                    <?php if ( is_array( $user_vets ) ) { foreach ( $user_vets as $uv ) { if ( ! empty( $uv['name'] ) ) echo '<option value="' . esc_attr( $uv['name'] ) . '">' . esc_html( $uv['name'] ) . '</option>'; } } ?>
                    <option value="__NEW__">➕ Προσθήκη νέας κλινικής...</option>
                </select>
                <input type="text" name="clinic_name" class="clinic-custom-input" placeholder="Πληκτρολογήστε το όνομα της νέας κλινικής..." style="display:none;">
                <label>Σχόλια Ιατρού &amp; Αναισθησία</label><textarea name="surgery_notes" rows="2" placeholder="Πορεία επέμβασης, αντίδραση στην αναισθησία..."></textarea>
                <label>Οδηγίες Αποκατάστασης</label><textarea name="recovery_notes" rows="3" placeholder="π.χ. Κολάρο για 10 μέρες, καθαρισμός τομής, περιορισμός άσκησης..."></textarea>
                <div style="display:flex; gap:10px; margin-bottom:15px; width:100%; align-items:flex-start;">
                    <div style="flex:1.2; min-width:0;"><label style="color:#d63638;">Επόμενο Ραντεβού 📅</label><input type="date" name="next_exam_date" min="<?php echo $min_future_date; ?>" style="margin-bottom:0;"></div>
                    <div style="flex:0.8; min-width:0;"><label>Ώρα</label><input type="time" name="next_exam_time" style="margin-bottom:0;"></div>
                    <div style="flex:1.2; min-width:0;"><label>Τι πρέπει να γίνει</label><input type="text" name="next_exam_reason" placeholder="π.χ. Αφαίρεση ραμμάτων" style="margin-bottom:0;"></div>
                </div>
                <?php if ( ! $is_vet_pass ) petling_crm_render_costs_box(); ?>
                <button type="submit" class="<?php echo $btn_class; ?>" style="width:100%;"><?php echo $btn_save_cal; ?></button>
            </form>
        </div>
    </div>

    <?php if ( ! $is_vet_pass ) : ?>
    <!-- Modal: Μεμονωμένο Έξοδο -->
    <div class="petling-modal-overlay" id="modal-expense">
        <div class="petling-modal"><button class="petling-modal-close" onclick="closeModals()">&times;</button>
            <h3 style="margin-top:0; color:#43282F;" class="modal-title-dynamic">💶 Νέο Έξοδο</h3>
            <form method="post" action="">
                <?php wp_nonce_field('petling_add_expense', 'petling_expense_nonce'); ?>
                <input type="hidden" name="pet_unique_id" value="<?php echo esc_attr($pet_id); ?>">
                <input type="hidden" name="edit_id" value="">
                <label>Τίτλος Εξόδου *</label><input type="text" name="expense_title" required placeholder="π.χ. Μαγνητική Τομογραφία, Υπέρηχος, Επίσκεψη">
                <div style="display:flex; gap:10px; margin-bottom:15px; width:100%; align-items:flex-start;">
                    <div style="flex:1; min-width:0;"><label>Ημερομηνία *</label><input type="date" name="incident_date" required value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" style="margin-bottom:0;"></div>
                    <div style="flex:1; min-width:0;"><label>Κτηνίατρος / Κλινική</label><input type="text" name="vet_name" list="saved_vets_list" placeholder="Προαιρετικό" autocomplete="off" style="margin-bottom:0;"></div>
                </div>
                <?php petling_crm_render_costs_box(); ?>
                <label>Σχόλια (Προαιρετικό)</label><textarea name="expense_notes" rows="2" placeholder="Επιπλέον σημειώσεις..."></textarea>
                <button type="submit" class="btn-petling btn-brown" style="width:100%;">Αποθήκευση</button>
            </form>
        </div>
    </div>
    <?php endif;
}
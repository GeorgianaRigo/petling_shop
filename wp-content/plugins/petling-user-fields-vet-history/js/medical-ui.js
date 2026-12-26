window.openModal = function(id) {
    var fabMenu = document.getElementById('fab-menu');
    var mainFab = document.getElementById('main-fab');
    if (fabMenu) fabMenu.classList.remove('active');
    if (mainFab) mainFab.style.transform = 'rotate(0)';

    var form = document.querySelector('#' + id + ' form');
    if (form) {
        form.reset();
        jQuery('#' + id + ' .clinic-select').val('');
        jQuery('#' + id + ' .clinic-custom-input').val('').hide();
        jQuery('#' + id + ' .costs-repeater-container').empty();
        var editIdField = form.querySelector('input[name="edit_id"]');
        if (editIdField) editIdField.value = '';
        if (id === 'modal-weight') jQuery('#' + id + ' .modal-title-dynamic').text('⚖️ Προσθήκη Βάρους');
        if (id === 'modal-vaccine') jQuery('#' + id + ' .modal-title-dynamic').text('💉 Νέα Υπενθύμιση (Εμβόλιο/Αποπαρασίτωση)');
        if (id === 'modal-note') jQuery('#' + id + ' .modal-title-dynamic').text('🩺 Νέα Πάθηση / Αγωγή');
        if (id === 'modal-surgery') jQuery('#' + id + ' .modal-title-dynamic').text('🏥 Νέο Χειρουργείο');
        if (id === 'modal-expense') {
            jQuery('#' + id + ' .modal-title-dynamic').text('💶 Νέο Έξοδο');
            jQuery('#' + id + ' .add-cost-row-btn').click();
        }
        if (id === 'modal-blood') {
            jQuery('#' + id + ' .modal-title-dynamic').text('🩸 Νέες Εξετάσεις');
            jQuery('#blood-markers-container').empty();
            jQuery('#add-blood-marker').click();
        }
    }
    var modalEl = document.getElementById(id);
    if (modalEl) modalEl.style.display = 'flex';
};

window.closeModals = function() {
    var modals = document.getElementsByClassName('petling-modal-overlay');
    for (var i = 0; i < modals.length; i++) {
        modals[i].style.display = 'none';
    }
};

jQuery(document).ready(function($) {

    const urlParams = new URLSearchParams(window.location.search);
    let paramsChanged = false;
    let modalOpened = false;

    if (urlParams.has('open_modal')) {
        window.openModal(urlParams.get('open_modal'));
        urlParams.delete('open_modal');
        paramsChanged = true;
        modalOpened = true;
    }
    if (urlParams.has('cal_prompt')) {
        if (!modalOpened) {
            window.openModal('modal-calendar-sync');
        }
        urlParams.delete('cal_prompt');
        paramsChanged = true;
    }
    if (urlParams.has('saved') || urlParams.has('auto_ics')) {
        $('#petling-toast').fadeIn(400).delay(3000).fadeOut(400);
        urlParams.delete('saved');
        urlParams.delete('auto_ics');
        paramsChanged = true;
    }
    if (paramsChanged) {
        window.history.replaceState(null, '', window.location.pathname + (urlParams.toString() ? '?' + urlParams.toString() : ''));
    }

    function escapeAttr(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    // Clinic / Vet Dropdown (κοινό για όλες τις ενότητες)
    $(document).on('change', '.clinic-select', function() {
        var $picker = $(this).closest('.petling-clinic-picker');
        var $input = $picker.length ? $picker.find('.clinic-custom-input') : $(this).siblings('.clinic-custom-input');
        var val = $(this).val();
        if (val === '__NEW__') { $input.val('').slideDown(150).focus(); }
        else { $input.val(val).slideUp(150); }
    });

    function setClinicField(modalId, val) {
        var cleanVal = String(val || '').trim();
        var $sel = $('#' + modalId + ' .clinic-select');
        var $inp = $('#' + modalId + ' .clinic-custom-input');
        if (!$sel.length || !$inp.length) return;
        if (cleanVal === '') {
            $sel.val('');
            $inp.val('').hide();
            return;
        }
        var hasOption = $sel.find('option').filter(function() {
            return $(this).val() === cleanVal;
        }).length > 0;
        if (hasOption) {
            $sel.val(cleanVal);
            $inp.val(cleanVal).hide();
        } else {
            $sel.val('__NEW__');
            $inp.val(cleanVal).show();
        }
    }

    // Αντιγραφή συνδέσμου (Vet Pass & Live Calendar)
    $(document).on('click', '.petling-copy-vetpass, .petling-copy-cal', function(e) {
        e.preventDefault();
        var $btn = $(this);
        if ($btn.data('copying')) return;
        var url = $btn.data('url');
        var orig = $btn.text();
        var done = function() {
            $btn.data('copying', true).text('✅ Αντιγράφηκε!');
            setTimeout(function() { $btn.data('copying', false).text(orig); }, 2000);
        };
        var fallbackCopy = function() {
            var $tmp = $('<input>').val(url).appendTo('body').select();
            document.execCommand('copy');
            $tmp.remove();
            done();
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(url).then(done).catch(fallbackCopy);
        } else {
            fallbackCopy();
        }
    });

    // Αντιγραφή 6ψήφιου κωδικού Vet Pass με κλικ πάνω στον κωδικό
    $(document).on('click', '.petling-copy-code', function(e) {
        e.preventDefault();
        var $btn = $(this);
        if ($btn.hasClass('is-copied')) return;
        var code = String($btn.data('code') || '');
        var orig = $btn.text();
        var done = function() {
            $btn.addClass('is-copied').text('✅ Αντιγράφηκε');
            setTimeout(function() { $btn.removeClass('is-copied').text(orig); }, 1800);
        };
        var fallbackCopy = function() {
            var $tmp = $('<input>').val(code).appendTo('body').select();
            document.execCommand('copy');
            $tmp.remove();
            done();
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(code).then(done).catch(fallbackCopy);
        } else {
            fallbackCopy();
        }
    });

    $(document).on('click', '.petling-share-vetpass', function(e) {
        e.preventDefault();
        var url  = $(this).data('url');
        var name = $(this).data('name');
        var code = $(this).data('code');
        var text = 'Ψηφιακό Vet Pass για ' + name + ' (Κωδικός: ' + code + ' στο petling.gr/vet): ';
        if (navigator.share) {
            navigator.share({ title: 'Petling Vet Pass - ' + name, text: text, url: url }).catch(function() {});
        } else {
            window.open('https://wa.me/?text=' + encodeURIComponent(text + url), '_blank');
        }
    });

    // Vets Repeater (άμεση διαγραφή από το 🗑️)
    var nextVetIndex = $('.vet-block').length;
    $(document).off('click', '.edit-vet-btn').on('click', '.edit-vet-btn', function(e) {
        e.preventDefault();
        $(this).closest('.vet-block').find('.vet-view-mode').hide();
        $(this).closest('.vet-block').find('.vet-edit-mode').fadeIn();
    });
    $(document).off('click', '#add-vet-button').on('click', '#add-vet-button', function(e) {
        e.preventDefault();
        if ($('.vet-block').length >= 5) { alert('Μπορείτε να προσθέσετε μέχρι 5 κτηνιάτρους.'); return; }
        var templateHtml = $('#vet-block-template').html().replace(/__VINDEX__/g, nextVetIndex);
        var newBlock = $('<div class="vet-block" style="margin-bottom:15px; display:none;">' + templateHtml + '</div>');
        $('#vets-repeater-container').append(newBlock);
        newBlock.slideDown(200);
        nextVetIndex++;
    });
    $(document).off('click', '.remove-vet-button').on('click', '.remove-vet-button', function(e) {
        e.preventDefault();
        if (confirm('Είστε σίγουροι ότι θέλετε να διαγράψετε αυτό το ιατρείο;')) {
            var $form = $(this).closest('form');
            var autoSubmit = $(this).hasClass('instant-del-vet');
            $(this).closest('.vet-block').remove();
            if (autoSubmit && $form.length) { $form.submit(); }
        }
    });

    // Blood Test Repeater
    function buildBloodRow(name, value, limit) {
        return '<div class="blood-marker-row" style="display:flex; gap:10px; margin-bottom:10px; align-items:center;">' +
            '<input type="text" name="blood_name[]" value="' + escapeAttr(name) + '" placeholder="Εξέταση" required style="flex:2.5; margin-bottom:0;">' +
            '<input type="text" name="blood_value[]" value="' + escapeAttr(value) + '" placeholder="Αποτέλεσμα" required style="flex:1; margin-bottom:0;">' +
            '<input type="text" name="blood_limit[]" value="' + escapeAttr(limit) + '" placeholder="Όρια" style="flex:1; margin-bottom:0;">' +
            '<button type="button" class="remove-blood-btn" style="color:#e62121; background:none; border:none; font-size:24px; cursor:pointer; line-height:1; width:24px; padding:0; text-align:center;">&times;</button>' +
        '</div>';
    }
    $('#add-blood-marker').click(function(e) {
        e.preventDefault();
        $('#blood-markers-container').append(buildBloodRow('', '', ''));
    });
    $(document).on('click', '.remove-blood-btn', function(e) { e.preventDefault(); $(this).closest('.blood-marker-row').remove(); });
    $('#blood-form').on('submit', function(e) {
        if ($('.blood-marker-row').length === 0) {
            e.preventDefault();
            alert('Παρακαλώ προσθέστε τουλάχιστον μία Εξέταση (Δείκτη).');
        }
    });

    // Costs Repeater (Κοινό για Χειρουργεία, Εξετάσεις, Παθήσεις, Έξοδα)
    function addCostRow($container, label, amount, note) {
        $container.append(
            '<div class="cost-item-row" style="display:flex; gap:8px; margin-bottom:8px; align-items:center; flex-wrap:wrap;">' +
                '<input type="text" name="cost_label[]" value="' + escapeAttr(label) + '" placeholder="π.χ. Αξονική, Υπέρηχος" required style="flex:1.8; min-width:130px; margin-bottom:0;">' +
                '<input type="number" step="0.01" min="0" name="cost_amount[]" value="' + escapeAttr(amount) + '" placeholder="€" required style="flex:0.9; min-width:80px; margin-bottom:0;">' +
                '<input type="text" name="cost_note[]" value="' + escapeAttr(note) + '" placeholder="Σχόλιο (προαιρετικό)" style="flex:1.8; min-width:130px; margin-bottom:0;">' +
                '<button type="button" class="remove-cost-btn" style="color:#e62121; background:none; border:none; font-size:22px; cursor:pointer; line-height:1; width:24px; padding:0;">&times;</button>' +
            '</div>'
        );
    }
    $(document).on('click', '.add-cost-row-btn', function(e) {
        e.preventDefault();
        addCostRow($(this).siblings('.costs-repeater-container'), '', '', '');
    });
    $(document).on('click', '.remove-cost-btn', function(e) {
        e.preventDefault();
        $(this).closest('.cost-item-row').remove();
    });

    function parseGreekDate(str) {
        var clean = (str || '').trim();
        var parts = clean.split('/');
        if (parts.length === 3 && /^\d{4}$/.test(parts[2])) {
            return parts[2] + '-' + parts[1].padStart(2, '0') + '-' + parts[0].padStart(2, '0');
        }
        if (/^\d{4}-\d{2}-\d{2}$/.test(clean)) return clean;
        return '';
    }

    function populateCostsFromRaw(modalId, raw) {
        var $container = $('#' + modalId + ' .costs-repeater-container');
        $container.empty();
        var idx = raw.indexOf('[COSTS]');
        if (idx === -1) return;
        var costPart = raw.substring(idx + 7).trim();
        costPart.split('\n').forEach(function(line) {
            var m = line.match(/^- (.+?)\s*\|\s*([\d.,]+)(?:\s*\|\s*(.+))?$/);
            if (m) addCostRow($container, m[1].trim(), m[2].replace(',', '.'), m[3] ? m[3].trim() : '');
        });
    }

    function stripCostsFromRaw(raw) {
        var idx = raw.indexOf('[COSTS]');
        return idx > -1 ? raw.substring(0, idx).trim() : raw;
    }

    function extractTimeFromRaw(raw) {
        var m = raw.match(/\*\*Ώρα Ραντεβού:\*\*\s*(\d{2}:\d{2})/);
        return m ? m[1] : '';
    }

    function openPopulatedModal($item, isCopy) {
        var type = $item.data('type');
        var modalId = '';
        var prefix = isCopy ? '📋 Αντιγραφή ' : '✏️ Επεξεργασία ';
        var rawFull = $item.find('.raw-comment').text();
        var rawClean = stripCostsFromRaw(rawFull);
        var apptTime = isCopy ? '' : extractTimeFromRaw(rawClean);

        if (type === 'weight') {
            modalId = 'modal-weight'; $('#' + modalId + ' form')[0].reset(); $('#' + modalId + ' .modal-title-dynamic').text(prefix + 'Βάρους');
            $('#' + modalId + ' input[name="edit_id"]').val(isCopy ? '' : $item.data('id'));
            $('#' + modalId + ' input[name="incident_date"]').val(isCopy ? '' : $item.data('raw-date'));
            $('#' + modalId + ' input[name="weight"]').val($item.data('weight'));
        } else if (type === 'vaccine' || type === 'parasite') {
            modalId = 'modal-vaccine'; $('#' + modalId + ' form')[0].reset(); $('#' + modalId + ' .modal-title-dynamic').text(prefix + 'Υπενθύμισης');
            $('#' + modalId + ' input[name="edit_id"]').val(isCopy ? '' : $item.data('id'));
            $('#' + modalId + ' select[name="vaccine_name"]').val($item.data('title'));
            setClinicField(modalId, $item.data('vet'));
            $('#' + modalId + ' input[name="next_vaccine_date"]').val(isCopy ? '' : $item.data('raw-next'));
        } else if (type === 'expense') {
            modalId = 'modal-expense'; $('#' + modalId + ' form')[0].reset(); $('#' + modalId + ' .modal-title-dynamic').text(prefix + 'Εξόδου');
            $('#' + modalId + ' input[name="edit_id"]').val(isCopy ? '' : $item.data('id'));
            $('#' + modalId + ' input[name="incident_date"]').val(isCopy ? '' : $item.data('raw-date'));
            setClinicField(modalId, $item.data('vet'));
            var lines = rawClean.split('\n'); var notes = []; var inNotes = false;
            lines.forEach(function(l) {
                if (l.indexOf('**Τίτλος:**') > -1) $('#' + modalId + ' input[name="expense_title"]').val(l.replace('**Τίτλος:**', '').trim());
                else if (l.indexOf('**Σχόλια:**') > -1) inNotes = true;
                else if (inNotes && l.indexOf('[EXPENSE]') === -1) notes.push(l);
            });
            $('#' + modalId + ' textarea[name="expense_notes"]').val(notes.join('\n').trim());
            populateCostsFromRaw(modalId, rawFull);
        } else if (type === 'note' || type === 'meds') {
            modalId = 'modal-note'; $('#' + modalId + ' form')[0].reset(); $('#' + modalId + ' .modal-title-dynamic').text(prefix + 'Πάθησης / Αγωγής');
            $('#' + modalId + ' input[name="edit_id"]').val(isCopy ? '' : $item.data('id'));
            $('#' + modalId + ' input[name="incident_date"]').val(isCopy ? '' : $item.data('raw-date'));
            setClinicField(modalId, $item.data('vet'));
            $('#' + modalId + ' input[name="next_exam_date"]').val(isCopy ? '' : $item.data('raw-next'));
            $('#' + modalId + ' input[name="next_exam_time"]').val(apptTime);
            if (rawClean.indexOf('[CONDITION]') === -1 && rawClean.indexOf('[MED]') === -1) {
                $('#' + modalId + ' input[name="condition_name"]').val($item.data('title'));
                $('#' + modalId + ' textarea[name="vet_comment"]').val(rawClean);
            } else {
                var lines = rawClean.split('\n'); var commentLines = []; var dosageLines = []; var section = '';
                lines.forEach(function(line) {
                    if (line.indexOf('**Πάθηση:**') > -1) $('#' + modalId + ' input[name="condition_name"]').val(line.replace('**Πάθηση:**', '').trim());
                    else if (line.indexOf('**Κατάσταση:**') > -1) $('#' + modalId + ' select[name="condition_status"]').val(line.replace('**Κατάσταση:**', '').trim());
                    else if (line.indexOf('**Επόμενο Βήμα:**') > -1) { if (!isCopy) $('#' + modalId + ' input[name="next_exam_reason"]').val(line.replace('**Επόμενο Βήμα:**', '').trim()); }
                    else if (line.indexOf('**Φάρμακο:**') > -1) $('#' + modalId + ' input[name="med_name"]').val(line.replace('**Φάρμακο:**', '').trim());
                    else if (line.indexOf('**Λήξη Αγωγής:**') > -1) { if (!isCopy) $('#' + modalId + ' input[name="med_end_date"]').val(parseGreekDate(line.replace('**Λήξη Αγωγής:**', '').trim())); }
                    else if (line.indexOf('**Ώρα Ραντεβού:**') > -1) { /* handled */ }
                    else if (line.indexOf('**Χορήγηση:**') > -1) { section = 'dos'; var rest = line.replace('**Χορήγηση:**', '').trim(); if (rest) dosageLines.push(rest); }
                    else if (line.indexOf('**Σχόλια:**') > -1) { section = 'com'; }
                    else if (line.indexOf('[CONDITION]') === -1 && line.indexOf('[MED]') === -1) {
                        if (section === 'dos') dosageLines.push(line);
                        else if (section === 'com') commentLines.push(line);
                    }
                });
                $('#' + modalId + ' textarea[name="med_dosage"]').val(dosageLines.join('\n').trim());
                $('#' + modalId + ' textarea[name="vet_comment"]').val(commentLines.join('\n').trim());
            }
            populateCostsFromRaw(modalId, rawFull);
        } else if (type === 'surgery') {
            modalId = 'modal-surgery'; $('#' + modalId + ' form')[0].reset(); $('#' + modalId + ' .modal-title-dynamic').text(prefix + 'Χειρουργείου');
            $('#' + modalId + ' input[name="edit_id"]').val(isCopy ? '' : $item.data('id'));
            $('#' + modalId + ' input[name="incident_date"]').val(isCopy ? '' : $item.data('raw-date'));
            $('#' + modalId + ' input[name="vet_name"]').val($item.data('vet'));
            $('#' + modalId + ' input[name="next_exam_date"]').val(isCopy ? '' : $item.data('raw-next'));
            $('#' + modalId + ' input[name="next_exam_time"]').val(apptTime);
            setClinicField(modalId, '');
            var lines = rawClean.split('\n'); var sNotes = []; var rNotes = []; var section = '';
            lines.forEach(function(line) {
                if (line.indexOf('**Επέμβαση:**') > -1) $('#' + modalId + ' input[name="surgery_name"]').val(line.replace('**Επέμβαση:**', '').trim());
                else if (line.indexOf("**Χειρουργός Β':**") > -1) $('#' + modalId + ' input[name="vet_name_2"]').val(line.replace("**Χειρουργός Β':**", '').trim());
                else if (line.indexOf('**Κλινική:**') > -1) {
                    setClinicField(modalId, line.replace('**Κλινική:**', '').trim());
                }
                else if (line.indexOf('**Επόμενο Βήμα:**') > -1) { if (!isCopy) $('#' + modalId + ' input[name="next_exam_reason"]').val(line.replace('**Επόμενο Βήμα:**', '').trim()); }
                else if (line.indexOf('**Ώρα Ραντεβού:**') > -1) { /* handled */ }
                else if (line.indexOf('**Σχόλια & Αναισθησία:**') > -1) section = 's';
                else if (line.indexOf('**Οδηγίες Αποκατάστασης:**') > -1) section = 'r';
                else if (line.indexOf('[SURGERY]') === -1) {
                    if (section === 's') sNotes.push(line); else if (section === 'r') rNotes.push(line);
                }
            });
            $('#' + modalId + ' textarea[name="surgery_notes"]').val(sNotes.join('\n').trim());
            $('#' + modalId + ' textarea[name="recovery_notes"]').val(rNotes.join('\n').trim());
            populateCostsFromRaw(modalId, rawFull);
        } else if (type === 'blood') {
            modalId = 'modal-blood'; $('#' + modalId + ' form')[0].reset(); $('#' + modalId + ' .modal-title-dynamic').text(prefix + 'Εξετάσεων');
            $('#' + modalId + ' input[name="edit_id"]').val(isCopy ? '' : $item.data('id'));
            $('#' + modalId + ' input[name="incident_date"]').val(isCopy ? '' : $item.data('raw-date'));
            $('#' + modalId + ' input[name="next_exam_date"]').val(isCopy ? '' : $item.data('raw-next'));
            $('#' + modalId + ' input[name="next_exam_time"]').val(apptTime);
            setClinicField(modalId, $item.data('vet'));
            $('#blood-markers-container').empty(); var lines = rawClean.split('\n'); var found = false;
            lines.forEach(function(line) {
                if (line.indexOf('- **') === 0) {
                    var match = line.match(/- \*\*(.*?):\*\* (.*?)(?: \(Όριο: (.*?)\))?$/);
                    if (match) {
                        found = true;
                        $('#blood-markers-container').append(buildBloodRow(match[1], match[2], match[3] || ''));
                    }
                }
            });
            if (!found) $('#add-blood-marker').click();
            populateCostsFromRaw(modalId, rawFull);
        }

        if (modalId) {
            var fabMenu = document.getElementById('fab-menu'); var mainFab = document.getElementById('main-fab');
            if (fabMenu) fabMenu.classList.remove('active'); if (mainFab) mainFab.style.transform = 'rotate(0)';
            document.getElementById(modalId).style.display = 'flex';
        }
    }

    $(document).on('click', '.edit-timeline-btn', function(e) { e.preventDefault(); openPopulatedModal($(this).closest('.timeline-item'), false); });
    $(document).on('click', '.copy-timeline-btn', function(e) { e.preventDefault(); openPopulatedModal($(this).closest('.timeline-item'), true); });

    // Filter Chips & Dynamic CTA
    var filterCtaMap = {
        'weight':   { text: '➕ Προσθήκη Βάρους', modal: 'modal-weight' },
        'vaccine':  { text: '➕ Προσθήκη Εμβολίου', modal: 'modal-vaccine' },
        'parasite': { text: '➕ Προσθήκη Αποπαρασίτωσης', modal: 'modal-vaccine' },
        'blood':    { text: '➕ Προσθήκη Εξετάσεων', modal: 'modal-blood' },
        'note':     { text: '➕ Προσθήκη Πάθησης / Αγωγής', modal: 'modal-note' },
        'surgery':  { text: '➕ Προσθήκη Χειρουργείου', modal: 'modal-surgery' },
        'expenses': { text: '➕ Προσθήκη Εξόδου', modal: 'modal-expense' }
    };

    $('.petling-chip').click(function() {
        $('.petling-chip').removeClass('active');
        $(this).addClass('active');
        var filter = $(this).data('filter');

        if (filterCtaMap[filter]) {
            $('#petling-filter-cta-btn').text(filterCtaMap[filter].text).off('click').on('click', function() {
                window.openModal(filterCtaMap[filter].modal);
            });
            $('#petling-filter-cta').fadeIn(150);
        } else { $('#petling-filter-cta').hide(); }

        if (filter === 'weight') { $('#weight-chart-container').fadeIn(); setTimeout(initChart, 100); } else { $('#weight-chart-container').hide(); }
        if (filter === 'expenses') { $('#petling-expenses-summary').fadeIn(150); } else { $('#petling-expenses-summary').hide(); }

        if (filter === 'all') {
            $('.timeline-item').fadeIn();
            $('.timeline-year-divider').show();
        } else if (filter === 'expenses') {
            $('.timeline-year-divider').hide();
            $('.timeline-item').hide();
            $('.timeline-item[data-has-cost="1"]').fadeIn();
        } else {
            $('.timeline-year-divider').hide();
            $('.timeline-item').hide();
            $('.timeline-item[data-type="' + filter + '"]').fadeIn();
        }
    });

    var weightChart = null;
    function initChart() {
        if (weightChart) return;
        var $container = $('#weight-chart-container');
        var labels = $container.data('labels') || [];
        var data = $container.data('weights') || [];
        if (labels.length === 0) { $container.html('<p style="text-align:center; color:#888;">Δεν υπάρχουν αρκετά δεδομένα για το γράφημα.</p>'); return; }
        var ctx = document.getElementById('weightChart').getContext('2d');
        weightChart = new Chart(ctx, {
            type: 'line',
            data: { labels: labels, datasets: [{ label: 'Βάρος (kg)', data: data, borderColor: '#43282F', backgroundColor: 'rgba(199, 178, 151, 0.3)', borderWidth: 2, tension: 0.3, fill: true, pointBackgroundColor: '#C7B297', pointRadius: 4 }] },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: false } } }
        });
    }

    $('#main-fab').click(function() {
        $('#fab-menu').toggleClass('active');
        $(this).css('transform', $('#fab-menu').hasClass('active') ? 'rotate(45deg)' : 'rotate(0)');
    });
});
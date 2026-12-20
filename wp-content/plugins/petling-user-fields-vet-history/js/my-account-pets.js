jQuery(document).ready(function($) {

    // Καθαρισμός URL για το ?saved=1 μόνο στη σελίδα προφίλ (στο view=medical το διαχειρίζεται το medical-ui.js)
    if (window.history.replaceState) {
        const url = new URL(window.location.href);
        if (url.searchParams.has('saved') && url.searchParams.get('view') !== 'medical') {
            $('#petling-toast').css('display', 'block');
            url.searchParams.delete('saved');
            window.history.replaceState({ path: url.href }, '', url.href);
        }
    }

    // Loader σε κάθε υποβολή φόρμας
    $('form').on('submit', function() {
        if (this.checkValidity && !this.checkValidity()) return;
        if (!$(this).hasClass('no-loader')) {
            $('#petling-global-loader').css('display', 'flex');
        }
    });

    // Accordions auto-close
    const accordions = document.querySelectorAll('.petling-accordion');
    accordions.forEach(acc => {
        acc.addEventListener('click', function() {
            if (!this.hasAttribute('open')) {
                accordions.forEach(otherAcc => {
                    if (otherAcc !== this) otherAcc.removeAttribute('open');
                });
            }
        });
    });

    // Show older weights
    $(document).on('click', '.btn-show-older-weights', function() {
        var wrapper = $(this).closest('.weight-history-wrapper');
        wrapper.find('.weight-year-group').slideDown(300);
        wrapper.find('.weight-item-row').slideDown(300);
        $(this).parent().slideUp(300);
    });

    // --- Λογική Φόρμας Κατοικιδίων (#petling-main-form) ---
    if ($('#petling-main-form').length) {
        let formIsDirty = false;

        function markFormDirty() {
            formIsDirty = true;
            $('#petling-sticky-save-bar').css('display', 'flex');
        }

        var nextPetIndex = 0;
        $('.pet-block').each(function() {
            var idNum = parseInt($(this).attr('id').replace('pet-block-', ''), 10);
            if (!isNaN(idNum) && idNum >= nextPetIndex) nextPetIndex = idNum + 1;
        });
        if (nextPetIndex === 0) nextPetIndex = $('.pet-block').length;

        function filterHealthIssues($block) {
            var type = $block.find('.pet-type-select').val() || 'dog';
            $block.find('.health-issue-item').each(function() {
                var target = $(this).data('animal');
                if (target === 'both' || target === type) {
                    $(this).show();
                } else {
                    $(this).hide().find('input[type="checkbox"]').prop('checked', false);
                }
            });
        }

        $('.pet-block').each(function() { filterHealthIssues($(this)); });

        $('#petling-main-form').on('input change', 'input, select, textarea', markFormDirty);
        $('#petling-main-form').on('submit', function() { formIsDirty = false; });

        $(window).on('beforeunload', function() {
            if (formIsDirty) return 'Έχετε μη αποθηκευμένες αλλαγές. Θέλετε σίγουρα να φύγετε;';
        });

        $(document).off('click', '.pet-tab-btn:not(.pet-tab-add)').on('click', '.pet-tab-btn:not(.pet-tab-add)', function(e) {
            e.preventDefault();
            $('.pet-tab-btn').removeClass('is-active');
            $(this).addClass('is-active');
            $('.pet-block').hide();
            $('#pet-block-' + $(this).data('tab')).fadeIn(200);
        });

        function addNewPet() {
            $('#petling-empty-state').hide();
            $('#petling-main-save-btn').show();

            var templateHtml = $('#pet-block-template').html().replace(/__INDEX__/g, nextPetIndex);
            var newBlock = $(
                '<div class="pet-block" id="pet-block-' + nextPetIndex + '" style="display: none;">' +
                '<div class="pet-block-header"><h4 class="pet-block-title">Νέο Κατοικίδιο</h4></div>' +
                templateHtml + '</div>'
            );
            $('#pet-repeater-container').append(newBlock);
            filterHealthIssues(newBlock);

            var newTab = $('<button type="button" class="pet-tab-btn" data-tab="' + nextPetIndex + '">🐶 Νέο Ζώο</button>');
            newTab.insertBefore('#petling-add-pet-tab');
            newTab.click();
            newBlock.find('.pet-name-input').focus();
            nextPetIndex++;
            markFormDirty();
        }

        $(document).off('click', '#petling-add-pet-tab, #petling-empty-add-btn').on('click', '#petling-add-pet-tab, #petling-empty-add-btn', function(e) {
            e.preventDefault();
            addNewPet();
        });

        $(document).off('click', '#petling-main-form .remove-pet-button').on('click', '#petling-main-form .remove-pet-button', function(e) {
            e.preventDefault();
            if (confirm('Είστε σίγουροι ότι θέλετε να αφαιρέσετε αυτό το κατοικίδιο;')) {
                var $block = $(this).closest('.pet-block');
                var tabIndex = $block.attr('id').replace('pet-block-', '');
                $block.remove();
                $('.pet-tab-btn[data-tab="' + tabIndex + '"]').remove();

                var $remainingTabs = $('.pet-tab-btn:not(.pet-tab-add)');
                if ($remainingTabs.length > 0) $remainingTabs.first().click();
                else $('#petling-empty-state').fadeIn(200);
                markFormDirty();
            }
        });

        $(document).off('change', '.pet-neutered-toggle').on('change', '.pet-neutered-toggle', function() {
            var $box = $(this).closest('.custom-checkbox-wrapper').find('.neutered-date-box');
            if ($(this).is(':checked')) $box.slideDown(200);
            else $box.slideUp(200);
        });

        $(document).off('input', '.pet-name-input').on('input', '.pet-name-input', function() {
            var name = $(this).val();
            var $block = $(this).closest('.pet-block');
            var tabIndex = $block.attr('id').replace('pet-block-', '');
            var emoji = ($block.find('.pet-type-select').val() === 'cat') ? '🐱' : '🐶';
            if (name.trim() === '') name = 'Νέο Ζώο';
            $('.pet-tab-btn[data-tab="' + tabIndex + '"]').text(emoji + ' ' + name);
            $block.find('.pet-block-title').text('Κατοικίδιο: ' + name);
        });

        $(document).off('change', '.pet-type-select').on('change', '.pet-type-select', function() {
            var $block = $(this).closest('.pet-block');
            filterHealthIssues($block);
            $block.find('.pet-name-input').trigger('input');
        });

        // Live έλεγχος & κουμπί δοκιμής για τον σύνδεσμο Google Drive / Cloud
        $(document).on('input', '.petling-drive-input', function() {
            var val = $(this).val().trim();
            var $box = $(this).closest('.petling-drive-box');
            var $warn = $box.find('.petling-drive-warn');
            var $test = $box.find('.petling-drive-test');
            if (val === '') {
                $warn.hide();
                $test.hide();
            } else if (/^https?:\/\/.+/i.test(val)) {
                $warn.hide();
                $test.attr('href', val).css('display', 'inline-flex');
            } else {
                $warn.show();
                $test.hide();
            }
        });
    }
});

document.addEventListener('DOMContentLoaded', function() {
    const vetAccordions = document.querySelectorAll('.vet-accordion');
    vetAccordions.forEach(acc => {
        acc.addEventListener('click', function() {
            if (!this.hasAttribute('open')) {
                vetAccordions.forEach(otherAcc => {
                    if (otherAcc !== this) otherAcc.removeAttribute('open');
                });
            }
        });
    });
});
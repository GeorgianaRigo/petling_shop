jQuery(document).ready(function($) {

    // --- ΚΑΘΑΡΙΣΜΟΣ URL (Αφαίρεση του ?saved=1) ---
    if (window.history.replaceState) {
        const url = new URL(window.location.href);
        if (url.searchParams.has('saved')) {
            $('#petling-toast').css('display', 'block');
            url.searchParams.delete('saved');
            window.history.replaceState({ path: url.href }, '', url.href);
        }
    }

    // --- Εμφάνιση Loader σε κάθε υποβολή φόρμας ---
    $('form').on('submit', function() {
        if (this.checkValidity && !this.checkValidity()) return;
        if (!$(this).hasClass('no-loader')) {
            $('#petling-global-loader').css('display', 'flex');
        }
    });

    // --- UNSAVED CHANGES WARNING ---
    let formIsDirty = false;
    $('#petling-main-form').on('input change', 'input, select, textarea', function() {
        formIsDirty = true;
    });
    $(document).on('click', '#petling-add-pet-tab, #petling-empty-add-btn, .remove-pet-button', function() {
        formIsDirty = true;
    });
    $(window).on('beforeunload', function() {
        if (formIsDirty) { return "Έχετε μη αποθηκευμένες αλλαγές. Θέλετε σίγουρα να φύγετε;"; }
    });
    $('#petling-main-form').on('submit', function() { formIsDirty = false; });

    // --- ACCORDIONS AUTO-CLOSE ---
    const accordions = document.querySelectorAll('.petling-accordion');
    accordions.forEach(acc => {
        acc.addEventListener('click', function() {
            if (!this.hasAttribute('open')) {
                accordions.forEach(otherAcc => {
                    if (otherAcc !== this) { otherAcc.removeAttribute('open'); }
                });
            }
        });
    });

    // --- SHOW OLDER WEIGHTS BUTTON ---
    $(document).on('click', '.btn-show-older-weights', function() {
        var wrapper = $(this).closest('.weight-history-wrapper');
        wrapper.find('.weight-year-group').slideDown(300);
        wrapper.find('.weight-item-row').slideDown(300);
        $(this).parent().slideUp(300);
    });

});

document.addEventListener('DOMContentLoaded', function() {
    // --- Μηχανισμός Auto-Close για τα Accordions του Ιατρού ---
    const vetAccordions = document.querySelectorAll('.vet-accordion');
    vetAccordions.forEach(acc => {
        acc.addEventListener('click', function() {
            if (!this.hasAttribute('open')) {
                vetAccordions.forEach(otherAcc => {
                    if (otherAcc !== this) { otherAcc.removeAttribute('open'); }
                });
            }
        });
    });
});
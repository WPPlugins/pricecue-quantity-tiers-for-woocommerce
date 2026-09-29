(($) => {
    'use strict';

    const renumberRows = () => {
        $('[data-pcqt-tier-rows] .pcqt-tier-row').each((index, row) => {
            $(row).find('[name]').each((_, field) => {
                field.name = field.name.replace(/pcqt_tiers\[[^\]]+\]/, `pcqt_tiers[${index}]`);
            });
        });
    };


    const normalizeRuleStatusOptions = () => {
        const labels = (window.pcqtAdmin && window.pcqtAdmin.statuses) || {};

        $('select[name="_status"]').each((_, field) => {
            const $field = $(field);
            const current = String($field.val() ?? '');
            const noChange = $field.find('option[value="-1"]').first().clone();

            $field.empty();

            if (noChange.length) {
                $field.append(noChange);
            }

            $field.append(new Option(labels.publish || 'Published', 'publish'));
            $field.append(new Option(labels.pending || 'Pending Review', 'pending'));
            $field.append(new Option(labels.draft || 'Draft', 'draft'));

            if ($field.find(`option[value="${current}"]`).length) {
                $field.val(current);
            }
        });
    };

    $(() => {
        normalizeRuleStatusOptions();
    });

    // WordPress may re-render or move Quick Edit / Bulk Edit fields after the
    // inline-edit controls are opened, so normalize once on load and again after
    // users open either editor.
    $(document).on('click', '.editinline, #bulk_edit', () => {
        window.setTimeout(normalizeRuleStatusOptions, 0);
        window.setTimeout(normalizeRuleStatusOptions, 50);
    });

    $(document).on('click', '[data-pcqt-add-tier]', () => {
        const template = $('#tmpl-pcqt-tier-row').html();
        if (!template) return;

        const index = $('[data-pcqt-tier-rows] .pcqt-tier-row').length;
        $('[data-pcqt-tier-rows]').append(template.replaceAll('__INDEX__', String(index)));
        renumberRows();
    });

    $(document).on('click', '[data-pcqt-remove-tier]', function () {
        const rows = $('[data-pcqt-tier-rows] .pcqt-tier-row');
        if (rows.length <= 1) return;
        $(this).closest('.pcqt-tier-row').remove();
        renumberRows();
    });
})(jQuery);

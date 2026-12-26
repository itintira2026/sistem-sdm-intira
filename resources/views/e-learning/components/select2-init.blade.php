@once
<script>
    (function () {
        function initELearningSelect2(root = document) {
            if (!window.jQuery || !window.jQuery.fn || typeof window.jQuery.fn.select2 !== 'function') {
                return;
            }

            const $ = window.jQuery;
            const selects = root.querySelectorAll('.elearning-ui select[data-el-select2]');

            selects.forEach(function (selectEl) {
                const $el = $(selectEl);
                if ($el.data('select2')) {
                    return;
                }

                const placeholder = selectEl.getAttribute('data-placeholder') || '';
                const disableSearch = selectEl.hasAttribute('data-no-search');

                $el.select2({
                    width: '100%',
                    placeholder: placeholder,
                    dropdownCssClass: 'el-select2-dropdown',
                    minimumResultsForSearch: disableSearch ? Infinity : 0,
                });

                $el.on('change.elSelect2Bridge', function (e) {
                    if (e && e.originalEvent && e.originalEvent.__elSelect2Bridge) {
                        return;
                    }
                    if (selectEl.dataset.elSelect2Dispatching === '1') {
                        return;
                    }
                    selectEl.dataset.elSelect2Dispatching = '1';
                    const nativeEvent = new Event('change', { bubbles: true });
                    nativeEvent.__elSelect2Bridge = true;
                    selectEl.dispatchEvent(nativeEvent);
                    delete selectEl.dataset.elSelect2Dispatching;
                });
            });
        }

        window.initELearningSelect2 = initELearningSelect2;

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', function () {
                initELearningSelect2(document);
            });
        } else {
            initELearningSelect2(document);
        }
    })();
</script>
@endonce

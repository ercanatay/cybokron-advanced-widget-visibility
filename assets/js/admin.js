/**
 * Cybokron Advanced Widget Visibility - Admin JavaScript
 */

(function($) {
    'use strict';

    // Condition types in list order: saved value, label key and Dashicon.
    var RULE_TYPES = [
        ['page', 'page', 'admin-page'],
        ['category', 'category', 'category'],
        ['post_type', 'postType', 'admin-post'],
        ['taxonomy', 'taxonomy', 'tag'],
        ['user_role', 'userRole', 'admin-users'],
        ['front_page', 'frontPage', 'admin-home'],
        ['blog', 'blog', 'welcome-write-blog'],
        ['archive', 'archive', 'archive'],
        ['search', 'search', 'search'],
        ['404', 'notFound', 'warning'],
        ['single', 'single', 'format-aside'],
        ['logged_in', 'loggedIn', 'unlock'],
        ['logged_out', 'loggedOut', 'lock']
    ];

    // Initialize when document is ready
    $(document).ready(function() {
        initVisibilityUI();
    });

    // Re-initialize when widgets are updated (AJAX)
    $(document).on('widget-updated widget-added', function(event, widget) {
        initVisibilityUI(widget);
    });

    /**
     * Initialize visibility UI for all widgets or a specific widget
     */
    function initVisibilityUI(container) {
        var $wrappers = container
            ? $(container).find('.cybawv-visibility-wrapper')
            : $('.cybawv-visibility-wrapper');

        $wrappers.each(function() {
            var $wrapper = $(this);

            // Skip if already initialized
            if ($wrapper.data('cybawv-initialized')) {
                return;
            }

            $wrapper.data('cybawv-initialized', true);
            setupWidget($wrapper);
        });
    }

    /**
     * Setup a single widget's visibility UI
     */
    function setupWidget($wrapper) {
        var $button = $wrapper.find('.cybawv-visibility-button');
        var $panel = $wrapper.find('.cybawv-visibility-panel');
        var $dataInput = $wrapper.find('.cybawv-visibility-data');
        var $content = $wrapper.find('.cybawv-visibility-content');

        // Toggle panel
        $button.on('click', function(e) {
            e.preventDefault();
            if ($panel.is(':visible')) {
                closePanel($button, $panel);
            } else {
                renderPanel($content, $dataInput);
                setExpanded($button, true);
                $panel.slideDown(getSlideDuration());
            }
        });
    }

    /**
     * Close the panel and update the toggle button state
     */
    function closePanel($button, $panel) {
        setExpanded($button, false);
        $panel.slideUp(getSlideDuration());
    }

    /**
     * Update the state and the arrow of the toggle button
     */
    function setExpanded($button, expanded) {
        $button.attr('aria-expanded', String(expanded));
        $button.find('.awv-chev')
            .toggleClass('dashicons-arrow-up', expanded)
            .toggleClass('dashicons-arrow-down', !expanded);
    }

    /**
     * Skip the slide animation when the user prefers reduced motion
     */
    function getSlideDuration() {
        return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 200;
    }

    /**
     * Render a decorative Dashicon
     */
    function renderIcon(name, className) {
        return '<span class="awv-i ' + (className ? className + ' ' : '') + 'dashicons dashicons-' + name + '" aria-hidden="true"></span>';
    }

    /**
     * Wrap a select, so it can have a leading icon and its own arrow
     */
    function wrapSelect(selectHtml, className) {
        return '<span class="awv-sel' + (className ? ' ' + className : '') + '">' + selectHtml + renderIcon('arrow-down', 'awv-chev') + '</span>';
    }

    /**
     * Set or remove the leading icon of a select
     */
    function setSelectIcon($select, name) {
        var $wrap = $select.closest('.awv-sel');
        $wrap.children('.awv-lead').remove();
        $wrap.toggleClass('has-i', !!name);
        if (name) {
            $wrap.prepend(renderIcon(name, 'awv-lead'));
        }
    }

    /**
     * Render a checkbox with its label
     */
    function renderCheckbox(inputClass, label, checked, labelClass) {
        return '<label class="awv-check' + (labelClass ? ' ' + labelClass : '') + '">' +
            '<input type="checkbox" class="' + inputClass + '"' + (checked ? ' checked' : '') + '>' +
            '<span>' + escapeHtml(label) + '</span></label>';
    }

    /**
     * Render the visibility panel content
     */
    function renderPanel($content, $dataInput) {
        var data = getVisibilityData($dataInput);
        var html = '';

        // Action row (Show/Hide)
        html += '<div class="cybawv-action-row">';
        html += wrapSelect('<select class="cybawv-action-select" aria-label="' + escapeHtml(cybawvData.i18n.visibility) + '">' +
            '<option value="show"' + (data.action === 'show' ? ' selected' : '') + '>' + escapeHtml(cybawvData.i18n.show) + '</option>' +
            '<option value="hide"' + (data.action === 'hide' ? ' selected' : '') + '>' + escapeHtml(cybawvData.i18n.hide) + '</option>' +
            '</select>');
        html += '<span class="cybawv-rule-label">' + escapeHtml(cybawvData.i18n.if) + ':</span>';
        html += '</div>';

        // Rules container
        html += '<div class="cybawv-rules">';
        if (data.rules && data.rules.length > 0) {
            data.rules.forEach(function(rule, index) {
                html += renderRule(rule, index);
            });
        }
        html += '</div>';

        // Add condition button
        html += '<button type="button" class="cybawv-add-rule">' + renderIcon('plus-alt2') + '<span>' + escapeHtml(cybawvData.i18n.addCondition) + '</span></button>';

        // Validation and limit messages
        html += '<p class="cybawv-visibility-message" role="alert" hidden>' + renderIcon('warning') + '<span class="cybawv-message-text"></span></p>';

        // Match all checkbox
        html += '<div class="cybawv-match-all">';
        html += renderCheckbox('cybawv-match-all-checkbox', cybawvData.i18n.matchAll, data.match_all);
        html += '</div>';

        // Footer
        html += '<div class="cybawv-panel-footer">';
        html += '<button type="button" class="cybawv-delete-rules">' + renderIcon('trash') + '<span>' + escapeHtml(cybawvData.i18n.delete) + '</span></button>';
        html += '<button type="button" class="button cybawv-done-button">' + escapeHtml(cybawvData.i18n.done) + '</button>';
        html += '</div>';

        $content.off('.cybawv');
        $content.html(html);

        // Bind events
        bindPanelEvents($content, $dataInput);
        refreshPanel($content);
        updateRuleLimit($content);
    }

    /**
     * Render a single rule
     */
    function renderRule(rule, index) {
        var normalizedRule = normalizeRule(rule);
        if (!normalizedRule) {
            normalizedRule = getDefaultRule('page');
        }

        var html = '<div class="cybawv-rule" data-index="' + index + '">';

        // Type select
        var typeHtml = '<select class="cybawv-rule-type" aria-label="' + escapeHtml(cybawvData.i18n.conditionType) + '">';
        RULE_TYPES.forEach(function(ruleType) {
            typeHtml += '<option value="' + ruleType[0] + '"' + (normalizedRule.type === ruleType[0] ? ' selected' : '') + '>' +
                escapeHtml(cybawvData.i18n[ruleType[1]]) + '</option>';
        });
        if (!findRuleType(normalizedRule.type)) {
            typeHtml += renderUnavailableOption(normalizedRule.type);
        }
        typeHtml += '</select>';
        html += wrapSelect(typeHtml, 'awv-type');

        // Label
        html += '<span class="cybawv-rule-label">' + escapeHtml(cybawvData.i18n.is) + '</span>';

        // Value control (depends on type)
        html += '<span class="cybawv-rule-value-container">';
        html += renderValueControl(normalizedRule);
        html += '</span>';

        // Options (checkboxes)
        if (ruleSupportsHierarchyOptions(normalizedRule.type)) {
            html += renderRuleOptions(normalizedRule);
        }

        // Remove button
        html += '<button type="button" class="cybawv-rule-remove" aria-label="' + escapeHtml(cybawvData.i18n.remove) + '" title="' + escapeHtml(cybawvData.i18n.remove) + '">' + renderIcon('no-alt', 'awv-i-20') + '</button>';

        html += '</div>';
        return html;
    }

    /**
     * Render value control based on rule type
     */
    function renderValueControl(rule) {
        var items = [];
        var placeholder = '';

        switch (rule.type) {
            case 'page':
                items = Array.isArray(cybawvData.pages) ? cybawvData.pages : [];
                placeholder = cybawvData.i18n.selectPage;
                return renderSingleValueSelect(items, placeholder, rule.value);

            case 'category':
                items = Array.isArray(cybawvData.categories) ? cybawvData.categories : [];
                placeholder = cybawvData.i18n.selectCategory;
                return renderSingleValueSelect(items, placeholder, rule.value);

            case 'post_type':
                items = Array.isArray(cybawvData.postTypes) ? cybawvData.postTypes : [];
                placeholder = cybawvData.i18n.selectPostType;
                return renderSingleValueSelect(items, placeholder, rule.value);

            case 'taxonomy':
                return renderTaxonomyValueControl(rule);

            case 'user_role':
                return renderRoleValueControl(rule);

            default:
                return '<span class="cybawv-rule-value-na" aria-hidden="true">—</span>';
        }
    }

    /**
     * Render single-select value control
     */
    function renderSingleValueSelect(items, placeholder, selectedValue) {
        return renderSelect('cybawv-rule-value', items, placeholder, selectedValue);
    }

    /**
     * Render a select that never loses a stored value.
     *
     * A value missing from the list (inactive plugin, unpublished page, page in
     * another language) gets its own option. Otherwise the select would fall back
     * to empty and the next change would overwrite the stored rule.
     */
    function renderSelect(className, items, placeholder, selectedValue) {
        var selectedId = (selectedValue === null || typeof selectedValue === 'undefined') ? '' : String(selectedValue);
        var html = '<select class="' + className + '" aria-label="' + escapeHtml(placeholder) + '">';
        html += '<option value="">' + escapeHtml(placeholder) + '</option>';

        if (selectedId !== '' && !hasItem(items, selectedId)) {
            html += renderUnavailableOption(selectedId);
        }

        items.forEach(function(item) {
            var selected = (selectedId === String(item.id)) ? ' selected' : '';
            html += '<option value="' + escapeHtml(item.id) + '"' + selected + '>';
            html += escapeHtml(item.title);
            html += '</option>';
        });

        html += '</select>';
        return wrapSelect(html);
    }

    /**
     * Render a selected option for a stored value that is not in the list
     */
    function renderUnavailableOption(value) {
        var label = (/^\d+$/.test(value) ? '#' : '') + value;
        return '<option value="' + escapeHtml(value) + '" data-unavailable selected>' +
            escapeHtml(label + ' (' + cybawvData.i18n.unavailable + ')') + '</option>';
    }

    /**
     * Whether a list contains an item with the given ID
     */
    function hasItem(items, id) {
        return items.some(function(item) {
            return String(item.id) === String(id);
        });
    }

    /**
     * Render taxonomy selector + term selector.
     */
    function renderTaxonomyValueControl(rule) {
        var taxonomies = Array.isArray(cybawvData.taxonomies) ? cybawvData.taxonomies : [];
        var selectedTaxonomy = (typeof rule.taxonomy === 'string') ? rule.taxonomy : '';
        var selectedTerm = rule.value || '';
        var html = '<span class="cybawv-taxonomy-control">';

        html += renderSelect('cybawv-rule-taxonomy', taxonomies, cybawvData.i18n.selectTaxonomy, selectedTaxonomy);
        html += renderTaxonomyTermSelect(selectedTaxonomy, selectedTerm);
        html += '</span>';

        return html;
    }

    /**
     * Render term selector for selected taxonomy.
     */
    function renderTaxonomyTermSelect(taxonomy, selectedTerm) {
        var termsMap = (cybawvData && cybawvData.taxonomyTerms) ? cybawvData.taxonomyTerms : {};
        var terms = (taxonomy && Array.isArray(termsMap[taxonomy])) ? termsMap[taxonomy] : [];
        return renderSingleValueSelect(terms, cybawvData.i18n.selectTerm, selectedTerm);
    }

    /**
     * Render multi-role selector.
     */
    function renderRoleValueControl(rule) {
        var roles = Array.isArray(cybawvData.roles) ? cybawvData.roles : [];
        var selectedRoles = Array.isArray(rule.values) ? rule.values.map(String) : [];
        var html = '<span class="cybawv-role-control">';
        html += '<select class="cybawv-rule-values" multiple="multiple" size="4" aria-label="' + escapeHtml(cybawvData.i18n.selectRoles) + '">';

        if (roles.length === 0 && selectedRoles.length === 0) {
            html += '<option value="" disabled="disabled">' + escapeHtml(cybawvData.i18n.selectRoles) + '</option>';
        }

        roles.forEach(function(role) {
            var selected = selectedRoles.indexOf(String(role.id)) !== -1 ? ' selected' : '';
            html += '<option value="' + escapeHtml(role.id) + '"' + selected + '>';
            html += escapeHtml(role.title);
            html += '</option>';
        });

        selectedRoles.forEach(function(role) {
            if (role !== '' && !hasItem(roles, role)) {
                html += renderUnavailableOption(role);
            }
        });

        html += '</select>';
        html += '<span class="cybawv-rule-hint">' + escapeHtml(cybawvData.i18n.roleHint) + '</span>';
        html += '</span>';
        return html;
    }

    /**
     * Render rule options (checkboxes)
     */
    function renderRuleOptions(rule) {
        var html = '<div class="cybawv-rule-options">';

        html += renderTree();
        html += '<div class="awv-levels">';
        html += renderCheckbox('cybawv-include-children', cybawvData.i18n.includeChildren, rule.include_children);
        html += renderCheckbox('cybawv-include-descendants', cybawvData.i18n.includeDescendants, rule.include_descendants, 'cybawv-descendants-option');
        html += '</div>';

        html += '</div>';
        return html;
    }

    /**
     * Render the glyph that shows which levels a rule matches
     */
    function renderTree() {
        // Position, size and level of each box: the item, its children, all descendants.
        var boxes = [[17, 2, 14, 8, 0], [6, 20, 12, 8, 1], [30, 20, 12, 8, 1],
            [2, 36, 8, 6, 2], [14, 36, 8, 6, 2], [26, 36, 8, 6, 2], [38, 36, 8, 6, 2]];

        return '<svg class="awv-tree" width="48" height="44" viewBox="0 0 48 44" aria-hidden="true" focusable="false">' +
            '<path d="M24 10v6M12 22v-6h24v6M12 28v6M36 28v6M6 36v-2h12v2M30 36v-2h12v2"/>' +
            boxes.map(function(box) {
                return '<rect x="' + box[0] + '" y="' + box[1] + '" width="' + box[2] + '" height="' + box[3] + '" rx="1.5" data-level="' + box[4] + '"/>';
            }).join('') + '</svg>';
    }

    /**
     * Bring icons, highlights and the empty state in line with the current choices
     */
    function refreshPanel($content) {
        var $rules = $content.find('.cybawv-rules');
        var $items = $rules.children('.cybawv-rule');

        setSelectIcon($content.find('.cybawv-action-select'), $content.find('.cybawv-action-select').val() === 'hide' ? 'hidden' : 'visibility');
        $rules.toggleClass('is-all', $content.find('.cybawv-match-all-checkbox').is(':checked'));

        $rules.children('.awv-empty').remove();
        if ($items.length === 0) {
            $rules.append('<p class="awv-empty">' + escapeHtml(cybawvData.i18n.noConditions) + '</p>');
        }

        $items.each(function() {
            refreshRule($(this));
        });
    }

    /**
     * Update icons and highlights of a single rule
     */
    function refreshRule($rule) {
        var $type = $rule.find('.cybawv-rule-type');
        var ruleType = findRuleType($type.val());
        var level = $rule.find('.cybawv-include-descendants').is(':checked') ? 2 : ($rule.find('.cybawv-include-children').is(':checked') ? 1 : 0);
        var $empty = findIncompleteControls($rule).filter(function() {
            // Without any roles there is nothing to choose.
            return $(this).find('option:not(:disabled)').length > 0;
        });

        setSelectIcon($type, ruleType ? ruleType[2] : 'warning');

        $rule.find('.cybawv-rule-taxonomy, .cybawv-rule-value, .cybawv-rule-values').each(function() {
            var missing = $empty.is(this);
            if (missing) {
                $(this).attr('aria-invalid', 'true');
            } else {
                $(this).removeAttr('aria-invalid');
            }
            setSelectIcon($(this), missing ? 'warning' : '');
        });

        $rule.toggleClass('is-bare', $rule.find('.cybawv-rule-value-na').length > 0);
        $rule.toggleClass('is-missing', $empty.length > 0);
        $rule.toggleClass('is-gone', $rule.find('.cybawv-rule-value-container option[data-unavailable]:selected').length > 0);

        $rule.find('.awv-tree rect').each(function() {
            // jQuery 1.12 (WordPress before 5.6) cannot change classes of SVG elements.
            this.setAttribute('class', Number(this.getAttribute('data-level')) <= level ? 'on' : 'off');
        });
    }

    /**
     * Bind events to panel elements
     */
    function bindPanelEvents($content, $dataInput) {
        var $wrapper = $content.closest('.cybawv-visibility-wrapper');
        var $panel = $wrapper.find('.cybawv-visibility-panel');
        var $button = $wrapper.find('.cybawv-visibility-button');

        // Action change
        $content.on('change.cybawv', '.cybawv-action-select', function() {
            updateData($content, $dataInput);
        });

        // Rule type change
        $content.on('change.cybawv', '.cybawv-rule-type', function() {
            var $rule = $(this).closest('.cybawv-rule');
            var type = $(this).val();
            var defaultRule = getDefaultRule(type);

            // Update value control
            $rule.find('.cybawv-rule-value-container').replaceWith(
                '<span class="cybawv-rule-value-container">' + renderValueControl(defaultRule) + '</span>'
            );

            // Update options
            var $optionsContainer = $rule.find('.cybawv-rule-options');
            if (ruleSupportsHierarchyOptions(type)) {
                if ($optionsContainer.length === 0) {
                    $rule.find('.cybawv-rule-remove').before(renderRuleOptions(defaultRule));
                } else {
                    $optionsContainer.replaceWith(renderRuleOptions(defaultRule));
                }
            } else {
                $optionsContainer.remove();
            }

            updateData($content, $dataInput);
        });

        // Taxonomy selector change
        $content.on('change.cybawv', '.cybawv-rule-taxonomy', function() {
            var $taxonomySelect = $(this);
            var taxonomy = $taxonomySelect.val() || '';
            var $taxonomyControl = $taxonomySelect.closest('.cybawv-taxonomy-control');
            $taxonomyControl.find('.cybawv-rule-value').closest('.awv-sel').replaceWith(renderTaxonomyTermSelect(taxonomy, ''));
            updateData($content, $dataInput);
        });

        // Value changes
        $content.on('change.cybawv', '.cybawv-rule-value, .cybawv-rule-values', function() {
            updateData($content, $dataInput);
        });

        // Checkbox changes
        $content.on('change.cybawv', '.cybawv-include-children, .cybawv-include-descendants', function() {
            var $this = $(this);
            var $rule = $this.closest('.cybawv-rule');

            // If descendants is checked, also check children
            if ($this.hasClass('cybawv-include-descendants') && $this.is(':checked')) {
                $rule.find('.cybawv-include-children').prop('checked', true);
            }

            // If children is unchecked, also uncheck descendants
            if ($this.hasClass('cybawv-include-children') && !$this.is(':checked')) {
                $rule.find('.cybawv-include-descendants').prop('checked', false);
            }

            updateData($content, $dataInput);
        });

        // Match all change
        $content.on('change.cybawv', '.cybawv-match-all-checkbox', function() {
            updateData($content, $dataInput);
        });

        // Add rule
        $content.on('click.cybawv', '.cybawv-add-rule', function() {
            var $rules = $content.find('.cybawv-rules');
            var index = $rules.find('.cybawv-rule').length;
            if (index >= getMaxRules()) {
                return;
            }
            var $rule = $(renderRule(getDefaultRule('page'), index)).addClass('is-new').appendTo($rules);
            updateData($content, $dataInput);
            $rule.find('.cybawv-rule-type').trigger('focus');
        });

        // The new condition stays marked until the focus moves on. Browsers show no
        // focus ring when a script moves the focus after a mouse click.
        $content.on('focusout.cybawv', '.is-new', function() {
            $(this).removeClass('is-new');
        });

        // Remove rule
        $content.on('click.cybawv', '.cybawv-rule-remove', function() {
            $(this).closest('.cybawv-rule').remove();
            updateData($content, $dataInput);
            $content.find('.cybawv-add-rule').trigger('focus');
        });

        // Delete all rules
        $content.on('click.cybawv', '.cybawv-delete-rules', function() {
            $content.find('.cybawv-rules').empty();
            updateData($content, $dataInput);
            updateStatus($wrapper, false);
            $content.find('.cybawv-add-rule').trigger('focus');
        });

        // Done button
        $content.on('click.cybawv', '.cybawv-done-button', function(e) {
            e.preventDefault();

            // The server cannot save a condition without a value.
            var $incomplete = findIncompleteControls($content);
            if ($incomplete.length) {
                showMessage($content, cybawvData.i18n.incomplete);
                $incomplete.first().trigger('focus');
                return;
            }

            closePanel($button, $panel);
            $button.trigger('focus');
            var data = getVisibilityData($dataInput);
            updateStatus($wrapper, data.rules && data.rules.length > 0);
        });
    }

    /**
     * Find selects that still need a value
     */
    function findIncompleteControls($content) {
        return $content.find('.cybawv-rule-taxonomy, .cybawv-rule-value, .cybawv-rule-values').filter(function() {
            var value = $(this).val();
            return !value || value.length === 0;
        });
    }

    /**
     * Show a message in the panel, or hide it when the text is empty
     */
    function showMessage($content, text) {
        $content.find('.cybawv-visibility-message').prop('hidden', !text).find('.cybawv-message-text').text(text);
    }

    /**
     * Maximum number of rules per widget
     */
    function getMaxRules() {
        // wp_localize_script() may turn numbers into strings.
        return parseInt(cybawvData.maxRules, 10) || 50;
    }

    /**
     * Disable "Add condition" when the limit is reached
     */
    function updateRuleLimit($content) {
        var limitReached = $content.find('.cybawv-rule').length >= getMaxRules();
        $content.find('.cybawv-add-rule').prop('disabled', limitReached);
        showMessage($content, limitReached ? cybawvData.i18n.limitReached : '');
    }

    /**
     * Update the hidden data input
     */
    function updateData($content, $dataInput) {
        var data = {
            action: $content.find('.cybawv-action-select').val() || 'show',
            match_all: $content.find('.cybawv-match-all-checkbox').is(':checked'),
            rules: []
        };

        $content.find('.cybawv-rule').each(function() {
            var $rule = $(this);
            var type = $rule.find('.cybawv-rule-type').val();
            var rule = {
                type: type,
                value: '',
                include_children: $rule.find('.cybawv-include-children').is(':checked'),
                include_descendants: $rule.find('.cybawv-include-descendants').is(':checked')
            };

            if (type === 'taxonomy') {
                rule.taxonomy = $rule.find('.cybawv-rule-taxonomy').val() || '';
                rule.value = $rule.find('.cybawv-rule-value').val() || '';
            } else if (type === 'user_role') {
                var roleValues = $rule.find('.cybawv-rule-values').val();
                roleValues = Array.isArray(roleValues) ? roleValues : [];
                rule.values = roleValues.filter(function(roleValue) {
                    return roleValue !== '';
                });
                rule.value = '';
                rule.include_children = false;
                rule.include_descendants = false;
            } else if ($rule.find('.cybawv-rule-value').length) {
                rule.value = $rule.find('.cybawv-rule-value').val() || '';
            }

            data.rules.push(rule);
        });

        $dataInput.val(JSON.stringify(data));
        refreshPanel($content);
        updateRuleLimit($content);

        // Trigger change to mark widget as needing save
        $dataInput.trigger('change');
    }

    /**
     * Get visibility data from input and normalize for rendering.
     */
    function getVisibilityData($dataInput) {
        var fallback = { action: 'show', match_all: false, rules: [] };
        var val = $dataInput.val();

        if (!val) {
            return fallback;
        }

        try {
            var parsed = JSON.parse(val);
            if (!parsed || typeof parsed !== 'object') {
                return fallback;
            }

            var normalized = {
                action: parsed.action === 'hide' ? 'hide' : 'show',
                match_all: !!parsed.match_all,
                rules: []
            };

            if (Array.isArray(parsed.rules)) {
                parsed.rules.forEach(function(rule) {
                    var normalizedRule = normalizeRule(rule);
                    if (normalizedRule) {
                        normalized.rules.push(normalizedRule);
                    }
                });
            }

            return normalized;
        } catch (e) {
            return fallback;
        }
    }

    /**
     * Normalize any stored rule object for UI rendering.
     */
    function normalizeRule(rule) {
        if (!rule || typeof rule !== 'object') {
            return null;
        }

        var type = (typeof rule.type === 'string' && rule.type !== '') ? rule.type : 'page';
        var normalized = getDefaultRule(type);

        if (Object.prototype.hasOwnProperty.call(rule, 'value') && rule.value !== null && typeof rule.value !== 'undefined') {
            normalized.value = String(rule.value);
        }

        normalized.include_children = !!rule.include_children;
        normalized.include_descendants = !!rule.include_descendants;

        if (normalized.include_descendants) {
            normalized.include_children = true;
        }

        if (type === 'taxonomy') {
            normalized.taxonomy = (typeof rule.taxonomy === 'string') ? rule.taxonomy : '';
        }

        if (type === 'user_role') {
            if (Array.isArray(rule.values)) {
                normalized.values = rule.values.map(function(value) {
                    return String(value);
                });
            } else if (typeof rule.value === 'string' && rule.value !== '') {
                normalized.values = [rule.value];
            } else {
                normalized.values = [];
            }
            normalized.value = '';
            normalized.include_children = false;
            normalized.include_descendants = false;
        }

        if (!ruleSupportsHierarchyOptions(type)) {
            normalized.include_children = false;
            normalized.include_descendants = false;
        }

        return normalized;
    }

    /**
     * Create default rule payload.
     */
    function getDefaultRule(type) {
        var defaultType = type || 'page';
        var rule = {
            type: defaultType,
            value: '',
            include_children: false,
            include_descendants: false
        };

        if (defaultType === 'taxonomy') {
            rule.taxonomy = '';
        }

        if (defaultType === 'user_role') {
            rule.values = [];
        }

        return rule;
    }

    /**
     * Find a type in the condition type list.
     */
    function findRuleType(type) {
        return RULE_TYPES.filter(function(ruleType) {
            return ruleType[0] === type;
        })[0];
    }

    /**
     * Rule types that support child/descendant options.
     */
    function ruleSupportsHierarchyOptions(type) {
        return type === 'page' || type === 'category' || type === 'taxonomy';
    }

    /**
     * Update status indicator
     */
    function updateStatus($wrapper, hasRules) {
        var $status = $wrapper.find('.cybawv-visibility-status');
        if (hasRules) {
            if ($status.length === 0) {
                $wrapper.find('.cybawv-visibility-toggle').append(
                    '<span class="cybawv-visibility-status cybawv-has-rules" role="status">' + renderIcon('yes-alt') + escapeHtml(cybawvData.i18n.configured) + '</span>'
                );
            }
        } else {
            $status.remove();
        }
    }

    /**
     * Escape HTML securely
     */
    function escapeHtml(text) {
        if (!text) {
            return '';
        }
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

})(jQuery);

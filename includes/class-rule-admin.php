<?php

declare(strict_types=1);

namespace PriceCue\QuantityTiers;

defined('ABSPATH') || exit;

final class Rule_Admin
{
    private Rule_Repository $rules;

    private bool $updating_status = false;
    private bool $validation_failed_this_request = false;

    public function __construct(Rule_Repository $rules)
    {
        $this->rules = $rules;
    }

    public function register_hooks(): void
    {
        add_action('add_meta_boxes', [$this, 'add_meta_boxes']);
        add_action('save_post_' . Rule_Repository::POST_TYPE, [$this, 'save_rule'], 10, 3);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_notices', [$this, 'show_admin_notice']);
        add_filter('redirect_post_location', [$this, 'filter_redirect_after_failed_save'], 10, 2);
        add_action('trashed_post', [$this, 'handle_trashed_rule']);
        add_action('before_delete_post', [$this, 'handle_deleted_rule'], 10, 2);
        add_action('untrashed_post', [$this, 'handle_untrashed_rule']);
        add_filter('manage_' . Rule_Repository::POST_TYPE . '_posts_columns', [$this, 'columns']);
        add_filter('quick_edit_statuses', [$this, 'filter_quick_edit_statuses'], 10, 4);
        add_action('manage_' . Rule_Repository::POST_TYPE . '_posts_custom_column', [$this, 'column_content'], 10, 2);
    }

    public function add_meta_boxes(): void
    {
        add_meta_box(
            'pcqt_rule_configuration',
            __('Quantity Tier Configuration', 'pricecue-quantity-tiers-for-woocommerce'),
            [$this, 'render_rule_meta_box'],
            Rule_Repository::POST_TYPE,
            'normal',
            'high'
        );
    }

    public function enqueue_assets(string $hook_suffix): void
    {
        $screen = get_current_screen();
        if (! $screen || Rule_Repository::POST_TYPE !== $screen->post_type) {
            return;
        }

        wp_enqueue_script('wc-enhanced-select');
        wp_enqueue_style('woocommerce_admin_styles');
        wp_enqueue_script(
            'pcqt-admin',
            PCQT_URL . 'assets/js/admin.js',
            ['jquery', 'wc-enhanced-select'],
            PCQT_VERSION,
            true
        );
        wp_localize_script(
            'pcqt-admin',
            'pcqtAdmin',
            [
                'statuses' => [
                    'publish' => __('Published', 'pricecue-quantity-tiers-for-woocommerce'),
                    'pending' => __('Pending Review', 'pricecue-quantity-tiers-for-woocommerce'),
                    'draft'   => __('Draft', 'pricecue-quantity-tiers-for-woocommerce'),
                ],
            ]
        );
        wp_enqueue_style(
            'pcqt-admin',
            PCQT_URL . 'assets/css/admin.css',
            [],
            PCQT_VERSION
        );
    }

    public function render_rule_meta_box(\WP_Post $post): void
    {
        wp_nonce_field('pcqt_save_rule', 'pcqt_nonce');

        $rule = $this->rules->get_rule($post->ID, false) ?: [
            'enabled'        => true,
            'product_ids'    => [],
            'tiers'          => [],
            'heading'        => __('Choose your quantity', 'pricecue-quantity-tiers-for-woocommerce'),
            'label_key'      => __('Bundle', 'pricecue-quantity-tiers-for-woocommerce'),
            'label_singular' => __('{quantity} item', 'pricecue-quantity-tiers-for-woocommerce'),
            'label_plural'   => __('{quantity} items', 'pricecue-quantity-tiers-for-woocommerce'),
            'storefront_formats' => [],
        ];

        $failed_submission = $this->get_failed_submission($post->ID);
        if (is_array($failed_submission)) {
            $rule = array_merge($rule, $failed_submission);
        }

        if (empty($rule['tiers'])) {
            $rule['tiers'] = [
                [
                    'threshold'    => 1,
                    'free_qty'     => 0,
                    'pricing_mode' => Pricing::MODE_UNIT_PRICE,
                    'value'        => '',
                    'title'        => __('Buy 1', 'pricecue-quantity-tiers-for-woocommerce'),
                    'badge'        => '',
                ],
            ];
        }
        ?>
        <div class="pcqt-admin-wrap">
            <p>
                <label>
                    <input type="checkbox" name="pcqt_enabled" value="yes" <?php checked(! empty($rule['enabled'])); ?>>
                    <strong><?php esc_html_e('Enable this pricing rule', 'pricecue-quantity-tiers-for-woocommerce'); ?></strong>
                </label>
            </p>

            <h3><?php esc_html_e('Products', 'pricecue-quantity-tiers-for-woocommerce'); ?></h3>
            <p class="description"><?php esc_html_e('Assign simple products or variable parent products, not both in one rule. Variable rules require Exact bundle price for each tier and Free Qty of 0. A product can belong to only one PriceCue rule.', 'pricecue-quantity-tiers-for-woocommerce'); ?></p>
            <select
                class="wc-product-search"
                multiple="multiple"
                style="width: 100%;"
                name="pcqt_product_ids[]"
                data-placeholder="<?php esc_attr_e('Search for products…', 'pricecue-quantity-tiers-for-woocommerce'); ?>"
                data-action="woocommerce_json_search_products"
            >
                <?php foreach ((array) $rule['product_ids'] as $product_id) : ?>
                    <?php $product = wc_get_product((int) $product_id); ?>
                    <?php if ($product) : ?>
                        <option value="<?php echo esc_attr((string) $product_id); ?>" selected="selected">
                            <?php echo esc_html(wp_strip_all_tags($product->get_formatted_name())); ?>
                        </option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select>

            <h3><?php esc_html_e('Quantity Tiers', 'pricecue-quantity-tiers-for-woocommerce'); ?></h3>
            <p class="description"><?php esc_html_e('Buy Qty is the paid quantity. Free Qty is for offer display only; include free units manually when shipping. Cart pricing still uses minimum quantity thresholds.', 'pricecue-quantity-tiers-for-woocommerce'); ?></p>
            <table class="widefat striped pcqt-tier-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Buy Qty', 'pricecue-quantity-tiers-for-woocommerce'); ?></th>
                        <th><?php esc_html_e('Free Qty', 'pricecue-quantity-tiers-for-woocommerce'); ?></th>
                        <th><?php esc_html_e('Pricing Mode', 'pricecue-quantity-tiers-for-woocommerce'); ?></th>
                        <th><?php esc_html_e('Value', 'pricecue-quantity-tiers-for-woocommerce'); ?></th>
                        <th><?php esc_html_e('Card Title', 'pricecue-quantity-tiers-for-woocommerce'); ?></th>
                        <th><?php esc_html_e('Badge', 'pricecue-quantity-tiers-for-woocommerce'); ?></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody data-pcqt-tier-rows>
                    <?php foreach ((array) $rule['tiers'] as $index => $tier) : ?>
                        <?php $this->render_tier_row((int) $index, (array) $tier); ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p><button type="button" class="button" data-pcqt-add-tier><?php esc_html_e('Add Tier', 'pricecue-quantity-tiers-for-woocommerce'); ?></button></p>

            <h3><?php esc_html_e('Storefront Display', 'pricecue-quantity-tiers-for-woocommerce'); ?></h3>
            <table class="form-table pcqt-display-table" role="presentation">
                <tr>
                    <th><label for="pcqt_heading"><?php esc_html_e('Selector headline', 'pricecue-quantity-tiers-for-woocommerce'); ?></label></th>
                    <td>
                        <input class="regular-text" id="pcqt_heading" name="pcqt_heading" type="text" value="<?php echo esc_attr((string) $rule['heading']); ?>">
                        <p class="description"><?php esc_html_e('Shown above the quantity tier cards. Example: Choose your quantity', 'pricecue-quantity-tiers-for-woocommerce'); ?></p>
                    </td>
                </tr>
                <?php foreach ($this->storefront_format_fields() as $key => $field) : ?>
                    <tr>
                        <th><label for="pcqt_format_<?php echo esc_attr($key); ?>"><?php echo esc_html($field['label']); ?></label></th>
                        <td>
                            <input class="regular-text" id="pcqt_format_<?php echo esc_attr($key); ?>" name="pcqt_storefront_formats[<?php echo esc_attr($key); ?>]" type="text" value="<?php echo esc_attr((string) ($rule['storefront_formats'][$key] ?? '')); ?>" placeholder="<?php echo esc_attr($field['default']); ?>">
                            <p class="description"><?php echo esc_html(sprintf(
                                /* translators: %s: required placeholder tokens, which must not be translated. */
                                __('Required tokens: %s', 'pricecue-quantity-tiers-for-woocommerce'),
                                implode(', ', Rule_Repository::STOREFRONT_FORMAT_TOKENS[$key])
                            )); ?></p>
                            <?php if (isset($field['optional_tokens'])) : ?>
                                <p class="description"><?php echo esc_html(sprintf(
                                    /* translators: %s: optional placeholder tokens. */
                                    __('Optional tokens: %s', 'pricecue-quantity-tiers-for-woocommerce'),
                                    $field['optional_tokens']
                                )); ?></p>
                            <?php endif; ?>
                            <p class="description"><?php echo esc_html(sprintf(
                                /* translators: %s: example of formatted storefront text. */
                                __('Example: %s', 'pricecue-quantity-tiers-for-woocommerce'),
                                $field['example']
                            )); ?></p>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr>
                    <th></th>
                    <td><p class="description"><?php esc_html_e('Customize these text formats in your preferred language. Keep the required tokens unchanged. Leave blank to use the defaults.', 'pricecue-quantity-tiers-for-woocommerce'); ?></p></td>
                </tr>
            </table>

            <h3><?php esc_html_e('Customer-facing Label', 'pricecue-quantity-tiers-for-woocommerce'); ?></h3>
            <table class="form-table pcqt-label-table" role="presentation">
                <tr>
                    <th><label for="pcqt_label_key"><?php esc_html_e('Metadata label', 'pricecue-quantity-tiers-for-woocommerce'); ?></label></th>
                    <td><input class="regular-text" id="pcqt_label_key" name="pcqt_label_key" type="text" value="<?php echo esc_attr((string) $rule['label_key']); ?>"></td>
                </tr>
                <tr>
                    <th><label for="pcqt_label_singular"><?php esc_html_e('Singular value', 'pricecue-quantity-tiers-for-woocommerce'); ?></label></th>
                    <td>
                        <input class="regular-text" id="pcqt_label_singular" name="pcqt_label_singular" type="text" value="<?php echo esc_attr((string) $rule['label_singular']); ?>">
                        <p class="description"><?php esc_html_e('Available token: {quantity}', 'pricecue-quantity-tiers-for-woocommerce'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="pcqt_label_plural"><?php esc_html_e('Plural value', 'pricecue-quantity-tiers-for-woocommerce'); ?></label></th>
                    <td>
                        <input class="regular-text" id="pcqt_label_plural" name="pcqt_label_plural" type="text" value="<?php echo esc_attr((string) $rule['label_plural']); ?>">
                        <p class="description"><?php esc_html_e('Available token: {quantity}', 'pricecue-quantity-tiers-for-woocommerce'); ?></p>
                    </td>
                </tr>
            </table>
        </div>

        <script type="text/html" id="tmpl-pcqt-tier-row">
            <?php $this->render_tier_row('__INDEX__', []); ?>
        </script>
        <?php
    }

    /**
     * @param int|string $index
     * @param array<string,mixed> $tier
     */
    private function render_tier_row($index, array $tier): void
    {
        $threshold = $tier['threshold'] ?? '';
        $free_qty  = $tier['free_qty'] ?? 0;
        $mode      = $tier['pricing_mode'] ?? Pricing::MODE_UNIT_PRICE;
        $value     = $tier['value'] ?? '';
        $title     = $tier['title'] ?? '';
        $badge     = $tier['badge'] ?? '';
        ?>
        <tr class="pcqt-tier-row">
            <td><input class="small-text" min="1" step="1" type="number" name="pcqt_tiers[<?php echo esc_attr((string) $index); ?>][threshold]" value="<?php echo esc_attr((string) $threshold); ?>" required></td>
            <td><input class="small-text" min="0" step="1" type="number" name="pcqt_tiers[<?php echo esc_attr((string) $index); ?>][free_qty]" value="<?php echo esc_attr((string) $free_qty); ?>"></td>
            <td>
                <select name="pcqt_tiers[<?php echo esc_attr((string) $index); ?>][pricing_mode]">
                    <option value="unit_price" <?php selected($mode, Pricing::MODE_UNIT_PRICE); ?>><?php esc_html_e('Exact unit price', 'pricecue-quantity-tiers-for-woocommerce'); ?></option>
                    <option value="percentage" <?php selected($mode, Pricing::MODE_PERCENTAGE); ?>><?php esc_html_e('Percentage off', 'pricecue-quantity-tiers-for-woocommerce'); ?></option>
                    <option value="fixed_discount" <?php selected($mode, Pricing::MODE_FIXED_DISCOUNT); ?>><?php esc_html_e('Fixed amount off / unit', 'pricecue-quantity-tiers-for-woocommerce'); ?></option>
                    <option value="exact_bundle" <?php selected($mode, Variable_Offers::MODE); ?>><?php esc_html_e('Exact bundle price (variable products)', 'pricecue-quantity-tiers-for-woocommerce'); ?></option>
                </select>
            </td>
            <td><input class="small-text" min="0" step="0.01" type="number" name="pcqt_tiers[<?php echo esc_attr((string) $index); ?>][value]" value="<?php echo esc_attr((string) $value); ?>" required></td>
            <td><input type="text" name="pcqt_tiers[<?php echo esc_attr((string) $index); ?>][title]" value="<?php echo esc_attr((string) $title); ?>" placeholder="<?php esc_attr_e('e.g. Buy 3', 'pricecue-quantity-tiers-for-woocommerce'); ?>"></td>
            <td><input type="text" name="pcqt_tiers[<?php echo esc_attr((string) $index); ?>][badge]" value="<?php echo esc_attr((string) $badge); ?>" placeholder="<?php esc_attr_e('Optional', 'pricecue-quantity-tiers-for-woocommerce'); ?>"></td>
            <td><button type="button" class="button-link-delete" data-pcqt-remove-tier><?php esc_html_e('Remove', 'pricecue-quantity-tiers-for-woocommerce'); ?></button></td>
        </tr>
        <?php
    }

    /** @return array<string,array<string,string>> */
    private function storefront_format_fields(): array
    {
        return [
            'single_unit_price' => [
                'label'   => __('Single unit price format', 'pricecue-quantity-tiers-for-woocommerce'),
                'default' => '{price} each',
                'example' => '$29.99 each',
            ],
            'unit_price' => [
                'label'   => __('Multiple units price format', 'pricecue-quantity-tiers-for-woocommerce'),
                'default' => '{total_qty} in total, {price} each',
                'example' => '3 in total, $19.99 each',
                'optional_tokens' => '{buy_qty}, {free_qty}',
            ],
            'variation_item' => [
                'label'   => __('Variation item label', 'pricecue-quantity-tiers-for-woocommerce'),
                'default' => 'Item {quantity}',
                'example' => 'Pair 2 (variable offers only)',
            ],
            'savings' => [
                'label'   => __('Savings format', 'pricecue-quantity-tiers-for-woocommerce'),
                'default' => 'Save {savings}',
                'example' => 'Save $9.60',
            ],
        ];
    }

    public function save_rule(int $post_id, \WP_Post $post, bool $update): void
    {
        unset($update);

        if ($this->updating_status) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (! isset($_POST['pcqt_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['pcqt_nonce'])), 'pcqt_save_rule')) {
            return;
        }

        if (! current_user_can('manage_woocommerce') || ! current_user_can('edit_post', $post_id)) {
            return;
        }

        if (Rule_Repository::POST_TYPE !== $post->post_type) {
            return;
        }

        $product_ids = isset($_POST['pcqt_product_ids']) && is_array($_POST['pcqt_product_ids'])
            ? array_values(array_unique(array_filter(array_map('absint', wp_unslash($_POST['pcqt_product_ids'])))))
            : [];

        $raw_tiers = isset($_POST['pcqt_tiers']) && is_array($_POST['pcqt_tiers'])
            ? map_deep(wp_unslash($_POST['pcqt_tiers']), 'sanitize_text_field')
            : [];

        $is_enabled = isset($_POST['pcqt_enabled']);
        $heading    = isset($_POST['pcqt_heading']) ? sanitize_text_field(wp_unslash($_POST['pcqt_heading'])) : '';
        $label_key  = isset($_POST['pcqt_label_key']) ? sanitize_text_field(wp_unslash($_POST['pcqt_label_key'])) : '';
        $singular   = isset($_POST['pcqt_label_singular']) ? sanitize_text_field(wp_unslash($_POST['pcqt_label_singular'])) : '';
        $plural     = isset($_POST['pcqt_label_plural']) ? sanitize_text_field(wp_unslash($_POST['pcqt_label_plural'])) : '';

        $formats = $this->rules->get_storefront_formats($post_id);
        $submitted_formats = isset($_POST['pcqt_storefront_formats']) && is_array($_POST['pcqt_storefront_formats'])
            ? wp_unslash($_POST['pcqt_storefront_formats']) : [];
        foreach (Rule_Repository::STOREFRONT_FORMAT_TOKENS as $key => $tokens) {
            if (isset($submitted_formats[$key]) && is_string($submitted_formats[$key])) {
                $formats[$key] = sanitize_text_field($submitted_formats[$key]);
            }
        }

        $validation = $this->validate_submission($post_id, $product_ids, $raw_tiers);
        if (! is_wp_error($validation)) {
            foreach ($this->storefront_format_fields() as $key => $field) {
                if ('' === $formats[$key]) {
                    continue;
                }
                foreach (Rule_Repository::STOREFRONT_FORMAT_TOKENS[$key] as $token) {
                    if (false === strpos($formats[$key], $token)) {
                        $validation = new \WP_Error('pcqt_missing_format_token', sprintf(
                            /* translators: 1: storefront format field name, 2: required placeholder token. */
                            __('%1$s must include %2$s.', 'pricecue-quantity-tiers-for-woocommerce'),
                            $field['label'],
                            $token
                        ));
                        break 2;
                    }
                }
            }
        }
        if (is_wp_error($validation)) {
            $this->validation_failed_this_request = true;
            $this->store_failed_submission($post_id, $is_enabled, $product_ids, $raw_tiers, $heading, $label_key, $singular, $plural, $formats);
            $this->set_notice(
                sprintf(
                    /* translators: %s: validation error */
                    __('Changes were not saved. %s', 'pricecue-quantity-tiers-for-woocommerce'),
                    $validation->get_error_message()
                ),
                'error'
            );
            $this->keep_invalid_new_rule_as_draft($post_id);
            return;
        }

        /** @var array<int,array<string,mixed>> $tiers */
        $tiers = $validation;

        $heading   = '' !== $heading ? $heading : __('Choose your quantity', 'pricecue-quantity-tiers-for-woocommerce');
        $label_key = '' !== $label_key ? $label_key : __('Bundle', 'pricecue-quantity-tiers-for-woocommerce');
        $singular  = '' !== $singular ? $singular : __('{quantity} item', 'pricecue-quantity-tiers-for-woocommerce');
        $plural    = '' !== $plural ? $plural : __('{quantity} items', 'pricecue-quantity-tiers-for-woocommerce');

        $old_product_ids = get_post_meta($post_id, Rule_Repository::META_PRODUCT_IDS, true);
        $old_product_ids = is_array($old_product_ids) ? array_values(array_unique(array_map('absint', $old_product_ids))) : [];

        $this->delete_failed_submission($post_id);

        update_post_meta($post_id, Rule_Repository::META_ENABLED, $is_enabled ? 'yes' : 'no');
        update_post_meta($post_id, Rule_Repository::META_PRODUCT_IDS, $product_ids);
        update_post_meta($post_id, Rule_Repository::META_TIERS, $tiers);
        update_post_meta($post_id, Rule_Repository::META_HEADING, $heading);
        update_post_meta($post_id, Rule_Repository::META_LABEL_KEY, $label_key);
        update_post_meta($post_id, Rule_Repository::META_LABEL_SINGULAR, $singular);
        update_post_meta($post_id, Rule_Repository::META_LABEL_PLURAL, $plural);
        if (array_filter($formats, static fn(string $value): bool => '' !== $value)) {
            update_post_meta($post_id, Rule_Repository::META_STOREFRONT_FORMATS, wp_slash($formats));
        } else {
            delete_post_meta($post_id, Rule_Repository::META_STOREFRONT_FORMATS);
        }

        foreach (array_diff($old_product_ids, $product_ids) as $removed_id) {
            $this->rules->clear_rule_id_for_product((int) $removed_id, $post_id);
        }

        foreach ($product_ids as $product_id) {
            $this->rules->set_rule_id_for_product((int) $product_id, $post_id);
        }
    }

    /**
     * @param int[] $product_ids
     * @param array<int|string,mixed> $raw_tiers
     * @return array<int,array<string,mixed>>|\WP_Error
     */
    private function validate_submission(int $post_id, array $product_ids, array $raw_tiers)
    {
        $assigned_product_prices = [];
        // The first exact-bundle tier selects the isolated variable-product path.
        $variable_rule = false;
        foreach ($raw_tiers as $row) {
            if (is_array($row) && Variable_Offers::MODE === ($row['pricing_mode'] ?? '')) {
                $variable_rule = true;
            }
        }

        foreach ($product_ids as $product_id) {
            $product = wc_get_product($product_id);
            if (! $product || ! $product->is_type($variable_rule ? 'variable' : 'simple')) {
                return new \WP_Error(
                    'pcqt_invalid_product',
                    sprintf(
                        /* translators: %d: product ID. */
                        __('Product ID %d does not match the rule type. Use only variable parents with Exact bundle price, or only simple products with existing pricing modes.', 'pricecue-quantity-tiers-for-woocommerce'),
                        $product_id
                    )
                );
            }

            $owner = $this->rules->get_rule_id_for_product($product_id);
            if ($owner > 0 && $owner !== $post_id && Rule_Repository::POST_TYPE === get_post_type($owner)) {
                return new \WP_Error(
                    'pcqt_product_conflict',
                    sprintf(
                        /* translators: 1: product name, 2: rule ID. */
                        __('Product "%1$s" is already assigned to PriceCue rule #%2$d. Remove it from that rule first.', 'pricecue-quantity-tiers-for-woocommerce'),
                        $product->get_name(),
                        $owner
                    )
                );
            }

            if ($variable_rule && null === Variable_Offers::inspect($product)) {
                return new \WP_Error('pcqt_variable_ineligible', __('Variable products must have fully specified, purchasable variations with the same active price and tax settings.', 'pricecue-quantity-tiers-for-woocommerce'));
            }
            $base_price = $this->rules->get_base_price($product_id);
            if (null !== $base_price && $base_price > 0) {
                $assigned_product_prices[] = [
                    'id'    => $product_id,
                    'name'  => $product->get_name(),
                    'price' => $base_price,
                ];
            }
        }

        if (empty($raw_tiers)) {
            return new \WP_Error('pcqt_no_tiers', __('Add at least one quantity tier.', 'pricecue-quantity-tiers-for-woocommerce'));
        }

        $allowed_modes = $variable_rule ? [Variable_Offers::MODE] : [Pricing::MODE_UNIT_PRICE, Pricing::MODE_PERCENTAGE, Pricing::MODE_FIXED_DISCOUNT];
        $tiers         = [];
        $thresholds    = [];

        foreach ($raw_tiers as $row) {
            if (! is_array($row)) {
                continue;
            }

            $raw_threshold = isset($row['threshold']) ? trim((string) $row['threshold']) : '';
            $mode          = sanitize_key((string) ($row['pricing_mode'] ?? ''));
            $raw_value     = isset($row['value']) ? (string) $row['value'] : '';

            if ('' === $raw_threshold || ! preg_match('/^[0-9]+$/', $raw_threshold)) {
                return new \WP_Error('pcqt_invalid_threshold', __('Every quantity threshold must be a positive whole number.', 'pricecue-quantity-tiers-for-woocommerce'));
            }

            $threshold = (int) $raw_threshold;
            if ($threshold < 1) {
                return new \WP_Error('pcqt_invalid_threshold', __('Every quantity threshold must be a positive whole number.', 'pricecue-quantity-tiers-for-woocommerce'));
            }
            $raw_free = $row['free_qty'] ?? '';
            $raw_free = is_scalar($raw_free) ? trim((string) $raw_free) : null;
            if ('' === $raw_free) {
                $raw_free = '0';
            }
            $normalized_free = is_string($raw_free) ? ltrim($raw_free, '0') : '';
            $free_qty = filter_var('' === $normalized_free ? '0' : $normalized_free, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 0, 'max_range' => PHP_INT_MAX - $threshold],
            ]);
            if (! is_string($raw_free) || ! preg_match('/^[0-9]+$/D', $raw_free) || false === $free_qty) {
                return new \WP_Error('pcqt_invalid_free_qty', __('Free Qty must be a non-negative whole number.', 'pricecue-quantity-tiers-for-woocommerce'));
            }
            if (isset($thresholds[$threshold])) {
                return new \WP_Error(
                    'pcqt_duplicate_threshold',
                    sprintf(
                        /* translators: %d: quantity threshold. */
                        __('Quantity threshold %d is duplicated. Each threshold must be unique.', 'pricecue-quantity-tiers-for-woocommerce'),
                        $threshold
                    )
                );
            }
            if (! in_array($mode, $allowed_modes, true)) {
                return new \WP_Error('pcqt_invalid_mode', __('A quantity tier contains an invalid pricing mode.', 'pricecue-quantity-tiers-for-woocommerce'));
            }
            if ('' === $raw_value || ! is_numeric($raw_value)) {
                return new \WP_Error(
                    'pcqt_invalid_value',
                    sprintf(
                        /* translators: %d: quantity threshold. */
                        __('Quantity threshold %d needs a valid numeric pricing value.', 'pricecue-quantity-tiers-for-woocommerce'),
                        $threshold
                    )
                );
            }

            $value = (float) $raw_value;
            if ($variable_rule && ($threshold > 3 || 0 !== $free_qty || ! is_finite($value) || $value <= 0 || round($value, wc_get_price_decimals()) != $value || Variable_Offers::minor($value) < 1)) {
                return new \WP_Error('pcqt_bundle_invalid', __('Variable offers require quantities 1–3, Free Qty of 0 and a positive bundle price in the store currency precision.', 'pricecue-quantity-tiers-for-woocommerce'));
            }
            if ($value < 0) {
                return new \WP_Error('pcqt_negative_value', __('Pricing values cannot be negative.', 'pricecue-quantity-tiers-for-woocommerce'));
            }
            if (Pricing::MODE_UNIT_PRICE === $mode && $value <= 0) {
                return new \WP_Error(
                    'pcqt_unit_price_range',
                    sprintf(
                        /* translators: %d: quantity threshold. */
                        __('Exact unit price for quantity threshold %d must be greater than 0.', 'pricecue-quantity-tiers-for-woocommerce'),
                        $threshold
                    )
                );
            }
            if (Pricing::MODE_PERCENTAGE === $mode && $value >= 100) {
                return new \WP_Error('pcqt_percentage_range', __('Percentage discounts must be at least 0 and less than 100.', 'pricecue-quantity-tiers-for-woocommerce'));
            }
            if (Pricing::MODE_FIXED_DISCOUNT === $mode && $value > 0 && ! empty($assigned_product_prices)) {
                foreach ($assigned_product_prices as $assigned_product_price) {
                    if ($value >= (float) $assigned_product_price['price']) {
                        return new \WP_Error(
                            'pcqt_fixed_discount_range',
                            sprintf(
                                /* translators: 1: quantity threshold, 2: product name */
                                __('Fixed amount off for quantity threshold %1$d must be less than the current WooCommerce price for "%2$s".', 'pricecue-quantity-tiers-for-woocommerce'),
                                $threshold,
                                (string) $assigned_product_price['name']
                            )
                        );
                    }
                }
            }

            $thresholds[$threshold] = true;
            $tiers[]                = [
                'threshold'    => $threshold,
                'free_qty'     => $free_qty,
                'pricing_mode' => $mode,
                'value'        => wc_format_decimal($value),
                'title'        => sanitize_text_field((string) ($row['title'] ?? '')),
                'badge'        => sanitize_text_field((string) ($row['badge'] ?? '')),
            ];
        }

        if (! isset($thresholds[1])) {
            return new \WP_Error('pcqt_missing_one', __('The first PriceCue threshold must be quantity 1.', 'pricecue-quantity-tiers-for-woocommerce'));
        }

        usort($tiers, static fn(array $a, array $b): int => ((int) $a['threshold']) <=> ((int) $b['threshold']));

        if ($variable_rule && ! Variable_Offers::valid_tiers($tiers)) {
            return new \WP_Error('pcqt_bundle_tiers', __('Variable tiers must start at 1, use consecutive quantities up to 3, have a price of at least one currency unit of smallest precision per item, and have non-decreasing totals and non-increasing average prices.', 'pricecue-quantity-tiers-for-woocommerce'));
        }
        return $tiers;
    }

    /**
     * Preserve a rejected submission so the merchant can correct it without re-entering the form.
     * Nothing here is used by storefront pricing until a later successful save.
     *
     * @param int[] $product_ids
     * @param array<int|string,mixed> $raw_tiers
     */
    private function store_failed_submission(
        int $post_id,
        bool $is_enabled,
        array $product_ids,
        array $raw_tiers,
        string $heading,
        string $label_key,
        string $singular,
        string $plural,
        array $formats
    ): void
    {
        $user_id = get_current_user_id();
        if ($user_id < 1 || $post_id < 1) {
            return;
        }

        $tiers = [];
        foreach ($raw_tiers as $row) {
            if (! is_array($row)) {
                continue;
            }

            $tiers[] = [
                'threshold'    => isset($row['threshold']) ? sanitize_text_field((string) $row['threshold']) : '',
                'free_qty'     => isset($row['free_qty']) && is_scalar($row['free_qty']) ? sanitize_text_field((string) $row['free_qty']) : '',
                'pricing_mode' => sanitize_key((string) ($row['pricing_mode'] ?? Pricing::MODE_UNIT_PRICE)),
                'value'        => isset($row['value']) ? sanitize_text_field((string) $row['value']) : '',
                'title'        => sanitize_text_field((string) ($row['title'] ?? '')),
                'badge'        => sanitize_text_field((string) ($row['badge'] ?? '')),
            ];
        }

        $payload = [
            'enabled'        => $is_enabled,
            'product_ids'    => $product_ids,
            'tiers'          => $tiers,
            'heading'        => $heading,
            'label_key'      => $label_key,
            'label_singular' => $singular,
            'label_plural'   => $plural,
            'storefront_formats' => $formats,
        ];

        set_transient($this->failed_submission_key($user_id, $post_id), $payload, 15 * MINUTE_IN_SECONDS);
    }

    /** @return array<string,mixed>|null */
    private function get_failed_submission(int $post_id): ?array
    {
        $user_id = get_current_user_id();
        if ($user_id < 1 || $post_id < 1) {
            return null;
        }

        $value = get_transient($this->failed_submission_key($user_id, $post_id));
        return is_array($value) ? $value : null;
    }

    private function delete_failed_submission(int $post_id): void
    {
        $user_id = get_current_user_id();
        if ($user_id < 1 || $post_id < 1) {
            return;
        }

        delete_transient($this->failed_submission_key($user_id, $post_id));
    }

    private function failed_submission_key(int $user_id, int $post_id): string
    {
        return 'pcqt_failed_submission_' . $user_id . '_' . $post_id;
    }

    /**
     * A brand-new invalid rule should not remain published merely because WordPress saved
     * the post shell before PriceCue validated its configuration. Existing configured
     * rules keep their current status and continue serving their previously saved data.
     */
    private function keep_invalid_new_rule_as_draft(int $post_id): void
    {
        $saved_tiers = get_post_meta($post_id, Rule_Repository::META_TIERS, true);
        if (is_array($saved_tiers) && ! empty($saved_tiers)) {
            return;
        }

        if ('publish' !== get_post_status($post_id)) {
            return;
        }

        $this->updating_status = true;
        wp_update_post([
            'ID'          => $post_id,
            'post_status' => 'draft',
        ]);
        $this->updating_status = false;
    }

    /**
     * Remove WordPress's success message when PriceCue rejected the submitted rule data.
     */
    public function filter_redirect_after_failed_save(string $location, int $post_id): string
    {
        unset($post_id);

        if (! $this->validation_failed_this_request) {
            return $location;
        }

        return remove_query_arg(['message', 'saved'], $location);
    }

    private function set_notice(string $message, string $type): void
    {
        $user_id = get_current_user_id();
        if ($user_id < 1) {
            return;
        }

        set_transient(
            'pcqt_admin_notice_' . $user_id,
            [
                'message' => $message,
                'type'    => $type,
            ],
            60
        );
    }

    public function show_admin_notice(): void
    {
        $screen = get_current_screen();
        if (! $screen || Rule_Repository::POST_TYPE !== $screen->post_type) {
            return;
        }

        $user_id = get_current_user_id();
        if ($user_id < 1) {
            return;
        }

        $key    = 'pcqt_admin_notice_' . $user_id;
        $notice = get_transient($key);
        if (! is_array($notice) || empty($notice['message'])) {
            return;
        }

        delete_transient($key);
        $class = 'error' === ($notice['type'] ?? '') ? 'notice notice-error' : 'notice notice-success';
        echo '<div class="' . esc_attr($class) . '"><p>' . esc_html((string) $notice['message']) . '</p></div>';
    }

    public function handle_trashed_rule(int $post_id): void
    {
        if (Rule_Repository::POST_TYPE !== get_post_type($post_id)) {
            return;
        }
        $this->detach_products($post_id);
    }

    public function handle_deleted_rule(int $post_id, \WP_Post $post): void
    {
        if (Rule_Repository::POST_TYPE !== $post->post_type) {
            return;
        }
        $this->detach_products($post_id);
    }

    public function handle_untrashed_rule(int $post_id): void
    {
        if (Rule_Repository::POST_TYPE !== get_post_type($post_id)) {
            return;
        }

        $product_ids = get_post_meta($post_id, Rule_Repository::META_PRODUCT_IDS, true);
        if (! is_array($product_ids)) {
            return;
        }

        foreach (array_map('absint', $product_ids) as $product_id) {
            $owner = $this->rules->get_rule_id_for_product($product_id);
            if (0 === $owner || $owner === $post_id) {
                $this->rules->set_rule_id_for_product($product_id, $post_id);
            }
        }
    }

    private function detach_products(int $post_id): void
    {
        $product_ids = get_post_meta($post_id, Rule_Repository::META_PRODUCT_IDS, true);
        if (! is_array($product_ids)) {
            return;
        }

        foreach (array_map('absint', $product_ids) as $product_id) {
            $this->rules->clear_rule_id_for_product($product_id, $post_id);
        }
    }

    /**
     * Limit PriceCue rule statuses in WordPress Quick Edit and Bulk Edit.
     *
     * WordPress 6.9+ exposes quick_edit_statuses for this purpose. The admin
     * script applies the same restriction as a compatibility fallback on
     * earlier supported WordPress versions.
     *
     * @param array<string,string> $statuses
     * @return array<string,string>
     */
    public function filter_quick_edit_statuses(array $statuses, string $post_type, bool $bulk, bool $can_publish): array
    {
        if (Rule_Repository::POST_TYPE !== $post_type) {
            return $statuses;
        }

        $normalized = [];

        if ($bulk && isset($statuses['-1'])) {
            $normalized['-1'] = $statuses['-1'];
        }

        // Always keep Published available for PriceCue rules. Some WordPress
        // Quick Edit contexts can pass $can_publish as false for a custom post type
        // even when the current user can manage WooCommerce and the rule is already
        // published. PriceCue supports Published, Pending Review, and Draft only.
        $normalized['publish'] = $statuses['publish'] ?? __('Published', 'pricecue-quantity-tiers-for-woocommerce');

        $normalized['pending'] = $statuses['pending'] ?? __('Pending Review', 'pricecue-quantity-tiers-for-woocommerce');
        $normalized['draft']   = $statuses['draft'] ?? __('Draft', 'pricecue-quantity-tiers-for-woocommerce');

        return $normalized;
    }

    /**
     * @param array<string,string> $columns
     * @return array<string,string>
     */
    public function columns(array $columns): array
    {
        $columns['pcqt_products'] = __('Products', 'pricecue-quantity-tiers-for-woocommerce');
        $columns['pcqt_status']   = __('PriceCue Status', 'pricecue-quantity-tiers-for-woocommerce');
        return $columns;
    }

    public function column_content(string $column, int $post_id): void
    {
        if ('pcqt_products' === $column) {
            $ids = get_post_meta($post_id, Rule_Repository::META_PRODUCT_IDS, true);
            echo esc_html(is_array($ids) ? (string) count($ids) : '0');
        }

        if ('pcqt_status' === $column) {
            $enabled = 'yes' === get_post_meta($post_id, Rule_Repository::META_ENABLED, true);
            echo esc_html($enabled ? __('Enabled', 'pricecue-quantity-tiers-for-woocommerce') : __('Disabled', 'pricecue-quantity-tiers-for-woocommerce'));
        }
    }
}

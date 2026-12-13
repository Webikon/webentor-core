<?php

namespace Webentor\Core;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Register all frontend blocks assets from theme and core.
 * Needs to be run before register_block_type_from_metadata
 * @param null|mixed $block_json_files
 * @param null|mixed $manifest
 */
function register_frontend_blocks_assets($block_json_files = null, $manifest = null)
{
    if (!$block_json_files) {
        return;
    }

    $manifest_path = $manifest === 'webentor-core' ? WEBENTOR_CORE_MANIFEST_PATH : get_template_directory() . '/public/build/manifest.json';
    $public_path = $manifest === 'webentor-core' ? WEBENTOR_CORE_PUBLIC_PATH : get_template_directory() . '/public/build';

    // Auto register all blocks that were found.
    foreach ($block_json_files as $filename) {
        $block_folder = dirname($filename);

        // Get from folder path, slug would be the string after last occurence of "/"
        $block_slug = substr($block_folder, strrpos($block_folder, "/") + 1);

        // Handle Vite assets
        if (file_exists($manifest_path)) {
            $build_manifest = File::json($manifest_path) ?? [];
            $block_js = str_ends_with($filename, 'script.ts') || str_ends_with($filename, 'script.tsx') ? [$filename] : [];
            $block_css = str_ends_with($filename, 'style.css') ? [$filename] : [];

            foreach ($build_manifest as $manifest_src => $manifest_item) {
                if (!empty($block_js[0]) && strpos($block_js[0], $manifest_src) !== false) {
                    $assets = \Kucrut\Vite\register_asset(
                        $public_path,
                        "resources/blocks/{$block_slug}/script.ts",
                        [
                            'handle' => "{$block_slug}/js/frontend",
                            // Block view scripts commonly use `__()` from @wordpress/i18n (directly
                            // or via core helpers like _slider), which the build externalizes to the
                            // `wp.i18n` global. Declare wp-i18n so WordPress loads it before the
                            // block script on the frontend — otherwise `wp` is undefined at module
                            // eval. Mirrors the core slider component (see setup-core.php).
                            'dependencies' => ['wp-i18n'],
                        ]
                    );
                }

                if (!empty($block_css[0]) && strpos($block_css[0], $manifest_src) !== false) {
                    $assets = \Kucrut\Vite\register_asset(
                        $public_path,
                        "resources/blocks/{$block_slug}/style.css",
                        [
                            'handle' => "{$block_slug}/css/frontend",
                            'css-only' => true,
                        ]
                    );
                }
            }
        }
    }
}

/**
 * Add frontend block scripts handles to block metadata.
 *
 * @param array $metadata
 */
add_filter('block_type_metadata', function ($metadata) {
    if (strpos($metadata['name'], 'webentor/') !== false) {
        $block_slug = substr($metadata['name'], strrpos($metadata['name'], "/") + 1);

        // Check if scripts are registered in WP
        // Add metadata for FE block script
        if ($block_slug && wp_script_is("{$block_slug}/js/frontend", 'registered')) {
            $metadata['script'] = "{$block_slug}/js/frontend";
        }
        // Add metadata for block style
        if ($block_slug && wp_style_is("{$block_slug}/css/frontend", 'registered')) {
            $metadata['style'] = "{$block_slug}/css/frontend";
        }
    }

    return $metadata;
});

/**
 *  Register Native blocks
 */
add_action('init', function () {
    // Register all theme blocks assets
    $theme_block_assets_files = glob(get_template_directory() . '/resources/blocks/**/{script.ts,script.tsx,style.css}', GLOB_BRACE);
    if (!empty($theme_block_assets_files)) {
        register_frontend_blocks_assets($theme_block_assets_files, 'theme');
    }

    // Register all theme blocks that were found
    $theme_block_json_files = glob(get_template_directory() . '/resources/blocks/**/block.json');
    if (!empty($theme_block_json_files)) {
        foreach ($theme_block_json_files as $filename) {
            register_block_from_filename($filename);
        }
    }

    // Register all core blocks assets
    $core_block_assets_files = glob(WEBENTOR_CORE_RESOURCES_PATH . '/blocks/**/{script.ts,script.tsx,style.css}', GLOB_BRACE);
    if (!empty($core_block_assets_files)) {
        register_frontend_blocks_assets($core_block_assets_files, 'webentor-core');
    }

    // Register all core blocks that were found
    $core_block_json_files = glob(WEBENTOR_CORE_RESOURCES_PATH . '/blocks/**/block.json');
    if (!empty($core_block_json_files)) {
        foreach ($core_block_json_files as $filename) {
            register_block_from_filename($filename);
        }
    }
});

/**
 * Register block from filename, we need to modify render_callback and register scripts before actually registering block.
 *
 * @param  string $filename
 * @return void
 */
function register_block_from_filename($filename)
{
    $block_folder = dirname($filename);
    $block_options = [];

    // Get from folder path, slug would be the string after last occurence of "/"
    $block_slug = substr($block_folder, strrpos($block_folder, "/") + 1);

    // Let's have ability to skip block registration
    if (!apply_filters('webentor/register_block', true, $block_slug)) {
        return;
    }

    // Skip if block is already registerd, this is needed for child theme blocks override
    $registry = \WP_Block_Type_Registry::get_instance();

    if ($registry->get_registered("webentor/{$block_slug}")) {
        return;
    }

    // Only add the render callback if the block has a file called markdown.php in it's directory
    $block_options['render_callback'] = function ($attributes, $content, $block) {
        $parent_ref = $block->parsed_block['webentorParentRef'] ?? null;
        $parent_block = $parent_ref ? block_parent_handoff($parent_ref) : null;

        // Pass $attributes through rather than re-reading $block->attributes: this is
        // the argument WP guarantees carries resolved Block Bindings values
        // (Pattern Overrides, post meta, …) for dynamic blocks.
        // WP has already rendered the inner blocks into $content, so reuse it instead of rendering them again.
        // shortcut: a root block rendered via `new WP_Block()->render()` skips render_block_data, so its
        // saved whitespace stays in $content; add a guard if a consumer starts doing that.
        return render_block_blade($block, $parent_block, $attributes, $content);
    };
    // Marks the blocks handled by the render_block_data filter below.
    $block_options['webentor_blade'] = true;

    $registered_block = register_block_type_from_metadata($block_folder, $block_options);

    // Blocks that render their inner blocks themselves (query loops, once per post) opt out of WP's own pass.
    if ($registered_block && !empty($registered_block->supports['webentor']['skipInnerBlocks'])) {
        $registered_block->skip_inner_blocks = true;
    }

    // Add all custom blocks to allowed block types
    add_filter(
        'allowed_block_types_all',
        function ($block_list, $block_editor_context) use ($block_slug, $registered_block) {
            $should_add = false;

            // Check postType support and only register for defined post types
            if (isset($registered_block->supports['webentor']['postType']) && isset($block_editor_context->post->post_type) && in_array($block_editor_context->post->post_type, $registered_block->supports['webentor']['postType'])) {
                $should_add = true;
            } elseif (empty($registered_block->supports['webentor']['postType'])) {
                $should_add = true;
            }

            if ($should_add) {
                return is_array($block_list) ? array_merge($block_list, ["webentor/{$block_slug}"]) : ["webentor/{$block_slug}"];
            }

            return $block_list;
        },
        10,
        2
    );
}

/**
 * Prepare Blade blocks for WP's single render pass, where inner blocks render before the parent's callback.
 *
 * @param  array          $parsed_block
 * @param  array          $source_block
 * @param  \WP_Block|null $parent_block
 * @return array
 */
add_filter('render_block_data', function ($parsed_block, $source_block, $parent_block = null) {
    $block_type = \WP_Block_Type_Registry::get_instance()->get_registered($parsed_block['blockName'] ?? '');
    if (!$block_type || empty($block_type->webentor_blade)) {
        return $parsed_block;
    }

    // Blank the static chunks between children (whitespace, saved markup) so $content is children only,
    // as innerBlocksContent always was. Null slots stay, so children keep their order.
    if (!empty($parsed_block['innerContent'])) {
        $parsed_block['innerContent'] = array_map(fn($chunk) => is_string($chunk) ? '' : $chunk, $parsed_block['innerContent']);
    }

    // Only a scalar ref goes into the parsed block: it reaches other filters and may be serialized.
    if ($parent_block instanceof \WP_Block) {
        $parsed_block['webentorParentRef'] = block_parent_handoff($parent_block);
    }

    return $parsed_block;
}, PHP_INT_MAX, 3);

/**
 * Hand a parent block from render_block_data over to its child's render callback.
 * Pass the parent to store it and get a ref back; pass the ref to take the parent out.
 *
 * @param  \WP_Block|int $parent_or_ref
 * @return \WP_Block|int|null
 */
function block_parent_handoff($parent_or_ref)
{
    static $parents = [];
    static $last_ref = 0;

    if ($parent_or_ref instanceof \WP_Block) {
        $parents[++$last_ref] = $parent_or_ref;

        return $last_ref;
    }

    $parent_block = $parents[$parent_or_ref] ?? null;
    unset($parents[$parent_or_ref]);

    return $parent_block;
}

/**
 * Render blade view from block object.
 *
 * Inner blocks come from WP's render pass ($inner_blocks_html). Direct callers that pass none get
 * them rendered here recursively, as before.
 *
 * @param  \WP_Block    $block
 * @param  \WP_Block    $parent_block
 * @param  array|null   $attributes        Resolved attributes, defaults to the block's own.
 * @param  string|null  $inner_blocks_html Already rendered inner blocks.
 * @return string
 */
function render_block_blade($block, $parent_block = null, $attributes = null, $inner_blocks_html = null)
{
    // We don't need to render blocks in admin or while saving, this will dramatically improve Gutenberg loading time
    if (is_admin() || wp_doing_ajax() || (!empty($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && defined('REST_REQUEST'))) {
        return;
    }

    if (apply_filters('webentor/skip_render_block_blade', false, $block)) {
        return;
    }

    // Handle inner blocks by recursively iterating through them and rendering them.
    // skipInnerBlocks blocks (query loops) render their children per post themselves.
    if ($inner_blocks_html === null && !empty($block->inner_blocks) && empty($block->block_type->skip_inner_blocks)) {
        foreach ($block->inner_blocks as $inner_block) {
            if (!empty($inner_block->inner_blocks)) {
                $inner_blocks_html .= render_block_blade($inner_block, $block);
            } else {
                $inner_blocks_html .= render_inner_block_blade($inner_block, $block);
            }
        }
    }
    $inner_blocks_html ??= '';

    $attributes = $attributes ?? $block->attributes;

    // Create ID HTML attribute from anchor value
    $anchor = '';
    if (!empty($attributes['anchor'])) {
        $anchor = 'id="' . esc_attr($attributes['anchor']) . '" ';
    }

    $block_name = $block->parsed_block['blockName']; // in format "namespace/block-name"
    $block_slug = substr($block_name, strrpos($block_name, "/") + 1); // get only "block-name"

    // Single call to avoid duplicate attribute iteration
    $block_classes_result = prepareBlockClassesFromSettings($attributes, $block, $parent_block);
    $classes = $block_classes_result['classes'];
    $classes_by_property = $block_classes_result['classes_by_property'];
    $all_classes_by_property = $block_classes_result['all_classes_by_property'];
    $bg_classes = prepareBgBlockClassesFromSettings($attributes);

    $additional_data = [];

    // Set additional data for specific blocks
    if ($block_slug == 'e-tabs' && $block) {
        $additional_data['tabs_nav'] = get_tabs_nav_data($block);
    }

    // Let's have ability to modify classes and additional data for specific blocks
    $classes_by_property = apply_filters('webentor/block_classes_by_property', $classes_by_property, $block);
    $classes = apply_filters('webentor/block_classes', $classes, $block, $classes_by_property, $all_classes_by_property);
    $bg_classes = apply_filters('webentor/block_bg_classes', $bg_classes, $block);
    $custom_classes = apply_filters('webentor/block_custom_classes', [], $block, $classes_by_property, $all_classes_by_property);
    $additional_data = apply_filters('webentor/block_additional_data', $additional_data, $block);

    // Backward compatibility for old view.php config, where we defined path also for whole /resources folder
    $view_path = "{$block_slug}/view";
    if (!\Roots\view()->exists($view_path)) {
        $view_path = "blocks/{$block_slug}/view";
    }

    // Get the blade view and pass all necessary data
    // check if file exists
    if (\Roots\view()->exists($view_path)) {
        $block_content = \Roots\view($view_path, [
            'attributes' => $attributes,
            'innerBlocksContent' => $inner_blocks_html,
            'anchor' => $anchor,
            'block_classes' => $classes,
            'block_classes_by_property' => $classes_by_property,
            'bg_classes' => $bg_classes,
            'custom_classes' => $custom_classes,
            'block' => $block,
            'additional_data' => $additional_data,
        ]);

        /**
         * Filters the content of a single block.
         *
         * @since 5.0.0
         * @since 5.9.0 The `$instance` parameter was added.
         *
         * @param string   $block_content The block content.
         * @param array    $block         The full block, including name and attributes.
         * @param WP_Block $instance      The block instance.
         */
        $block_content = apply_custom_colors_to_block($block_content, $block, $block->attributes);

        $block_content = apply_filters('render_blade_block', $block_content, $block->parsed_block, $block);

        /**
         * Filters the content of a single block.
         *
         * The dynamic portion of the hook name, `$name`, refers to
         * the block name, e.g. "core/paragraph".
         *
         * @since 5.7.0
         * @since 5.9.0 The `$instance` parameter was added.
         *
         * @param string   $block_content The block content.
         * @param array    $block         The full block, including name and attributes.
         * @param WP_Block $instance      The block instance.
         */
        $block_content = apply_filters("render_blade_block_{$block->name}", $block_content, $block->parsed_block, $block);

        return $block_content;
    } else {
        return $block->render();
    }
}

/**
 * Render blade view from block object for children.
 *
 * @param  \WP_Block $block
 * @param  \WP_Block $parent_block
 * @return string
 */
function render_inner_block_blade($block, $parent_block = null)
{
    $is_custom = strpos($block->parsed_block['blockName'], 'webentor/') !== false;

    // Create ID HTML attribute from anchor value
    $anchor = '';
    if (!empty($block->parsed_block['anchor']) || !empty($block->parsed_block['attrs']['anchor'])) {
        $anchor = 'id="' . esc_attr($block->parsed_block['anchor'] ?? $block->parsed_block['attrs']['anchor']) . '" ';
    }

    $block_name = $block->parsed_block['blockName']; // in format "namespace/block-name"
    $block_slug = substr($block_name, strrpos($block_name, "/") + 1); // get only "block-name"

    // Single call to avoid duplicate attribute iteration
    $block_classes_result = prepareBlockClassesFromSettings($block->attributes, $block, $parent_block);
    $classes = $block_classes_result['classes'];
    $classes_by_property = $block_classes_result['classes_by_property'];
    $all_classes_by_property = $block_classes_result['all_classes_by_property'];
    $bg_classes = prepareBgBlockClassesFromSettings($block->attributes);

    // Let's have ability to modify classes and additional data for specific blocks
    $classes_by_property = apply_filters('webentor/block_classes_by_property', $classes_by_property, $block);
    $classes = apply_filters('webentor/block_classes', $classes, $block, $classes_by_property, $all_classes_by_property);
    $bg_classes = apply_filters('webentor/block_bg_classes', $bg_classes, $block);
    $custom_classes = apply_filters('webentor/block_custom_classes', [], $block, $classes_by_property, $all_classes_by_property);
    $additional_data = apply_filters('webentor/block_additional_data', [], $block);

    // Backward compatibility for old view.php config, where we defined path also for whole /resources folder
    $view_path = "{$block_slug}/view";
    if (!\Roots\view()->exists($view_path)) {
        $view_path = "blocks/{$block_slug}/view";
    }

    if ($is_custom && \Roots\view()->exists($view_path)) {
        $block_content = \Roots\view($view_path, [
            'attributes' => $block->attributes,
            'anchor' => $anchor,
            'block_classes' => $classes,
            'block_classes_by_property' => $classes_by_property,
            'bg_classes' => $bg_classes,
            'custom_classes' => $custom_classes,
            'block' => $block,
            'additional_data' => $additional_data,
        ]);

        /**
         * Filters the content of a single block.
         *
         * @since 5.0.0
         * @since 5.9.0 The `$instance` parameter was added.
         *
         * @param string   $block_content The block content.
         * @param array    $block         The full block, including name and attributes.
         * @param WP_Block $instance      The block instance.
         */
        $block_content = apply_custom_colors_to_block($block_content, $block, $block->attributes);

        $block_content = apply_filters('render_blade_block', $block_content, $block->parsed_block, $block);

        /**
         * Filters the content of a single block.
         *
         * The dynamic portion of the hook name, `$name`, refers to
         * the block name, e.g. "core/paragraph".
         *
         * @since 5.7.0
         * @since 5.9.0 The `$instance` parameter was added.
         *
         * @param string   $block_content The block content.
         * @param array    $block         The full block, including name and attributes.
         * @param WP_Block $instance      The block instance.
         */
        $block_content = apply_filters("render_blade_block_{$block->name}", $block_content, $block->parsed_block, $block);

        return $block_content;
    } else {
        return $block->render();
    }
}

/**
 * Apply custom (non-palette) colors from `style.color` as inline style on the block's outer element.
 * Blade views only print slug-based color classes, so without this custom hex picks are dropped on the frontend.
 *
 * @param  mixed     $block_content
 * @param  \WP_Block $block
 * @param  array     $attributes
 * @return mixed
 */
function apply_custom_colors_to_block($block_content, $block, $attributes)
{
    if (empty($attributes['style']['color']) || !$block->block_type) {
        return $block_content;
    }

    // Core's color support: respects supports.color (incl. per-key + skipSerialization) and sanitizes.
    // Preset slugs come back as classes only (which our views already print), so `style` is custom values only.
    $css = wp_apply_colors_support($block->block_type, $attributes)['style'] ?? '';
    if ($css === '') {
        return $block_content;
    }

    // Blade returns a View object; render it so the tag processor can edit it
    $processor = new \WP_HTML_Tag_Processor((string) $block_content);
    if (!$processor->next_tag()) {
        return $block_content;
    }

    $existing = trim((string) $processor->get_attribute('style'));
    if ($existing !== '' && !str_ends_with($existing, ';')) {
        $existing .= ';';
    }
    $processor->set_attribute('style', $existing . $css);

    return $processor->get_updated_html();
}

/**
 * Build Tabs navigation based on child blocks titles.
 *
 * @param \WP_Block $block
 *
 * @return array
 */
function get_tabs_nav_data(\WP_Block $block)
{
    $tabs_nav = [];

    if (!isset($block->inner_blocks) || empty($block->inner_blocks)) {
        return $tabs_nav;
    }

    $hidden_panels = hidden_tab_panels();

    foreach ($block->inner_blocks as $child_block) {
        $attributes = $child_block->attributes;

        if (isset($hidden_panels[$child_block])) {
            continue;
        }

        if (isset($attributes['title']) && !empty($attributes['title'])) {
            $tabs_nav[] = [
                'title' => $attributes['title'],
                'id' => Str::slug($attributes['title']),
            ];
        }
    }

    return $tabs_nav;
}

/**
 * Tab panels that a render_block filter emptied ("Hide block", Block Visibility, …).
 * WP renders the panels before e-tabs builds its nav, and since 0.16 those filters reach
 * nested blocks, so the nav must skip what they removed or a hidden first tab opens blank.
 *
 * @return \WeakMap<\WP_Block, true>
 */
function hidden_tab_panels(): \WeakMap
{
    static $hidden = null;

    return $hidden ??= new \WeakMap();
}

function mark_tab_panel(\WP_Block $panel, $output): void
{
    // Set and cleared on every render: the same tree can render again with other visibility.
    if (trim((string) $output) === '') {
        hidden_tab_panels()[$panel] = true;
    } else {
        unset(hidden_tab_panels()[$panel]);
    }
}

// Last priority: sees the panel after every visibility filter has run.
add_filter('render_block_webentor/e-tab-container', function ($block_content, $parsed_block, $instance = null) {
    if ($instance instanceof \WP_Block) {
        mark_tab_panel($instance, $block_content);
    }

    return $block_content;
}, PHP_INT_MAX, 3);

// A panel short-circuited by pre_render_block never renders, so the filter above never sees it.
add_filter('pre_render_block', function ($pre_render, $parsed_block, $parent_block = null) {
    if ($pre_render === null || ($parsed_block['blockName'] ?? '') !== 'webentor/e-tab-container' || !$parent_block instanceof \WP_Block) {
        return $pre_render;
    }

    // shortcut: two byte-identical panels match the first; they share a title (and nav id) anyway.
    foreach ($parent_block->inner_blocks as $panel) {
        if ($panel->parsed_block === $parsed_block) {
            mark_tab_panel($panel, $pre_render);
            break;
        }
    }

    return $pre_render;
}, PHP_INT_MAX, 3);

/**
 * Add custom categories to Gutenberg
 */
add_filter('block_categories_all', function ($categories) {
    // Add a new category to first place of list
    array_unshift(
        $categories,
        [
            'slug'  => 'webentor-blocks',
            'title' => __('Webentor Blocks', 'webentor')
        ],
        [
            'slug'  => 'webentor-elements',
            'title' => __('Webentor Elements', 'webentor')
        ],
        [
            'slug'  => 'webentor-layout',
            'title' => __('Webentor Layout', 'webentor')
        ]
    );

    return $categories;
});

/**
 * Remove core block patterns
 */
add_action('init', function () {
    remove_theme_support('core-block-patterns');

    if (!function_exists('unregister_block_pattern')) {
        return;
    }
    unregister_block_pattern('core/query-grid-posts');
    unregister_block_pattern('core/query-large-title-posts');
    unregister_block_pattern('core/query-medium-posts');
    unregister_block_pattern('core/query-offset-posts');
    unregister_block_pattern('core/query-small-posts');
    unregister_block_pattern('core/query-standard-posts');
});

/**
 * Add custom patterns categories
 */
add_action('init', function () {
    register_block_pattern_category(
        'webentor/components',
        ['label' => __('Components', 'webentor')]
    );
    register_block_pattern_category(
        'webentor/sections',
        ['label' => __('Sections', 'webentor')]
    );
});


/**
 * Filters the content of a 'core/template-part' block.
 *
 * @phpstan-param array{attrs: array<string, mixed>} $block
 *
 * @param  string $block_content The block content.
 * @param  array  $block         The full block, including name and attributes.
 * @return string
 */
add_filter('render_block_core/template-part', function ($block_content, $block) {
    $skip_wrapper = $block['attrs']['skipWrapper'] ?? false;

    /*
     * Allow passing "skipWrapper": true with template part block to remove the
     * the wrapper automatically added by core. This is useful to avoid extra
     * wrappers, as template part blocks do not currently support an `ID`
     * attribute. This also allows the block to more closely mimic the
     * `get_template_part()` function.
     */
    if (true === $skip_wrapper) {
        $proc = new \WP_HTML_Tag_Processor($block_content);

        if (true === $proc->next_tag()) {
            $block_content = trim($block_content);

            // Remove opening tag.
            $block_content = substr(
                $block_content,
                strpos($block_content, '>') + 1
            );

            // Remove closing tag.
            $block_content = substr(
                $block_content,
                0,
                strlen($block_content) - strlen("</{$proc->get_tag()}>"),
            );

            $block_content = trim($block_content);
        }
    }

    return $block_content;
}, 10, 2);

/**
 * Check if the given block has visibility settings from plugin Block Visibility.
 *
 * @since 1.0.0
 *
 * @param  string $block_content The block frontend output.
 * @param  array  $block         The block info and attributes.
 * @return mixed  Return either the $block_content or nothing depending on visibility settings.
 */
add_filter('render_blade_block', function ($block_content, $block) {
    if (!function_exists('\BlockVisibility\Frontend\is_block_type_disabled')) {
        return $block_content;
    }

    // Get the visibility settings.
    $attributes = $block['attrs']['blockVisibility'] ?? null;

    // Return early if the block does not have visibility settings.
    if (! $attributes) {
        return $block_content;
    }

    // Get the plugin settings.
    $settings = get_option('block_visibility_settings');

    // Return early if visibility control is disabled for this block type.
    if (\BlockVisibility\Frontend\is_block_type_disabled($settings, $block)) {
        return $block_content;
    }

    // Start with the hide block test. If it doesn't pass, the block is hidden.
    if (! \BlockVisibility\Frontend\VisibilityTests\hide_block_test($settings, $attributes)) {
        return '';
    }

    // If the block is visible, add custom classes as needed.
    if (\BlockVisibility\Frontend\is_visible($settings, $attributes)) {
        $content_classes = \BlockVisibility\Frontend\add_custom_classes($settings, $attributes);

        if (! empty($content_classes)) {
            $block_content = \BlockVisibility\Frontend\append_content_classes($block_content, $content_classes);
        }

        return $block_content;
    } else {
        return '';
    }
}, 10, 3);

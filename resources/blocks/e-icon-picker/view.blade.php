@php
  /**
   * Webentor Element - Icon Picker
   *
   * @param array $attributes The block attributes.
   * @param string $innerBlocksContent The block inner HTML (empty).
   * @param string $anchor Anchor (ID attribute) HTML.
   * @param string $block_classes Block classes.
   * @param object $block WP_Block_Type instance.
   **/

  $svg_width = (float) ($attributes['width'] ?? 24);
  $svg_height = (float) ($attributes['height'] ?? 24);

  // sage-svg prints the class unescaped and cuts the path at `?`, so a raw name could inject attributes.
  // No `/` allowed: without it the name can't leave images/svg/
  $icon_name = $attributes['icon']['name'] ?? '';
  $icon_name = is_string($icon_name) && preg_match('/^[\w.-]+$/', $icon_name) ? $icon_name : '';

  if (!empty($attributes['inheritSize'])) {
      $svg_width = 'auto';
      $svg_height = 'auto';
  }

  // esc_url() drops disallowed schemes (javascript:), so the icon renders unlinked
  $icon_link = !empty($attributes['link']['url']) ? esc_url($attributes['link']['url']) : '';
@endphp

@if ($icon_name)
  @if ($icon_link)
    <a
      href="{!! $icon_link !!}"
      target="{{ !empty($attributes['link']['opensInNewTab']) ? '_blank' : '_self' }}"
      title="{{ $attributes['link']['title'] }}"
      class="e-svg-link e-svg-icon-wrapper {{ $attributes['color'] ?? '' }}"
      style="width: {{ $svg_width }}px; height: {{ $svg_height }}px;"
    >
      @svg("images/svg/{$icon_name}", "e-svg-icon e-svg-icon--{$icon_name}")
    </a>
  @else
    <span
      class="e-svg-icon-wrapper {{ $attributes['color'] ?? '' }}"
      style="width: {{ $svg_width }}px; height: {{ $svg_height }}px;"
    >
      @svg("images/svg/{$icon_name}", "e-svg-icon e-svg-icon--{$icon_name}")
    </span>
  @endif
@endif

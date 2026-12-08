@php
  /**
   * Webentor Layout - Flexible Container
   *
   * @param array $attributes The block attributes.
   * @param string $innerBlocksContent The block inner HTML (empty).
   * @param string $anchor Anchor (ID attribute) HTML.
   * @param string $block_classes Block classes.
   * @param object $block WP_Block_Type instance.
   **/

  // esc_url() drops disallowed schemes (javascript:), so the container renders as a <div>
  $block_link = !empty($attributes['blockLink']['url']) ? esc_url($attributes['blockLink']['url']) : '';
@endphp

@if ($block_link)
  <a
    {!! $anchor !!}
    href="{!! $block_link !!}"
    title="{{ $attributes['blockLink']['title'] ?? '' }}"
    @notempty($attributes['blockLink']['open_in_new_tab'])
      {!! 'target="_blank"' !!}
    @endnotempty
    class="w-flexible-container {{ $block_classes }}"
  >
    {!! $innerBlocksContent ?? '' !!}
  </a>
@else
  <div
    {!! $anchor !!}
    class="w-flexible-container {{ $block_classes }}"
  >{!! $innerBlocksContent ?? '' !!}</div>
@endif

@php
  /**
   * Webentor Element - Table Cell
   *
   * @param array $attributes The block attributes.
   * @param string $innerBlocksContent The block inner HTML (empty).
   * @param string $anchor Anchor (ID attribute) HTML.
   * @param string $block_classes Block classes.
   * @param object $block WP_Block_Type instance.
   **/

  $tag = !empty($attributes['showAsTh']) ? 'th' : 'td';
@endphp

<{{ $tag }}
  @if (!empty($attributes['rowSpan'])) rowspan="{{ max(1, absint($attributes['rowSpan'])) }}" @endif
  @if (!empty($attributes['colSpan'])) colspan="{{ max(1, absint($attributes['colSpan'])) }}" @endif
>
  {!! $innerBlocksContent ?? '' !!}
  </{{ $tag }}>

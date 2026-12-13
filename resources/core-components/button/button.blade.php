{{--

Usage:
<x-button
  url="{{ $attributes['button']['url'] }}"
  title="{{ $attributes['button']['title'] }}"
  openInNewTab="{{ $attributes['button']['newTab'] ?? false }}"
  variant="{{ $attributes['button']['variant'] ?? '' }}"
  :dataAttributes="[
      'data-params' => json_encode($addToCartInitParams ?? ''),
      '@click' =>
          '(e) => {$store.cart.addItem(\'' .
          ($product ?? '') .
          '\', e.currentTarget.dataset.params, \'' .
          ($period ?? 1) .
          '\')}',
  ]"
/>

--}}

@php
  // esc_url() returns '' for disallowed schemes (javascript:), so the href is dropped entirely.
  // Undo one `&amp;` first: $url usually arrives e()-escaped and stored URLs may already hold `&amp;`,
  // which esc_url() alone turns into `&#038;amp;`. Only `&amp;`: decoded quotes would be stripped.
  $href = !empty($url) ? esc_url(str_replace('&amp;', '&', $url)) : '';
  // Titles are usually plain text (TextControl) but may hold allowed HTML (<br>, <strong>).
  // kses drops a `<` that doesn't start a complete tag along with the text after it ("x < y" -> "x ",
  // "A<B" -> "A"), so encode those first; a lone `>` kses already encodes.
  $label = wp_kses_post(preg_replace('/<(?![a-zA-Z\/!][^<>]*>)/', '&lt;', $title));
  $dataAttributesInline = '';
  if (!empty($dataAttributes)) {
      $dataAttributesInline = implode(
          ' ',
          array_map(
              function ($k, $v) {
                  if (isset($v)) {
                      return $k . '="' . htmlspecialchars($v) . '"';
                  }
              },
              array_keys($dataAttributes),
              $dataAttributes,
          ),
      );
  }
@endphp

{{-- esc_attr/esc_url, not {{ }}: props usually arrive already e()-escaped and must not be double-encoded --}}
@if (!empty($element) && $element === 'a')
  <a
    class="{{ $classes ?? '' }}"
    title="{!! esc_attr($title) !!}"
    @if (!empty($id)) id="{{ $id }}" @endif
    @if ($href) href="{!! $href !!}" @endif
    @if (!empty($openInNewTab)) target="_blank" rel="noopener noreferrer" @endif
    @if (!empty($disabled)) disabled @endif
    @if (!empty($useAsToggle)) @click.prevent="toggleOpen = !toggleOpen" @endif
    {!! $dataAttributesInline !!}
  >
    <span class="btn__text">
      {!! $label !!}
    </span>
    {!! $icon ?? '' !!}
  </a>
@elseif (!empty($element) && $element === 'button')
  <button
    class="{{ $classes ?? '' }}"
    title="{!! esc_attr($title) !!}"
    @if (!empty($id)) id="{{ $id }}" @endif
    @if (!empty($disabled)) disabled @endif
    @if (!empty($buttonType)) type="{{ $buttonType }}" @endif
    {!! $dataAttributesInline !!}
  >
    <span class="btn__text">
      {!! $label !!}
    </span>
    {!! $icon ?? '' !!}
  </button>
@endif

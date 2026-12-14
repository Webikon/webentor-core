<?php

/**
 * Self-check for the @sliderContent Blade directive: runs the compiled code on real-looking
 * inner-block HTML and diffs it against the legacy mb_convert_encoding('HTML-ENTITIES') output.
 * Run: php packages/webentor-core/tests/slider-content.php
 */

namespace Webentor\Core\View\Directives;

require __DIR__ . '/../app/View/Directives/SliderContentBladeDirective.php';

// shortcut: reference is the old code; once PHP drops 'HTML-ENTITIES' (ValueError), freeze its outputs as literals.
function legacySliderContent(string $html): string
{
    $dom = new \DOMDocument('1.0', 'utf-8');
    libxml_use_internal_errors(true);
    $dom->loadHTML(
        '<div>' . @mb_convert_encoding($html, 'HTML-ENTITIES', 'UTF-8') . '</div>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
    );
    libxml_clear_errors();

    $output = '';
    foreach ((new \DOMXPath($dom))->query('/div/*') as $node) {
        $wrapper = $dom->createElement('div');
        $wrapper->setAttribute('class', 'h-auto');
        $wrapper->appendChild($node->cloneNode(true));
        $output .= $dom->saveHTML($wrapper);
    }

    return $output;
}

// Executes the PHP the directive compiles to, as a Blade view would.
function compiledSliderContent(string $html): string
{
    $code = (new SliderContentBladeDirective())('$html');
    ob_start();
    eval('?>' . $code);

    return ob_get_clean();
}

$cases = [
    'diacritics' => '<div class="wp-block-group"><h3>Žltý kôň úpel ďábelské ódy</h3><p>Ľúbostná „báseň“ – pokračovanie…</p></div><div class="slide"><p>Druhý</p></div>',
    'existing entities' => '<div><p>Tom &amp; Jerry &lt;3 &nbsp; &copy; &#8211; &hellip; &quot;x&quot;</p><a href="/?a=1&amp;b=2">Link</a></div>',
    'emoji' => '<figure class="wp-block-image"><img src="/a.jpg" alt="Úsmev 😀 🇸🇰"/><figcaption>Emoji 👍🏽 ok</figcaption></figure>',
    'attribute specials' => '<div data-json=\'{"a":"b &amp; č","x":"<i>"}\' title="Pán &quot;Kováč&quot; &amp; syn" aria-label="ťuk > ok"><span>x</span></div>',
    'alpine' => '<div x-data="{ open: false }" x-on:click="open = !open" :class="{ \'is-open\': open }" @click.outside="open=false"><template x-if="open"><p>Otvorené</p></template></div>',
    'inline svg' => '<div class="icon"><svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path d="M1 1L23 23" stroke="currentColor"/><title>Šípka</title></svg></div>',
    'text and comments' => "\n  stray text <!-- comment --> <div>A</div>\n<p>B</p>  ",
    'raw nbsp' => "<p>a\u{00A0}b – c</p>",
    // libxml 2.9 switches charset on these; ASCII-only input must not care.
    'embedded meta charset' => '<div><meta charset="windows-1252"><p>a</p></div><p>ďalší č</p>',
    'embedded http-equiv' => '<div><meta http-equiv="Content-Type" content="text/html; charset=iso-8859-2"></div><p>Žltý</p>',
    'empty' => '',
];

// Explicit check, not assert(): zend.assertions=-1 would compile asserts out and pass silently.
$check = function (bool $ok, string $message) {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

error_reporting(E_ALL); // CLI ini often hides E_DEPRECATED, which is the point here.

// The compiled code must not raise the mbstring deprecation (or anything else).
// The @-silenced legacy reference still reaches the handler, so honour error_reporting().
set_error_handler(function (int $errno, string $errstr) use ($check) {
    if (error_reporting() & $errno) {
        $check(false, "PHP error {$errno}: {$errstr}");
    }

    return true;
});

// All compiled runs before any legacy one: PHP raises the HTML-ENTITIES deprecation only once per
// process, and the @-silenced legacy call would consume it.
$actuals = array_map('Webentor\Core\View\Directives\compiledSliderContent', $cases);
foreach ($cases as $name => $html) {
    $expected = legacySliderContent($html);
    $check($actuals[$name] === $expected, "{$name}:\n  expected {$expected}\n  got      {$actuals[$name]}");
}

$check(str_contains(compiledSliderContent($cases['diacritics']), 'Žltý kôň'), 'diacritics not kept as UTF-8');

// Intended difference from legacy (U+FFFD): an invalid byte becomes the mbstring substitute
// character, pinned here so the check doesn't depend on php.ini, without garbling later slides.
mb_substitute_character(0x3F);
$fixed = [
    'invalid utf-8' => [
        "<p>ok \xC3 broken</p><p>ďalší č</p>",
        '<div class="h-auto"><p>ok ? broken</p></div><div class="h-auto"><p>ďalší č</p></div>',
    ],
];
foreach ($fixed as $name => [$html, $expected]) {
    $actual = compiledSliderContent($html);
    $check($actual === $expected, "{$name}:\n  expected {$expected}\n  got      {$actual}");
}

echo 'OK: ' . count($cases) . ' @sliderContent cases match the legacy output, ' . count($fixed) . " intended fixes\n";

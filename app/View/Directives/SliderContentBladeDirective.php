<?php

namespace Webentor\Core\View\Directives;

class SliderContentBladeDirective
{
    public function __invoke($expression)
    {
        // Remove unnecessary whitespace and line breaks
        $expression = preg_replace('/\s+/', ' ', $expression);

        return "<?php
            \$dom = new \\DOMDocument('1.0', 'utf-8');
            libxml_use_internal_errors(true); // Suppress errors
            // loadHTML() assumes ISO-8859-1. Pure-ASCII input (numeric entities) survives that, an
            // embedded <meta charset> and bad bytes; an <?xml encoding> prefix doesn't on libxml 2.9.
            // shortcut: <script>/<style> text keeps them as entities (as before); Dom\\HTMLDocument once PHP >= 8.4.
            \$dom->loadHTML(
                '<div>' . mb_encode_numericentity($expression, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8') . '</div>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
            );
            libxml_clear_errors(); // Clear errors

            \$xpath = new \\DOMXPath(\$dom);
            \$nodes = \$xpath->query('/div/*');

            \$output = '';
            foreach (\$nodes as \$node) {
                \$wrapper = \$dom->createElement('div');
                \$wrapper->setAttribute('class', 'h-auto');

                \$wrapper->appendChild(\$node->cloneNode(true));

                \$output .= \$dom->saveHTML(\$wrapper);
            }

            echo \$output;
        ?>";
    }
}

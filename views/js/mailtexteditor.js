/**
 * mailtexteditor — Copyright (C) 2024-2026 LCM
 * @license GPL-3.0-or-later — see the bundled LICENSE file
 */
(function () {
    'use strict';

    /** Grows a textarea to fit its content, so long wordings stay readable. */
    function autosize(field) {
        field.style.height = 'auto';
        field.style.height = (field.scrollHeight + 2) + 'px';
    }

    /**
     * Collapses whitespace and folds the quote characters, so rendered HTML
     * and typed text compare fairly: a curly apostrophe on one side and a
     * straight one on the other must not break the match.
     */
    function normalise(text) {
        return String(text)
            .replace(/[‘’‚‛′]/g, "'")
            .replace(/[“”„″]/g, '"')
            .replace(/[   ]/g, ' ')
            .replace(/\s+/g, ' ')
            .trim();
    }

    /**
     * Turns one segment into a matching pattern.
     *
     * The preview shows "Bonjour Camille Durand," where the document holds
     * "Bonjour {firstname} {lastname},": the placeholders are replaced by
     * sample data, and [1]…[/1] became markup that innerText dropped. So every
     * token becomes a wildcard and the rest is matched literally.
     */
    function toPattern(segment) {
        var HOLE = '\u0000';
        var WILDCARD = '[\\s\\S]{0,80}?';

        // Punch a hole where each token stands BEFORE escaping, so the hole
        // survives as a wildcard instead of being escaped into a literal.
        var holed = normalise(segment)
            .replace(/\{[a-z_0-9]+\}/gi, HOLE)
            .replace(/\[\/?\d+\]/g, HOLE)
            .replace(/%[a-z_]+%/gi, HOLE)
            .replace(/%\d*\$?[sd]/gi, HOLE);

        var body = holed
            .split(HOLE)
            .map(function (chunk) {
                return chunk.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/ +/g, '\\s+');
            })
            .join(WILDCARD);

        // Adjacent tokens leave empty chunks: fold the wildcards they produced.
        body = body.replace(/(?:\[\\s\\S\]\{0,80\}\?){2,}/g, WILDCARD);

        return new RegExp(body, 'i');
    }

    /** Selects a line inside a textarea and scrolls it into view. */
    function revealLine(field, lineIndex) {
        var lines = field.value.split('\n');
        var start = 0;
        var i;

        for (i = 0; i < lineIndex; i++) {
            start += lines[i].length + 1;
        }
        var end = start + lines[lineIndex].length;

        field.focus();
        field.setSelectionRange(start, end);

        // Approximate the offset of the line, textareas offer nothing better.
        var lineHeight = parseFloat(getComputedStyle(field).lineHeight) || 20;
        field.scrollTop = Math.max(0, (lineIndex * lineHeight) - (field.clientHeight / 2));

        field.classList.add('is-located');
        window.setTimeout(function () {
            field.classList.remove('is-located');
        }, 900);

        field.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    /** The document matching the language currently previewed. */
    function activeField() {
        var frame = document.getElementById('mte-preview-frame');
        var iso = frame ? frame.getAttribute('data-iso') : null;
        if (!iso) {
            return null;
        }

        return document.querySelector('.mte__doc[data-iso="' + iso + '"]');
    }

    /**
     * Finds which segment a piece of rendered text belongs to.
     * Longer segments are tried first: a short one like "Commande :" would
     * otherwise win over the longer sentence that contains it.
     */
    function locate(field, clicked) {
        var lines = field.value.split('\n');
        var candidates = [];
        var i;

        // Normalised here too, so the function is safe whatever the caller did.
        clicked = normalise(clicked);

        for (i = 0; i < lines.length; i++) {
            var match = lines[i].match(/^\s*§\s*\d+\s?(.*)$/);
            if (match && normalise(match[1]) !== '') {
                candidates.push({ index: i, text: match[1] });
            }
        }

        candidates.sort(function (a, b) {
            return normalise(b.text).length - normalise(a.text).length;
        });

        for (i = 0; i < candidates.length; i++) {
            try {
                if (toPattern(candidates[i].text).test(clicked)) {
                    return candidates[i].index;
                }
            } catch (e) {
                // A segment that cannot compile is simply not a candidate.
            }
        }

        return -1;
    }

    /**
     * Wires clicks inside the preview to the editor.
     * The iframe is same-origin, so its document is reachable; if a browser
     * ever refuses, the failure is caught and the preview stays usable.
     */
    function wirePreview() {
        var frame = document.getElementById('mte-preview-frame');
        if (!frame) {
            return;
        }

        frame.addEventListener('load', function () {
            var doc;
            try {
                doc = frame.contentDocument;
            } catch (e) {
                return;
            }
            if (!doc || !doc.body) {
                return;
            }

            doc.body.style.cursor = 'pointer';

            doc.addEventListener('click', function (event) {
                var field = activeField();
                if (!field) {
                    return;
                }

                // Walk up from the clicked node to the nearest block of text,
                // so clicking a bold word still matches its whole sentence.
                var node = event.target;
                var text = '';
                var hops = 0;
                while (node && hops < 6) {
                    text = normalise(node.innerText || node.textContent || '');
                    if (text.length > 2) {
                        break;
                    }
                    node = node.parentNode;
                    hops++;
                }

                if (text.length < 3) {
                    return;
                }

                var line = locate(field, text);
                if (line >= 0) {
                    revealLine(field, line);
                }
            });
        });
    }

    /** Preview language tabs: swap the iframe source without leaving the editor. */
    function wireTabs() {
        var frame = document.getElementById('mte-preview-frame');
        var open = document.querySelector('.mte__preview-open');
        var tabs = document.querySelectorAll('.mte-preview-tab');

        Array.prototype.forEach.call(tabs, function (tab) {
            tab.addEventListener('click', function () {
                var src = tab.getAttribute('data-src');
                if (!frame || !src) {
                    return;
                }
                frame.src = src;
                frame.setAttribute('data-iso', tab.getAttribute('data-iso') || '');
                if (open) {
                    open.setAttribute('href', src);
                }
                Array.prototype.forEach.call(tabs, function (other) {
                    other.classList.remove('is-active');
                });
                tab.classList.add('is-active');
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var fields = document.querySelectorAll('.mte textarea:not(.mte__doc)');
        Array.prototype.forEach.call(fields, function (field) {
            autosize(field);
            field.addEventListener('input', function () {
                autosize(field);
            });
        });

        wireTabs();
        wirePreview();
    });
}());

<?php
/**
 * mailtexteditor — Transactional email text editor for PrestaShop
 *
 * Copyright (C) 2024-2026 LCM (Le Coin Montagne)
 *
 * This program is free software: you can redistribute it and/or modify it
 * under the terms of the GNU General Public License as published by the Free
 * Software Foundation, either version 3 of the License, or (at your option)
 * any later version. It is distributed WITHOUT ANY WARRANTY; without even the
 * implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 * See the GNU General Public License in the bundled LICENSE file.
 *
 * @author    LCM
 * @copyright Copyright (C) 2024-2026 LCM
 * @license   GPL-3.0-or-later
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Turns the strings of one email into a single editable document, and reads
 * the edited document back into strings.
 *
 * An email is stored as a few dozen independent translation strings, which is
 * unusable for writing: you cannot judge a wording through a form with one
 * input per fragment. The document view shows the whole message as running
 * text, one segment per line, each anchored by a marker:
 *
 *     §1 Confirmation de commande
 *     §2 Bonjour {firstname} {lastname},
 *
 * The marker is what makes the round trip safe. Parsing keys on the number,
 * never on the line position, so blank lines and reordering are harmless — and
 * a missing or duplicated marker is reported instead of silently shifting
 * every following segment into the wrong string.
 *
 * "§" was chosen after checking it appears in none of the 188 mail strings,
 * unlike [1], {var} or %s which are all meaningful tokens.
 */
class MailtexteditorDocument
{
    const MARKER = '§';

    /** @var array<int, string> */
    private $errors = [];

    /**
     * @return array<int, string>
     */
    public function getErrors()
    {
        return $this->errors;
    }

    /**
     * Builds the editable document for one language.
     *
     * @param array<int, array> $strings as returned by MailtexteditorCatalog::getStrings()
     * @param int $idLang
     *
     * @return string
     */
    public function compose(array $strings, $idLang)
    {
        $lines = [];
        foreach ($strings as $index => $string) {
            $value = isset($string['values'][$idLang]['value']) ? $string['values'][$idLang]['value'] : '';
            $lines[] = self::MARKER . ($index + 1) . ' ' . $this->flatten($value);
        }

        return implode("\n", $lines);
    }

    /**
     * Reads an edited document back into one value per segment.
     *
     * @param string $text
     * @param array<int, array> $strings
     *
     * @return array<int, string>|null segment index => value, null when the
     *                                 document is unusable
     */
    public function parse($text, array $strings)
    {
        $expected = count($strings);
        $values = [];
        $current = null;

        $text = str_replace(["\r\n", "\r"], "\n", (string) $text);

        foreach (explode("\n", $text) as $line) {
            if (preg_match('~^\s*' . self::MARKER . '\s*(\d+)\s?(.*)$~u', $line, $m)) {
                $number = (int) $m[1];
                if ($number < 1 || $number > $expected) {
                    $this->errors[] = sprintf(
                        'Repere %s%d inconnu : ce mail compte %d segments.',
                        self::MARKER, $number, $expected
                    );

                    return null;
                }
                $index = $number - 1;
                if (isset($values[$index])) {
                    $this->errors[] = sprintf('Repere %s%d present deux fois.', self::MARKER, $number);

                    return null;
                }
                $values[$index] = trim($m[2]);
                $current = $index;

                continue;
            }

            if (trim($line) === '') {
                continue;
            }

            // A line without a marker continues the previous segment rather
            // than being dropped, so wrapping a long sentence stays harmless.
            if ($current === null) {
                $this->errors[] = 'Le texte doit commencer par un repere ' . self::MARKER . '1.';

                return null;
            }
            $values[$current] = trim($values[$current] . ' ' . trim($line));
        }

        $missing = [];
        for ($i = 0; $i < $expected; ++$i) {
            if (!isset($values[$i])) {
                $missing[] = self::MARKER . ($i + 1);
            }
        }

        if ($missing) {
            $this->errors[] = sprintf(
                'Repere(s) manquant(s) : %s. Chaque segment doit rester present, meme inchange.',
                implode(', ', $missing)
            );

            return null;
        }

        ksort($values);

        return $values;
    }

    /**
     * Line breaks inside a value would be read back as separate segments, so
     * they are folded to spaces. No shipped mail string contains one.
     */
    private function flatten($value)
    {
        return trim(preg_replace('~\s*\n\s*~', ' ', (string) $value));
    }
}

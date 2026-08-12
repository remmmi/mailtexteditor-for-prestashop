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
 * Builds the list of editable emails and gathers the translation strings that
 * belong to each one.
 *
 * The grouping comes from the XLIFF catalogues themselves: every trans-unit
 * carries a <note>File: mails/themes/<theme>/core/<layout>.html.twig</note>
 * telling which template uses it. Scanning every catalogue (not just
 * EmailsBody) is deliberate — a single email also pulls strings from
 * ShopThemeCustomeraccount, and skipping those would leave them uneditable.
 *
 * Values are read from the database first and from the XLIFF file as fallback,
 * mirroring the runtime precedence: a database entry overrides the file.
 */
class MailtexteditorCatalog
{
    /**
     * Emails whose subject is a translation string, keyed by template name.
     * The value is the English source string, which is the catalogue key.
     */
    const SUBJECT_KEYS = [
        'account' => 'Welcome!',
        'contact' => 'Message from a customer',
        'contact_form' => 'Your message has been correctly sent',
        'credit_slip' => 'New credit slip regarding your order',
        'download_product' => 'The virtual product that you bought is available for download',
        'forward_msg' => 'Fwd: Customer message',
        'guest_to_customer' => 'Your guest account has been transformed into a customer account',
        'import' => 'Import complete',
        'in_transit' => 'Package in transit',
        'log_alert' => 'Log: You have a new alert from your shop',
        'newsletter' => 'Newsletter confirmation',
        'order_changed' => 'Your order has been changed',
        'order_conf' => 'Order confirmation',
        'order_customer_comment' => 'Message from a customer',
        'order_merchant_comment' => 'New message regarding your order',
        'order_return_state' => 'Your order return status has changed',
        'outofstock' => 'Product out of stock',
        'password' => 'Your new password',
        'password_query' => 'Password query confirmation',
        'productoutofstock' => 'Product available',
        'reply_msg' => 'An answer to your message is available #ct%thread_id% #tc%thread_token%',
        'voucher_new' => 'Newsletter voucher',
    ];

    /** Templates the customer never sees; shown last and flagged. */
    const INTERNAL = [
        'backoffice_order', 'contact', 'employee_password', 'forward_msg',
        'import', 'log_alert', 'order_customer_comment', 'outofstock', 'test',
    ];

    /** @var string */
    private $theme;

    /** @var array<string, array> cached parsed catalogues, keyed by locale */
    private $parsed = [];

    /** @var array<string, array>|null template => strings, built from the Twig sources */
    private $index = null;

    /** @var array<string, int> how many templates use each string */
    private $usage = [];

    public function __construct($theme = null)
    {
        $this->theme = $theme ?: (Configuration::get('PS_MAIL_THEME') ?: 'modern');
    }

    public function getTheme()
    {
        return $this->theme;
    }

    /**
     * All editable emails, customer-facing first, ordered by how many were
     * actually sent — the ones that matter float to the top on their own.
     *
     * @return array<int, array>
     */
    public function getMails()
    {
        $volumes = $this->getSentVolumes();
        $states = $this->getOrderStateTemplates();
        $strings = $this->getStringsIndex();

        $mails = [];
        foreach (array_keys($strings) as $template) {
            $isInternal = in_array($template, self::INTERNAL, true);
            $mails[] = [
                'template' => $template,
                'internal' => $isInternal,
                'volume' => isset($volumes[$template]) ? (int) $volumes[$template] : 0,
                'count' => count($strings[$template]),
                'subject_key' => isset(self::SUBJECT_KEYS[$template]) ? self::SUBJECT_KEYS[$template] : null,
                'order_state' => isset($states[$template]) ? $states[$template] : null,
            ];
        }

        usort($mails, function ($a, $b) {
            if ($a['internal'] !== $b['internal']) {
                return $a['internal'] ? 1 : -1;
            }
            if ($a['volume'] !== $b['volume']) {
                return $b['volume'] - $a['volume'];
            }

            return strcmp($a['template'], $b['template']);
        });

        return $mails;
    }

    /**
     * Body strings of one email, with the current value in every language.
     *
     * @param string $template
     * @param array<int, array> $languages
     *
     * @return array<int, array>
     */
    public function getStrings($template, array $languages)
    {
        $index = $this->getStringsIndex();
        if (!isset($index[$template])) {
            return [];
        }

        $rows = [];
        foreach ($index[$template] as $entry) {
            $id = $entry['domain'] . '|' . $entry['key'];
            $rows[] = [
                'domain' => $entry['domain'],
                'key' => $entry['key'],
                'values' => $this->readValues($entry['domain'], $entry['key'], $languages),
                'tokens' => $this->extractTokens($entry['key']),
                // A string reused by other emails: editing it here changes them
                // all. Some are used by more than thirty templates.
                'shared' => isset($this->usage[$id]) ? (int) $this->usage[$id] - 1 : 0,
            ];
        }

        return $rows;
    }

    /**
     * Subject string of one email, or null when the subject is not a
     * translation string (order-state emails take the state name instead).
     *
     * @param string $template
     * @param array<int, array> $languages
     *
     * @return array|null
     */
    public function getSubject($template, array $languages)
    {
        if (!isset(self::SUBJECT_KEYS[$template])) {
            return null;
        }
        $key = self::SUBJECT_KEYS[$template];

        return [
            'domain' => 'EmailsSubject',
            'key' => $key,
            'values' => $this->readValues('EmailsSubject', $key, $languages),
            'tokens' => $this->extractTokens($key),
        ];
    }

    /**
     * Current value per language: database entry when present, XLIFF otherwise.
     *
     * @return array<int, array>
     */
    private function readValues($domain, $key, array $languages)
    {
        $values = [];
        foreach ($languages as $lang) {
            $idLang = (int) $lang['id_lang'];
            $db = $this->readDbValue($domain, $key, $idLang);
            $file = $this->readFileValue($domain, $key, $lang['locale']);
            $values[$idLang] = [
                'value' => $db !== null ? $db : ($file !== null ? $file : ''),
                'overridden' => $db !== null,
                'missing' => $db === null && $file === null,
            ];
        }

        return $values;
    }

    private function readDbValue($domain, $key, $idLang)
    {
        $sql = 'SELECT `translation` FROM `' . _DB_PREFIX_ . 'translation`
                WHERE `id_lang` = ' . (int) $idLang . '
                  AND `domain` = "' . pSQL($domain) . '"
                  AND `key` = "' . pSQL($key) . '"
                  AND `theme` IS NULL';

        $found = Db::getInstance()->getValue($sql);

        return $found === false || $found === null ? null : (string) $found;
    }

    private function readFileValue($domain, $key, $locale)
    {
        $catalogue = $this->parseCatalogues($locale);

        return isset($catalogue['values'][$domain][$key]) ? $catalogue['values'][$domain][$key] : null;
    }

    /**
     * template => list of {domain, key}, read from the Twig templates themselves.
     *
     * The XLIFF <note> provenance is NOT usable for this: it records only the
     * first place a string was found, so it credits 79 templates for 263
     * strings and silently drops the rest. Parsing the templates is the only
     * way to know what a given email actually contains.
     *
     * @return array<string, array>
     */
    private function getStringsIndex()
    {
        if ($this->index !== null) {
            return $this->index;
        }

        $index = [];
        $usage = [];
        $base = _PS_ROOT_DIR_ . '/mails/themes/' . $this->theme;

        $files = array_merge(
            (array) glob($base . '/core/*.html.twig'),
            (array) glob($base . '/modules/*/*.html.twig')
        );

        foreach ($files as $file) {
            $template = basename($file, '.html.twig');
            $content = (string) file_get_contents($file);
            $seen = [];

            // {{ 'Some text'|trans({...}, 'Emails.Body', locale) }}
            if (!preg_match_all('~\'((?:[^\'\\\\]|\\\\.)*)\'\s*\|\s*trans\(\s*(?:\{[^}]*\})?\s*,\s*\'([^\']+)\'~s', $content, $matches, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($matches as $match) {
                $key = str_replace("\\'", "'", $match[1]);
                $domain = str_replace('.', '', $match[2]);
                $id = $domain . '|' . $key;
                if (isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                $index[$template][] = ['domain' => $domain, 'key' => $key];
                $usage[$id] = isset($usage[$id]) ? $usage[$id] + 1 : 1;
            }
        }

        ksort($index);
        $this->usage = $usage;
        $this->index = $index;

        return $this->index;
    }

    /**
     * Parses every XLIFF catalogue of a locale once, extracting both the
     * translated values and the template provenance.
     *
     * @return array{values: array, index: array}
     */
    private function parseCatalogues($locale)
    {
        if (isset($this->parsed[$locale])) {
            return $this->parsed[$locale];
        }

        $values = [];
        $dir = _PS_ROOT_DIR_ . '/translations/' . $locale;

        foreach ((array) glob($dir . '/*.xlf') as $file) {
            $domain = $this->domainFromFilename(basename($file), $locale);
            if ($domain === null) {
                continue;
            }

            $xml = @simplexml_load_file($file);
            if ($xml === false) {
                continue;
            }

            foreach ($xml->xpath('//*[local-name()="trans-unit"]') as $unit) {
                $source = (string) $unit->source;
                if ($source === '') {
                    continue;
                }
                $target = (string) $unit->target;
                if ($target !== '') {
                    $values[$domain][$source] = $target;
                }
            }
        }

        $this->parsed[$locale] = ['values' => $values];

        return $this->parsed[$locale];
    }

    /**
     * "EmailsBody.fr-FR.xlf" => "EmailsBody". The domain is stored without
     * dots, matching how the translator normalises it before lookup.
     */
    private function domainFromFilename($basename, $locale)
    {
        $suffix = '.' . $locale . '.xlf';
        if (substr($basename, -strlen($suffix)) !== $suffix) {
            return null;
        }

        return substr($basename, 0, -strlen($suffix));
    }

    /**
     * The locale used to build the template index. Any locale carries the same
     * provenance notes; the default shop language keeps it predictable.
     */
    private function sourceLocale()
    {
        $locale = (string) Configuration::get('PS_LOCALE_LANGUAGE');
        $lang = new Language((int) Configuration::get('PS_LANG_DEFAULT'));

        if (Validate::isLoadedObject($lang) && $lang->locale) {
            return $lang->locale;
        }

        return $locale ?: 'en-US';
    }

    /**
     * How many of each email actually went out — PrestaShop logs one row per
     * successful send, which is a far better ordering than the alphabet.
     *
     * @return array<string, int>
     */
    private function getSentVolumes()
    {
        $rows = Db::getInstance()->executeS(
            'SELECT `template`, COUNT(*) AS n FROM `' . _DB_PREFIX_ . 'mail` GROUP BY `template`'
        );

        $out = [];
        foreach ((array) $rows as $row) {
            $out[$row['template']] = (int) $row['n'];
        }

        return $out;
    }

    /**
     * Emails triggered by an order status take the status name as subject, so
     * their subject is not editable here — it belongs to the order states.
     *
     * @return array<string, string>
     */
    private function getOrderStateTemplates()
    {
        // `template` lives on the _lang table, not on order_state itself.
        $rows = Db::getInstance()->executeS(
            'SELECT sl.`template`, sl.`name`
             FROM `' . _DB_PREFIX_ . 'order_state` s
             INNER JOIN `' . _DB_PREFIX_ . 'order_state_lang` sl
                ON sl.`id_order_state` = s.`id_order_state`
               AND sl.`id_lang` = ' . (int) Configuration::get('PS_LANG_DEFAULT') . '
             WHERE sl.`template` != "" AND s.`deleted` = 0'
        );

        // Several states can share one template, and disabled ones are often
        // left named "--": keep the meaningful names, joined.
        $names = [];
        foreach ((array) $rows as $row) {
            $name = trim($row['name']);
            if ($name === '' || $name === '--') {
                continue;
            }
            $names[$row['template']][$name] = true;
        }

        $out = [];
        foreach ($names as $template => $set) {
            $out[$template] = implode(', ', array_keys($set));
        }

        return $out;
    }

    /**
     * Placeholders that must survive editing untouched: {shop_name} style mail
     * variables, [1]…[/1] translator markers and %s style sprintf slots.
     *
     * @return array<int, string>
     */
    private function extractTokens($key)
    {
        preg_match_all('~\{[a-z_0-9]+\}|\[/?\d+\]|%[a-z_]+%|%\d*\$?[sd]~i', $key, $m);

        return array_values(array_unique($m[0]));
    }
}

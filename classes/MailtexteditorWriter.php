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

use PrestaShop\PrestaShop\Adapter\SymfonyContainer;

/**
 * Writes edited strings into the translation catalogue and clears the caches
 * that would otherwise keep serving the previous wording.
 *
 * Two facts drive this class:
 *  - a database entry overrides the XLIFF file, so writing to the database is
 *    enough to change the wording without touching any shipped file;
 *  - nothing invalidates the compiled catalogue when the database changes (the
 *    freshness metadata only tracks XLIFF files), so the cache purge is not an
 *    optimisation — without it the new value is simply never read.
 */
class MailtexteditorWriter
{
    /** Compiled catalogues live in three separate trees, each read by a different entry point. */
    const CACHE_GLOBS = [
        'var/cache/*/admin/translations',
        'var/cache/*/translations',
    ];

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
     * Saves one string for one language.
     *
     * @param string $domain normalised domain, without dots (EmailsBody, EmailsSubject…)
     * @param string $key the English source string, which is the catalogue key
     * @param string $value
     * @param int $idLang
     * @param array<int, string> $tokens placeholders that must survive the edit
     *
     * @return bool
     */
    public function save($domain, $key, $value, $idLang, array $tokens = [])
    {
        $missing = $this->missingTokens($value, $tokens);
        if ($missing) {
            $this->errors[] = sprintf(
                'Champ non enregistre (langue %d) : les elements %s doivent etre conserves tels quels.',
                (int) $idLang,
                implode(', ', $missing)
            );

            return false;
        }

        $lang = new Language((int) $idLang);
        if (!Validate::isLoadedObject($lang)) {
            $this->errors[] = 'Langue inconnue : ' . (int) $idLang;

            return false;
        }

        $saved = $this->saveThroughService($lang, $domain, $key, $value);
        if ($saved === null) {
            $saved = $this->saveThroughDb($domain, $key, $value, (int) $idLang, null);
        }

        // Subjects are resolved when the mail is sent, through a translator
        // built with the shop's theme — not with theme IS NULL like the admin
        // one. A single unthemed row would therefore never reach a real email,
        // so the themed twin is written as well.
        if ($saved && $domain === 'EmailsSubject') {
            $theme = $this->getShopTheme();
            if ($theme !== null) {
                $this->saveThroughDb($domain, $key, $value, (int) $idLang, $theme);
            }
        }

        if (!$saved) {
            $this->errors[] = sprintf(
                'Refus d\'enregistrement (langue %d) sur « %s » : PrestaShop a rejete la valeur (HTML invalide, ou nombre de variables different de la source).',
                (int) $idLang,
                Tools::substr($key, 0, 60)
            );
        }

        return (bool) $saved;
    }

    /**
     * PrestaShop's own writer, which also runs its validation rules. Returns
     * null when the service is unavailable so the caller can fall back.
     *
     * @return bool|null
     */
    private function saveThroughService(Language $lang, $domain, $key, $value)
    {
        $container = SymfonyContainer::getInstance();
        if ($container === null || !$container->has('prestashop.service.translation')) {
            return null;
        }

        try {
            // theme must stay null: the admin translator loads with theme IS NULL,
            // so a themed row would be invisible when the mails are generated.
            return (bool) $container->get('prestashop.service.translation')
                ->saveTranslationMessage($lang, $domain, $key, $value, null);
        } catch (Exception $e) {
            $this->errors[] = 'Erreur d\'enregistrement : ' . $e->getMessage();

            return false;
        }
    }

    /**
     * Direct write, used only when the Symfony service is out of reach.
     * The table carries no unique index, so a blind INSERT would duplicate:
     * select first, then update or insert.
     */
    private function saveThroughDb($domain, $key, $value, $idLang, $theme = null)
    {
        $where = '`id_lang` = ' . (int) $idLang . '
                  AND `domain` = "' . pSQL($domain) . '"
                  AND `key` = "' . pSQL($key) . '"
                  AND `theme` ' . ($theme === null ? 'IS NULL' : '= "' . pSQL($theme) . '"');

        $existing = Db::getInstance()->getValue(
            'SELECT `id_translation` FROM `' . _DB_PREFIX_ . 'translation` WHERE ' . $where
        );

        if ($existing) {
            return Db::getInstance()->update(
                'translation',
                ['translation' => pSQL($value, true)],
                '`id_translation` = ' . (int) $existing
            );
        }

        return Db::getInstance()->insert('translation', [
            'id_lang' => (int) $idLang,
            'key' => pSQL($key, true),
            'translation' => pSQL($value, true),
            'domain' => pSQL($domain),
            'theme' => $theme === null ? null : pSQL($theme),
        ]);
    }

    /**
     * Front-office theme name, used as the translation scope for subjects.
     *
     * @return string|null
     */
    private function getShopTheme()
    {
        $theme = Db::getInstance()->getValue(
            'SELECT `theme_name` FROM `' . _DB_PREFIX_ . 'shop` WHERE `active` = 1 ORDER BY `id_shop` ASC'
        );

        return $theme ? (string) $theme : null;
    }

    /**
     * Placeholders are not decoration: {shop_name} is substituted when the mail
     * is sent, [1]…[/1] carry the inline markup, %s slots are checked by
     * PrestaShop itself. Dropping one silently breaks the email.
     *
     * @return array<int, string>
     */
    private function missingTokens($value, array $tokens)
    {
        $missing = [];
        foreach ($tokens as $token) {
            if (strpos($value, $token) === false) {
                $missing[] = $token;
            }
        }

        return $missing;
    }

    /**
     * Removes the compiled catalogues so the next read rebuilds from database.
     * Only catalogue files are touched — clearing the whole cache from a
     * non-www-data account is a known way to break the compiled container.
     *
     * @return int number of files removed
     */
    public function clearTranslationCache()
    {
        $removed = 0;
        foreach (self::CACHE_GLOBS as $pattern) {
            foreach ((array) glob(_PS_ROOT_DIR_ . '/' . $pattern, GLOB_ONLYDIR) as $dir) {
                foreach ((array) glob($dir . '/catalogue*') as $file) {
                    if (is_file($file) && @unlink($file)) {
                        ++$removed;
                    }
                }
            }
        }

        return $removed;
    }
}

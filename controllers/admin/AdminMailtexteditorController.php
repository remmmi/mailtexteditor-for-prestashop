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

require_once _PS_MODULE_DIR_ . 'mailtexteditor/classes/MailtexteditorCatalog.php';
require_once _PS_MODULE_DIR_ . 'mailtexteditor/classes/MailtexteditorWriter.php';
require_once _PS_MODULE_DIR_ . 'mailtexteditor/classes/MailtexteditorGenerator.php';
require_once _PS_MODULE_DIR_ . 'mailtexteditor/classes/MailtexteditorDocument.php';
require_once _PS_MODULE_DIR_ . 'mailtexteditor/classes/MailtexteditorSwitch.php';

/**
 * One screen: pick an email, edit its subject and body in every language, save.
 *
 * Saving does three things in order — write to the translation catalogue, drop
 * the compiled catalogue caches, regenerate the mail files. The order matters:
 * generation reads the catalogue, and the catalogue is only rebuilt once its
 * cache is gone.
 */
class AdminMailtexteditorController extends ModuleAdminController
{
    /** @var MailtexteditorCatalog */
    private $catalog;

    /** @var MailtexteditorGenerator */
    private $generator;

    /** @var MailtexteditorSwitch */
    private $switch;

    public function __construct()
    {
        $this->bootstrap = true;
        parent::__construct();

        $this->catalog = new MailtexteditorCatalog();
        $this->generator = new MailtexteditorGenerator();
        $this->switch = new MailtexteditorSwitch();
    }

    public function initContent()
    {
        if (Tools::getValue('action') === 'preview') {
            $this->renderPreview();
        }

        parent::initContent();

        $languages = $this->getEditableLanguages();
        $mails = $this->withStatuses($this->catalog->getMails());
        $template = $this->resolveTemplate($mails);

        if (Tools::getValue('regen')) {
            $this->runRegeneration((int) Tools::getValue('saved'), $languages);
        }

        $strings = $template ? $this->catalog->getStrings($template, $languages) : [];

        $this->context->smarty->assign([
            'mte_languages' => $languages,
            'mte_mails' => $mails,
            'mte_template' => $template,
            'mte_theme' => $this->catalog->getTheme(),
            'mte_current' => $this->getCurrentMail($mails, $template),
            'mte_subject' => $template ? $this->catalog->getSubject($template, $languages) : null,
            'mte_strings' => $strings,
            'mte_documents' => $this->composeDocuments($strings, $languages),
            'mte_blocked' => $template ? $this->switch->isBlocked($template) : false,
            'mte_native' => $template ? $this->switch->getNativeSettings($template) : null,
            'mte_blocked_count' => count($this->switch->getBlocked()),
            'mte_total_count' => count($mails),
            'mte_snapshot' => $this->switch->getSnapshot(),
            'mte_health' => $this->generator->getHealth($languages),
            'mte_legend' => $this->buildLegend($strings),
            'mte_marker' => MailtexteditorDocument::MARKER,
            'mte_generated' => $template ? $this->generator->getGeneratedTimes($template, $languages) : [],
            'mte_base_url' => $this->context->link->getAdminLink('AdminMailtexteditor'),
            'mte_token' => $this->token,
        ]);

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'mailtexteditor/views/templates/admin/editor.tpl'
        );

        $this->context->smarty->assign('content', $this->content);
    }

    public function postProcess()
    {
        if (Tools::isSubmit('mte_regen')) {
            return $this->handleRegen();
        }

        if (Tools::isSubmit('mte_bulk')) {
            return $this->handleBulk();
        }

        if (!Tools::isSubmit('mte_save')) {
            return parent::postProcess();
        }

        $template = $this->sanitizeTemplate(Tools::getValue('template'));
        if ($template === null) {
            $this->errors[] = $this->l('Unknown email.');

            return false;
        }

        $this->handleSwitch($template);

        $languages = $this->getEditableLanguages();
        $writer = new MailtexteditorWriter();
        $saved = 0;

        $fields = $this->collectFields($template, $languages);

        // A document that fails to parse aborts the whole save: writing the
        // languages that happened to parse would leave the email half updated.
        if ($this->errors) {
            return false;
        }

        foreach ($fields as $field) {
            if ($field['value'] === $field['current']) {
                continue;
            }
            if ($writer->save($field['domain'], $field['key'], $field['value'], $field['id_lang'], $field['tokens'])) {
                ++$saved;
            }
        }

        foreach ($writer->getErrors() as $error) {
            $this->errors[] = $error;
        }

        if ($saved === 0) {
            if (!$this->errors) {
                $this->confirmations[] = $this->l('Nothing to save.');
            }

            return false;
        }

        // Nothing invalidates the compiled catalogue when the database changes,
        // so this purge is what makes the new wording readable at all.
        $writer->clearTranslationCache();

        if ($this->errors) {
            return false;
        }

        // Regeneration happens in the NEXT request, on purpose: the translator
        // keeps its catalogue in memory for the whole request, so generating
        // here would write the wording we just replaced.
        Tools::redirectAdmin(
            $this->context->link->getAdminLink('AdminMailtexteditor')
            . '&template=' . urlencode($template)
            . '&regen=1&saved=' . (int) $saved
        );

        return true;
    }

    /**
     * Tags each entry of the picker with its sending status, so the dropdown
     * shows at a glance which emails still go out.
     *
     * @param array<int, array> $mails
     *
     * @return array<int, array>
     */
    private function withStatuses(array $mails)
    {
        $statuses = $this->switch->getStatuses(array_column($mails, 'template'));

        foreach ($mails as $i => $mail) {
            $mails[$i]['status'] = isset($statuses[$mail['template']])
                ? $statuses[$mail['template']]
                : 'on';
        }

        return $mails;
    }

    /**
     * Rebuilds the mail files of one language on demand.
     *
     * Separate from saving because the two problems are different: saving
     * pushes new wording out, this repairs files that were never written for
     * a language in the first place.
     */
    private function handleRegen()
    {
        $iso = Tools::getValue('mte_regen');
        $language = null;
        foreach ($this->getEditableLanguages() as $lang) {
            if ($lang['iso_code'] === $iso) {
                $language = $lang;
            }
        }

        if ($language === null) {
            $this->errors[] = $this->l('Unknown language.');

            return false;
        }

        if ($this->generator->generate([$language['locale']])) {
            $this->confirmations[] = sprintf(
                $this->l('Mail files rebuilt for %s.'),
                $language['name']
            );

            return true;
        }

        foreach ($this->generator->getErrors() as $error) {
            $this->errors[] = $error;
        }

        return false;
    }

    /**
     * The three shop-wide actions: block everything, unblock everything, or
     * hand the shop back the sending state it had before this module existed.
     */
    private function handleBulk()
    {
        $action = Tools::getValue('mte_bulk');

        if ($action === 'block_all' || $action === 'unblock_all') {
            $blocked = $action === 'block_all';
            $templates = array_column($this->catalog->getMails(), 'template');
            $n = $this->switch->setAll($templates, $blocked);
            $this->confirmations[] = $blocked
                ? sprintf($this->l('%d email(s) blocked. No transactional mail will be sent.'), $n)
                : sprintf($this->l('%d email(s) unblocked.'), $n);

            return true;
        }

        if ($action === 'restore') {
            $restored = $this->switch->restoreSnapshot();
            if ($restored === null) {
                $this->errors[] = $this->l('No original state was recorded — nothing to restore.');

                return false;
            }
            $this->confirmations[] = sprintf(
                $this->l('Original state restored: %d native setting(s) put back, nothing blocked any more.'),
                $restored
            );

            return true;
        }

        return false;
    }

    /**
     * Applies the on/off switch, and mirrors it into PrestaShop's own settings
     * only when the merchant ticked the box asking for it.
     */
    private function handleSwitch($template)
    {
        $blocked = (bool) Tools::getValue('mte_blocked');
        $was = $this->switch->isBlocked($template);

        if ($blocked !== $was) {
            $this->switch->setBlocked($template, $blocked);
            $this->confirmations[] = $blocked
                ? $this->l('Sending disabled for this email.')
                : $this->l('Sending enabled for this email.');
        }

        if (!Tools::getValue('mte_apply_native')) {
            return;
        }

        $changed = $this->switch->applyToNative($template, $blocked);
        if ($changed > 0) {
            $this->confirmations[] = sprintf(
                $this->l('%d native setting(s) updated accordingly.'),
                $changed
            );
        }
    }

    /**
     * One editable document per language, keyed by language id. Repopulated
     * from the submitted text after a failed save, so nothing typed is lost.
     *
     * @return array<int, string>
     */
    private function composeDocuments(array $strings, array $languages)
    {
        $document = new MailtexteditorDocument();
        $documents = [];

        foreach ($languages as $lang) {
            $idLang = (int) $lang['id_lang'];
            $posted = Tools::getValue('body_' . $idLang, null);
            $documents[$idLang] = $posted !== null && $this->errors
                ? (string) $posted
                : $document->compose($strings, $idLang);
        }

        return $documents;
    }

    /**
     * Segments worth flagging before editing: those shared with other emails.
     *
     * @return array<int, array>
     */
    private function buildLegend(array $strings)
    {
        $legend = [];
        foreach ($strings as $index => $string) {
            if ($string['shared'] > 0) {
                $legend[] = ['number' => $index + 1, 'shared' => (int) $string['shared']];
            }
        }

        return $legend;
    }

    /**
     * Second half of the save: rebuild the mail files from the freshly written
     * catalogue. Runs on the redirected GET, where the translator is new.
     */
    private function runRegeneration($saved, array $languages)
    {
        if ($this->generator->generate($this->getLocales($languages))) {
            $this->confirmations[] = $saved > 0
                ? sprintf($this->l('%d text(s) saved, mail files regenerated.'), $saved)
                : $this->l('Mail files regenerated.');

            return;
        }

        foreach ($this->generator->getErrors() as $error) {
            $this->errors[] = $error;
        }
    }

    /**
     * Collects the submitted subject and body fields, each with the metadata
     * needed to validate and store it.
     *
     * @return array<int, array>
     */
    private function collectFields($template, array $languages)
    {
        $fields = [];

        $subject = $this->catalog->getSubject($template, $languages);
        if ($subject !== null) {
            foreach ($languages as $lang) {
                $idLang = (int) $lang['id_lang'];
                $posted = Tools::getValue('subject_' . $idLang, null);
                if ($posted === null) {
                    continue;
                }
                $fields[] = [
                    'domain' => $subject['domain'],
                    'key' => $subject['key'],
                    'tokens' => $subject['tokens'],
                    'id_lang' => $idLang,
                    'value' => trim((string) $posted),
                    'current' => $subject['values'][$idLang]['value'],
                ];
            }
        }

        // The body arrives as one document per language, not as one field per
        // string: it is re-split here, each segment landing back on the string
        // its marker designates.
        $strings = $this->catalog->getStrings($template, $languages);
        foreach ($languages as $lang) {
            $idLang = (int) $lang['id_lang'];
            $posted = Tools::getValue('body_' . $idLang, null);
            if ($posted === null) {
                continue;
            }

            $document = new MailtexteditorDocument();
            $segments = $document->parse($posted, $strings);

            if ($segments === null) {
                foreach ($document->getErrors() as $error) {
                    $this->errors[] = sprintf('%s : %s', $lang['name'], $error);
                }

                continue;
            }

            foreach ($strings as $index => $string) {
                $fields[] = [
                    'domain' => $string['domain'],
                    'key' => $string['key'],
                    'tokens' => $string['tokens'],
                    'id_lang' => $idLang,
                    'value' => $segments[$index],
                    'current' => $string['values'][$idLang]['value'],
                ];
            }
        }

        return $fields;
    }

    /**
     * Serves the generated file for one language, framed by the editor.
     * Reading the file rather than rendering avoids polluting the shared
     * renderer, and shows the mail exactly as it will be sent.
     */
    private function renderPreview()
    {
        $template = $this->sanitizeTemplate(Tools::getValue('template'));
        $iso = Tools::getValue('iso');

        $language = null;
        foreach ($this->getEditableLanguages() as $lang) {
            if ($lang['iso_code'] === $iso) {
                $language = $lang;
            }
        }

        if ($template === null || $language === null) {
            header('HTTP/1.1 404 Not Found');
            exit;
        }

        // Live render first: it reflects the catalogue as it stands, without
        // waiting for a regeneration. The generated file is the fallback.
        $html = $this->generator->render($template, $language['locale']);
        if ($html === null) {
            $html = $this->generator->readGenerated($template, $iso);
        }

        header('Content-Type: text/html; charset=utf-8');
        header('X-Frame-Options: SAMEORIGIN');

        if ($html === null) {
            echo '<!doctype html><html lang="fr"><meta charset="utf-8"><body style="font:14px system-ui;padding:2rem;color:#555">'
                . 'Apercu indisponible pour cette langue.'
                . '</body></html>';
            exit;
        }

        echo $html;
        exit;
    }

    /**
     * Rejects anything that is not a known template name, which also keeps the
     * value away from the filesystem paths built downstream.
     *
     * @return string|null
     */
    private function sanitizeTemplate($template)
    {
        $template = (string) $template;
        foreach ($this->catalog->getMails() as $mail) {
            if ($mail['template'] === $template) {
                return $template;
            }
        }

        return null;
    }

    private function resolveTemplate(array $mails)
    {
        $requested = $this->sanitizeTemplate(Tools::getValue('template'));
        if ($requested !== null) {
            return $requested;
        }

        return isset($mails[0]) ? $mails[0]['template'] : null;
    }

    private function getCurrentMail(array $mails, $template)
    {
        foreach ($mails as $mail) {
            if ($mail['template'] === $template) {
                return $mail;
            }
        }

        return null;
    }

    /**
     * @return array<int, array>
     */
    private function getEditableLanguages()
    {
        $languages = Language::getLanguages(true);

        // Editing order asked for by the shop owner, which is not the id order.
        $wanted = ['fr' => 0, 'en' => 1, 'it' => 2];
        usort($languages, function ($a, $b) use ($wanted) {
            $ra = isset($wanted[$a['iso_code']]) ? $wanted[$a['iso_code']] : 99;
            $rb = isset($wanted[$b['iso_code']]) ? $wanted[$b['iso_code']] : 99;

            return $ra === $rb ? strcmp($a['iso_code'], $b['iso_code']) : $ra - $rb;
        });

        return $languages;
    }

    /**
     * @return array<int, string>
     */
    private function getLocales(array $languages)
    {
        $locales = [];
        foreach ($languages as $lang) {
            if (!empty($lang['locale'])) {
                $locales[] = $lang['locale'];
            }
        }

        return $locales;
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);
        $this->addCSS($this->module->getPathUri() . 'views/css/mailtexteditor.css');
        $this->addJS($this->module->getPathUri() . 'views/js/mailtexteditor.js');
    }
}

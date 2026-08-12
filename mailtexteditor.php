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
 * Back-office editor for transactional email texts.
 *
 * PrestaShop stores email wording as translation strings, scattered across
 * hundreds of entries with no grouping. This module gathers the strings that
 * belong to one email, shows every language side by side, writes the result
 * back to the translation catalogue and regenerates the mail files.
 */
require_once __DIR__ . '/classes/MailtexteditorSwitch.php';

class Mailtexteditor extends Module
{
    const CONTROLLER = 'AdminMailtexteditor';

    public function __construct()
    {
        $this->name = 'mailtexteditor';
        $this->version = '1.3.0';
        $this->author = 'LCM';
        $this->tab = 'administration';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '9.0.0', 'max' => '9.99.99'];

        parent::__construct();

        $this->displayName = $this->l('Transactional email text editor');
        $this->description = $this->l('Edit the subject and body of transactional emails in every language, then regenerate the mail files.');
        $this->confirmUninstall = $this->l('Uninstall? Texts already saved remain in the database.');
    }

    public function install()
    {
        // Recorded before anything is touched: this is what "restore" hands back.
        (new MailtexteditorSwitch())->captureSnapshot();

        return parent::install()
            && $this->installTab()
            && $this->registerHook('actionEmailSendBefore');
    }

    /**
     * Stops an email the merchant switched off.
     *
     * Mail::Send reduces every hook return value and aborts as soon as one is
     * false, so returning false here is what actually prevents the send. It is
     * the only lever that covers every template: most of them have no native
     * on/off setting at all.
     *
     * Anything other than an explicit false lets the mail through, which is
     * why the default return is true rather than null.
     *
     * @param array $params
     *
     * @return bool
     */
    public function hookActionEmailSendBefore(array $params)
    {
        if (empty($params['template'])) {
            return true;
        }

        $switch = new MailtexteditorSwitch();

        return !$switch->isBlocked((string) $params['template']);
    }

    public function uninstall()
    {
        $this->uninstallTab();

        return parent::uninstall();
    }

    /**
     * The tab is what lets the dispatcher find a module-owned admin controller:
     * it reads `Tab::module` to know which folder to look in. Placed under
     * "Apparence", next to PrestaShop's own Email Theme screen.
     */
    public function installTab()
    {
        if (Tab::getIdFromClassName(self::CONTROLLER)) {
            return true;
        }

        $tab = new Tab();
        $tab->class_name = self::CONTROLLER;
        $tab->module = $this->name;
        $tab->id_parent = (int) Tab::getIdFromClassName('AdminParentThemes');
        $tab->active = 1;
        $tab->icon = 'mail';
        foreach (Language::getLanguages(false) as $lang) {
            $tab->name[(int) $lang['id_lang']] = 'Textes des mails';
        }

        return (bool) $tab->add();
    }

    public function uninstallTab()
    {
        $idTab = (int) Tab::getIdFromClassName(self::CONTROLLER);
        if ($idTab) {
            $tab = new Tab($idTab);

            return (bool) $tab->delete();
        }

        return true;
    }

    /**
     * Sends the user straight to the editor instead of an empty settings page.
     */
    public function getContent()
    {
        Tools::redirectAdmin($this->context->link->getAdminLink(self::CONTROLLER));
    }
}

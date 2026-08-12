<?php
/**
 * mailtexteditor — Transactional email text editor for PrestaShop
 *
 * Copyright (c) 2024-2026 LCM (Le Coin Montagne)
 *
 * Licensed under the Apache License, Version 2.0, with the Commons Clause
 * restriction: you may use and modify this software, including commercially,
 * but you may not sell it. See LICENSE.md bundled with this package.
 *
 * @author    LCM
 * @copyright Copyright (c) 2024-2026 LCM
 * @license   Apache-2.0 WITH Commons-Clause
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
class Mailtexteditor extends Module
{
    const CONTROLLER = 'AdminMailtexteditor';

    public function __construct()
    {
        $this->name = 'mailtexteditor';
        $this->version = '1.0.0';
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
        return parent::install() && $this->installTab();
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

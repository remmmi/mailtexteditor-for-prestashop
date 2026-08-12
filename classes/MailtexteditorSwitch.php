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
 * Turns one email on or off, and reports what PrestaShop's own settings say
 * about it.
 *
 * The switch itself works through the actionEmailSendBefore hook, which stops
 * Mail::Send when a module returns false. That is the only mechanism covering
 * every email: most templates (order_conf, password, in_transit…) have no
 * native on/off setting at all.
 *
 * Native settings are mirrored, never overwritten silently. The mapping is not
 * one to one — "shipped" is used by three order statuses on a typical shop —
 * so blindly propagating a single checkbox would erase distinctions the
 * merchant made on purpose. This class reports them; the screen decides what
 * to show, and the merchant decides what to change.
 */
class MailtexteditorSwitch
{
    /** Templates whose sending is disabled, as a JSON list. */
    const KEY = 'MAILTEXTEDITOR_BLOCKED';

    /** Native sending state as it was before this module touched anything. */
    const SNAPSHOT = 'MAILTEXTEDITOR_SNAPSHOT';

    /**
     * Templates that do have a native on/off configuration key.
     * A key set to '0' means "do not send" in PrestaShop's own settings.
     */
    const NATIVE_CONFIG = [
        'account' => ['PS_CUSTOMER_CREATION_EMAIL'],
        'contact_form' => ['CONTACTFORM_SEND_CONFIRMATION_EMAIL'],
        'contact' => ['CONTACTFORM_SEND_NOTIFICATION_EMAIL'],
        'newsletter' => ['NW_CONFIRMATION_EMAIL', 'NW_VERIFICATION_EMAIL'],
    ];

    /**
     * @return array<int, string>
     */
    public function getBlocked()
    {
        $raw = Configuration::get(self::KEY);
        if (!$raw) {
            return [];
        }
        $list = json_decode($raw, true);

        return is_array($list) ? $list : [];
    }

    /**
     * @param string $template
     *
     * @return bool
     */
    public function isBlocked($template)
    {
        return in_array($template, $this->getBlocked(), true);
    }

    /**
     * @param string $template
     * @param bool $blocked
     *
     * @return bool
     */
    public function setBlocked($template, $blocked)
    {
        $list = $this->getBlocked();
        $list = array_values(array_diff($list, [$template]));
        if ($blocked) {
            $list[] = $template;
        }
        sort($list);

        return (bool) Configuration::updateValue(self::KEY, json_encode($list));
    }

    /**
     * What PrestaShop's own settings say about this email.
     *
     * @param string $template
     *
     * @return array{states: array<int, array>, config: array<int, array>, divergent: bool}
     */
    public function getNativeSettings($template)
    {
        $states = $this->getStates($template);
        $config = [];

        if (isset(self::NATIVE_CONFIG[$template])) {
            foreach (self::NATIVE_CONFIG[$template] as $key) {
                $config[] = [
                    'key' => $key,
                    'enabled' => (bool) Configuration::get($key),
                ];
            }
        }

        // Divergent = the native settings do not all agree, so no single
        // checkbox can represent them without losing something.
        $flags = array_merge(
            array_column($states, 'enabled'),
            array_column($config, 'enabled')
        );
        $divergent = count($flags) > 1 && count(array_unique($flags)) > 1;

        return ['states' => $states, 'config' => $config, 'divergent' => $divergent];
    }

    /**
     * Applies the switch to the native settings as well. Only called when the
     * merchant explicitly asks for it, since it can flatten distinctions
     * between order statuses sharing one template.
     *
     * @param string $template
     * @param bool $blocked
     *
     * @return int number of native settings changed
     */
    public function applyToNative($template, $blocked)
    {
        $changed = 0;
        $value = $blocked ? 0 : 1;

        foreach ($this->getStates($template) as $state) {
            if ($state['enabled'] === (bool) $value) {
                continue;
            }
            $ok = Db::getInstance()->update(
                'order_state',
                ['send_email' => (int) $value],
                '`id_order_state` = ' . (int) $state['id']
            );
            if ($ok) {
                ++$changed;
            }
        }

        if (isset(self::NATIVE_CONFIG[$template])) {
            foreach (self::NATIVE_CONFIG[$template] as $key) {
                if ((bool) Configuration::get($key) === (bool) $value) {
                    continue;
                }
                if (Configuration::updateValue($key, $value)) {
                    ++$changed;
                }
            }
        }

        return $changed;
    }

    /**
     * Blocks or unblocks every template at once.
     *
     * @param array<int, string> $templates
     * @param bool $blocked
     *
     * @return int templates affected
     */
    public function setAll(array $templates, $blocked)
    {
        $before = $this->getBlocked();
        $after = $blocked ? array_values(array_unique($templates)) : [];
        sort($after);
        Configuration::updateValue(self::KEY, json_encode($after));

        return $blocked ? count(array_diff($after, $before)) : count($before);
    }

    /**
     * Records the native sending state so it can be handed back later.
     *
     * Taken at install time, before anything is touched: its whole value is
     * being the state the shop had before this module existed, so it is never
     * overwritten afterwards.
     *
     * @param bool $force
     *
     * @return bool true when a snapshot was written
     */
    public function captureSnapshot($force = false)
    {
        if (!$force && $this->hasSnapshot()) {
            return false;
        }

        $states = [];
        $rows = Db::getInstance()->executeS(
            'SELECT `id_order_state`, `send_email` FROM `' . _DB_PREFIX_ . 'order_state` WHERE `deleted` = 0'
        );
        foreach ((array) $rows as $row) {
            $states[(int) $row['id_order_state']] = (int) $row['send_email'];
        }

        $config = [];
        foreach (self::NATIVE_CONFIG as $keys) {
            foreach ($keys as $key) {
                $config[$key] = (int) Configuration::get($key);
            }
        }

        return (bool) Configuration::updateValue(self::SNAPSHOT, json_encode([
            'taken_at' => date('Y-m-d H:i:s'),
            'states' => $states,
            'config' => $config,
        ]));
    }

    /**
     * @return bool
     */
    public function hasSnapshot()
    {
        $raw = Configuration::get(self::SNAPSHOT);

        return $raw && is_array(json_decode($raw, true));
    }

    /**
     * @return array|null
     */
    public function getSnapshot()
    {
        $raw = Configuration::get(self::SNAPSHOT);
        $data = $raw ? json_decode($raw, true) : null;

        return is_array($data) ? $data : null;
    }

    /**
     * Puts the shop back where it was before this module: native settings as
     * recorded, and nothing blocked.
     *
     * @return int|null settings restored, null when there is no snapshot
     */
    public function restoreSnapshot()
    {
        $snap = $this->getSnapshot();
        if ($snap === null) {
            return null;
        }

        $restored = 0;
        $states = isset($snap['states']) ? (array) $snap['states'] : [];
        $config = isset($snap['config']) ? (array) $snap['config'] : [];

        foreach ($states as $id => $send) {
            $current = Db::getInstance()->getValue(
                'SELECT `send_email` FROM `' . _DB_PREFIX_ . 'order_state` WHERE `id_order_state` = ' . (int) $id
            );
            if ($current === false || (int) $current === (int) $send) {
                continue;
            }
            if (Db::getInstance()->update('order_state', ['send_email' => (int) $send], '`id_order_state` = ' . (int) $id)) {
                ++$restored;
            }
        }

        foreach ($config as $key => $value) {
            if ((int) Configuration::get($key) === (int) $value) {
                continue;
            }
            if (Configuration::updateValue($key, (int) $value)) {
                ++$restored;
            }
        }

        Configuration::updateValue(self::KEY, json_encode([]));

        return $restored;
    }

    /**
     * Sending status of many templates at once, for the picker.
     *
     * Three values, answering "will this email go out?":
     *   off     — blocked here, or every native setting that governs it is off
     *   partial — some of its order statuses send it, others do not
     *   on      — nothing stops it
     *
     * Deliberately one query for the whole list: asking per template turned
     * into 41 round trips just to draw the dropdown.
     *
     * @param array<int, string> $templates
     *
     * @return array<string, string>
     */
    public function getStatuses(array $templates)
    {
        $blocked = $this->getBlocked();

        $flags = [];
        $rows = Db::getInstance()->executeS(
            'SELECT sl.`template`, s.`send_email`
             FROM `' . _DB_PREFIX_ . 'order_state` s
             INNER JOIN `' . _DB_PREFIX_ . 'order_state_lang` sl
                ON sl.`id_order_state` = s.`id_order_state`
               AND sl.`id_lang` = ' . (int) Configuration::get('PS_LANG_DEFAULT') . '
             WHERE s.`deleted` = 0 AND sl.`template` <> ""'
        );
        foreach ((array) $rows as $row) {
            $flags[$row['template']][] = (bool) $row['send_email'];
        }

        foreach (self::NATIVE_CONFIG as $template => $keys) {
            foreach ($keys as $key) {
                $flags[$template][] = (bool) Configuration::get($key);
            }
        }

        $statuses = [];
        foreach ($templates as $template) {
            if (in_array($template, $blocked, true)) {
                $statuses[$template] = 'off';

                continue;
            }

            $own = isset($flags[$template]) ? $flags[$template] : [];
            if (!$own) {
                $statuses[$template] = 'on';

                continue;
            }

            $active = count(array_filter($own));
            if ($active === 0) {
                $statuses[$template] = 'off';
            } elseif ($active === count($own)) {
                $statuses[$template] = 'on';
            } else {
                $statuses[$template] = 'partial';
            }
        }

        return $statuses;
    }

    /**
     * Order statuses that send this template, with their own send_email flag.
     *
     * @param string $template
     *
     * @return array<int, array>
     */
    private function getStates($template)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT s.`id_order_state` AS id, s.`send_email`, sl.`name`
             FROM `' . _DB_PREFIX_ . 'order_state` s
             INNER JOIN `' . _DB_PREFIX_ . 'order_state_lang` sl
                ON sl.`id_order_state` = s.`id_order_state`
               AND sl.`id_lang` = ' . (int) Configuration::get('PS_LANG_DEFAULT') . '
             WHERE s.`deleted` = 0 AND sl.`template` = "' . pSQL($template) . '"
             ORDER BY s.`id_order_state`'
        );

        $states = [];
        foreach ((array) $rows as $row) {
            $name = trim($row['name']);
            $states[] = [
                'id' => (int) $row['id'],
                'name' => $name === '' || $name === '--' ? '#' . (int) $row['id'] : $name,
                'enabled' => (bool) $row['send_email'],
            ];
        }

        return $states;
    }
}

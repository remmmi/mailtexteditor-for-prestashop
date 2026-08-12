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

use PrestaShop\PrestaShop\Adapter\SymfonyContainer;
use PrestaShop\PrestaShop\Core\Domain\MailTemplate\Command\GenerateThemeMailTemplatesCommand;
use PrestaShop\PrestaShop\Core\MailTemplate\MailTemplateInterface;
use PrestaShop\PrestaShop\Core\MailTemplate\Transformation\MailVariablesTransformation;

/**
 * Regenerates the mail files after the wording has changed, and serves the
 * generated file back for preview.
 *
 * Preview reads the generated file on purpose instead of rendering a fresh
 * one. PrestaShop's mail renderer is a shared service whose transformations
 * are never reset: rendering a preview and then generating within the same
 * PHP request writes template files polluted with the preview's sample data.
 * Reading the file avoids that trap entirely — and shows exactly what will be
 * sent, rather than an approximation of it.
 */
class MailtexteditorGenerator
{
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
     * Regenerates every mail template for the given locales.
     *
     * Subjects are deliberately not part of this: they are resolved in PHP when
     * the mail is sent, so a database write plus a cache purge is enough for
     * them — regenerating would change nothing.
     *
     * @param array<int, string> $locales
     *
     * @return bool
     */
    public function generate(array $locales)
    {
        $container = SymfonyContainer::getInstance();
        if ($container === null || !$container->has('prestashop.core.command_bus')) {
            $this->errors[] = 'Bus de commandes indisponible : la regeneration doit etre lancee depuis le back-office.';

            return false;
        }

        if (!class_exists(GenerateThemeMailTemplatesCommand::class)) {
            $this->errors[] = 'Commande de generation introuvable dans cette version de PrestaShop.';

            return false;
        }

        $theme = Configuration::get('PS_MAIL_THEME') ?: 'modern';
        $bus = $container->get('prestashop.core.command_bus');
        $ok = true;

        foreach ($locales as $locale) {
            try {
                // Empty output folders keep the handler's defaults (mails/ and
                // modules/). overwrite = true, otherwise each file is skipped
                // individually and the folder ends up half updated.
                $bus->handle(new GenerateThemeMailTemplatesCommand($theme, $locale, true, '', ''));
            } catch (Exception $e) {
                $ok = false;
                $this->errors[] = sprintf('Regeneration %s : %s', $locale, $e->getMessage());
            }
        }

        return $ok;
    }

    /**
     * Sample values for the mail variables, so the preview reads like a real
     * message instead of a form full of braces. PrestaShop's own preview
     * builder is not a public service, hence this short table.
     *
     * @return array<string, string>
     */
    private function getSampleVariables()
    {
        $shop = Configuration::get('PS_SHOP_NAME');
        $url = Tools::getShopDomainSsl(true);

        return [
            '{firstname}' => 'Camille',
            '{lastname}' => 'Durand',
            '{email}' => 'camille.durand@example.com',
            '{shop_name}' => $shop,
            '{shop_url}' => $url,
            '{shop_logo}' => $url . '/img/' . Configuration::get('PS_LOGO'),
            '{order_name}' => 'ABCDEFGHI',
            '{date}' => Tools::displayDate(date('Y-m-d H:i:s')),
            '{payment}' => 'Carte bancaire',
            '{carrier}' => 'Colissimo Domicile',
            '{total_paid}' => '149,90 €',
            '{total_products}' => '134,90 €',
            '{total_shipping}' => '15,00 €',
            '{total_discounts}' => '0,00 €',
            '{total_tax_paid}' => '24,98 €',
            '{history_url}' => $url . '/historique-commandes',
            '{guest_tracking_url}' => $url . '/suivi-commande',
            '{my_account_url}' => $url . '/mon-compte',
        ];
    }

    /**
     * Renders one mail layout live, without writing anything.
     *
     * Safe only because it runs in its own request: the renderer is a shared
     * service whose transformations are never reset, so a render followed by a
     * generation in the same PHP process would write polluted files. Nothing
     * in this request generates.
     *
     * @param string $template
     * @param string $locale
     *
     * @return string|null null when the services are unavailable
     */
    public function render($template, $locale)
    {
        $container = SymfonyContainer::getInstance();
        if ($container === null
            || !$container->has('prestashop.core.mail_template.theme_catalog')
            || !$container->has('prestashop.core.mail_template.mail_template_renderer')
            || !$container->has('prestashop.core.admin.lang.repository')) {
            return null;
        }

        try {
            $themeName = Configuration::get('PS_MAIL_THEME') ?: 'modern';
            $theme = $container->get('prestashop.core.mail_template.theme_catalog')->getByName($themeName);

            $layout = null;
            foreach ($theme->getLayouts() as $candidate) {
                if ($candidate->getName() === $template) {
                    $layout = $candidate;

                    break;
                }
            }

            if ($layout === null) {
                return null;
            }

            $language = $container->get('prestashop.core.admin.lang.repository')
                ->getOneByLocaleOrIsoCode($locale);
            if ($language === null) {
                return null;
            }

            $renderer = $container->get('prestashop.core.mail_template.mail_template_renderer');
            $renderer->addTransformation(
                new MailVariablesTransformation(MailTemplateInterface::HTML_TYPE, $this->getSampleVariables())
            );

            return (string) $renderer->renderHtml($layout, $language);
        } catch (Exception $e) {
            $this->errors[] = 'Apercu : ' . $e->getMessage();

            return null;
        } catch (Throwable $e) {
            $this->errors[] = 'Apercu : ' . $e->getMessage();

            return null;
        }
    }

    /**
     * Path of the generated file for one template and one language.
     *
     * The folder uses the language ISO code ("fr"), not the locale ("fr-FR") —
     * the generator derives it from the Language object, not from the locale
     * string it was handed.
     *
     * @param string $template
     * @param string $iso
     *
     * @return string
     */
    public function getGeneratedPath($template, $iso)
    {
        return _PS_MAIL_DIR_ . $iso . '/' . $template . '.html';
    }

    /**
     * Generated HTML, or null when the file does not exist yet.
     *
     * @param string $template
     * @param string $iso
     *
     * @return string|null
     */
    public function readGenerated($template, $iso)
    {
        $path = $this->getGeneratedPath($template, $iso);
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }

        return (string) file_get_contents($path);
    }

    /**
     * When each language's file was last written, so the screen can show
     * whether a regeneration is still pending.
     *
     * @param string $template
     * @param array<int, array> $languages
     *
     * @return array<string, int|null>
     */
    public function getGeneratedTimes($template, array $languages)
    {
        $times = [];
        foreach ($languages as $lang) {
            $path = $this->getGeneratedPath($template, $lang['iso_code']);
            $times[$lang['iso_code']] = is_file($path) ? (int) filemtime($path) : null;
        }

        return $times;
    }
}

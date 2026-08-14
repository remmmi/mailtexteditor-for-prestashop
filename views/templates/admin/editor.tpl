{*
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
 *}
<div class="panel mte">
  <div class="panel-heading">
    <i class="icon-envelope"></i> {l s='Transactional email texts' mod='mailtexteditor'}
    <span class="badge mte__theme">{l s='theme' mod='mailtexteditor'} {$mte_theme|escape:'htmlall':'UTF-8'}</span>
  </div>

  <form method="post" action="{$mte_base_url|escape:'htmlall':'UTF-8'}" class="mte__bulk">
    <input type="hidden" name="token" value="{$mte_token|escape:'htmlall':'UTF-8'}">
    <span class="mte__bulk-title">{l s='Sending' mod='mailtexteditor'} <em>{l s='all emails' mod='mailtexteditor'}</em></span>
    <span class="mte__bulk-state" title="{l s='Emails suspended by this module. Others may still be silent because of a PrestaShop setting.' mod='mailtexteditor'}">
      {if $mte_blocked_count > 0}
        <span class="mte__badge mte__badge--off">{$mte_blocked_count|intval}</span>
        {l s='suspended here, out of' mod='mailtexteditor'} {$mte_total_count|intval}
      {else}
        <span class="mte__badge mte__badge--on">{l s='no suspension' mod='mailtexteditor'}</span>
      {/if}
    </span>
    <span class="mte__bulk-actions">
      <button type="submit" name="mte_bulk" value="block_all" class="btn btn-default btn-sm" title="{l s='Suspends every email from this module. Reversible, and it changes nothing in PrestaShop.' mod='mailtexteditor'}"
              onclick="return confirm('{l s='Block every transactional email? No mail will be sent until you unblock them.' mod='mailtexteditor' js=1}');">
        {l s='Suspend every email' mod='mailtexteditor'}
      </button>
      <button type="submit" name="mte_bulk" value="unblock_all" class="btn btn-default btn-sm" title="{l s='Lifts the suspensions on all emails at once. One disabled in PrestaShop itself stays silent.' mod='mailtexteditor'}"
              onclick="return confirm('{l s='Unblock every email?' mod='mailtexteditor' js=1}');">
        {l s='Lift every suspension' mod='mailtexteditor'}
      </button>
      <button type="submit" name="mte_bulk" value="restore" class="btn btn-default btn-sm mte__bulk-restore" title="{l s='The only action that writes into PrestaShop: order status flags and configuration keys go back to what they were when this module was installed, and every suspension is lifted.' mod='mailtexteditor'}"
              onclick="return confirm('{l s='Restore the sending state recorded when the module was installed? Native settings will be put back and nothing will stay blocked.' mod='mailtexteditor' js=1}');"
              {if !$mte_snapshot}disabled="disabled"{/if}>
        {l s='Restore install settings' mod='mailtexteditor'}
      </button>
    </span>
    {if $mte_snapshot}
      <span class="mte__bulk-snap" title="{l s='State recorded before the module changed anything' mod='mailtexteditor'}">
        {l s='original state recorded on' mod='mailtexteditor'} {$mte_snapshot.taken_at|escape:'htmlall':'UTF-8'}
      </span>
    {/if}
    <span class="mte__bulk-note">{l s='the first two act on this module only, the third also writes into PrestaShop' mod='mailtexteditor'}</span>
  </form>
  <form method="post" action="{$mte_base_url|escape:'htmlall':'UTF-8'}" class="mte__files">
    <input type="hidden" name="token" value="{$mte_token|escape:'htmlall':'UTF-8'}">
    <span class="mte__files-note">{l s='what is actually sent' mod='mailtexteditor'}</span>
    <span class="mte__files-title" title="{l s='The files actually sent. PrestaShop reads them at send time; the translation catalogue is only used to build them.' mod='mailtexteditor'}">{l s='Mail files' mod='mailtexteditor'}</span>
    {foreach from=$mte_health item=lang}
      <span class="mte__file{if $lang.twin} mte__file--twin{/if}">
        <span class="mte__iso">{$lang.iso|escape:'htmlall':'UTF-8'|upper}</span>
        {if $lang.twin}
          <strong>{l s='same files as' mod='mailtexteditor'} {$lang.twin|escape:'htmlall':'UTF-8'|upper}</strong>
          &mdash; {l s='this language was never generated' mod='mailtexteditor'}
        {elseif $lang.count}
          {$lang.count|intval} {l s='files' mod='mailtexteditor'}
          <span class="mte__file-date">{$lang.generated_at|date_format:"%d/%m/%Y"}</span>
        {else}
          <strong>{l s='no file' mod='mailtexteditor'}</strong>
        {/if}
      </span>
    {/foreach}
    <button type="submit" name="mte_regen" value="all" class="btn btn-default btn-sm"
            title="{l s='Rebuilds the mail files of every language from the current translations. Takes about ten seconds. Use it when a language was never generated, or after editing translations elsewhere.' mod='mailtexteditor'}">
      {l s='Rebuild the files' mod='mailtexteditor'}
    </button>
  </form>

  <form method="get" action="{$mte_base_url|escape:'htmlall':'UTF-8'}" class="mte__picker">
    <input type="hidden" name="controller" value="AdminMailtexteditor">
    <input type="hidden" name="token" value="{$mte_token|escape:'htmlall':'UTF-8'}">
    <label for="mte-template" title="{l s='Pick the email to read and rewrite. The dot tells whether it currently goes out.' mod='mailtexteditor'}">{l s='Email to edit' mod='mailtexteditor'}</label>
    <select name="template" id="mte-template" class="fixed-width-xxl" onchange="this.form.submit()">
      {foreach from=$mte_mails item=mail}
        <option value="{$mail.template|escape:'htmlall':'UTF-8'}" class="mte-opt--{$mail.status|escape:'htmlall':'UTF-8'}"{if $mail.template == $mte_template} selected="selected"{/if}>
          {if $mail.status == 'off'}&#9675;{elseif $mail.status == 'partial'}&#9680;{else}&#9679;{/if}
          {if $mail.internal}{l s='[internal]' mod='mailtexteditor'} {/if}{$mail.template|escape:'htmlall':'UTF-8'}
          ({$mail.count|intval} {l s='segments' mod='mailtexteditor'}{if $mail.volume} — {$mail.volume|intval} {l s='sent' mod='mailtexteditor'}{/if})
        </option>
      {/foreach}
    </select>
    <noscript><button type="submit" class="btn btn-default">{l s='Open' mod='mailtexteditor'}</button></noscript>

    <ul class="mte__legend-dots">
      <li><span class="mte__glyph mte__glyph--on">&#9679;</span> {l s='this email goes out' mod='mailtexteditor'}</li>
      <li><span class="mte__glyph mte__glyph--partial">&#9680;</span> {l s='it goes out in some cases only' mod='mailtexteditor'}</li>
      <li><span class="mte__glyph mte__glyph--off">&#9675;</span> {l s='it never goes out' mod='mailtexteditor'}</li>
    </ul>
  </form>


  {if $mte_template}
    <form method="post" action="{$mte_base_url|escape:'htmlall':'UTF-8'}" class="mte__form">
      <input type="hidden" name="template" value="{$mte_template|escape:'htmlall':'UTF-8'}">
      <input type="hidden" name="token" value="{$mte_token|escape:'htmlall':'UTF-8'}">

      <div class="mte__head">
        <h3>{$mte_template|escape:'htmlall':'UTF-8'}</h3>
      </div>

      <div class="mte__switch{if $mte_blocked} mte__switch--off{/if}">
        <label class="mte__switch-main">
          <input type="checkbox" name="mte_blocked" value="1" title="{l s='Stops this one email, whatever triggers it. It works even for emails PrestaShop offers no setting for.' mod='mailtexteditor'}"{if $mte_blocked} checked="checked"{/if}>
          <strong>{l s='Suspend this email only' mod='mailtexteditor'}</strong> <code class="mte__switch-target">{$mte_template|escape:'htmlall':'UTF-8'}</code>
        </label>
        <p class="mte__switch-help">
          {l s='Stops it whatever triggers it, without touching any PrestaShop setting. Immediate and reversible.' mod='mailtexteditor'}
        </p>

        {if $mte_native && ($mte_native.states || $mte_native.config)}
          <div class="mte__native">
            <span class="mte__native-title">{l s="PrestaShop's own settings for this email:" mod='mailtexteditor'}</span>
            <ul>
              {foreach from=$mte_native.states item=state}
                <li>
                  <span class="mte__dot{if !$state.enabled} mte__dot--off{/if}"></span>
                  {l s='Order status' mod='mailtexteditor'} « {$state.name|escape:'htmlall':'UTF-8'} » —
                  {if $state.enabled}{l s='sends a mail' mod='mailtexteditor'}{else}{l s='does not send' mod='mailtexteditor'}{/if}
                </li>
              {/foreach}
              {foreach from=$mte_native.config item=cfg}
                <li>
                  <span class="mte__dot{if !$cfg.enabled} mte__dot--off{/if}"></span>
                  <code>{$cfg.key|escape:'htmlall':'UTF-8'}</code> —
                  {if $cfg.enabled}{l s='enabled' mod='mailtexteditor'}{else}{l s='disabled' mod='mailtexteditor'}{/if}
                </li>
              {/foreach}
            </ul>
            {if $mte_native.divergent}
              <p class="mte__native-warn">
                {l s='These settings disagree with each other: one checkbox cannot represent them without losing a distinction you made on purpose. Mirror them only if you mean to align them all.' mod='mailtexteditor'}
              </p>
            {/if}
            <label class="mte__native-apply">
              <input type="checkbox" name="mte_apply_native" value="1" title="{l s='Also writes the block into the PrestaShop settings listed above. Left unticked, those settings keep their current values.' mod='mailtexteditor'}">
              {l s='Also apply to these native settings' mod='mailtexteditor'}
            </label>
          </div>
        {else}
          <p class="mte__native-none">
            {l s='This email has no native on/off setting — the checkbox above is the only way to stop it.' mod='mailtexteditor'}
          </p>
        {/if}
      </div>

      {if $mte_current && $mte_current.order_state}
        <div class="alert alert-info mte__note">
          {l s='The subject of this email is the order status name' mod='mailtexteditor'}
          « {$mte_current.order_state|escape:'htmlall':'UTF-8'} » —
          {l s='it is edited under Orders > Statuses.' mod='mailtexteditor'}
        </div>
      {/if}

      {if $mte_subject}
        <div class="mte__block">
          <h4>{l s='Subject' mod='mailtexteditor'}</h4>
          <p class="mte__source">{$mte_subject.key|escape:'htmlall':'UTF-8'}</p>
          {if $mte_subject.tokens}
            <p class="mte__tokens">{l s='Keep as is:' mod='mailtexteditor'}
              {foreach from=$mte_subject.tokens item=token}<code>{$token|escape:'htmlall':'UTF-8'}</code> {/foreach}
            </p>
          {/if}
          <div class="mte__langs">
            {foreach from=$mte_languages item=lang}
              <div class="mte__lang">
                <label for="subject_{$lang.id_lang|intval}">
                  {$lang.name|escape:'htmlall':'UTF-8'}
                  {if $mte_subject.values[$lang.id_lang].overridden}<span class="mte__flag">{l s='modified' mod='mailtexteditor'}</span>{/if}
                </label>
                <input type="text" class="form-control" id="subject_{$lang.id_lang|intval}"
                       name="subject_{$lang.id_lang|intval}"
                       value="{$mte_subject.values[$lang.id_lang].value|escape:'htmlall':'UTF-8'}">
              </div>
            {/foreach}
          </div>
        </div>
      {/if}

      <div class="mte__block">
        <h4>{l s='Message body' mod='mailtexteditor'} <small>{$mte_strings|@count|intval} {l s='segments' mod='mailtexteditor'}</small></h4>

        {if $mte_strings}
          <details class="mte__howto" open>
            <summary>{l s='How this editor works' mod='mailtexteditor'}</summary>
            <p>
              {l s='The email reads and edits as one piece. Each line is a segment, preceded by its marker.' mod='mailtexteditor'}
              <code>{$mte_marker|escape:'htmlall':'UTF-8'}1</code>,
              <code>{$mte_marker|escape:'htmlall':'UTF-8'}2</code>&hellip;
            </p>
            <ul>
              <li>{l s='Keep the markers: they tell where each sentence belongs in the email. The text after the marker is yours.' mod='mailtexteditor'}</li>
              <li>{l s='Blank lines and wrapping are free: only the markers matter.' mod='mailtexteditor'}</li>
              <li>{l s='Keep the variables untouched:' mod='mailtexteditor'} <code>&#123;firstname&#125;</code>, <code>[1]</code>&hellip;<code>[/1]</code>, <code>%s</code>.</li>
            </ul>
            {if $mte_legend}
              <p class="mte__legend">
                {l s='Segments shared with other emails (editing one here edits it everywhere):' mod='mailtexteditor'}
                {foreach from=$mte_legend item=item name=lg}
                  <span class="mte__shared">{$mte_marker|escape:'htmlall':'UTF-8'}{$item.number|intval}</span>{if !$smarty.foreach.lg.last} {/if}
                {/foreach}
              </p>
            {/if}
          </details>

          <div class="mte__split">
            <div class="mte__editor">
              {foreach from=$mte_languages item=lang}
                <div class="mte__lang">
                  <label for="body_{$lang.id_lang|intval}">
                    <span class="mte__iso">{$lang.iso_code|escape:'htmlall':'UTF-8'|upper}</span>
                    {$lang.name|escape:'htmlall':'UTF-8'}
                  </label>
                  <textarea class="form-control mte__doc" rows="14" spellcheck="true"
                            id="body_{$lang.id_lang|intval}"
                            data-iso="{$lang.iso_code|escape:'htmlall':'UTF-8'}"
                            name="body_{$lang.id_lang|intval}">{$mte_documents[$lang.id_lang]|escape:'htmlall':'UTF-8'}</textarea>
                </div>
              {/foreach}
            </div>

            <div class="mte__preview">
              <div class="mte__preview-bar">
                <span class="mte__preview-title" title="{l s='The email rendered with sample data, from the texts already saved. Click a sentence to select it on the left.' mod='mailtexteditor'}">{l s='Preview' mod='mailtexteditor'}</span>
                <span class="mte__preview-tabs">
                  {foreach from=$mte_languages item=lang name=pv}
                    <button type="button"
                            class="btn btn-default btn-sm mte-preview-tab{if $smarty.foreach.pv.first} is-active{/if}"
                            data-iso="{$lang.iso_code|escape:'htmlall':'UTF-8'}"
                            data-src="{$mte_base_url|escape:'htmlall':'UTF-8'}&amp;action=preview&amp;template={$mte_template|escape:'url'}&amp;iso={$lang.iso_code|escape:'url'}">
                      {$lang.iso_code|escape:'htmlall':'UTF-8'|upper}
                    </button>
                  {/foreach}
                </span>
                <a class="mte__preview-open" target="_blank" rel="noopener" title="{l s='Opens this preview full screen in a new tab.' mod='mailtexteditor'}"
                   href="{$mte_base_url|escape:'htmlall':'UTF-8'}&amp;action=preview&amp;template={$mte_template|escape:'url'}&amp;iso={$mte_languages[0].iso_code|escape:'url'}">{l s='open' mod='mailtexteditor'}</a>
              </div>
              <iframe class="mte__frame" id="mte-preview-frame"
                      title="{l s='Email preview' mod='mailtexteditor'}"
                      data-iso="{$mte_languages[0].iso_code|escape:'htmlall':'UTF-8'}"
                      src="{$mte_base_url|escape:'htmlall':'UTF-8'}&amp;action=preview&amp;template={$mte_template|escape:'url'}&amp;iso={$mte_languages[0].iso_code|escape:'url'}"></iframe>
              <p class="mte__preview-hint">
                {l s='Click a sentence in the preview to find and select it in the text on the left.' mod='mailtexteditor'}
                {l s='Rendered from saved texts, with sample data: save to see your changes here.' mod='mailtexteditor'}
              </p>
            </div>
          </div>
        {else}
          <p class="alert alert-warning">{l s='No editable text for this email.' mod='mailtexteditor'}</p>
        {/if}
      </div>

      <div class="panel-footer mte__footer">
        <button type="submit" name="mte_save" value="1" class="btn btn-primary" title="{l s='Writes the texts, clears the translation cache, then rebuilds the mail files of every language.' mod='mailtexteditor'}">
          <i class="process-icon-save"></i> {l s='Save and regenerate' mod='mailtexteditor'}
        </button>
        <span class="mte__hint">
          {l s='Saving rebuilds the files of every language, not just this email: PrestaShop generates them per theme and language.' mod='mailtexteditor'}
        </span>
      </div>
    </form>
  {/if}
</div>

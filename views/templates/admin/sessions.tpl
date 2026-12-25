{**
 * Login As Customer - record of the sessions
 *
 * @author    MEG Venture <info@megventure.com>
 * @copyright 2019-2026 MEG Venture & Consulting Ltd.
 * @license   https://opensource.org/licenses/MIT MIT License
 *}
<div class="panel" id="lac-sessions" style="border:1px solid #d3d8db;padding:15px;margin-bottom:20px;background:#fff;">
  <div class="panel-heading" style="font-weight:bold;margin-bottom:10px;"><i class="icon-list"></i> {l s='Session record' mod='loginascustomer'}</div>
  <p class="help-block">{l s='Who connected as which customer, from when to when. No password, no address of the computer and nothing of what was looked at is kept. Records older than %d days are removed.' sprintf=[$lac_keep_days] mod='loginascustomer'}</p>
  {if $lac_sessions}
    <table class="table">
      <thead><tr><th>{l s='Started' mod='loginascustomer'}</th><th>{l s='Employee' mod='loginascustomer'}</th><th>{l s='Customer' mod='loginascustomer'}</th><th>{l s='Ended' mod='loginascustomer'}</th></tr></thead>
      <tbody>
        {foreach from=$lac_sessions item=row}
          <tr>
            <td>{$row.start|escape:'html':'UTF-8'}</td>
            <td>{$row.employee|escape:'html':'UTF-8'}</td>
            <td>{$row.customer|escape:'html':'UTF-8'}</td>
            <td>{if $row.end}{$row.end|escape:'html':'UTF-8'} - {$row.how|escape:'html':'UTF-8'}{else}{l s='open, ends at the latest:' mod='loginascustomer'} {$row.until|escape:'html':'UTF-8'}{/if}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  {else}
    <p>{l s='No session yet.' mod='loginascustomer'}</p>
  {/if}
</div>

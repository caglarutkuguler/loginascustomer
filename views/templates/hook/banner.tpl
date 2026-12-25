{**
 * Login As Customer - banner of a session that a member of staff opened
 *
 * @author    MEG Venture <info@megventure.com>
 * @copyright 2019-2026 MEG Venture & Consulting Ltd.
 * @license   https://opensource.org/licenses/MIT MIT License
 *}
<div id="lac-banner" role="status" style="position:fixed;left:0;right:0;bottom:0;z-index:2147483000;background:#1d2733;color:#fff;font:14px/1.4 Arial,Helvetica,sans-serif;padding:10px 16px;display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:8px 16px;box-shadow:0 -2px 10px rgba(0,0,0,.25);">
  <span><strong>{l s='Support session' mod='loginascustomer'}</strong> - {$lac_banner_text|escape:'html':'UTF-8'}</span>
  <form method="post" action="{$lac_end_url|escape:'html':'UTF-8'}" style="margin:0;">
    <input type="hidden" name="lac_end" value="{$lac_end_key|escape:'html':'UTF-8'}">
    <button type="submit" style="background:#fff;color:#1d2733;border:0;border-radius:4px;padding:6px 14px;font:inherit;font-weight:bold;cursor:pointer;">{l s='End session' mod='loginascustomer'}</button>
  </form>
</div>

<div class="card mt-2" id="logillo-order-box">
  <div class="card-header">
    <h3 class="card-header-title">Logillo</h3>
  </div>
  <div class="card-body">
    {if $logillo.notice}
      {* Not "alert-text": the back office folds an alert-text taller than five lines into "Read More". *}
      <div class="alert alert-{if $logillo.notice.type == 'success'}success{else}danger{/if}" role="alert"><p class="mb-0">{$logillo.notice.text|escape:'html':'UTF-8'}</p></div>
    {/if}
    {if $logillo.updated}
      <p class="text-muted small">{l s='Logillo Shipping was updated to %version%.' sprintf=['%version%' => $logillo.updated] d='Modules.Logilloshipping.Admin'}</p>
    {/if}
    {if $logillo.todo && !($logillo.row && $logillo.row.booking_id)}
      <p>{l s='Finish setting up Logillo Shipping to book orders:' d='Modules.Logilloshipping.Admin'}</p>
      <ul>{foreach $logillo.todo as $step}<li>{$step|escape:'html':'UTF-8'}</li>{/foreach}</ul>
      <a class="btn btn-outline-secondary btn-sm" href="{$logillo.settings|escape:'html':'UTF-8'}">{l s='Logillo Shipping settings' d='Modules.Logilloshipping.Admin'}</a>
    {elseif $logillo.row && $logillo.row.booking_id}
      <p><strong>{$logillo.row.booking_number|escape:'html':'UTF-8'}</strong>{if $logillo.status} — {$logillo.status|escape:'html':'UTF-8'}{/if}</p>
      {if $logillo.row.carrier_reference}<p>{l s='Carrier number: %number%' sprintf=['%number%' => $logillo.row.carrier_reference] d='Modules.Logilloshipping.Admin'}</p>{/if}
      {if $logillo.row.pickup_date}<p>{l s='Collection: %date%' sprintf=['%date%' => $logillo.row.pickup_date] d='Modules.Logilloshipping.Admin'}</p>{/if}
      {if $logillo.row.pickup_warning}<p class="text-warning">{l s='Courier pickup not ordered:' d='Modules.Logilloshipping.Admin'} {$logillo.row.pickup_warning|escape:'html':'UTF-8'}</p>{/if}
      {if $logillo.row.point_text}<p>{l s='Parcel terminal:' d='Modules.Logilloshipping.Admin'} {$logillo.row.point_text|escape:'html':'UTF-8'}</p>{/if}
      <p>
        <a class="btn btn-outline-secondary btn-sm" href="{$logillo.label|escape:'html':'UTF-8'}">{l s='Download label' d='Modules.Logilloshipping.Admin'}</a>
        <a class="btn btn-outline-secondary btn-sm" href="{$logillo.refresh|escape:'html':'UTF-8'}">{l s='Refresh status' d='Modules.Logilloshipping.Admin'}</a>
        {if $logillo.row.tracking_url}<a class="btn btn-link btn-sm" href="{$logillo.row.tracking_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener">{l s='Carrier\'s tracking page' d='Modules.Logilloshipping.Admin'}</a>{/if}
      </p>
    {else}
      {if $logillo.ours}
        {if $logillo.row.point_text}<p>{l s='Parcel terminal:' d='Modules.Logilloshipping.Admin'} {$logillo.row.point_text|escape:'html':'UTF-8'}</p>{/if}
        <p>{if $logillo.price}{l s='Logillo\'s price: %price%' sprintf=['%price%' => $logillo.price] d='Modules.Logilloshipping.Admin'}{else}{l s='Booking prices it.' d='Modules.Logilloshipping.Admin'}{/if}</p>
      {else}
        <p>{l s='This order did not choose Logillo at checkout. Booking prices it now and takes the cheapest service.' d='Modules.Logilloshipping.Admin'}</p>
      {/if}
      <a class="btn btn-primary btn-sm" href="{$logillo.book|escape:'html':'UTF-8'}">{l s='Book with Logillo' d='Modules.Logilloshipping.Admin'}</a>
    {/if}
  </div>
</div>

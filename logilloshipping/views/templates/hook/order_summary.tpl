<section class="logillo-order box">
  {if $logillo_terminal}
    <p><strong>{l s='Parcel terminal:' d='Modules.Logilloshipping.Shop'}</strong> {$logillo_terminal|escape:'html':'UTF-8'}</p>
  {/if}
  {if $logillo_tracking}
    <p>{l s='Track your parcel:' d='Modules.Logilloshipping.Shop'} <a href="{$logillo_tracking|escape:'html':'UTF-8'}" target="_blank" rel="noopener">{l s='the carrier\'s tracking page' d='Modules.Logilloshipping.Shop'}</a></p>
  {/if}
</section>

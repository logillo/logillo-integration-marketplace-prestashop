{if $logillo_service || $logillo_estimate}
  <p class="logillo-courier">{$logillo_service|escape:'html':'UTF-8'}{if $logillo_service && $logillo_estimate} · {/if}{$logillo_estimate|escape:'html':'UTF-8'}</p>
{/if}

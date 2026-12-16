<div class="logillo-terminal" data-carrier="{$logillo_carrier|intval}" data-point="{$logillo_point|escape:'html':'UTF-8'}" data-point-text="{$logillo_point_text|escape:'html':'UTF-8'}">
  <p class="logillo-terminal-problem alert alert-danger"{if !$logillo_problem} style="display:none"{/if} role="alert">{$logillo_problem|escape:'html':'UTF-8'}</p>
  {if $logillo_phone_needed}
    <div class="logillo-terminal-phone form-group{if $logillo_phone_error} has-error{/if}" style="margin-top:12px">
      <label class="form-control-label form-label" for="logillo-phone-{$logillo_carrier|intval}">{l s='Phone' d='Modules.Logilloshipping.Shop'} *</label>
      <input type="tel" class="form-control{if $logillo_phone_error} is-invalid{/if}" id="logillo-phone-{$logillo_carrier|intval}" name="logillo_phone[{$logillo_carrier|intval}]" value="{$logillo_phone|escape:'html':'UTF-8'}" autocomplete="tel" aria-required="true"{if $logillo_phone_error} aria-invalid="true"{/if} aria-describedby="logillo-phone-{$logillo_carrier|intval}-help">
      {if $logillo_phone_error}<div class="invalid-feedback help-block" style="display:block">{$logillo_phone_error|escape:'html':'UTF-8'}</div>{/if}
      <small class="form-text text-muted" id="logillo-phone-{$logillo_carrier|intval}-help">{l s='The parcel terminal sends its code to this number.' d='Modules.Logilloshipping.Shop'}</small>
    </div>
  {/if}
</div>

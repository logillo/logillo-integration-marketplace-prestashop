<div class="logillo-terminal" data-carrier="{$logillo_carrier|intval}" data-point="{$logillo_point|escape:'html':'UTF-8'}" data-point-text="{$logillo_point_text|escape:'html':'UTF-8'}">
  <p class="logillo-terminal-problem alert alert-danger"{if !$logillo_problem} style="display:none"{/if} role="alert">{$logillo_problem|escape:'html':'UTF-8'}</p>
</div>

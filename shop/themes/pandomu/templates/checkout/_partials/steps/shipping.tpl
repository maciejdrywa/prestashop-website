{* Powyżej limitu masy kurierów zostaje tylko odbiór osobisty. Wyjaśniamy to klientowi przed listą dostaw. *}
{extends file='parent:checkout/_partials/steps/shipping.tpl'}

{block name='delivery_options' prepend}
  {* Limit pochodzi z przewoźnika InPost, więc zmiana masy w panelu zmienia także komunikat. *}
  {assign var='courier' value=Carrier::getCarrierByReference((int) Configuration::get('SHOP_INIT_CARRIER_STANDARD_REF'))}
  {if $courier && $courier->max_weight > 0}
    {assign var='max_weight' value=(float) $courier->max_weight}
    {assign var='cart_weight' value=(float) Context::getContext()->cart->getTotalWeight()}
    {if $cart_weight > $max_weight}
      <p class="alert alert-warning js-overweight-notice" role="status">
        Zamówienie waży {$cart_weight|round:3|replace:'.':','} kg i przekracza limit {$max_weight|round:3|replace:'.':','} kg dla dostawy. Dostawa kurierska jest niedostępna, ale możesz wybrać odbiór osobisty w sklepie.
      </p>
    {/if}
  {/if}
{/block}

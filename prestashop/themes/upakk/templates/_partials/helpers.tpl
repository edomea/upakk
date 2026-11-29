{**
 * uPakk: il logo è sempre il master SVG approvato (non il file caricato dal Back Office),
 * con proporzioni native 2048×682. Il nome del negozio resta l'alternativa testuale.
 *}
{function renderLogo}
  <a class="navbar-brand d-block up-logo" href="{$urls.pages.index}">
    <img
      class="logo"
      src="{$urls.base_url}themes/upakk/assets/img/upakk-logo.svg"
      alt="{$shop.name}"
      width="150"
      height="50"
    >
  </a>
{/function}

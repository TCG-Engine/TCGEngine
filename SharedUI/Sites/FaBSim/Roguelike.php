<?php
require_once __DIR__ . '/../../Render/PageEntry.php';
require_once __DIR__ . '/../../../FaBSim/Roguelike/Content.php';
require_once __DIR__ . '/../../../FaBSim/GeneratedCode/GeneratedCardDictionaries.php';
_SitePageSessionBootstrap();
$def = LoadSiteDef('FaBSim');
$campaign = FaBRoguelikeClientContent();
echo RenderHead($def);
?>
<body class="fab-menu-page">
<style>
.fab-run{--btn-hover-transform:none;max-width:860px;margin:0 auto}
.fab-run .fab-panel{display:grid;grid-template-columns:minmax(0,1fr);gap:14px}
.fab-run h2,.fab-run h3,.fab-run p{margin:0}
.fab-run h3[tabindex="-1"]:focus{outline:none}
.fab-run-dialogue{max-width:70ch;line-height:1.55}
.fab-run-back{display:inline-block;margin:0 0 12px;color:var(--gold)}
.fab-run-form{display:grid;grid-template-columns:minmax(0,1fr);gap:12px;justify-items:start}
.fab-run-form details{max-width:100%;min-width:0;overflow-wrap:anywhere}
.fab-run-choices{width:100%;display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:10px}
.fab-run-actions{display:flex;flex-wrap:wrap;gap:8px}
.fab-run .fab-run-actions > .fab-run-button{min-height:44px;max-width:100%;margin:0;padding-inline:12px;white-space:normal}
.fab-run .fab-run-choices > .fab-run-button{
  box-sizing:border-box;width:100%;height:auto;min-width:0;min-height:58px;margin:0;padding:12px;
  display:flex;align-items:center;text-align:left;white-space:normal;overflow-wrap:anywhere
}
.fab-run .fab-run-choices > .fab-run-card{align-items:flex-start}
.fab-run-card-choices{display:flex;flex-wrap:wrap;gap:12px}
.fab-run .fab-run-card-choices > .fab-run-button{flex:1 1 max(112px,calc((100% - 48px)/5));max-width:172px}
.fab-run .fab-run-card-choices > .fab-run-image-choice{
  --btn-el-bg:transparent;--btn-hover-surface:transparent;--btn-bw:0;--btn-shadow:none;--btn-chamfer-content:none;
  padding:0;align-self:flex-start
}
.fab-run-image-choice img{display:block;width:100%;height:auto;aspect-ratio:450/628;border-radius:6px}
.fab-run .fab-run-image-choice:hover img{box-shadow:0 0 0 2px var(--gold)}
.fab-run [data-card-detail-preview] img{-webkit-touch-callout:none;user-select:none}
.fab-run-preview-hint{display:none;font-size:.875rem}
#cardDetail{position:fixed;z-index:100000;pointer-events:none}
#cardDetail > img{display:block;border-radius:8px;box-shadow:0 4px 24px #0009}
@media(any-pointer:coarse){
  .fab-panel:has([data-card-detail-preview]) .fab-run-preview-hint{display:block}
}
.fab-run .fab-run-card-choices > .fab-run-priced-card{display:grid;grid-template-columns:minmax(0,1fr);align-content:start;text-align:center}
.fab-run-card-price{padding:8px 4px 4px;color:var(--gold);font-size:.875rem}
.fab-run-market-stock{display:grid;grid-template-columns:repeat(4,minmax(0,172px))}
.fab-run-button-layout,.fab-run-button-copy{display:grid;grid-template-columns:minmax(0,1fr);gap:8px;min-width:0}
.fab-run-button-layout{width:100%}
.fab-run-button-copy{gap:4px;line-height:1.3}
.fab-run-button-copy small{font-size:.875rem;font-weight:400;line-height:1.4}
.fab-run-button-layout img{display:block;width:96px;height:auto;max-width:100%;justify-self:center;border-radius:4px}
.fab-run-backgrounds{grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr));gap:12px}
.fab-run-backgrounds .fab-run-button-layout,.fab-run-backgrounds .fab-run-button-copy,.fab-run-background-loadout{gap:10px}
.fab-run-background-loadout{display:grid}
.fab-run-background-loadout b{display:block;margin-bottom:2px}
.fab-run .fab-run-choices > .fab-run-route{min-height:88px;align-items:center}
.fab-run-route .fab-run-button-layout{display:flex;flex-direction:row-reverse;align-items:center;gap:12px}
.fab-run-route .fab-run-button-copy{flex:1}
.fab-run-route img{flex:none;width:48px;aspect-ratio:1;object-fit:contain}
@media(max-width:700px){
  .fab-run-market-stock{grid-template-columns:repeat(3,minmax(0,172px))}
}
@media(max-width:460px){
  .fab-run-choices{grid-template-columns:minmax(0,1fr)}
  .fab-run-market-stock{grid-template-columns:repeat(2,minmax(0,172px))}
  .fab-run-button-layout-with-art{grid-template-columns:58px minmax(0,1fr);align-items:center;gap:12px}
  .fab-run-backgrounds .fab-run-button-layout-with-art{align-items:start}
}
.fab-run :is(a,button,summary):focus-visible{outline:2px solid var(--gold);outline-offset:3px}
.fab-run-status{min-height:1.25em;color:#f2bf93}
.fab-run summary{width:max-content;cursor:pointer}
.fab-run details p{margin:8px 0}
</style>
<main class="fab-home">
  <?php require __DIR__ . '/MenuHeader.php'; ?>
  <div class="fab-run">
    <a class="fab-run-back" href="MainMenu.php">← Game menu</a>
    <section class="fab-panel" aria-labelledby="fab-run-heading">
      <h2 id="fab-run-heading">Blackjack’s Tavern</h2>
      <p class="fab-run-preview-hint">Press and hold a card to enlarge it.</p>
      <div id="fab-run-view" class="fab-run-form" aria-live="polite"></div>
      <p id="fab-run-status" class="fab-run-status" role="status"></p>
      <noscript>This mode needs JavaScript to save your run in your browser.</noscript>
    </section>
  </div>
</main>
<input type="hidden" id="folderPath" value="FaBSim">
<div id="cardDetail" data-fit-viewport style="display:none"></div>
<script id="fab-run-content" type="application/json"><?= json_encode($campaign, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
<script defer src="/TCGEngine/Core/jsInclude.js?v=<?= filemtime(__DIR__ . '/../../../Core/jsInclude.js') ?>"></script>
<script defer src="/TCGEngine/FaBSim/Roguelike/Events.js?v=<?= filemtime(__DIR__ . '/../../../FaBSim/Roguelike/Events.js') ?>"></script>
<script defer src="/TCGEngine/FaBSim/Roguelike/Run.js?v=<?= filemtime(__DIR__ . '/../../../FaBSim/Roguelike/Run.js') ?>"></script>
</body>

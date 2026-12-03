<?php
require_once __DIR__ . '/../../Render/PageEntry.php';
require_once __DIR__ . '/../../../FaBSim/Roguelike/Content.php';
require_once __DIR__ . '/../../../FaBSim/GeneratedCode/GeneratedCardDictionaries.php';
_SitePageSessionBootstrap();
$def = LoadSiteDef('FaBSim');
$campaign = FaBRoguelikeClientContent();
$localTestTools = preg_match('/\A(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?\z/i', $_SERVER['HTTP_HOST'] ?? '');
echo RenderHead($def);
?>
<body class="fab-menu-page">
<style>
.fab-run{--btn-hover-transform:none;max-width:860px;margin:0 auto}
.fab-run .fab-panel{display:grid;grid-template-columns:minmax(0,1fr);gap:14px}
.fab-run h2,.fab-run h3,.fab-run p{margin:0}
.fab-run :is(h2,h3)[tabindex="-1"]:focus{outline:none}
.fab-run-dialogue{max-width:70ch;line-height:1.55}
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
  .fab-panel:has([data-card-detail-preview]):not(:has(.fab-run-map)) .fab-run-preview-hint{display:block}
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
.fab-run-map{
  width:100%;overflow:hidden;border-radius:6px;
  background:#e7ceb3 url("/TCGEngine/FaBSim/Roguelike/SolanaFrontier-v2.webp") center/cover
}
.fab-run-map-field{position:relative;height:clamp(390px,54vw,485px)}
.fab-run-map-field canvas{position:absolute;inset:0;width:100%;height:100%;pointer-events:none}
.fab-run-header,.fab-run-map-header,.fab-run-location{
  box-sizing:border-box;display:flex;justify-content:space-between;align-items:center;gap:8px
}
.fab-run-header,.fab-run-map-header{width:100%}
.fab-run-map-header{padding:10px 12px 0}
.fab-run-location{justify-content:flex-end;min-width:0}
.fab-run-map-header h2{
  color:#382615;text-align:right;font-size:1.125rem;line-height:1.15;padding:7px 9px;border-radius:5px;background:#faead5e8
}
.fab-run-stats{display:flex;align-items:center;gap:5px;color:#fff3db;font:800 16px/1 "Segoe UI",sans-serif;font-variant-numeric:tabular-nums}
.fab-run-stat{display:inline-flex;align-items:center;justify-content:center;gap:5px;white-space:nowrap}
.fab-run-stat-life{
  width:36px;height:36px;color:#fff;font-size:19px;
  background:url("/TCGEngine/FaBSim/Assets/Icons/health.png") center/contain no-repeat;
  text-shadow:0 1px 2px #071014;-webkit-text-stroke:3px #071014;paint-order:stroke fill
}
.fab-run-stat-cards,.fab-run-stat-gold{
  box-sizing:border-box;min-height:28px;padding:0 6px;border:1px solid #a78a5f;border-radius:5px;background:#292117
}
.fab-run .fab-run-stats .fab-run-stat-cards,.fab-run .fab-run-door{
  --btn-chamfer-content:none;--btn-clip:none;--btn-hover-surface:#4b3825;
  display:inline-flex;align-items:center;justify-content:center;color:#fff3db;background:#292117;
  border:1px solid #a78a5f;border-radius:5px;margin:0;font:inherit
}
.fab-run .fab-run-stats .fab-run-stat-cards{min-height:36px;padding:0 6px}
.fab-run .fab-run-door{flex:none;width:36px;height:36px;padding:0}
.fab-run-door img{display:block}
.fab-run button.fab-run-stat-cards::before{
  position:static;
  content:"";width:8px;height:11px;margin-left:3px;border:1px solid #f5e4c4;border-radius:2px;
  background:#675b4a;box-shadow:-2px -2px 0 -1px #292117,-3px -3px 0 -1px #f5e4c4
}
.fab-run-stat-gold::before{
  content:"";width:12px;height:12px;box-sizing:border-box;border:1px solid #ffdd84;border-radius:50%;
  background:#e6b24e;box-shadow:inset 0 0 0 2px #9b641e
}
.fab-run .fab-run-map .fab-run-map-marker{
  --btn-chamfer-content:none;--btn-clip:none;
  cursor:default;-webkit-user-select:none;user-select:none;
  position:absolute;translate:-50% -50%;display:grid;place-items:center;box-sizing:border-box;
  width:36px;height:36px;min-width:0;min-height:0;margin:0;padding:0;overflow:hidden;border:2px solid #634726;
  border-radius:50%;background:#ebd19b;color:#392714;font:700 20px/1 Georgia,serif;box-shadow:0 2px 4px #2d1a1166
}
.fab-run .fab-run-map-marker[data-state="ahead"],.fab-run .fab-run-map-marker[data-state="passed"]{opacity:.72}
.fab-run .fab-run-map-marker[data-state="visited"]{background:#743619;border-color:#4a230e;color:#fff2d5}
.fab-run .fab-run-map-marker[data-state="available"]{
  width:46px;height:46px;border-color:#fff2c8;background:#593018;color:#fff2d5;cursor:pointer;
  box-shadow:0 0 0 3px #743619,0 3px 8px #2d1a11aa
}
.fab-run .fab-run-map .fab-run-map-marker[data-kind="event"]{
  border-color:#536d40;background:#dce7bd;color:#284622
}
.fab-run .fab-run-map .fab-run-map-marker[data-kind="event"]:is([data-state="available"],[data-state="visited"]){
  border-color:#e6efc8;background:#385232;color:#f0f5dd
}
.fab-run .fab-run-map .fab-run-map-marker[data-kind="event"][data-state="available"]{
  box-shadow:0 0 0 3px #536d40,0 3px 8px #243918aa
}
/* Encounter thumbnails are 450px squares with the illustration centered between the title and footer. */
.fab-run-map-marker img{
  position:absolute;top:50%;left:50%;translate:-50% -50%;
  display:block;width:160%;height:160%;max-width:none;object-fit:cover
}
.fab-run-map-marker img[hidden]{display:none}
.fab-run .fab-run-map .fab-run-map-marker[data-state="available"]:is(:hover,:focus-visible,:active){
  transform:none;outline:3px solid #492910;outline-offset:4px
}
.fab-run-map-tooltip{
  display:none;position:absolute;z-index:2;left:clamp(84px,var(--node-x),calc(100% - 84px));
  translate:-50% calc(-100% - 30px);width:164px;box-sizing:border-box;pointer-events:none;
  padding:7px 9px;text-align:center;border:1px solid #a78a5f;border-radius:5px;background:#292117;color:#fff3db;
  font-size:.875rem;line-height:1.25;box-shadow:0 4px 10px #2717085c
}
.fab-run-map-tooltip strong{display:block;margin-bottom:2px}
.fab-run-map-scouting-note{display:block;margin-top:5px}
.fab-run-map-tooltip-below{translate:-50% 30px}
.fab-run-map-marker:focus-visible + .fab-run-map-tooltip{display:block}
@media(hover:hover){.fab-run-map-marker:hover + .fab-run-map-tooltip{display:block}}
.fab-run-map-story{
  display:grid;justify-items:center;gap:8px;padding:14px 18px;text-align:center;color:#fff0da;
  background:linear-gradient(#30241bea,#211810)
}
.fab-run-map-story .fab-run-dialogue{max-width:68ch;font-family:Georgia,serif;font-style:italic}
.fab-run-act-arrival{
  width:100%;overflow:hidden;border-radius:6px;background:#292117;color:#fff0da
}
.fab-run-act-arrival h2{padding:12px 16px;color:inherit}
.fab-run-act-arrival img{display:block;width:100%;height:auto;aspect-ratio:16/9;object-fit:cover}
.fab-run-card-scene{position:relative;overflow:hidden;aspect-ratio:2/1}
.fab-run-card-scene img{
  position:absolute;top:50%;left:50%;translate:-50% -50%;width:125%;max-width:none;aspect-ratio:auto
}
.fab-run .fab-run-act-arrival .fab-run-button{min-height:44px;margin:4px 0 0;padding-inline:16px}
.fab-run-world-location{color:var(--gold);font-weight:600}
/* Legend Story Studios lore asset: https://cdn.fabtcg.com/uploads/2025/12/map_of_rathe_orig_v1.jpg */
.fab-run-world-map{
  position:relative;width:100%;aspect-ratio:1900/1321;border:1px solid #9a744b;border-radius:8px;
  box-sizing:border-box;background:#a89876 url("/TCGEngine/FaBSim/Roguelike/RatheWorldMap.official.webp") center/100% 100% no-repeat;
  box-shadow:inset 0 0 24px #35231266
}
.fab-run .fab-run-world-map .fab-run-world-hotspot{
  --btn-chamfer-content:none;--btn-clip:none;
  --fab-map-hotspot-border:#1c375b;
  position:absolute;transform:translate(-50%,-50%);min-width:0;min-height:0;box-sizing:border-box;
  margin:0;padding:0;overflow:visible;cursor:pointer;border:0;border-radius:4px;
  background:transparent;box-shadow:0 0 0 3px var(--fab-map-hotspot-border);
  transition:background-color .18s ease,box-shadow .18s ease
}
.fab-run .fab-run-world-map .fab-run-world-hotspot::before{
  --fab-map-glow-peak:.75;
  content:"";position:absolute;inset:-4px;z-index:1;pointer-events:none;border:1px solid #edbf63;border-radius:8px;
  background:none;box-shadow:0 0 7px #edbf6380;opacity:.2;
  animation:fab-world-gold-pulse 3.6s ease-in-out infinite
}
.fab-run .fab-run-world-map .fab-run-world-hotspot[data-state="locked"]::before{--fab-map-glow-peak:.42}
.fab-run .fab-run-world-map .fab-run-world-hotspot::after{content:none}
.fab-run .fab-run-world-map .fab-run-world-hotspot:is(:hover,:focus-visible,:active){
  transform:translate(-50%,-50%);background:#ffd05d66;
  box-shadow:0 0 0 3px var(--fab-map-hotspot-border),0 0 10px 3px #ffd270cc
}
@keyframes fab-world-gold-pulse{
  50%{opacity:var(--fab-map-glow-peak)}
}
.fab-run-world-pin{
  position:absolute;transform:translate(-50%,-50%);pointer-events:none;
  color:#b51d17;font:900 clamp(18px,4vw,30px)/1 system-ui,sans-serif;
  filter:drop-shadow(0 1px 1px #fff2d5) drop-shadow(0 0 2px #fff2d5)
}
.fab-run-world-pin-above-label{transform:translate(-50%,calc(-100% - clamp(7px,1.6vw,14px)))}
@media(pointer:coarse){
  .fab-run .fab-run-world-map .fab-run-world-hotspot::after{
    content:"";position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);
    width:max(100%,44px);height:max(100%,44px);background:none
  }
}
@media(prefers-reduced-motion:reduce){
  .fab-run .fab-run-world-map .fab-run-world-hotspot{transition:none}
  .fab-run .fab-run-world-map .fab-run-world-hotspot::before{animation:none}
}
.fab-run-dialog{
  box-sizing:border-box;width:min(560px,calc(100% - 32px));max-height:calc(100% - 32px);overflow:auto;
  padding:18px;border:1px solid #a78a5f;border-radius:8px;background:#241d17;color:#fff3db
}
.fab-run-dialog::backdrop{background:#120d09b8}
.fab-run-dialog-body{display:grid;gap:12px;margin:12px 0}
.fab-run-dialog button{min-height:40px}
@media(max-width:700px){
  .fab-run-market-stock{grid-template-columns:repeat(3,minmax(0,172px))}
}
@media(max-width:460px){
  .fab-run-map{background-position:10% center}
  .fab-run-map-header{padding:8px 8px 0;gap:5px}
  .fab-run-location{gap:4px}
  .fab-run-map-header h2{font-size:.875rem;padding:5px 6px}
  .fab-run-stats{font-size:14px;gap:4px}
  .fab-run-stat-life{width:32px;height:32px;font-size:17px}
  .fab-run-stat-cards,.fab-run-stat-gold{min-height:25px;padding-inline:4px}
  .fab-run .fab-run-stats .fab-run-stat-cards{padding-inline:4px}
  .fab-run .fab-run-door{width:32px}
  .fab-run-choices{grid-template-columns:minmax(0,1fr)}
  .fab-run-market-stock{grid-template-columns:repeat(2,minmax(0,172px))}
  .fab-run-button-layout-with-art{grid-template-columns:58px minmax(0,1fr);align-items:center;gap:12px}
  .fab-run-backgrounds .fab-run-button-layout-with-art{align-items:start}
}
.fab-run :is(a,button,summary):focus-visible{outline:2px solid var(--gold);outline-offset:3px}
.fab-run-status{min-height:1.25em;color:#f2bf93}
.fab-run-status:empty{display:none}
.fab-run summary{width:max-content;cursor:pointer}
.fab-run details p{margin:8px 0}
.fab-run-dev-tools{padding:10px 12px;border:1px solid #a78a5f;border-radius:6px}
.fab-run-dev-tools form{display:grid;gap:8px;margin-top:10px}
.fab-run-dev-tools select{width:100%;min-width:0;max-width:100%}
.fab-run-dev-tools button{min-height:44px}
</style>
<main class="fab-home">
  <?php require __DIR__ . '/MenuHeader.php'; ?>
  <div class="fab-run">
    <section class="fab-panel" aria-label="Roguelike">
      <?php if ($localTestTools): ?>
        <details id="fab-run-dev-tools" class="fab-run-dev-tools" hidden>
          <summary>Local test tools</summary>
          <form>
            <label for="fab-run-test-point">Test point</label>
            <select id="fab-run-test-point"></select>
            <div class="fab-run-actions">
              <button type="submit">Load test point</button>
              <button type="button" id="fab-run-exit-test" hidden>Exit test run</button>
            </div>
          </form>
        </details>
      <?php endif; ?>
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

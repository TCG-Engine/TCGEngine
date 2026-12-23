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
<link rel="stylesheet" href="css/adventure.css?v=<?= filemtime(__DIR__ . '/css/adventure.css') ?>">
<style>
.fab-run{
  --btn-hover-transform:none;
  --btn-el-bg:#29231d;--btn-hover-surface:#493825;
  --btn-border:#8a714a;--btn-hover-border:#c49a56;--btn-text:#fff3db;
  max-width:860px;margin:0 auto;
}
.fab-run :where(button){
  background:var(--btn-el-bg);border-color:var(--btn-border);color:var(--btn-text);
}
.fab-run :where(button):hover{background:var(--btn-hover-surface);border-color:var(--btn-hover-border)}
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
.fab-run .fab-run-image-choice:has(.fab-run-power-rules){display:grid;grid-template-columns:minmax(0,1fr)}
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
.fab-run-sale .fab-run-card-price{padding:6px;background:#ffda89;color:#39200c;font-weight:700;border-radius:4px}
.fab-run-power-rules{display:block;padding:6px 4px;color:#ede8da;font-size:.8125rem;line-height:1.35;text-align:left}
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
.fab-run-backpack{
  position:relative;width:13px;height:12px;margin:4px 1px 0;
  border:1px solid #f5e4c4;border-radius:3px 3px 4px 4px;background:#6c5439;
}
.fab-run-backpack::before,.fab-run-backpack::after{content:"";position:absolute}
.fab-run-backpack::before{width:5px;height:4px;border:1px solid #f5e4c4;border-radius:3px;top:-5px;left:3px}
.fab-run-backpack::after{
  inset:-2px -1px auto;height:6px;border:1px solid #f5e4c4;border-radius:3px;
  background:#a37b50;transform-origin:top;transition:transform 220ms ease-out;
}
[aria-expanded="true"] > .fab-run-backpack::after{transform:rotateX(145deg) translateY(-1px)}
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
.fab-run .fab-run-map .fab-run-map-marker[data-kind="hunt"]{
  border-radius:25%;border-color:#165457;background:#bee2d6;color:#123f40
}
.fab-run .fab-run-map .fab-run-map-marker[data-kind="hunt"]:is([data-state="available"],[data-state="visited"]){
  border-color:#dcfff2;background:#134e50;color:#fff7df
}
.fab-run .fab-run-map .fab-run-map-marker[data-kind="hunt"][data-state="available"]{
  box-shadow:0 0 0 3px #125557,0 3px 8px #153736aa
}
.fab-run .fab-run-map .fab-run-map-marker[data-kind="merchant"]{
  display:flex;justify-content:center;gap:6px;width:80px;height:30px;border-radius:7px;
  background:#ffe4a2;border-color:#734513;color:#44260e;font:700 15px/1 Georgia,serif
}
.fab-run .fab-run-map .fab-run-map-marker[data-kind="merchant"][data-state="available"]{
  height:42px;background:#533012;color:#ffecb2;border-color:#ffdc7a;box-shadow:0 0 0 3px #734513,0 3px 8px #2d1a11aa
}
.fab-run .fab-run-map-marker[data-kind="merchant"]::before{
  content:"";position:static;display:block;width:19px;height:19px;background:currentColor;transform:none;opacity:1;
  clip-path:polygon(14% 5%,86% 5%,100% 40%,90% 48%,90% 94%,10% 94%,10% 48%,0 40%,
    14% 5%,18% 48%,18% 84%,51% 84%,51% 55%,76% 55%,76% 84%,82% 84%,82% 48%,14% 48%)
}
.fab-run-hunt-label{
  position:absolute;left:50%;translate:-50% -50%;pointer-events:none;white-space:nowrap;
  background:#134749;color:#fff8e3;border:1px solid #e4cc92;border-radius:5px;
  padding:4px 9px;font:700 14px/1.15 Georgia,serif;box-shadow:0 1px 3px #2d1a1166
}
@media(max-width:380px){
  .fab-run-hunt-label{font-size:12px;padding-inline:5px}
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
.fab-inventory-dialog{
  width:min(1080px,calc(100% - 24px));padding:0;overflow:visible;
  background:radial-gradient(ellipse at top left,#3d2c1e,#1d1916 55%);
}
.fab-inventory-dialog > .fab-inventory-close{
  --btn-chamfer-content:none;--btn-clip:none;--btn-shadow:none;
  position:absolute;z-index:2;inset-block-start:5px;inset-inline-end:5px;
  display:grid;place-items:center;width:44px;height:44px;padding:0;
  border:0;background:none;color:#fff3db;
}
.fab-inventory-dialog > .fab-inventory-close:hover{background:none;color:#ffd38c}
.fab-inventory-close-mark{
  display:grid;place-items:center;width:18px;height:18px;pointer-events:none;
}
.fab-inventory-close-mark::before,.fab-inventory-close-mark::after{
  content:"";grid-area:1/1;width:18px;height:2px;border-radius:1px;background:currentColor;
}
.fab-inventory-close-mark::before{transform:rotate(45deg)}
.fab-inventory-close-mark::after{transform:rotate(-45deg)}
.fab-inventory-dialog .fab-run-dialog-body{
  box-sizing:border-box;max-height:calc(100dvh - 34px);overflow:auto;overscroll-behavior:contain;
  grid-template-columns:minmax(0,min(32%,280px)) minmax(0,1fr);align-items:start;gap:14px;
  margin:0;padding:14px;border-radius:inherit;
}
.fab-inventory-dialog[open] .fab-run-dialog-body{animation:fab-backpack-open 240ms ease-out both}
@keyframes fab-backpack-open{
  from{opacity:0;clip-path:inset(0 0 80%);transform:translateY(-6px)}
  to{opacity:1;clip-path:inset(0);transform:translateY(0)}
}
@media(prefers-reduced-motion:reduce){
  .fab-inventory-dialog[open] .fab-run-dialog-body{animation:none}
  .fab-run-backpack::after{transition:none}
}
.fab-inventory-section{
  display:grid;gap:8px;min-width:0;padding:clamp(10px,1.7vw,16px);
  border:1px solid #80634488;border-radius:8px;
}
.fab-inventory-section h3{font:600 1.2rem Georgia,serif;color:#f3d5a3}
.fab-inventory-section h4{
  margin:0;color:#dac39f;font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.07em;
}
.fab-inventory-muted{font-size:.85rem;color:#c5b59d}
.fab-inventory-slots{
  display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:7px;max-width:254px;
  grid-template-areas:"head weapon" "chest arms" "legs off-hand";
}
.fab-inventory-slot{
  display:grid;align-content:start;gap:5px;min-width:0;
}
.fab-inventory-slot[data-slot="head"]{grid-area:head}
.fab-inventory-slot[data-slot="chest"]{grid-area:chest}
.fab-inventory-slot[data-slot="arms"]{grid-area:arms}
.fab-inventory-slot[data-slot="legs"]{grid-area:legs}
.fab-inventory-slot[data-slot="weapon"]{grid-area:weapon}
.fab-inventory-slot[data-slot="off-hand"]{grid-area:off-hand}
.fab-inventory-slot[data-slot="two-hands"]{grid-area:weapon}
.fab-inventory-empty-slot{
  aspect-ratio:5/7;box-sizing:border-box;border:1px dashed #745b3c;border-radius:5px;
}
.fab-inventory-tiles{
  display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,76px),1fr));gap:7px;
  margin:0;padding:0;list-style:none;
}
.fab-inventory-tiles:empty{display:none}
.fab-inventory-dialog .fab-inventory-item,.fab-inventory-dialog button.fab-inventory-item{
  box-sizing:border-box;display:grid;grid-template-columns:38px minmax(0,1fr) auto;align-items:center;
  gap:8px;width:100%;min-width:0;margin:0;padding:5px;text-align:left;white-space:normal;
  border:1px solid #6f584169;border-radius:6px;background:#2b231c;color:#fff3db;
}
.fab-inventory-dialog button.fab-inventory-item{cursor:pointer}
.fab-inventory-dialog button.fab-inventory-item:hover{border-color:#d3a86c;background:#463524}
.fab-inventory-item img{width:100%;aspect-ratio:5/7;object-fit:cover;border-radius:3px}
.fab-inventory-item strong,.fab-inventory-item small{display:block;overflow-wrap:anywhere}
.fab-inventory-item strong{font-size:.84rem;line-height:1.2}
.fab-inventory-item small{margin-top:2px;color:#dac39f;font-size:.74rem;line-height:1.3}
.fab-inventory-powers > div{
  display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px;
  margin:0;padding:0;list-style:none;
}
.fab-inventory-dialog .fab-inventory-item.fab-inventory-tile,
.fab-inventory-dialog button.fab-inventory-item.fab-inventory-tile{
  --btn-chamfer-content:none;
  display:block;padding:0;border:0;border-radius:5px;background:none;text-align:center;
}
.fab-inventory-tile img{display:block;border-radius:5px}
.fab-inventory-tile:is(:hover,:focus-visible){outline:2px solid #d3a86c;outline-offset:2px}
.fab-inventory-deck li{min-width:0;padding:0 5px 5px 0}
.fab-inventory-deck [data-copies]{position:relative;isolation:isolate}
.fab-inventory-deck [data-copies]::before,
.fab-inventory-deck [data-copies]:not([data-copies="2"])::after{
  content:"";position:absolute;inset:0;z-index:-1;pointer-events:none;
  border:1px solid #a78a5f;border-radius:5px;background:#3d2d20;transform:translate(3px,3px);
}
.fab-inventory-deck [data-copies]::after{z-index:-2;transform:translate(6px,6px)}
.fab-inventory-copy-count{
  position:absolute;right:-4px;bottom:-3px;z-index:1;pointer-events:none;
  padding:.15em .38em;border:1px solid #d3a86c;border-radius:5px;background:#292016;
  color:#fff3db;font:700 .8rem/1.1 system-ui;font-variant-numeric:tabular-nums;
}
.fab-inventory-preview{
  position:fixed;z-index:3;pointer-events:none;box-sizing:border-box;
  width:min(230px,44vw,42dvh);aspect-ratio:5/7;object-fit:contain;
  border-radius:7px;box-shadow:0 6px 25px #000b;
}
.fab-inventory-card-sections{display:grid;gap:14px;min-width:0}
.fab-inventory-powers > h3{padding-inline-end:36px}
@media(max-width:740px){
  .fab-inventory-dialog .fab-run-dialog-body{grid-template-columns:minmax(0,1fr);padding:44px 10px 10px}
}
@media(max-width:460px){
  .fab-inventory-tiles{grid-template-columns:repeat(4,minmax(0,1fr))}
  .fab-inventory-powers > div{grid-template-columns:minmax(0,1fr)}
}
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
.fab-run-dev-tools select{width:100%;min-width:0;max-width:100%;background-color:#211b16;color:#fff3db;border-color:#8a714a}
.fab-run-dev-tools select option{background-color:#31271e;color:#fff3db}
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

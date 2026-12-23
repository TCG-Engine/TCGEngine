<?php
$fabIsRoguelike = !empty(FaBGetState()['roguelikeRun']);
$fabHomeHref = '/TCGEngine/SharedUI/Sites/FaBSim/' . ($fabIsRoguelike ? 'Roguelike.php' : 'MainMenu.php');
include __DIR__ . '/GameOver.php';
include __DIR__ . '/CombatPanel.php';
include __DIR__ . '/Playmats.php';
?>
<?php if ($fabIsRoguelike):
    $fabRunNames = [];
    foreach (FaBRoguelikeLegacyDecks()['encounters'] as $id => [$name]) $fabRunNames[$id] = $name;
    if (FaBRoguelikeContentPack1Enabled()) {
        foreach (FaBRoguelikeWorldData()['opponents'] as $id => $opponent) $fabRunNames[$id] = $opponent['name'];
    }
    foreach (FaBRoguelikeLegacyContent()['powers'] as $id => $power) $fabRunNames[$id] = $power['name'];
    $fabRunNames += ['rogue002' => 'Tusk', 'rogue005' => 'Greater Tusk', 'rogue032' => 'Shock and Claw'];
?>
<script>Object.assign(window.nameData || (window.nameData = {}), <?= json_encode($fabRunNames, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>);</script>
<?php endif; ?>
<link rel="stylesheet" href="./FaBSim/Custom/IconTheme.css?v=<?= filemtime(__DIR__ . '/IconTheme.css') ?>">
<link rel="stylesheet" href="./FaBSim/Custom/Interaction.css?v=<?= filemtime(__DIR__ . '/Interaction.css') ?>">
<link rel="stylesheet" href="./FaBSim/Custom/Shortcuts.css?v=<?= filemtime(__DIR__ . '/Shortcuts.css') ?>">
<link rel="stylesheet" href="./FaBSim/Custom/TableControls.css?v=<?= filemtime(__DIR__ . '/TableControls.css') ?>">
<link rel="stylesheet" href="./FaBSim/Custom/FanHand.css?v=<?= filemtime(__DIR__ . '/FanHand.css') ?>">
<script defer src="./FaBSim/Custom/KeywordGlossary.js?v=<?= filemtime(__DIR__ . '/KeywordGlossary.js') ?>"></script>
<script defer src="./FaBSim/Custom/FanHand.js?v=<?= filemtime(__DIR__ . '/FanHand.js') ?>"></script>
<div id="fab-table"<?= $fabIsRoguelike ? ' class="fab-roguelike-table"' : '' ?>>
<nav id="fab-table-tools" aria-label="Table controls">
  <a href="<?= $fabHomeHref ?>" aria-label="<?= $fabIsRoguelike ? 'Return to run' : 'Home' ?>">
    <span class="fab-toolbar-full-label"><?= $fabIsRoguelike ? 'Return to run' : 'Home' ?></span>
    <span class="fab-toolbar-short-label" aria-hidden="true"><?= $fabIsRoguelike ? 'Run' : 'Home' ?></span>
  </a>
  <div id="fab-events-mount"></div>
  <button type="button" id="fab-upf-home" aria-label="All opponents" hidden><span class="fab-toolbar-full-label">All opponents</span><span class="fab-toolbar-short-label" aria-hidden="true">All</span></button>
  <button type="button" id="fabLayersToggle" data-fab-panel="stack" aria-controls="fabLayersWindow" aria-expanded="false">Stack <span id="fabLayersCount" data-fab-panel-count>0</span></button>
  <button type="button" id="fabCombatToggle" data-fab-panel="chain" aria-label="Combat chain 0" aria-controls="fab-upf-chain-panel" aria-expanded="false"><span class="fab-toolbar-full-label">Combat chain</span><span class="fab-toolbar-short-label" aria-hidden="true">Chain</span> <span id="fabCombatCount" data-fab-panel-count>0</span></button>
  <button type="button" id="fab-table-menu" aria-label="Table menu" aria-controls="fab-table-options" aria-expanded="false"><span aria-hidden="true">☰</span></button>
  <div id="fab-table-options">
    <button type="button" data-fab-playmat-open aria-haspopup="dialog">Playmats</button>
    <button type="button" id="fab-undo">Undo last action</button>
    <button type="button" id="bug-report-button" onclick="openBugReportModal()">Report Bug</button>
  </div>
  <div id="fab-selection-prompt"><span id="fab-pitch-prompt" role="status" hidden>Choose a card to pitch</span></div>
</nav>
<p id="fab-priority-announcement" role="status"></p>
<?php include __DIR__ . '/MultiplayerLayout.php'; ?>
<div id="fab-duel-layout">
<style>
:root{
  --fab-gold:#d6aa4d;
  --fab-gold-soft:rgba(214,170,77,.3);
  --fab-panel:rgba(13,16,18,.88);
  --fab-slot:rgba(255,255,255,.045);
  --fab-line:rgba(255,255,255,.1);
  --fab-card-size:min(7.8vw,calc(14vh - 20px));
  --fab-side:20px;
}
html,body{margin:0;overflow:hidden;background:var(--fab-surface);color:#f3eee5;font-family:Inter,Segoe UI,sans-serif}
.fab-board{position:absolute;inset:0}
.fab-board-field{position:absolute;left:0;right:0;height:50%;pointer-events:none;box-sizing:border-box;background-size:cover;background-position:center;background-repeat:no-repeat}
.fab-board-opponent{top:0;border-bottom:1px solid var(--fab-field-line);background-color:var(--fab-field-cool);background-image:var(--fab-opponent-playmat,radial-gradient(ellipse at 50% 90%,var(--fab-light-cool),transparent 75%))}
.fab-board-local{bottom:0;background-color:var(--fab-field-warm);background-image:var(--fab-local-playmat,radial-gradient(ellipse at 50% 10%,var(--fab-light-warm),transparent 75%))}
#fab-duel-layout{
  --fab-hand-card:max(68px,var(--fab-card-size));
  --fab-hand-inset:calc(var(--fab-hand-card) + 19px);
  --fab-arsenal-size:max(32px,calc(var(--fab-card-size)/2));
  --fab-hero-inset:max(20%,calc(var(--fab-hand-inset) + var(--fab-arsenal-size) + var(--fab-arsenal-gap)));
  --fab-row-step:calc(var(--fab-card-size) + 2px + 1vh);
  --fab-row-outer:calc(var(--fab-hero-inset) - var(--fab-row-step));
}

.fab-zone{position:absolute;z-index:20;box-sizing:border-box;width:calc(var(--fab-card-size) + 10px);height:calc(var(--fab-card-size) + 10px);border:1px solid var(--fab-line);border-radius:9px;background:var(--fab-slot);padding:16px 4px 4px;overflow:visible;box-shadow:inset 0 0 22px rgba(0,0,0,.16)}
.fab-zone:has([data-mzid]){border-color:transparent;background:transparent;box-shadow:none}
.fab-zone:has([data-mzid]):before{display:none}
.fab-zone:before{content:attr(data-label);position:absolute;z-index:2;top:4px;left:7px;color:rgba(241,231,211,.66);font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.11em;pointer-events:none}
.fab-zone>div,.fab-zone>div>span{max-height:100%}
.fab-zone img{width:var(--fab-card-size)!important;height:var(--fab-card-size)!important;object-fit:cover!important;border-radius:5px!important;box-shadow:0 3px 10px rgba(0,0,0,.62)}
.fab-zone [id$="Wrapper"]{height:100%;overflow:visible!important}
.fab-zone [id^="my"],.fab-zone [id^="their"]{align-items:flex-end}
/* The slot already supplies its small uppercase title. Hide the renderer's plain label. */
.fab-zone:not(.fab-stat)>div>span>span:not([data-mzid]):not([id]){display:none}

/* Center ordinary hands and let larger hands scroll from the first card to the last. */
#myHandSlot,#theirHandSlot{left:25%;right:25%;width:auto;height:var(--fab-hand-inset);padding:4px 4px 0;border-color:transparent;background:transparent;box-shadow:none;z-index:24;pointer-events:none}
#myHandSlot [data-mzid],#theirHandSlot [data-mzid]{pointer-events:auto}
#myHandSlot{bottom:0}#theirHandSlot{top:8px}
@media (min-width:600px){.fab-roguelike-table #myHandSlot{left:18%;right:18%}}
#myHandSlot:before,#theirHandSlot:before{display:none}
#myHandWrapper,#theirHandWrapper{width:100%;height:100%;overflow:visible!important}
#myHand,#theirHand{color:transparent;font-size:0}
#myHand,#theirHand{display:flex!important;flex-direction:row!important;flex-wrap:nowrap!important;align-items:flex-start!important;justify-content:safe center!important;gap:clamp(3px,.45vw,8px);width:100%;height:100%;overflow-x:auto!important;overflow-y:hidden!important;scrollbar-width:thin;overscroll-behavior-inline:contain;pointer-events:auto}
#myHand>[data-mzid],#theirHand>[data-mzid]{flex:none;color:#f3eee5;font-size:initial}
#myHandSlot img,#theirHandSlot img{width:var(--fab-hand-card)!important;height:var(--fab-hand-card)!important}
#theirHandSlot img{filter:brightness(.72)}

/* Equipment uses one three-card column plus arms beside chest. P2 is turned 180 degrees on wider screens. */
#myEquipmentSlot,#theirEquipmentSlot{width:calc(var(--fab-row-step) + var(--fab-card-size) + 4px);height:calc(var(--fab-row-step)*2 + var(--fab-card-size) + 4px);padding:0;border:0;background:transparent;box-shadow:none}
#myEquipmentSlot{left:calc(var(--fab-side) + 3px);bottom:calc(var(--fab-row-outer) + 3px)}#theirEquipmentSlot{right:calc(var(--fab-side) + 3px);top:calc(var(--fab-row-outer) + 3px)}
#myEquipmentSlot:before,#theirEquipmentSlot:before{display:none}
#myEquipment,#theirEquipment{position:relative!important;display:block!important;width:100%;height:100%;overflow:visible}
#myEquipment,#theirEquipment{color:transparent;font-size:0}
#myEquipment>[data-mzid],#theirEquipment>[data-mzid]{position:absolute!important;margin:0!important}
#myEquipment>[data-mzid],#theirEquipment>[data-mzid]{color:#f3eee5;font-size:initial}
#myEquipment>[data-equipment-slot="head"]{top:0;left:0}
#myEquipment>[data-equipment-slot="off-hand"]{top:calc(var(--fab-row-step)*2);left:var(--fab-row-step)}
#myEquipment>[data-equipment-slot="chest"]{top:var(--fab-row-step);left:0}
#myEquipment>[data-equipment-slot="arms"]{top:var(--fab-row-step);left:var(--fab-row-step)}
#myEquipment>[data-equipment-slot="legs"]{top:calc(var(--fab-row-step)*2);left:0}
#theirEquipment>[data-equipment-slot="legs"]{top:0;left:0}
#theirEquipment>[data-equipment-slot="chest"]{top:var(--fab-row-step);left:0}
#theirEquipment>[data-equipment-slot="arms"]{top:var(--fab-row-step);left:var(--fab-row-step)}
#theirEquipment>[data-equipment-slot="head"]{top:calc(var(--fab-row-step)*2);left:0}
#theirEquipment>[data-equipment-slot="off-hand"]{top:0;left:var(--fab-row-step)}

/* Hero in the middle, weapons flanking it, arsenal immediately beneath/above. */
#myHeroSlot,#theirHeroSlot{left:calc(50% - (var(--fab-card-size) + 10px)/2);z-index:23}
#theirHeroSlot{top:var(--fab-hero-inset)}#myHeroSlot{bottom:var(--fab-hero-inset)}
.fab-rubble{
  position:absolute;top:2px;left:50%;transform:translateX(-50%);z-index:2;
  padding:3px 5px;border:1px solid #d4b477;border-radius:5px;background:#241b14;
  color:#fff3db;font:700 12px/1.2 'Segoe UI',sans-serif;white-space:nowrap;pointer-events:none
}
.fab-rubble[data-count="2"]{background:#862a16;border-color:#ffbb75}
#myWeaponsSlot,#theirWeaponsSlot{left:calc(50% - var(--fab-card-size)*1.5 - 1vh - 4px);width:calc(var(--fab-card-size)*3 + 2vh + 8px);height:calc(var(--fab-card-size) + 10px);padding:5px 0 0;border:0;background:transparent;box-shadow:none}
#theirWeaponsSlot{top:var(--fab-hero-inset)}#myWeaponsSlot{bottom:var(--fab-hero-inset)}
#myWeaponsSlot:before,#theirWeaponsSlot:before{display:none}
#myWeapons,#theirWeapons{justify-content:space-between!important;align-items:center!important;width:100%;color:transparent;font-size:0}
#myWeapons>[data-mzid],#theirWeapons>[data-mzid]{color:#f3eee5;font-size:initial}
#myWeapons>[data-mzid]:only-child,#theirWeapons>[data-mzid]:only-child{margin-right:auto!important}
.fab-duel-arsenal{
  --fab-arsenal-inset:calc(var(--fab-hero-inset) - var(--fab-arsenal-size) - var(--fab-arsenal-gap));
  position:absolute;z-index:21;left:calc(50% - var(--fab-arsenal-size)/2)
}
#fab-their-arsenal{top:var(--fab-arsenal-inset)}
#fab-my-arsenal{bottom:var(--fab-arsenal-inset)}

/* Compact Arena rows sit beside the equipment, toward the center line. */
.fab-duel-arena{
  position:absolute;z-index:22;left:calc(var(--fab-side) + var(--fab-row-step) + var(--fab-card-size) + 16px);right:max(55%,calc(50% + var(--fab-card-size)*1.5 + 1vh + 8px));
  overflow:auto;scrollbar-width:thin
}
#fab-my-arena{top:calc(50% + 8px)}
#fab-their-arena{bottom:calc(50% + 8px)}
.fab-duel-arena [id$="Arena"]{
  width:max-content;min-width:100%;box-sizing:border-box;padding:3px;flex-wrap:nowrap!important;justify-content:flex-start!important
}

/* Equal-sized utility slots: graveyard / deck / banish, pitch beside deck. */
#myDeckSlot,#theirDeckSlot,#myGraveyardSlot,#theirGraveyardSlot,#myBanishSlot,#theirBanishSlot,#myPitchSlot,#theirPitchSlot,#myHeroSlot,#theirHeroSlot{padding:4px}
#myDeckSlot,#theirDeckSlot,#myGraveyardSlot,#theirGraveyardSlot,#myBanishSlot,#theirBanishSlot{right:var(--fab-side)}
#theirBanishSlot{top:var(--fab-row-outer)}
#theirDeckSlot,#theirPitchSlot{top:var(--fab-hero-inset)}
#theirGraveyardSlot{top:calc(var(--fab-hero-inset) + var(--fab-row-step))}
#myGraveyardSlot{bottom:calc(var(--fab-hero-inset) + var(--fab-row-step))}
#myDeckSlot,#myPitchSlot{bottom:var(--fab-hero-inset)}
#myPitchSlot,#theirPitchSlot{right:calc(var(--fab-side) + var(--fab-row-step))}
#mySoulSlot{left:22%;bottom:4%}
#theirSoulSlot{left:22%;top:4%}
#myBanishSlot{bottom:var(--fab-row-outer)}
:is(#myDeckSlot,#theirDeckSlot,#myGraveyardSlot,#theirGraveyardSlot,#myBanishSlot,#theirBanishSlot,#myPitchSlot,#theirPitchSlot):not(:has([data-mzid])),:is(#myDeckSlot,#theirDeckSlot)[data-empty]{border-color:transparent;background:transparent;box-shadow:none}
:is(#myDeckSlot,#theirDeckSlot,#myGraveyardSlot,#theirGraveyardSlot,#myBanishSlot,#theirBanishSlot,#myPitchSlot,#theirPitchSlot):not(:has([data-mzid]))::before,:is(#myDeckSlot,#theirDeckSlot)[data-empty]::before{inset:6px 3px 0;display:grid;border-radius:8px;background:rgba(50,50,50,.5);place-items:center;color:#f4eded;font-size:13px;font-weight:400;text-transform:none;letter-spacing:0}
:is(#myDeckSlot,#theirDeckSlot)[data-empty] [data-mzid]{display:none}
:is(#myDeckSlot,#theirDeckSlot,#myGraveyardSlot,#theirGraveyardSlot,#myBanishSlot,#theirBanishSlot){
  --fab-pile-count:calc(var(--fab-card-size)*.32);
  --zone-count-size:var(--fab-pile-count);
  --zone-count-font-size:calc(var(--fab-pile-count)*.58);
  --zone-count-line-height:calc(var(--fab-pile-count) - 3px);
  --zone-count-border-width:1.5px;
  --zone-count-border-color:#1b1b1b;
  --zone-count-surface:#f6f2e9;
  --zone-count-text:#171717;
  --zone-count-text-shadow:none;
  --zone-count-font-family:system-ui,-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;
  --zone-count-font-weight:400;
  --zone-count-shadow:0 1px 3px rgba(0,0,0,.45),inset 0 1px 0 rgba(255,255,255,.9)
}
:is(#myDeckSlot,#theirDeckSlot,#myGraveyardSlot,#theirGraveyardSlot,#myBanishSlot,#theirBanishSlot){--zone-count-top:50%;--fab-pile-depth:calc(var(--fab-pile-cards,0)*.24px*var(--fab-pile-depth-scale,1))}
:is(#myDeckSlot,#theirDeckSlot,#myGraveyardSlot,#theirGraveyardSlot,#myBanishSlot,#theirBanishSlot) .counter-bubble{font-variant-numeric:tabular-nums}
:is(#myDeck,#theirDeck,#myGraveyard,#theirGraveyard,#myBanish,#theirBanish)>[data-mzid]{transform:translate(calc(var(--fab-pile-depth)/2),calc(var(--fab-pile-depth)/-2))}
:is(#myDeck,#theirDeck,#myGraveyard,#theirGraveyard,#myBanish,#theirBanish)>[data-mzid]>a{border-radius:6px;box-shadow:
  calc(var(--fab-pile-depth)/-6) calc(var(--fab-pile-depth)/6) 0 #7e7d7d,
  calc(var(--fab-pile-depth)/-3) calc(var(--fab-pile-depth)/3) 0 #5e5d5d,
  calc(var(--fab-pile-depth)/-2) calc(var(--fab-pile-depth)/2) 0 #7e7d7d,
  calc(var(--fab-pile-depth)*-2/3) calc(var(--fab-pile-depth)*2/3) 0 #5e5d5d,
  calc(var(--fab-pile-depth)*-5/6) calc(var(--fab-pile-depth)*5/6) 0 #7e7d7d,
  calc(var(--fab-pile-depth)*-1) var(--fab-pile-depth) 0 #5e5d5d,
  calc(var(--fab-pile-depth)*-1) calc(var(--fab-pile-depth) + 3px) 8px rgba(0,0,0,.6)}
:is(#myPitchSlot,#theirPitchSlot):not(:has([data-mzid]))::before{place-items:end center;padding-bottom:5px;box-sizing:border-box}
#myEquipment>.fab-equipment-empty,#theirEquipment>.fab-equipment-empty{position:absolute;box-sizing:border-box;width:calc(var(--fab-card-size) + 2px);height:calc(var(--fab-card-size) + 2px);margin:1px;display:grid;place-items:center;border-radius:8px;background:rgba(50,50,50,.5);color:#f4eded;font-size:13px;font-weight:400;pointer-events:none}

/* Counters belong to the objects they describe instead of occupying board zones. */
.fab-stat{display:grid;place-items:center;width:36px;height:36px;padding:0;border:2px solid rgba(214,170,77,.75);border-radius:50%;background:rgba(7,9,10,.94);box-shadow:0 3px 12px rgba(0,0,0,.7);font-size:18px;font-weight:900;line-height:1}
.fab-stat:before{display:none}
.fab-stat>div{display:grid;place-items:center;width:100%;height:100%}
.fab-stat[data-life]:after{content:attr(data-life);display:grid;place-items:center;position:absolute;inset:0;color:#f4eee1;font-size:18px;font-weight:900;line-height:1}
#myHealthSlot{left:calc(50% - 20px);bottom:var(--fab-hero-inset);z-index:27}
#theirHealthSlot{left:calc(50% - 20px);top:calc(var(--fab-hero-inset) + var(--fab-card-size) - 15px);z-index:27}
#myChiSlot{right:calc(var(--fab-card-size)*2 + 28px);bottom:calc(4% + var(--fab-card-size) + 2px);z-index:27}
#theirChiSlot{right:calc(var(--fab-card-size)*2 + 28px);top:calc(4% + var(--fab-card-size)*2 - 28px);z-index:27}
#myResourcesSlot{right:calc(var(--fab-side) + var(--fab-row-step) + var(--fab-card-size)/2 - 15px);bottom:calc(var(--fab-hero-inset) + var(--fab-card-size)/2 - 15px);z-index:27}
#theirResourcesSlot{right:calc(var(--fab-side) + var(--fab-row-step) + var(--fab-card-size)/2 - 15px);top:calc(var(--fab-hero-inset) + var(--fab-card-size)/2 - 15px);z-index:27}
#myActionPointsSlot,#theirActionPointsSlot{position:absolute;right:calc(var(--fab-side) + var(--fab-card-size) + 14px);z-index:27}
#myActionPointsSlot{bottom:calc(var(--fab-row-outer) + (var(--fab-card-size) - 40px)/2)}
#theirActionPointsSlot{top:calc(4% + (var(--fab-card-size) - 40px)/2)}
#theirActionPointsSlot .widget-button-pass{display:none}

@media (min-width:600px){
  #theirEquipment>:is([data-equipment-slot="legs"],[data-equipment-slot="chest"],[data-equipment-slot="head"]){left:var(--fab-row-step)}
  #theirEquipment>:is([data-equipment-slot="arms"],[data-equipment-slot="off-hand"]){left:0}
  #theirDeckSlot,#theirGraveyardSlot,#theirBanishSlot{left:var(--fab-side);right:auto}
  #theirPitchSlot{left:calc(var(--fab-side) + var(--fab-row-step));right:auto}
  #theirResourcesSlot{left:calc(var(--fab-side) + var(--fab-row-step) + var(--fab-card-size)/2 - 15px);right:auto}
  #theirActionPointsSlot{left:calc(var(--fab-side) + var(--fab-card-size) + 14px);right:auto;top:calc(var(--fab-row-outer) + (var(--fab-card-size) - 40px)/2)}
  #myChiSlot{right:calc(var(--fab-side) + var(--fab-row-step) + var(--fab-card-size) - 2px);bottom:calc(var(--fab-hero-inset) - 16px)}
  #theirChiSlot{left:calc(var(--fab-side) + var(--fab-row-step) + var(--fab-card-size) - 2px);right:auto;top:calc(var(--fab-hero-inset) + var(--fab-card-size) - 46px)}
}

@media (max-width:900px){
  :root{--fab-card-size:64px}
  #myHandSlot,#theirHandSlot{left:27%;right:27%}
  .fab-duel-arena{left:calc(var(--fab-card-size) + 4px);right:max(55%,calc(50% + 150px))}
}

@media (max-width:599px){
  :root{
    --fab-mobile-hand-card:clamp(60px,calc((100vw - 46px) / 4),108px);
    --fab-mobile-hand-inset:calc(var(--fab-mobile-hand-card) + 15px)
  }
  #fab-duel-layout{
    --fab-pile-size:clamp(29px,min(12vw,calc((100dvh - 300px) / 8)),44px);
    --fab-pile-step:calc(var(--fab-pile-size) + 8px);
    --fab-side-inset:calc(var(--fab-pile-size) + 18px);
    --fab-rail-bottom:calc(var(--fab-mobile-hand-inset) + 2px);
    --fab-row-step:calc(var(--fab-card-size) + 8px);
    --fab-side:12px
  }
  #myWeaponsSlot,#theirWeaponsSlot{
    left:50%;transform:translateX(-50%);
    width:min(calc(100% - 2 * var(--fab-side-inset)),calc(3 * var(--fab-card-size) + 24px));
    z-index:23;pointer-events:none
  }
  :is(#myWeapons,#theirWeapons) > [data-mzid]{pointer-events:auto}
  :is(#myDeckSlot,#theirDeckSlot,#myGraveyardSlot,#theirGraveyardSlot,
      #myBanishSlot,#theirBanishSlot,#myPitchSlot,#theirPitchSlot){
    right:8px;width:calc(var(--fab-pile-size) + 6px);height:calc(var(--fab-pile-size) + 6px);padding:2px
  }
  :is(#myDeckSlot,#theirDeckSlot,#myGraveyardSlot,#theirGraveyardSlot,
      #myBanishSlot,#theirBanishSlot,#myPitchSlot,#theirPitchSlot)::before{
    inset-inline:2px;text-align:center;font-size:7px;letter-spacing:0
  }
  :is(#myDeckSlot,#theirDeckSlot,#myGraveyardSlot,#theirGraveyardSlot,
      #myBanishSlot,#theirBanishSlot,#myPitchSlot,#theirPitchSlot) img{
    width:var(--fab-pile-size)!important;height:var(--fab-pile-size)!important
  }
  :is(#myDeckSlot,#theirDeckSlot,#myGraveyardSlot,#theirGraveyardSlot,#myBanishSlot,#theirBanishSlot){--fab-pile-count:max(14px,calc(var(--fab-pile-size)*.5));--fab-pile-depth-scale:.5}
  :is(#myDeckSlot,#theirDeckSlot,#myGraveyardSlot,#theirGraveyardSlot,#myBanishSlot,#theirBanishSlot,#myPitchSlot,#theirPitchSlot):not(:has([data-mzid]))::before,:is(#myDeckSlot,#theirDeckSlot)[data-empty]::before{inset:2px;font-size:7px}
  #myBanishSlot{bottom:var(--fab-rail-bottom)}
  #myDeckSlot{bottom:calc(var(--fab-rail-bottom) + var(--fab-pile-step))}
  #myGraveyardSlot{bottom:calc(var(--fab-rail-bottom) + 2 * var(--fab-pile-step))}
  #myPitchSlot{bottom:calc(var(--fab-rail-bottom) + 3 * var(--fab-pile-step))}
  #theirGraveyardSlot{top:8px}
  #theirDeckSlot{top:calc(8px + var(--fab-pile-step))}
  #theirBanishSlot{top:calc(8px + 2 * var(--fab-pile-step))}
  #theirPitchSlot{top:calc(8px + 3 * var(--fab-pile-step))}
  #myResourcesSlot,#theirResourcesSlot{
    right:calc(11px + (var(--fab-pile-size) - 36px) / 2);pointer-events:none
  }
  #myResourcesSlot{bottom:calc(var(--fab-rail-bottom) + 3 * var(--fab-pile-step) + (var(--fab-pile-size) - 30px) / 2)}
  #theirResourcesSlot{top:calc(8px + 3 * var(--fab-pile-step) + (var(--fab-pile-size) - 30px) / 2)}
  #theirHandSlot{left:8px;right:var(--fab-side-inset)}
  #myHandSlot{
    --fab-hand-card:var(--fab-mobile-hand-card);
    left:8px;right:8px;height:var(--fab-mobile-hand-inset)
  }
  #myHand{--fab-mobile-hand-gap:4px;gap:var(--fab-mobile-hand-gap)}
  /* Hidden card widgets can extend the scroll area even when the cards fit. */
  #myHand:not(:has(> :nth-child(5 of [data-mzid]))){overflow:clip!important}
  #myHand > [data-mzid]{
    flex-basis:min(var(--fab-hand-card),calc((100% - 3 * var(--fab-mobile-hand-gap)) / 4));
    min-width:0;margin:0!important
  }
  .fab-roguelike-table #myHand:has(> :nth-child(5 of [data-mzid])) > [data-mzid]{
    flex-basis:min(var(--fab-hand-card),calc((100% - 4 * var(--fab-mobile-hand-gap)) / 5))
  }
  .fab-roguelike-table #myHand:has(> :nth-child(6 of [data-mzid])) > [data-mzid]{
    flex-basis:min(var(--fab-hand-card),calc((100% - 5 * var(--fab-mobile-hand-gap)) / 6))
  }
  .fab-roguelike-table #myHand:has(> :nth-child(7 of [data-mzid])) > [data-mzid]{
    flex-basis:min(var(--fab-hand-card),calc((100% - 6 * var(--fab-mobile-hand-gap)) / 7))
  }
  #myHand > [data-mzid] > a{display:block;width:100%}
  #myHand > [data-mzid] > img,
  #myHand > [data-mzid] > a > img:first-child{
    display:block;box-sizing:border-box;width:100%!important;height:auto!important;aspect-ratio:1
  }
  :is(#myHeroSlot,#myWeaponsSlot,#myHealthSlot,#fab-my-arsenal){
    --fab-hero-inset:max(20%,calc(var(--fab-mobile-hand-inset) + var(--fab-arsenal-size) + var(--fab-arsenal-gap)))
  }
  #myEquipmentSlot,#mySoulSlot{bottom:var(--fab-rail-bottom)}
  #myEquipmentSlot{left:4px;transform:scale(.78);transform-origin:left bottom}
  #theirEquipmentSlot{left:4px;right:auto;top:4%;transform:scale(.78);transform-origin:left top}
  #myActionPointsSlot{top:calc(50% + 8px);right:var(--fab-side-inset);bottom:auto}
  .fab-duel-arena{right:55%}
}

@media (max-height:650px){
  #fab-duel-layout{
    --fab-card-size:clamp(34px,11vh,68px);
    --fab-hand-card:clamp(36px,12vh,76px);
  }
}

@media (min-width:1200px) and (min-height:820px){
  #fab-table.fab-roguelike-table #fab-duel-layout{
    width:min(100%,clamp(1280px,150vh,1920px));margin-inline:auto
  }
  .fab-roguelike-table .fab-board{left:50%;right:auto;width:100vw;transform:translateX(-50%)}
  .fab-roguelike-table .fab-duel-arena{right:max(55%,calc(50% + var(--fab-card-size)*1.9 + 8px))}
  #fab-table.fab-roguelike-table #fab-upf-chain-panel{
    --fab-chain-card-size:clamp(96px,min(5.8vw,11vh),132px);
    left:50%;top:calc(50% + 20px);transform:translate(-50%,-50%)
  }
  .fab-roguelike-table #fab-my-arena{top:calc(50% + 100px)}
  .fab-roguelike-table #fab-their-arena{bottom:calc(50% + 100px)}
}

</style>

<div class="fab-board" aria-hidden="true">
  <div class="fab-board-field fab-board-opponent"></div>
  <div class="fab-board-field fab-board-local"></div>
</div>
<?php
$zones = [
  'theirHand' => 'Hand', 'theirHero' => 'Hero',
  'theirWeapons' => 'Weapons', 'theirEquipment' => 'Equipment', 'theirDeck' => 'Deck',
  'theirGraveyard' => 'Graveyard', 'theirPitch' => 'Pitch',
  'theirSoul' => 'Soul', 'theirBanish' => 'Banish', 'myHand' => 'Hand', 'myHero' => 'Hero',
  'myWeapons' => 'Weapons', 'myEquipment' => 'Equipment', 'myDeck' => 'Deck',
  'myGraveyard' => 'Graveyard', 'myPitch' => 'Pitch', 'mySoul' => 'Soul', 'myBanish' => 'Banish',
];
foreach ($zones as $zone => $label) {
  echo '<div id="' . $zone . 'Slot" class="fab-zone" data-label="' . $label . '"><div id="' . $zone . '"></div></div>';
}
?>
<div id="fab-their-arsenal" class="fab-arsenal fab-duel-arsenal"></div>
<div id="fab-my-arsenal" class="fab-arsenal fab-duel-arsenal"></div>
<div id="fab-their-arena" class="fab-arena fab-duel-arena"></div>
<div id="fab-my-arena" class="fab-arena fab-duel-arena"></div>

<div id="myHealthSlot" class="fab-zone fab-stat" data-label="Life"><div id="myHealth"></div></div>
<div id="myChiSlot" title="Chi included in your total resources" class="fab-zone fab-stat" data-label="Chi"><div id="myChi"></div></div>
<div id="myResourcesSlot" class="fab-zone fab-stat" data-label="Pitch"><div id="myResources"></div></div>
<div id="myActionPointsSlot" class="fab-action-points"></div>
<div id="theirHealthSlot" class="fab-zone fab-stat" data-label="Life"><div id="theirHealth"></div></div>
<div id="theirChiSlot" title="Chi included in their total resources" class="fab-zone fab-stat" data-label="Chi"><div id="theirChi"></div></div>
<div id="theirResourcesSlot" class="fab-zone fab-stat" data-label="Pitch"><div id="theirResources"></div></div>
<div id="theirActionPointsSlot" class="fab-action-points"></div>

</div>
</div>
<?php
// NextTurn renders this layout before any game-state endpoint loads card data.
// Slot placement must use card types, not the equipment array order, which changes
// when bases transform into Evos or equipment returns from the combat chain.
require_once __DIR__ . '/../GeneratedCode/GeneratedCardDictionaries.php';
$fabEquipmentSlotByPrinting = [];
$fabEquipmentSlotByCardID = [];
if (function_exists('GetAllCardIds') && function_exists('CardTypes')) {
  foreach (GetAllCardIds() as $cardID) {
    $types = CardTypes($cardID);
    if (!is_array($types) || !in_array('Equipment', $types, true)) continue;
    foreach (['Head', 'Chest', 'Arms', 'Legs', 'Off-Hand'] as $slotName) {
      if (in_array($slotName, $types, true)) {
        $fabEquipmentSlotByCardID[strtolower((string)$cardID)] = strtolower($slotName);
        if (function_exists('CardPrinting_id')) {
          $printingID = CardPrinting_id($cardID);
          if ($printingID !== null && $printingID !== '') {
            $fabEquipmentSlotByPrinting[strtoupper((string)$printingID)] = strtolower($slotName);
          }
        }
        break;
      }
    }
  }
}
?>
<script>
var FaBEquipmentSlotByPrinting = <?php echo json_encode($fabEquipmentSlotByPrinting, JSON_UNESCAPED_SLASHES); ?>;
var FaBEquipmentSlotByCardID = <?php echo json_encode($fabEquipmentSlotByCardID, JSON_UNESCAPED_SLASHES); ?>;
Object.assign(FaBEquipmentSlotByCardID, {
  mask_of_momentum:'head', helm_of_isens_peak:'head', arcanite_skullcap:'head', ironrot_helm:'head', hope_merchants_hood:'head',
  barkbone_strapping:'chest', tectonic_plating:'chest', courage_of_bladehold:'chest', fyendals_spring_tunic:'chest', ironrot_plate:'chest',
  breaking_scales:'arms', crater_fist:'arms', braveforge_bracers:'arms', goliath_gauntlet:'arms', ironrot_gauntlet:'arms', stubby_hammerers:'arms',
  scabskin_leathers:'legs', refraction_bolters:'legs', snapdragon_scalers:'legs', ironrot_legs:'legs', mage_master_boots:'legs'
});

function FaBEquipmentSlotFromImage(src) {
  var fileName = decodeURIComponent(String(src || '').split('/').pop().split('?')[0]);
  var cardID = fileName.replace(/\.[^.]+$/, '').toLowerCase();
  if (FaBEquipmentSlotByCardID[cardID]) return FaBEquipmentSlotByCardID[cardID];
  var printing = cardID.toUpperCase();
  if (FaBEquipmentSlotByPrinting[printing]) return FaBEquipmentSlotByPrinting[printing];
  while (printing.indexOf('-') !== -1) {
    printing = printing.substring(0, printing.lastIndexOf('-'));
    if (FaBEquipmentSlotByPrinting[printing]) return FaBEquipmentSlotByPrinting[printing];
  }
  return '';
}

function FaBArrangeEquipment(zoneID) {
  var zone = document.getElementById(zoneID);
  if (!zone) return;
  var cards = Array.prototype.slice.call(zone.querySelectorAll(':scope > [data-mzid]'));
  var records = String(window[zoneID + 'Data'] || '').split('<|>');
  var fallback = ['head', 'arms', 'chest', 'legs'];
  cards.forEach(function(card, index) {
    var record = records[Number(card.dataset.mzid.split('-').pop())] || '';
    var cardID = record.trim().split(' ')[0].toLowerCase();
    try {
      cardID = JSON.parse(record.split(' ')[2]).CardID.toLowerCase();
    } catch {}
    var image = card.querySelector('img');
    var slot = FaBEquipmentSlotByCardID[cardID] || FaBEquipmentSlotFromImage(image ? image.src : '') || fallback[index] || 'legs';
    card.dataset.equipmentSlot = slot;
    card.setAttribute('aria-label', slot.charAt(0).toUpperCase() + slot.slice(1) + ' equipment');
  });
  if (!/^(my|their)Equipment$/.test(zoneID)) return;
  var filled = {};
  cards.forEach(function(card) { filled[card.dataset.equipmentSlot] = true; });
  ['head', 'chest', 'arms', 'legs'].forEach(function(slot) {
    var placeholder = zone.querySelector(':scope > .fab-equipment-empty[data-equipment-slot="' + slot + '"]');
    if (filled[slot]) {
      if (placeholder) placeholder.remove();
      return;
    }
    if (placeholder) return;
    placeholder = document.createElement('span');
    placeholder.className = 'fab-equipment-empty';
    placeholder.dataset.equipmentSlot = slot;
    placeholder.setAttribute('aria-hidden', 'true');
    placeholder.textContent = slot.charAt(0).toUpperCase() + slot.slice(1);
    zone.appendChild(placeholder);
  });
}

function FaBRefreshLifeTotals() {
  document.querySelectorAll('.fab-stat').forEach(function(slot) {
    if (!slot.title) slot.title = slot.dataset.label === 'AP' ? 'Action points' : slot.dataset.label === 'Pitch' ? 'Available pitch resources' : slot.dataset.label;
  });
  [['myHealthSlot', window.myHealthData], ['theirHealthSlot', window.theirHealthData]].forEach(function(entry) {
    var slot = document.getElementById(entry[0]);
    if (slot) slot.dataset.life = String(entry[1] === undefined || entry[1] === null ? '' : entry[1]).trim();
  });
  FaBRefreshOptionalCounters();
}

function FaBRefreshOptionalCounters() {
  var seats = String(window.SeatOrderData || '12').match(/[1-4]/g) || ['1', '2'];
  var viewer = Number(document.getElementById('playerID')?.value);
  if (!viewer) viewer = Number(document.getElementById('viewerPerspective')?.value || 1);
  var opponent = Number(seats.find(function(seat) { return Number(seat) !== viewer; }));
  [['my', viewer], ['their', opponent]].forEach(function(entry) {
    var prefix = entry[0];
    var heroSlot = document.getElementById(prefix + 'HeroSlot');
    if (heroSlot && heroSlot.closest('.fab-roguelike-table')) {
      var badge = heroSlot.querySelector('.fab-rubble');
      var hero = String(window[prefix + 'HeroData'] || '').trim().split('<|>')[0].split(' ');
      var dusk = hero[0] === 'rogue033' || hero[0] === 'rogue034';
      if (hero[0] === 'rogue044' || hero[0] === 'rogue040' || dusk) {
        var counters;
        try { counters = JSON.parse(hero[2]).Counters; } catch { counters = null; }
        var alpha = hero[0] === 'rogue040';
        var count = Number((alpha ? counters?.CHARGE : counters?.RUBBLE) || 0);
        var label = alpha ? ['Resting', 'Hit to stop', 'Interrupted', 'Charge +3'][count] : 'Rubble ' + count + '/3';
        if (dusk) {
          count = Number(counters?.DUSK || 0);
          label = count < 6 ? 'Dusk ' + count + '/6' : 'Dusk −1';
        }
        if (!badge) {
          badge = document.createElement('span');
          badge.className = 'fab-rubble';
          badge.setAttribute('role', 'status');
          heroSlot.appendChild(badge);
        }
        if (badge.textContent !== label) {
          badge.dataset.count = String(count);
          badge.textContent = label;
        }
      } else if (badge) badge.remove();
    }
    var chi = document.getElementById(prefix + 'ChiSlot');
    if (chi) chi.hidden = !(Number(window[prefix + 'ChiData']) > 0);
    var soul = document.getElementById(prefix + 'SoulSlot');
    if (soul) soul.hidden = !String(window[prefix + 'SoulData'] || '').split('<|>').some(function(record) {
      var card = record.trim().split(' ')[0]; return card && card !== '-';
    });
    var actions = document.getElementById(prefix + 'ActionPointsSlot');
    // The generated Pass control lives inside this slot and must remain usable
    // in the opponent's reaction windows, even while the AP badge is invisible.
    if (actions) actions.classList.toggle('fab-ap-inactive', Number(window.TurnPlayerData) !== entry[1]);
  });
}

function FaBRefreshLungeVisibility() {
  document.body.classList.toggle('fab-lunge-active', !!document.querySelector('.tcg-card-lunge-clone'));
}

function FaBRefreshPileDepth(slot) {
  var bubble = slot.querySelector('.counter-bubble');
  var isDeck = /DeckSlot$/.test(slot.id);
  var count = bubble ? (parseInt(bubble.textContent, 10) || 0) : (isDeck ? 0 : (slot.querySelector('[data-mzid]') ? 1 : 0));
  slot.style.setProperty('--fab-pile-cards', String(Math.min(count, 60)));
  slot.toggleAttribute('data-empty', count === 0);
}

window.SelectionMessageSettings = {
  embedTargetId: 'fab-selection-prompt',
  autoChooseOptionalTargets: false,
  shouldEmbed: function() {
    return window.SelectionMode?.inlineSpecs?.some(spec => /(?:Hand|Arsenal)$/.test(spec.zone));
  }
};
// Reuse the engine's selection-view hooks for the duel's my/their zone aliases.
// UPF renders absolute seat zones directly and needs no translation.
window.swuTwNormalizeSelection = function(specs) {
  var seats = String(window.SeatOrderData || '12').match(/[1-4]/g) || [];
  var input = document.getElementById('playerID');
  var viewer = input ? String(input.value) : '';
  if (seats.length !== 2 || !seats.includes(viewer)) return {inlineNormalized: specs, offViewSpecs: []};
  return {inlineNormalized: specs.map(function(spec) {
    var match = spec.zone && spec.zone.match(/^p([1-4])(.+)$/);
    if (!match || !seats.includes(match[1])) return spec;
    const zone = (match[1] === viewer ? 'my' : 'their') + match[2];
    // Temp has no board slot. The floating panels can cover weapons or hide older chain links.
    const forcePopup = zone === 'myTemp' || /(?:Weapons|CombatChain)$/.test(zone);
    return {...spec, zone, forcePopup};
  }), offViewSpecs: []};
};
window.swuTwRemapCardId = function(cardId) {
  var seats = String(window.SeatOrderData || '12').match(/[1-4]/g) || [];
  var input = document.getElementById('playerID');
  var viewer = input ? String(input.value) : '';
  if (seats.length !== 2 || !seats.includes(viewer)) return cardId;
  return cardId.replace(/^(my|their)/, function(prefix) {
    return 'p' + (prefix === 'my' ? viewer : seats.find(function(seat) { return seat !== viewer; }));
  });
};

document.addEventListener('DOMContentLoaded', function() {
  ['myEquipmentSlot', 'theirEquipmentSlot'].forEach(function(slotID) {
    var slot = document.getElementById(slotID);
    if (slot) new MutationObserver(function() { FaBArrangeEquipment(slotID.replace('Slot', '')); }).observe(slot, {childList:true, subtree:true});
  });
  ['myHealthSlot', 'theirHealthSlot', 'myChiSlot', 'theirChiSlot', 'mySoulSlot', 'theirSoulSlot', 'myActionPointsSlot', 'theirActionPointsSlot'].forEach(function(slotID) {
    var healthSlot = document.getElementById(slotID);
    if (healthSlot) new MutationObserver(FaBRefreshLifeTotals).observe(healthSlot, {childList:true, subtree:true});
  });
  ['myDeckSlot', 'theirDeckSlot', 'myGraveyardSlot', 'theirGraveyardSlot', 'myBanishSlot', 'theirBanishSlot'].forEach(function(slotID) {
    var pileSlot = document.getElementById(slotID);
    if (!pileSlot) return;
    new MutationObserver(function() { FaBRefreshPileDepth(pileSlot); }).observe(pileSlot, {childList:true, subtree:true});
    FaBRefreshPileDepth(pileSlot);
  });
  new MutationObserver(FaBRefreshLungeVisibility).observe(document.body, {childList:true});
  FaBArrangeEquipment('myEquipment');
  FaBArrangeEquipment('theirEquipment');
  FaBRefreshLifeTotals();
  FaBRefreshLungeVisibility();
});
</script>
</div>

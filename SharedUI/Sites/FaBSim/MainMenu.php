<?php
require_once __DIR__ . '/../../Render/PageEntry.php';
_SitePageSessionBootstrap();
$def = LoadSiteDef('FaBSim');
echo RenderHead($def);
?>
<body class="fab-menu-page">
<link rel="stylesheet" href="css/adventure.css?v=<?= filemtime(__DIR__ . '/css/adventure.css') ?>">
<main class="fab-home fab-start">
  <?php require __DIR__ . '/MenuHeader.php'; ?>
  <a class="fab-mode-roguelike" href="Roguelike.php">
    <span class="fab-kicker">Solo campaign</span>
    <strong>Roguelike</strong>
    <span class="fab-intro">Choose your hero, build a deck as you travel and hunt bounties across Rathe.</span>
    <span class="fab-enter"><span id="fab-run-action">Start a run</span> <span aria-hidden="true">→</span></span>
  </a>
  <section class="fab-panel fab-menu-grid" aria-label="Play with a deck">
    <div class="fab-loadout">
      <h2><label for="deck-input">Your deck</label></h2>
      <div id="fab-default-deck">
        <strong>Young Fai</strong> · Default deck
        <a href="https://fabrary.net/decks/01M29JXFK960C5JW8YV9YQPBA9" target="_blank" rel="noopener">View on Fabrary ↗</a>
      </div>
      <textarea id="deck-input" rows="3" spellcheck="false" placeholder="Or paste a Fabrary link, deck list or exported JSON"></textarea>
    </div>
    <div class="fab-matches">
      <h2>Choose a game</h2>
        <div class="fab-bot-picker">
          <label for="fab-bot-profile">Bot opponent</label>
          <select id="fab-bot-profile"><option value="fai">Fai</option><option value="goldfish">Goldfish</option><option value="ira">Ira · Crouching Tiger</option><option value="boltyn">Boltyn · Light Warrior</option><option value="maxx">Maxx &middot; Armory Deck (60 cards)</option><option value="uzuri">Uzuri · Stealth</option><option value="arakni">Arakni · Contracts</option><option value="dromai">Dromai · Ashwing Swarm</option><option value="lexi">Lexi · Elemental Ranger</option><option value="prism">Prism · Illusionist</option><option value="levia">Levia · Shadow Brute</option><option value="professor">Professor Teklovossen</option></select>
        </div>
      <div class="fab-modes">
        <button class="fab-mode fab-mode-bot" onclick="fabJoin()">Challenge a bot<span aria-hidden="true">→</span></button>
        <button class="fab-mode fab-mode-upf" onclick="fabJoin(true)">Ultimate Pit Fight<span aria-hidden="true">→</span></button>
      </div>
    </div>
  </section>
</main>
<script>
const fabRoot='FaBSim'; let fabLobby='';
const fabDeckInput=document.getElementById('deck-input');
const fabDefaultDeck=document.getElementById('fab-default-deck');
const fabDefaultDeckLink=fabDefaultDeck.querySelector('a');
function fabUpdateDefaultDeck(){
  const hasCustomDeck=fabDeckInput.value.trim()!=='';
  fabDefaultDeck.hidden=hasCustomDeck;
}
function fabRefreshRun(){
  let save;
  try { save=JSON.parse(localStorage.getItem('FaBSim:roguelike:v1')); }
  catch { /* Storage may be unavailable. Keep the menu usable. */ }
  document.getElementById('fab-run-action').textContent=save?.hero
    ? (save.result ? 'View run results' : 'Continue run') : 'Start a run';
}
window.addEventListener('pageshow',fabRefreshRun);
window.addEventListener('storage',fabRefreshRun);
fabRefreshRun();
fabDeckInput.addEventListener('input',fabUpdateDefaultDeck);
window.addEventListener('pageshow',fabUpdateDefaultDeck);
fabUpdateDefaultDeck();
function fabJoin(upf=false){
  const deck=fabDeckInput.value.trim()||fabDefaultDeckLink.href;
  const body=new URLSearchParams({rootName:fabRoot,deckLink:deck,game_type:'casual'});
  if(upf){
    body.set('createPrivate','1');
    body.set('format','upf');
  }else{
    const botProfile=document.getElementById('fab-bot-profile').value;
    if(botProfile==='goldfish') body.set('createGoldfish','1');
    else {body.set('format','bot');body.set('botProfile',botProfile);}
  }
  fetch('/TCGEngine/APIs/Lobbies/JoinQueue.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body})
    .then(r=>r.json()).then(data=>{if(data.error||data.success===false)throw new Error(data.error||data.message);fabLobby=data.lobbyID||'';if(upf){localStorage.setItem('tcg:lobbyAuth:'+fabLobby,JSON.stringify({authKey:data.authKey,ts:Date.now()}));location.href='/TCGEngine/SharedUI/Sites/FaBSim/WaitingRoom.php?lobby='+encodeURIComponent(fabLobby);return;}if(data.ready)fabOpen(data);else fabPoll(data.playerID,data.authKey);})
    .catch(e=>StyledAlert(e.message||'Unable to join queue.'));
}
function fabPoll(playerID,authKey){
  const body=new URLSearchParams({rootName:fabRoot,playerID:String(playerID),lobbyID:fabLobby,authKey:String(authKey||'')});
  fetch('/TCGEngine/APIs/Lobbies/PollLobbyUpdates.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body})
    .then(r=>r.json()).then(data=>{if(data.ready)fabOpen({...data,authKey:data.authKey||authKey});else setTimeout(()=>fabPoll(playerID,authKey),1500);})
    .catch(()=>setTimeout(()=>fabPoll(playerID,authKey),3000));
}
function fabOpen(data){
  const u=new URL('/TCGEngine/NextTurn.php',location.origin);u.searchParams.set('folderPath',fabRoot);u.searchParams.set('gameName',data.gameName);u.searchParams.set('playerID',data.playerID);if(data.authKey)u.searchParams.set('authKey',data.authKey);location.href=u;
}
</script>
<?php include_once __DIR__ . '/Disclaimer.php'; ?>

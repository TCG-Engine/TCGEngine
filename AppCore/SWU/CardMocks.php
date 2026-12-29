<?php
// Mock (preview) card definitions — TRACKED SOURCE, merged into the generated card
// dictionaries at generation time by AppCore/SWU/MockCardMerge.php.
//
// Keyed by the ordinary SET_NNN CardID. Card logic, tests and decks use that ID; only the
// IMAGE files carry a "mock_" prefix. Official data always wins: once a card exists in the
// real API response its mock entry is ignored and reported as superseded.
//
// Managed by zzPreviewTool.php?rootName=SWUSim (dev only) — hand-editing is fine too.
// This file must stay inert at runtime: it returns data and registers nothing.
//
// SCAFFOLD-IGNORE: pure DATA, not a card implementation. Tools that infer "is this card implemented?"
// by grepping quoted CardIDs under SWUSim/Custom/ must skip this file, or every card listed here looks
// implemented and gets no stub / is dropped from gap reports. This marker lives in the WRITER's header
// constant on purpose — patching it into the file by hand is lost on the next mock write.
//
// Fields (all optional except title/type/set):
//   title, subtitle, type, arena, cost, power, hp, upgradePower, upgradeHp,
//   aspect[], trait[], text, epicAction, deployText, unique, rarity, set,
//   imageUrl, imageUrlBack,
//   leaderUnitTitle, leaderUnitSubtitle, leaderUnitTrait[], leaderUnitArena, leaderUnitType
return array (
  'MOB1_001' => 
  array (
    'title' => 'Kix',
    'subtitle' => 'Clone Medic',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Rare',
    'set' => 'MOB1',
    'cost' => 4,
    'power' => 3,
    'hp' => 4,
    'aspect' => 
    array (
      0 => 'Vigilance',
      1 => 'Heroism',
    ),
    'trait' => 
    array (
      0 => 'Republic',
      1 => 'Clone',
      2 => 'Trooper',
    ),
    'text' => 'When Played/On Attack: You may heal up up to 2 damage from another friendly unit.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => '',
    'imageUrlBack' => '',
    'imageSource' => 'upload',
    'frame' => 
    array (
      'zoom' => 1,
      'offsetX' => 0,
      'offsetY' => 0,
    ),
  ),
  'MOB1_002' => 
  array (
    'title' => 'Tup',
    'subtitle' => 'Not Himself',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Rare',
    'set' => 'MOB1',
    'cost' => 5,
    'power' => 4,
    'hp' => 4,
    'aspect' => 
    array (
      0 => 'Aggression',
      1 => 'Heroism',
    ),
    'trait' => 
    array (
      0 => 'Republic',
      1 => 'Clone',
      2 => 'Trooper',
    ),
    'text' => 'When Played: Deal 1 damage to each other ground unit.
When Defeated: Deal 2 damage to each ground unit.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => '',
    'imageUrlBack' => '',
    'imageSource' => 'upload',
    'frame' => 
    array (
      'zoom' => 1,
      'offsetX' => 0,
      'offsetY' => 0,
    ),
  ),
  'SKY_003' => 
  array (
    'title' => 'Kylo Ren',
    'subtitle' => 'Force Majeure',
    'type' => 'Leader',
    'arena' => 'Ground',
    'rarity' => 'Special',
    'set' => 'SKY',
    'cost' => 6,
    'power' => 3,
    'hp' => 7,
    'aspect' => 
    array (
      0 => 'Vigilance',
      1 => 'Villainy',
    ),
    'trait' => 
    array (
      0 => 'Force',
      1 => 'First Order',
      2 => 'Official',
    ),
    'text' => 'Action [1 resource, Exhaust]: Attack with a unit. For this attack, it deals combat damage equal to its remaining HP instead of its power.',
    'epicAction' => 'Epic Action: If you control 6 or more resources, deploy this leader.',
    'deployText' => 'While a friendly unit is attacking, you may have it deal combat damage equal to its remaining HP instead of its power.',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/003.png',
    'imageUrlBack' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/003-back.png',
    'leaderUnitTitle' => '',
    'leaderUnitSubtitle' => '',
    'leaderUnitTrait' => 
    array (
    ),
    'leaderUnitArena' => '',
    'leaderUnitType' => '',
  ),
  'SKY_014' => 
  array (
    'title' => 'Rey',
    'subtitle' => 'All The Jedi',
    'type' => 'Leader',
    'arena' => 'Ground',
    'rarity' => 'Special',
    'set' => 'SKY',
    'cost' => 7,
    'power' => 5,
    'hp' => 8,
    'aspect' => 
    array (
      0 => 'Aggression',
      1 => 'Heroism',
    ),
    'trait' => 
    array (
      0 => 'Force',
      1 => 'Jedi',
      2 => 'Resistance',
    ),
    'text' => 'Action [Exhaust]: Play a unit (paying its cost). If you do, search the top 3 cards of your deck for a Jedi card and discard it. (Put the other cards on the bottom of your deck in a random order.)',
    'epicAction' => 'Epic Action: If you control 7 or more resources, deploy this leader.',
    'deployText' => 'When Deployed: You may inherit Jedi. This unit uses the "When Played" abilities of the inherited card as if she were just played.
On Attack: You may inherit Jedi. This unit uses the "On Attack" abilities of the inherited card.',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/014.png',
    'imageUrlBack' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/014-back.png',
    'leaderUnitTitle' => '',
    'leaderUnitSubtitle' => '',
    'leaderUnitTrait' => 
    array (
    ),
    'leaderUnitArena' => '',
    'leaderUnitType' => '',
  ),
  'SKY_021' => 
  array (
    'title' => 'Tomb of Bane',
    'subtitle' => '',
    'type' => 'Base',
    'arena' => '',
    'rarity' => 'Rare',
    'set' => 'SKY',
    'hp' => 28,
    'aspect' => 
    array (
      0 => 'Vigilance',
    ),
    'trait' => 
    array (
      0 => 'Moraband',
    ),
    'text' => 'When the first action phase starts: You may search the top 8 cards of your deck for a card and discard it. (Put the other cards on the bottom of your deck in a random order.)',
    'epicAction' => '',
    'deployText' => '',
    'unique' => false,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/021.png',
    'imageUrlBack' => '',
  ),
  'SKY_022' => 
  array (
    'title' => 'Coven Enclave',
    'subtitle' => '',
    'type' => 'Base',
    'arena' => '',
    'rarity' => 'Rare',
    'set' => 'SKY',
    'hp' => 27,
    'aspect' => 
    array (
      0 => 'Command',
    ),
    'trait' => 
    array (
      0 => 'Brendok',
    ),
    'text' => 'Ignore the aspect penalties on units you play that share a name with a friendly leader.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => false,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/022.png',
    'imageUrlBack' => '',
  ),
  'SKY_027' => 
  array (
    'title' => 'The Imperial Palace',
    'subtitle' => '',
    'type' => 'Base',
    'arena' => '',
    'rarity' => 'Rare',
    'set' => 'SKY',
    'hp' => 29,
    'aspect' => 
    array (
      0 => 'Aggression',
    ),
    'trait' => 
    array (
      0 => 'Coruscant',
    ),
    'text' => 'When the first action phase starts: Each player draws a card.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => false,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/027.png',
    'imageUrlBack' => '',
  ),
  'SKY_028' => 
  array (
    'title' => 'Caretaker Village',
    'subtitle' => '',
    'type' => 'Base',
    'arena' => '',
    'rarity' => 'Rare',
    'set' => 'SKY',
    'hp' => 27,
    'aspect' => 
    array (
      0 => 'Cunning',
    ),
    'trait' => 
    array (
      0 => 'Ahch-To',
    ),
    'text' => 'When the first action phase starts: Draw 2 cards, then discard 2 cards from your hand.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => false,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/028.png',
    'imageUrlBack' => '',
  ),
  'SKY_035' => 
  array (
    'title' => 'Grogu',
    'subtitle' => 'Child of Two Worlds',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Legendary',
    'set' => 'SKY',
    'cost' => 2,
    'power' => 2,
    'hp' => 4,
    'aspect' => 
    array (
      0 => 'Command',
      1 => 'Aggression',
      2 => 'Heroism',
    ),
    'trait' => 
    array (
      0 => 'Force',
    ),
    'text' => 'When Played: You may inherit Jedi or Mandalorian. If you inherit Jedi, deal 2 damage to a unit and 2 damage to a base. If you inherit Mandalorian, give an Experience token to this unit and to another friendly unit.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/035.png',
    'imageUrlBack' => '',
  ),
  'SKY_044' => 
  array (
    'title' => 'Thrawn\'s Legionnaire',
    'subtitle' => '',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Uncommon',
    'set' => 'SKY',
    'cost' => 2,
    'power' => 3,
    'hp' => 2,
    'aspect' => 
    array (
      0 => 'Vigilance',
      1 => 'Villainy',
    ),
    'trait' => 
    array (
      0 => 'Imperial',
      1 => 'Night',
      2 => 'Undead',
      3 => 'Trooper',
    ),
    'text' => 'When Defeated: You may inherit Trooper (purge another Trooper card from your discard pile). If you do, return this unit from your discard pile to your hand.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => false,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/044.png',
    'imageUrlBack' => '',
  ),
  'SKY_046' => 
  array (
    'title' => 'Albrekh',
    'subtitle' => 'Sith Alchemist',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Rare',
    'set' => 'SKY',
    'cost' => 4,
    'power' => 3,
    'hp' => 5,
    'aspect' => 
    array (
      0 => 'Vigilance',
      1 => 'Villainy',
    ),
    'trait' => 
    array (
      0 => 'First Order',
      1 => 'Sith',
    ),
    'text' => 'When Played: Search the top 8 cards of your deck for an upgrade, reveal it, and draw it. The next copy of that card you play this phase costs [2 resources] less.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/046.png',
    'imageUrlBack' => '',
  ),
  'SKY_049' => 
  array (
    'title' => 'Supporting UA-TT',
    'subtitle' => '',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Special',
    'set' => 'SKY',
    'cost' => 5,
    'power' => 4,
    'hp' => 7,
    'aspect' => 
    array (
      0 => 'Vigilance',
      1 => 'Villainy',
    ),
    'trait' => 
    array (
      0 => 'First Order',
      1 => 'Vehicle',
      2 => 'Walker',
    ),
    'text' => 'When Played: Heal up to 5 damage from among friendly units.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => false,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/049.png',
    'imageUrlBack' => '',
  ),
  'SKY_053' => 
  array (
    'title' => 'Kylo Ren\'s Lightsaber',
    'subtitle' => 'Watch Your Fingers',
    'type' => 'Upgrade',
    'arena' => '',
    'rarity' => 'Special',
    'set' => 'SKY',
    'cost' => 2,
    'upgradePower' => 0,
    'upgradeHp' => 3,
    'aspect' => 
    array (
      0 => 'Vigilance',
      1 => 'Villainy',
    ),
    'trait' => 
    array (
      0 => 'Item',
      1 => 'Weapon',
      2 => 'Lightsaber',
    ),
    'text' => 'Attach to a non-Vehicle unit.
Attached unit gains: "While defending, you may have this unit deal combat damage equal to its remaining HP instead of its power."',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/053.png',
    'imageUrlBack' => '',
  ),
  'SKY_058' => 
  array (
    'title' => 'Anakin Skywalker',
    'subtitle' => 'Small Fry',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Uncommon',
    'set' => 'SKY',
    'cost' => 2,
    'power' => 2,
    'hp' => 3,
    'aspect' => 
    array (
      0 => 'Vigilance',
      1 => 'Heroism',
    ),
    'trait' => 
    array (
      0 => 'Force',
    ),
    'text' => 'When Played: If you control another Unique unit, give an Experience token to this unit.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/058.png',
    'imageUrlBack' => '',
  ),
  'SKY_067' => 
  array (
    'title' => 'Luke Skywalker',
    'subtitle' => 'Like My Father Before Me',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Legendary',
    'set' => 'SKY',
    'cost' => 8,
    'power' => 6,
    'hp' => 7,
    'aspect' => 
    array (
      0 => 'Vigilance',
      1 => 'Heroism',
    ),
    'trait' => 
    array (
      0 => 'Force',
      1 => 'Jedi',
      2 => 'Rebel',
    ),
    'text' => 'Restore 5
When Played: You may inherit Jedi. If you do, defeat a non-leader unit.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/067.png',
    'imageUrlBack' => '',
  ),
  'SKY_097' => 
  array (
    'title' => 'Trudgen',
    'subtitle' => 'Trophy Collector',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Special',
    'set' => 'SKY',
    'cost' => 3,
    'power' => 3,
    'hp' => 4,
    'aspect' => 
    array (
      0 => 'Command',
      1 => 'Villainy',
    ),
    'trait' => 
    array (
      0 => 'First Order',
    ),
    'text' => 'When an enemy unit is defeated: Give an Experience token to a friendly unit.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/097.png',
    'imageUrlBack' => '',
  ),
  'SKY_098' => 
  array (
    'title' => 'General Hux',
    'subtitle' => 'Malicious Compliance',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Special',
    'set' => 'SKY',
    'cost' => 4,
    'power' => 4,
    'hp' => 5,
    'aspect' => 
    array (
      0 => 'Command',
      1 => 'Villainy',
    ),
    'trait' => 
    array (
      0 => 'First Order',
      1 => 'Official',
    ),
    'text' => 'While you control First Order leader, this unit gets +0/+2 and gains Overwhelm.
While an opponent controls a ground unit, this unit can\'t attack bases.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/098.png',
    'imageUrlBack' => '',
  ),
  'SKY_103' => 
  array (
    'title' => 'Night Buzzard',
    'subtitle' => 'Floating Dungeon',
    'type' => 'Unit',
    'arena' => 'Space',
    'rarity' => 'Special',
    'set' => 'SKY',
    'cost' => 6,
    'power' => 4,
    'hp' => 8,
    'aspect' => 
    array (
      0 => 'Command',
      1 => 'Villainy',
    ),
    'trait' => 
    array (
      0 => 'First Order',
      1 => 'Vehicle',
      2 => 'Transport',
    ),
    'text' => 'Sentinel (Enemy units in this arena must attack a Sentinel when they attack you.)
Overwhelm (When attacking an enemy unit, deal excess damage to the opponent\'s base.)',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/103.png',
    'imageUrlBack' => '',
  ),
  'SKY_107' => 
  array (
    'title' => 'Shmi Skywalker',
    'subtitle' => 'Don\'t Look Back',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Uncommon',
    'set' => 'SKY',
    'cost' => 1,
    'power' => 2,
    'hp' => 2,
    'aspect' => 
    array (
      0 => 'Command',
      1 => 'Heroism',
    ),
    'trait' => 
    array (
      0 => 'Fringe',
    ),
    'text' => 'When Played: You may inherit Force. If you do, search the top 5 cards of your deck for a Force unit, reveal it, and draw it. (Put the other cards on the bottom of your deck in a random order.)',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/107.png',
    'imageUrlBack' => '',
  ),
  'SKY_115' => 
  array (
    'title' => 'Rose Tico',
    'subtitle' => 'I Saved You, Dummy',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Rare',
    'set' => 'SKY',
    'cost' => 5,
    'power' => 4,
    'hp' => 6,
    'aspect' => 
    array (
      0 => 'Command',
      1 => 'Heroism',
    ),
    'trait' => 
    array (
      0 => 'Resistance',
    ),
    'text' => 'Bolster 2
When Played/When Defeated: The next event played by each opponent this round loses all abilities.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/115.png',
    'imageUrlBack' => '',
  ),
  'SKY_139' => 
  array (
    'title' => 'Bash',
    'subtitle' => '',
    'type' => 'Event',
    'arena' => '',
    'rarity' => 'Common',
    'set' => 'SKY',
    'cost' => 3,
    'aspect' => 
    array (
      0 => 'Command',
    ),
    'trait' => 
    array (
      0 => 'Tactic',
    ),
    'text' => 'A friendly unit deals damage equal to its remaining HP to another unit in its arena.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => false,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/139.png',
    'imageUrlBack' => '',
  ),
  'SKY_149' => 
  array (
    'title' => 'Darth Vader',
    'subtitle' => 'Fueled By Hate',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Rare',
    'set' => 'SKY',
    'cost' => 6,
    'power' => 4,
    'hp' => 8,
    'aspect' => 
    array (
      0 => 'Aggression',
      1 => 'Villainy',
    ),
    'trait' => 
    array (
      0 => 'Force',
      1 => 'Sith',
    ),
    'text' => 'This unit gets +2/+0 for each card named Anakin Skywalker in your discard pile.
While this unit has 10 or more power, he gains Saboteur.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/149.png',
    'imageUrlBack' => '',
  ),
  'SKY_154' => 
  array (
    'title' => 'Anakin Skywalker',
    'subtitle' => 'I\'m Taking Him Now!',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Legendary',
    'set' => 'SKY',
    'cost' => 6,
    'power' => 7,
    'hp' => 5,
    'aspect' => 
    array (
      0 => 'Aggression',
      1 => 'Aggression',
      2 => 'Heroism',
    ),
    'trait' => 
    array (
      0 => 'Force',
      1 => 'Jedi',
      2 => 'Republic',
    ),
    'text' => 'Overwhelm
When Played: Choose one: Either deal 5 damage to an enemy unit or deal 2 damage to each enemy unit.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/154.png',
    'imageUrlBack' => '',
  ),
  'SKY_162' => 
  array (
    'title' => 'Adi Gallia',
    'subtitle' => 'Rise',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Special',
    'set' => 'SKY',
    'cost' => 5,
    'power' => 3,
    'hp' => 6,
    'aspect' => 
    array (
      0 => 'Aggression',
      1 => 'Heroism',
    ),
    'trait' => 
    array (
      0 => 'Force',
      1 => 'Jedi',
      2 => 'Republic',
    ),
    'text' => 'Raid 3
Overwhelm
When Played: Give a friendly unit Raid 3 or Overwhelm for this phase.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/162.png',
    'imageUrlBack' => '',
  ),
  'SKY_165' => 
  array (
    'title' => 'Mace Windu',
    'subtitle' => 'Double Whammy',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Special',
    'set' => 'SKY',
    'cost' => 7,
    'power' => 4,
    'hp' => 8,
    'aspect' => 
    array (
      0 => 'Aggression',
      1 => 'Heroism',
    ),
    'trait' => 
    array (
      0 => 'Force',
      1 => 'Jedi',
      2 => 'Republic',
    ),
    'text' => 'Overwhelm (When attacking an enemy unit, deal excess damage to the opponent\'s base.)
On Attack: If this unit is attacking a unit, double his power for this attack.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/165.png',
    'imageUrlBack' => '',
  ),
  'SKY_167' => 
  array (
    'title' => 'The Skywalker Lightsaber',
    'subtitle' => 'Legacy Ignited',
    'type' => 'Upgrade',
    'arena' => 'Ground',
    'rarity' => 'Special',
    'set' => 'SKY',
    'cost' => 4,
    'upgradePower' => 2,
    'upgradeHp' => 2,
    'aspect' => 
    array (
      0 => 'Aggression',
      1 => 'Heroism',
    ),
    'trait' => 
    array (
      0 => 'Item',
      1 => 'Weapon',
      2 => 'Lightsaber',
    ),
    'text' => 'Attach to a non-Vehicle unit.
When Played: You may inherit Jedi (purge a Jedi card from your discard pile). If you do, deal 4 damage to a unit.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/167.png',
    'imageUrlBack' => '',
  ),
  'SKY_194' => 
  array (
    'title' => 'Shu Mai',
    'subtitle' => 'Commerce Guild Presidente',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Rare',
    'set' => 'SKY',
    'cost' => 2,
    'power' => 2,
    'hp' => 4,
    'aspect' => 
    array (
      0 => 'Cunning',
      1 => 'Villainy',
    ),
    'trait' => 
    array (
      0 => 'Separatist',
      1 => 'Official',
    ),
    'text' => 'On Attack: You may inherit Separatist any number of times. For each card inherited this way, ready a resource.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/194.png',
    'imageUrlBack' => '',
  ),
  'SKY_195' => 
  array (
    'title' => 'Admiral Ozzel',
    'subtitle' => 'In The Hot Seat',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Uncommon',
    'set' => 'SKY',
    'cost' => 3,
    'power' => 4,
    'hp' => 3,
    'aspect' => 
    array (
      0 => 'Cunning',
      1 => 'Villainy',
    ),
    'trait' => 
    array (
      0 => 'Imperial',
      1 => 'Official',
    ),
    'text' => 'Bolster 1 (When a friendly unit enters play, you may defeat this unit to give 1 Experience token to that unit.)
When Defeated: Exhaust an enemy unit.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/195.png',
    'imageUrlBack' => '',
  ),
  'SKY_206' => 
  array (
    'title' => 'Aayla Secura',
    'subtitle' => 'Let It Guide You',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Special',
    'set' => 'SKY',
    'cost' => 2,
    'power' => 3,
    'hp' => 3,
    'aspect' => 
    array (
      0 => 'Cunning',
      1 => 'Heroism',
    ),
    'trait' => 
    array (
      0 => 'Force',
      1 => 'Jedi',
      2 => 'Republic',
      3 => 'Twi\'lek',
    ),
    'text' => 'On Attack: The next Jedi unit you play this phase enters play ready.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/206.png',
    'imageUrlBack' => '',
  ),
  'SKY_210' => 
  array (
    'title' => 'Ezra Bridger',
    'subtitle' => 'Follow the Light',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Special',
    'set' => 'SKY',
    'cost' => 3,
    'power' => 3,
    'hp' => 4,
    'aspect' => 
    array (
      0 => 'Cunning',
      1 => 'Heroism',
    ),
    'trait' => 
    array (
      0 => 'Force',
      1 => 'Jedi',
      2 => 'New Republic',
      3 => 'Spectre',
    ),
    'text' => 'When Played: You may discard a card from your hand. If you do, return a non-leader unit that costs the same as the discarded card to its owner\'s hand.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/210.png',
    'imageUrlBack' => '',
  ),
  'SKY_212' => 
  array (
    'title' => 'Luke Skywalker',
    'subtitle' => 'See You Around, Kid',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Rare',
    'set' => 'SKY',
    'cost' => 3,
    'power' => 1,
    'hp' => 3,
    'aspect' => 
    array (
      0 => 'Cunning',
      1 => 'Heroism',
    ),
    'trait' => 
    array (
      0 => 'Force',
      1 => 'Jedi',
    ),
    'text' => 'Bolster 2
When Played: Choose an arena. Exhaust each other unit in that arena.
When the regroup phase starts: Defeat this unit.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/212.png',
    'imageUrlBack' => '',
  ),
  'SKY_215' => 
  array (
    'title' => 'Leia Organa',
    'subtitle' => 'Strong In the Force',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Uncommon',
    'set' => 'SKY',
    'cost' => 5,
    'power' => 3,
    'hp' => 3,
    'aspect' => 
    array (
      0 => 'Cunning',
      1 => 'Heroism',
    ),
    'trait' => 
    array (
      0 => 'Force',
    ),
    'text' => 'When Played: You may inherit Force (purge another Force card from your discard pile). If you do, return a non-leader unit to its owner\'s hand.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/215.png',
    'imageUrlBack' => '',
  ),
  'SKY_219' => 
  array (
    'title' => 'Leia\'s Lightsaber',
    'subtitle' => 'Finish My Journey',
    'type' => 'Upgrade',
    'arena' => '',
    'rarity' => 'Special',
    'set' => 'SKY',
    'cost' => 2,
    'upgradePower' => 2,
    'upgradeHp' => 1,
    'aspect' => 
    array (
      0 => 'Cunning',
      1 => 'Heroism',
    ),
    'trait' => 
    array (
      0 => 'Item',
      1 => 'Weapon',
      2 => 'Lightsaber',
    ),
    'text' => 'Attach to a non-Vehicle unit.
When Played: If attached unit is Rey or Leia Organa, you may attack with her. During this attack, she deals combat damage before the defending unit.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/219.png',
    'imageUrlBack' => '',
  ),
  'SKY_250' => 
  array (
    'title' => 'Kylo Ren\'s Helmet',
    'subtitle' => 'Reforged',
    'type' => 'Upgrade',
    'arena' => '',
    'rarity' => 'Special',
    'set' => 'SKY',
    'cost' => 1,
    'upgradePower' => 0,
    'upgradeHp' => 2,
    'aspect' => 
    array (
      0 => 'Villainy',
    ),
    'trait' => 
    array (
      0 => 'Item',
      1 => 'Armor',
    ),
    'text' => 'Attach to a non-Vehicle unit.
Action: Play this upgrade from your discard pile (paying its cost) on a unit named Kylo Ren.',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/250.png',
    'imageUrlBack' => '',
  ),
  'SKY_257' => 
  array (
    'title' => 'Osha',
    'subtitle' => 'Reluctant Detective',
    'type' => 'Unit',
    'arena' => 'Ground',
    'rarity' => 'Uncommon',
    'set' => 'SKY',
    'cost' => 4,
    'power' => 4,
    'hp' => 3,
    'aspect' => 
    array (
      0 => 'Heroism',
    ),
    'trait' => 
    array (
      0 => 'Force',
    ),
    'text' => 'Ambush
When Attack or Defense Ends: You may purge a card from a discard pile. If you do, give an Experience token to this unit. (A purged card is removed from the game.)',
    'epicAction' => '',
    'deployText' => '',
    'unique' => true,
    'imageUrl' => 'https://swudb.com/cdn-cgi/image/quality=95/images/cards/SKY/257.png',
    'imageUrlBack' => '',
  ),
);

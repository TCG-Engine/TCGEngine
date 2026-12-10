<?php
// SKY_195
// Cost 3 - Admiral Ozzel - In The Hot Seat - [Cunning, Villainy] - Power 4 - HP 3 - Imperial, Official (unique)
// Text: Bolster 1 / When Defeated: Exhaust an enemy unit.

// SKY_195 Admiral Ozzel — Bolster 1 is the keyword (dictionary-wired, covered by keywords/Bolster.md).
// When Defeated: exhaust an enemy unit — mandatory (no "may"), the pool is the controller's opponents' units in both
// arenas (side 'their' is team-aware: a Team Suns teammate is not an enemy). Same shape as SEC_221 Unruly Astromech.
$whenDefeatedAbilities["SKY_195:0"] = function($player, $mzID) {
    SWUOfferUnitTarget($player, $mzID, [
        'continuation' => 'EXHAUST_UNIT', 'side' => 'their',
        'prompt' => "Exhaust_an_enemy_unit",
    ]);
};

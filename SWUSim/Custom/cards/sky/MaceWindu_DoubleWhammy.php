<?php
// SKY_165
// Cost 7 - Mace Windu - Double Whammy - [Aggression,Heroism] - Power 4 - HP 8
// Text: Overwhelm (When attacking an enemy unit, deal excess damage to the opponent's base.) / On Attack: If this unit is attacking a unit, double his power for this attack.

// SKY_165 Mace Windu (Double Whammy) (PREVIEW) — Overwhelm (printed keyword, generated) + On Attack: if this unit
// is attacking a UNIT, double his power for this attack. Mandatory (no "may").
//
// "Double his power" is a MULTIPLICATIVE modifier (CR 8.15.2 / 15.2): it applies after every addition and
// subtraction — Raid, upgrades, "+N for this attack" riders, penalties — to the clamped total. That is exactly the
// SWU_ATK_DOUBLE marker SEC_137 Dryden Vos already uses: SWUCombatDamage multiplies it in at the END of the attack
// power and consumes it with the attack, and ObjectCurrentPowerInAttack reads it, so Overwhelm's excess and a
// "had N power" reader both see the doubled number. Nothing new is built; the card only decides WHEN to arm it.
//
// "Attacking a unit" — SWUCurrentDefenderMzIDs() is the attack's live defender list (empty for a base target), so a
// base attack arms nothing and the unit hits for its printed power.
$onAttackAbilities["SKY_165:0"] = function($player, $mzID) {
    global $playerID; $playerID = intval($player);
    if (empty(SWUCurrentDefenderMzIDs())) return;          // attacking a base: no doubling
    $self = GetZoneObject($mzID);
    if (SWUObjGone($self)) return;
    AddTurnEffect($mzID, 'SWU_ATK_DOUBLE');
};

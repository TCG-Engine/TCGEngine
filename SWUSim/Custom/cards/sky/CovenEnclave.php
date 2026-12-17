<?php
// SKY_022
// Coven Enclave - Base - [Command] - 27 HP - Brendok
// Text: Ignore the aspect penalties on units you play that share a name with a friendly leader.

// SKY_022 Coven Enclave (PREVIEW) — a continuous base passive with no window of its own: it is read by the single
// aspect-penalty chokepoint SWUAspectPenalty() (GameLogic.php), exactly like SOR_008 Hera / TWI_001 Nala Se / SEC_009
// Mon Mothma, so every play path (hand, discard, Smuggle/Plot, nested plays, the affordability glow) agrees.
//  • "units you play" — the PLAYER is the base's controller; a Piloting card played AS AN UPGRADE is not a unit play
//    (CR 17.c; the ASH_212 ruling reads it as a non-unit card), so the waiver is skipped for it ($asPilot).
//  • "share a name" — NAME is the TITLE; the subtitle is not part of it ("Leia Organa" Alliance General / Defiant
//    Princess / Strong In the Force all share one). Read through SWUObjectTitle so a leader UNIT deployed under a
//    different title (HMW_004 Tarkin → The Death Star) is judged by the face that is in play.
//  • "a friendly leader" — SWUFriendlyLeaderObjects: every undeployed leader in a leader zone (ALL of a seat's slots,
//    and the team's) plus every friendly leader UNIT in play (deployed leader, leader-Pilot host, Darksaber host).
//    An ENEMY's leader never counts. In Team Suns a teammate's leader counts; "you play" still names only the Enclave's
//    controller (a teammate's plays are not waived).
function _SWUSky022WaivesAspectPenalty(int $player, string $cardID): bool {
    $mine = false;
    foreach (GetBase($player) as $b) {
        if (empty($b->removed) && ($b->CardID ?? '') === 'SKY_022') { $mine = true; break; }
    }
    if (!$mine) return false;
    $title = (string)(CardTitle($cardID) ?? '');
    if ($title === '') return false;
    foreach (SWUFriendlyLeaderObjects($player) as $leader) {
        if (SWUObjectTitle($leader) === $title) return true;
    }
    return false;
}

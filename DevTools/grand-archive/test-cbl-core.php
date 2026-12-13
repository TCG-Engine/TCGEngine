<?php
// Run after authoring abilities-core.json and regenerating macro/keyword code.
chdir(dirname(__DIR__, 2));
require 'Core/EngineActionRunner.php';
EngineLoadRootRuntime('GrandArchiveSim');
$checks = 0;
function cblCheck($ok, $message) {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function cblReset($seat = 1) {
    global $playerID;
    InitializeGamestate();
    $playerID = $seat;
    foreach ([1, 2] as $p) {
        for ($i = 0; $i < 20; ++$i) AddDeck($p, 'ddv1au7t9m');
        AddField($p, 'LMyKyVC2O9', Owner: $p, Controller: $p);
        $q = &GetDecisionQueue($p); $q = [];
        $hand = &GetHand($p); $hand = [];
    }
    $stack = &GetEffectStack(); $stack = [];
}
function cblResolveAction($id, $seat) {
    global $cardActivatedAbilities;
    cblCheck(isset($cardActivatedAbilities[$id . ':0']), "$id must have generated hosted ability code");
    $cardActivatedAbilities[$id . ':0']($seat);
}
function cblLiveIDs($zone) {
    return array_values(array_map(fn($o) => $o->CardID, array_filter($zone, fn($o) => !$o->removed)));
}
foreach ([1, 2] as $seat) {
    foreach (['Tp4tDzyTBk'=>'tCTH0Bpfr5', 'mDamQGdCNR'=>'3DCP7WmBpx', 'IYdwFlCzXU'=>'9WQZUGyMDr'] as $id=>$token) {
        cblReset($seat);
        $source = AddField($seat, $id, Owner: $seat, Controller: $seat);
        // Field entry queues its on-enter trigger; resolve through the real stack.
        if (!in_array($token, cblLiveIDs(GetField($seat)), true)) ResolveTopOfEffectStack();
        cblCheck(count(array_keys(cblLiveIDs(GetField($seat)), $token)) === 1, "$id summons exactly one correct token for seat $seat");
        cblCheck(!in_array($token, cblLiveIDs(GetField(3-$seat))), 'Token belongs to entering controller');
        if ($id === 'IYdwFlCzXU') cblCheck(HasTaunt($source), 'Essence Accumulator retains printed taunt');
    }
    foreach ([0, 1, 4] as $programCount) {
        cblReset($seat);
        $champ = GetPlayerChampion($seat); $champ->Damage = 10;
        for ($i = 0; $i < $programCount; ++$i) {
            $obj = AddField($seat, 'Tp4tDzyTBk', Owner: $seat, Controller: $seat);
            ApplyPersistentOverride($obj->GetMzID(), ['subtypes'=>'PROGRAM']);
        }
        AddField(3-$seat, 'L3BdN3gCiF', Owner: 3-$seat, Controller: 3-$seat);
        cblResolveAction('Z4c8gfEFJV', $seat);
        cblCheck($champ->Damage === 8-$programCount, 'System Recovery counts only controlled effective Program objects');
        $grave = AddGraveyard($seat, 'Z4c8gfEFJV');
        cblCheck(HasFloatingMemory($grave), 'System Recovery has floating memory');
    }
    foreach ([0, 2, 4, 9] as $aria) {
        cblReset($seat);
        $champ = GetPlayerChampion($seat); $champ->Counters['aria'] = $aria;
        // This spell does not target, even if the champion has omnishroud.
        ApplyPersistentOverride($champ->GetMzID(), ['granted_keywords'=>['Omnishroud']]);
        cblResolveAction('grm4QwPcu6', $seat);
        $shield = 2 + min(4, $aria);
        OnDealDamage(3-$seat, 'theirField-0', 'myField-0', 1);
        cblCheck($champ->Damage === 0, 'Waveform prevents the first point');
        OnDealDamage(3-$seat, 'theirField-0', 'myField-0', $shield+1);
        cblCheck($champ->Damage === 2, 'Waveform consumes remaining prevention across hits and caps at six');
        OnDealDamage(3-$seat, 'theirField-0', 'myField-0', 1);
        cblCheck($champ->Damage === 3, 'Waveform prevention is exhausted');
    }
    foreach (['IYdwFlCzXU','HZTUxaRJJA','L3BdN3gCiF'] as $hit) {
        cblReset($seat);
        $deck = &GetDeck($seat); $deck = [];
        foreach (['ddv1au7t9m',$hit,'Tp4tDzyTBk'] as $id) AddDeck($seat,$id);
        cblResolveAction('FvXjwolWjH', $seat);
        cblCheck(cblLiveIDs(GetHand($seat)) === [$hit], 'Morbid Curiosity finds each of its three subtype categories');
        cblCheck(cblLiveIDs(GetDeck($seat)) === ['Tp4tDzyTBk','ddv1au7t9m'], 'Scavenge leaves unrevealed cards on top and moves misses to bottom');
    }
    cblReset($seat);
    $deck = &GetDeck($seat); $deck = [];
    for ($i=0; $i<8; ++$i) AddDeck($seat,'ddv1au7t9m');
    AddDeck($seat,'IYdwFlCzXU');
    cblResolveAction('FvXjwolWjH', $seat);
    cblCheck(cblLiveIDs(GetHand($seat)) === [] && cblLiveIDs(GetDeck($seat))[0] === 'IYdwFlCzXU', 'Morbid Curiosity stops after eight reveals');
}
foreach ([1, 2] as $seat) {
    foreach ([0, 1, 2, 3] as $allyCount) {
        foreach (range(0, min(2, $allyCount)) as $choice) {
            cblReset($seat);
            for ($i=0; $i<$allyCount; ++$i) {
                $ally = AddField($seat, '3DCP7WmBpx', Owner: $seat, Controller: $seat);
                AddTurnEffect($ally->GetMzID(), 'OMNISHROUD');
            }
            // An opposing Elysian never increases the number available.
            AddField(3-$seat, '3DCP7WmBpx', Owner: 3-$seat, Controller: 3-$seat);
            cblResolveAction('dm110jCKnh', $seat);
            $q = &GetDecisionQueue($seat);
            if ($allyCount === 0) {
                cblCheck($q === [], 'Bitter Union has no choice without controlled Elysian allies');
            } else {
                cblCheck($q[0]->Type === 'NUMBERCHOOSE' && $q[0]->Param === '0|' . min(2, $allyCount), 'Bitter Union offers zero through at most two');
                $continuation = $q[1]->Param; $q = [];
                $customDQHandlers[$continuation]($seat, [], strval($choice));
            }
            cblCheck(count(cblLiveIDs(GetMemory($seat))) === $choice, 'Bitter Union draws the chosen amount to memory, ignoring shroud');
        }
    }
    foreach (['-', 'myHand-0'] as $choice) {
        cblReset($seat);
        AddHand($seat, 'Tp4tDzyTBk');
        cblResolveAction('aqFni5PBXJ', $seat);
        $q = &GetDecisionQueue($seat);
        cblCheck($q[0]->Type === 'MZMAYCHOOSE' && $q[0]->Param === 'myHand-0', 'First Mistake offers an optional hand card');
        $continuation = $q[1]->Param; $q = [];
        $customDQHandlers[$continuation]($seat, [], $choice);
        cblCheck(cblLiveIDs(GetHand($seat)) === ($choice === '-' ? ['Tp4tDzyTBk'] : ['ddv1au7t9m']), 'First Mistake draws only after bottoming a card');
        $ids = cblLiveIDs(GetDeck($seat));
        cblCheck(end($ids) === ($choice === '-' ? 'ddv1au7t9m' : 'Tp4tDzyTBk'), 'First Mistake puts the chosen card on the bottom');
        cblCheck(HasFloatingMemory(AddGraveyard($seat, 'aqFni5PBXJ')), 'First Mistake retains floating memory');
    }
}
echo "OK $checks CBL core checks\n";

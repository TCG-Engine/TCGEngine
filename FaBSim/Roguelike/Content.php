<?php

function FaBRoguelikeLegacyDecks(): array {
    static $data;
    return $data ??= json_decode(file_get_contents(__DIR__ . '/LegacyDecks.json'), true, 64, JSON_THROW_ON_ERROR);
}

function FaBRoguelikeLegacyContent(): array {
    static $data;
    $data ??= json_decode(file_get_contents(__DIR__ . '/LegacyContent.json'), true, 64, JSON_THROW_ON_ERROR);
    if (FaBRoguelikeContentPack1Enabled()) return $data;

    static $base;
    if ($base === null) {
        $base = $data;
        $packHeroes = FaBRoguelikeContentPack1Heroes();
        $packTags = array_map('ucfirst', $packHeroes);
        $base['backgroundTags'] = array_diff($data['backgroundTags'], $packTags);
        foreach ($packHeroes as $hero) {
            unset($base['special']['specialization'][$hero], $base['special']['weapon'][$hero]);
        }
        foreach (['Class', 'Equipment'] as $pool) {
            $base['pools'][$pool] = array_values(array_filter($data['pools'][$pool], fn($row) => !array_intersect($packTags, $row)));
        }
    }
    return $base;
}

function FaBRoguelikeContentPack1Enabled(): bool {
    $flag = getenv('FAB_ROGUELIKE_CONTENT_PACK_1');
    return $flag === false || $flag === '1';
}

function FaBRoguelikeContentPack1Heroes(): array {
    return ['kano', 'dash'];
}

function FaBRoguelikeWorldData(): array {
    static $data;
    return $data ??= json_decode(file_get_contents(__DIR__ . '/World.json'), true, 64, JSON_THROW_ON_ERROR);
}

function FaBRoguelikeGearSlot(string $card): string {
    $types = (array)CardTypes($card);
    if (in_array('Weapon', $types, true)) return in_array('2H', $types, true) ? 'Two hands' : 'Hand';
    foreach (['Head', 'Chest', 'Arms', 'Legs', 'Off-Hand'] as $slot) {
        if (in_array($slot, $types, true)) return $slot;
    }
    return '';
}

function FaBRoguelikeAvailableCards(array $campaign): array {
    $legacy = FaBRoguelikeLegacyContent();
    $cards = ['ironrot_plate'];
    if ($campaign['world'] !== null) $cards[] = 'scabskin_leathers';
    foreach ($campaign['world']['regions']['savage_lands']['act']['starterKits'] ?? [] as $kit) {
        array_push($cards, ...$kit['gear'], ...$kit['cards']);
    }
    foreach ($legacy['pools'] as $pool) $cards = array_merge($cards, array_column($pool, 0));
    foreach ($legacy['special'] as $pool) foreach ($pool as $entry) {
        $cards = array_merge($cards, (array)$entry);
    }
    foreach ($campaign['heroes'] as $hero) {
        $cards = array_merge($cards, $hero['core'], $hero['rewards'], ...array_column($hero['backgrounds'], 'cards'));
        $cards = array_merge($cards, ...array_column($hero['backgrounds'], 'gear'));
    }
    $cards = array_values(array_unique($cards));
    foreach (FaBRoguelikePitchVariants($cards) as $variants) array_push($cards, ...$variants);
    return array_values(array_unique($cards));
}

function FaBRoguelikePitchVariants(array $cards): array {
    $variants = [];
    foreach ($cards as $card) {
        if (!preg_match('/^(.*)_(red|yellow|blue)$/', $card, $match) || !CardName($card)) continue;
        foreach (['red', 'yellow', 'blue'] as $color) {
            $candidate = $match[1] . '_' . $color;
            if ($candidate !== $card && CardName($candidate) === CardName($card) && CardColor($candidate)) {
                $variants[$card][] = $candidate;
            }
        }
    }
    return $variants;
}

function FaBRoguelikeClientContent(): array {
    $campaign = FaBRoguelikeContent();
    $campaign['legacy'] = FaBRoguelikeLegacyContent();
    $campaign['dialogue'] = json_decode(file_get_contents(__DIR__ . '/Dialogue.json'), true, 64, JSON_THROW_ON_ERROR);
    if ($campaign['world'] !== null) {
        foreach (FaBRoguelikeWorldData()['opponents'] as $id => $opponent) {
            if (isset($opponent['dialogue'])) $campaign['dialogue']['combat'][$id] = $opponent['dialogue'];
        }
    }
    $cards = FaBRoguelikeAvailableCards($campaign);
    $campaign['pitchVariants'] = FaBRoguelikePitchVariants($cards);
    foreach ($cards as $card) {
        if (!CardName($card)) continue;
        $color = CardColor($card);
        $campaign['cardNames'][$card] = CardName($card) . ($color ? ' · ' . $color : '');
        $campaign['prices'][$card] = FaBRoguelikeShopPrice($card);
        $slot = FaBRoguelikeGearSlot($card);
        if ($slot !== '') $campaign['gearSlots'][$card] = $slot;
    }
    foreach ($campaign['legacy']['powers'] as $card => $power) {
        $campaign['cardNames'][$card] = $power['name'];
        $campaign['prices'][$card] = FaBRoguelikeShopPrice($card);
    }
    return $campaign;
}

function FaBRoguelikeContent(): array {
    $source = FaBRoguelikeLegacyDecks();
    $packEnabled = FaBRoguelikeContentPack1Enabled();
    $backgrounds = json_decode(file_get_contents(__DIR__ . '/Backgrounds.json'), true, 64, JSON_THROW_ON_ERROR);
    $rewardPools = [
        'fai' => ['ancestral_empowerment_red', 'blaze_headlong_red', 'lava_vein_loyalty_blue', 'lava_vein_loyalty_red',
            'phoenix_form_red', 'rise_from_the_ashes_red', 'scar_for_a_scar_red', 'snatch_red'],
        'arakni' => ['cut_to_the_chase_red', 'infect_blue', 'infiltrate_red', 'leave_no_witnesses_red',
            'looking_for_a_scrap_red', 'razors_edge_red', 'sink_below_red', 'spike_with_bloodrot_red'],
        'bravo' => ['cartilage_crush_red', 'chokeslam_blue', 'crippling_crush_red', 'debilitate_blue',
            'emerging_power_blue', 'pummel_red', 'spinal_crush_red', 'staunch_response_yellow'],
        'dorinthea' => ['biting_blade_blue', 'blade_runner_red', 'glint_the_quicksilver_blue', 'hit_and_run_blue',
            'ironsong_response_red', 'out_for_blood_red', 'rout_red', 'slice_and_dice_red'],
        'lexi' => ['boltn_shot_red', 'buzz_bolt_yellow', 'chilling_icevein_blue', 'dazzling_crescendo_red',
            'electrify_blue', 'lightning_press_red', 'read_the_glide_path_red', 'searing_shot_red'],
        'kano' => ['aether_flare_red', 'aether_spindle_red', 'aether_wildfire_red', 'blazing_aether_red',
            'emeritus_scolding_blue', 'lesson_in_lava_yellow', 'sonic_boom_yellow', 'zap_blue'],
        'dash' => ['boom_grenade_red', 'hyper_driver_red', 'induction_chamber_red', 'maximum_velocity_red',
            'spark_of_genius_yellow', 't_bone_red', 'teklo_core_blue', 'zero_to_sixty_red'],
    ];
    $heroes = [];
    foreach ($source['starters'] as $id => [$hero, $cards]) {
        if (!$packEnabled && in_array($id, FaBRoguelikeContentPack1Heroes(), true)) continue;
        $heroBackgrounds = [];
        foreach ($backgrounds[$id] as $key => [$name, $gear, $extra]) {
            $heroBackgrounds[$key] = ['name' => $name, 'gear' => $gear, 'cards' => $extra];
        }
        $heroes[$id] = ['name' => ucfirst($id), 'hero' => $hero, 'startHealth' => (int)CardHealth($hero), 'core' => $cards,
            'backgrounds' => $heroBackgrounds, 'rewards' => $rewardPools[$id]];
    }
    $routes = [
        ['rogue020' => 'Take the village road', 'rogue014' => 'Slip through the back lanes', 'rogue027' => 'Catch a ferry'],
        ['rogue016' => 'Take the long way around', 'rogue021' => 'Approach the roadblock', 'rogue003' => 'Slip into the forest'],
        ['rogue022' => 'Stop for the night', 'rogue018' => 'Leave town immediately'],
        ['rogue024' => 'Cross the river here', 'rogue029' => 'Look for a bridge downstream', 'rogue028' => 'Head upstream to town'],
        ['rogue023' => 'Take the high pass', 'rogue030' => 'Travel through the ravine', 'rogue031' => 'Enter the cavern'],
        ['rogue017' => 'Cross under cover of darkness', 'rogue015' => 'Find a different way across', 'rogue019' => 'Brave the bridge'],
        ['rogue008' => 'Approach your destination'],
    ];
    $encounters = [];
    foreach ($source['encounters'] as $id => [$name, $health]) $encounters[$id] = ['name' => $name, 'health' => $health];
    $rounds = FaBRoguelikeRounds($routes, $encounters);
    $cave = ['name' => $source['encounters']['rogue025'][0], 'health' => $source['encounters']['rogue025'][1],
        'route' => 'Explore the cave'];
    $linked = ['rogue025' => true];
    foreach ($rounds as $row) $linked += $row;
    $archive = array_diff_key($encounters, $linked);
    $world = null;
    if ($packEnabled) {
        $world = FaBRoguelikeWorldData();
        foreach ($world['opponents'] as $id => $opponent) {
            $encounters[$id] = ['name' => $opponent['name'], 'health' => $opponent['health']];
        }
        foreach ($world['regions'] as &$region) {
            if (!isset($region['act'])) continue;
            $act = &$region['act'];
            $act['rounds'] = FaBRoguelikeRounds($act['rounds'], $encounters);
            if (isset($act['detours'])) $act['detours'] = FaBRoguelikeRounds($act['detours'], $encounters);
            if (isset($act['legacyRounds'])) {
                $legacy = $act;
                $legacy['title'] = 'Act II · ' . $region['name'];
                foreach (['rounds', 'story', 'travel'] as $key) {
                    $legacy[$key] = array_map(fn($round) => $act[$key][$round], $act['legacyRounds']);
                }
                $hunts = array_replace(...array_values($act['detours']));
                $legacy['retiredBosses'] = ['rhinar' => $hunts['rhinar']];
                unset($hunts['rhinar']);
                $legacy['detours'] = [count($legacy['rounds']) - 1 => $hunts];
                unset($legacy['legacyRounds'], $act['legacyRounds']);
                $region['legacyAct'] = $legacy;
            }
            unset($act);
        }
        unset($region, $world['opponents']);
    }
    return ['heroes' => $heroes, 'rounds' => $rounds,
        'marketRounds' => [3, 6], 'cave' => ['round' => 3, 'id' => 'rogue025', 'enemy' => $cave],
        'archive' => $archive, 'world' => $world];
}

function FaBRoguelikeRounds(array $routes, array $encounters): array {
    $rounds = [];
    foreach ($routes as $round => $choices) {
        foreach ($choices as $id => $choice) {
            $rounds[$round][$id] = (is_string($choice) ? ['route' => $choice] : $choice) + $encounters[$id];
        }
    }
    return $rounds;
}

function FaBRoguelikeDeck(string $hero, array $gear, array $cards): array {
    $weapons = [];
    $equipment = [];
    foreach ($gear as $card) {
        $types = (array)CardTypes($card);
        if (in_array('Weapon', $types, true)) $weapons[] = $card;
        elseif (in_array('Equipment', $types, true)) $equipment[] = $card;
        else throw new RuntimeException('Unknown encounter equipment ' . $card);
    }
    foreach (array_merge([$hero], $cards) as $card) {
        if (CardName($card) === null) throw new RuntimeException('Unknown encounter card ' . $card);
    }
    return ['success' => true, 'hero' => $hero, 'weapons' => $weapons, 'equipment' => $equipment, 'mainDeck' => $cards];
}

function FaBRoguelikeEncounter(array $input): array {
    $content = FaBRoguelikeContent();
    $hero = $content['heroes'][$input['hero']] ?? null;
    $background = $hero['backgrounds'][$input['background']] ?? null;
    $cave = $content['cave'];
    $act = $input['act'] ?? null;
    $enemy = $input['opponent'];
    $round = $input['round'];
    if ($act !== null) {
        if ($content['world'] === null) throw new InvalidArgumentException('Content Pack 1 is not enabled.');
        $region = $content['world']['regions'][$act] ?? [];
        $actContent = ($input['campaign'] ?? null) === $act
            ? ($region['act'] ?? null) : ($region['legacyAct'] ?? $region['act'] ?? null);
        $opponent = $actContent['rounds'][$round][$enemy] ?? $actContent['detours'][$round][$enemy] ?? null;
        if ($actContent !== null && $round === count($actContent['rounds']) - 1) {
            $opponent ??= $actContent['retiredBosses'][$enemy] ?? null;
        }
        if (!isset($input['deck'], $input['gear'], $input['powers'])) throw new InvalidArgumentException('Missing run loadout.');
    } else {
        $opponent = $round === $cave['round'] && $enemy === $cave['id'] ? $cave['enemy']
            : ($content['rounds'][$round][$enemy] ?? null);
        if ($round === 0 && $opponent === null) $opponent = $content['archive'][$enemy] ?? null;
    }
    if ($hero === null || $background === null || $opponent === null) {
        throw new InvalidArgumentException('Invalid encounter setup.');
    }
    $gear = array_merge($background['gear'], ['ironrot_plate']);
    $powers = [];
    if (isset($input['deck'], $input['gear'])) {
        $deck = $input['deck'];
        $gear = $input['gear'];
        $powers = $input['powers'];
        $available = array_fill_keys(FaBRoguelikeAvailableCards($content), true);
        if (count($deck) > 2048 || count($gear) > 6 || count($powers) > 40) throw new InvalidArgumentException('Too many run cards.');
        foreach ($deck as $card) {
            if (!isset($available[$card]) || !CardName($card) || array_intersect(['Hero', 'Weapon', 'Equipment'], (array)CardTypes($card))) {
                throw new InvalidArgumentException('Invalid run deck card.');
            }
        }
        $slots = [];
        $hands = 0;
        foreach ($gear as $card) {
            $slot = FaBRoguelikeGearSlot($card);
            if (!isset($available[$card]) || $slot === '' || (isset($slots[$slot]) && $slot !== 'Hand')) {
                throw new InvalidArgumentException('Invalid run equipment.');
            }
            $slots[$slot] = true;
            $hands += match ($slot) {'Two hands' => 2, 'Hand', 'Off-Hand' => 1, default => 0};
        }
        if ($hands > 2) throw new InvalidArgumentException('Your weapons and off-hand use more than two hands.');
        $powerCatalog = FaBRoguelikeLegacyContent()['powers'];
        foreach ($powers as $power) if (!isset($powerCatalog[$power])) throw new InvalidArgumentException('Invalid run power.');
    } else {
        $deck = FaBRoguelikePreviousDeck($input, $hero, $background, $content['marketRounds']);
    }
    if ($input['health'] < 1 || $input['health'] > 99) throw new InvalidArgumentException('Invalid starting health.');

    $regionalOpponent = $act !== null ? (FaBRoguelikeWorldData()['opponents'][$enemy] ?? null) : null;
    if ($regionalOpponent !== null) {
        $enemyGear = $regionalOpponent['gear'];
        $enemyCards = [];
        foreach ($regionalOpponent['cards'] as $card => $count) {
            array_push($enemyCards, ...array_fill(0, $count, $card));
        }
    } else {
        [, , , , $enemyGear, $enemyCards] = FaBRoguelikeLegacyDecks()['encounters'][$enemy];
    }
    return [
        'runId' => $input['runId'],
        'act' => $act,
        'washedScent' => $act === 'savage_lands' && in_array($enemy, ['rogue001', 'rogue004'], true) && ($input['washedScent'] ?? false) === true,
        'powers' => $powers,
        'botProfile' => match ($enemy) {
            'rogue008', 'rogue015', 'rogue017', 'rogue019' => 'ira',
            'rogue016', 'rogue024', 'rogue043' => 'lexi',
            'rogue014' => 'arakni',
            default => 'roguelike',
        },
        'opponentDeck' => FaBRoguelikeDeck($enemy, $enemyGear, $enemyCards),
        'health' => [1 => $input['health'], 2 => $opponent['health']],
        'deck' => FaBRoguelikeDeck($hero['hero'], $gear, $deck),
    ];
}

function FaBRoguelikePreviousDeck(array $input, array $hero, array $background, array $marketRounds): array {
    $rewards = $input['rewards'];
    if (count($rewards) !== $input['round']) throw new InvalidArgumentException('Invalid encounter setup.');
    $deck = array_merge($hero['core'], $background['cards']);
    $marketVisits = count(array_filter($marketRounds, fn($round) => $round <= $input['round']));
    if (count($input['removed']) > 6 * $marketVisits || count($input['purchases']) > 4 * $marketVisits) {
        throw new InvalidArgumentException('Invalid market choices.');
    }
    foreach (array_merge($rewards, $input['purchases']) as $reward) {
        if ($reward === 'skip') continue;
        if (!in_array($reward, $hero['rewards'], true)) throw new InvalidArgumentException('Invalid card reward.');
        $deck[] = $reward;
    }
    foreach ($input['removed'] as $card) {
        $index = array_search($card, $deck, true);
        if ($index === false) throw new InvalidArgumentException('Cannot remove a card that is missing from your deck.');
        unset($deck[$index]);
    }
    return array_values($deck);
}

function FaBRoguelikeShopPrice(string $card): int {
    $power = FaBRoguelikeLegacyContent()['powers'][$card] ?? null;
    if ($power !== null) return ['Common' => 6, 'Rare' => 8, 'Majestic' => 10][$power['rarity']];
    if (FaBRoguelikeGearSlot($card) !== '') return in_array(strtolower((string)CardRarity($card)), ['l', 'legendary'], true) ? 12 : 4;
    return match (strtolower((string)CardRarity($card))) {
        'rare', 'r' => 4,
        'super rare', 's', 'majestic', 'm' => 6,
        default => 2,
    };
}

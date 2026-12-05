<?php

function GetDeterministicRandomCounter() {
  global $gRandomCounter;
  if (!isset($gRandomCounter) || !is_numeric($gRandomCounter)) {
    $gRandomCounter = 0;
  }
  return intval($gRandomCounter);
}

function SetDeterministicRandomCounter($value) {
  global $gRandomCounter;
  $gRandomCounter = intval($value);
}

function IncrementDeterministicRandomCounter() {
  $next = GetDeterministicRandomCounter() + 1;
  SetDeterministicRandomCounter($next);
  return $next;
}

function EngineDeterministicIgnoredStateNames() {
  $ignored = [
    'MatchReplayInitialState' => true,
    'MatchReplayCommands' => true,
    'gMatchReplayInitialState' => true,
    'gMatchReplayCommands' => true,
    // The Versions zone is engine bookkeeping — the undo stack (SWUSim) or asset-version snapshots —
    // NOT live game state, and it changes as you undo/redo/version. It must not sway gameplay randomness,
    // else e.g. mulligan → undo → mulligan reseeds off a different undo-stack and draws a different hand.
    // Every name form GetAllZones (my/their-prefixed) or the $GLOBALS fallback (p1..p4 / g) can emit:
    'Versions' => true, 'myVersions' => true, 'theirVersions' => true,
    'p1Versions' => true, 'p2Versions' => true, 'p3Versions' => true, 'p4Versions' => true, 'gVersions' => true,
  ];

  if (function_exists('GetModuleConfig')) {
    $replayConfig = GetModuleConfig('MatchReplay');
    if (is_string($replayConfig)) {
      foreach (explode(',', $replayConfig) as $fieldName) {
        $fieldName = trim($fieldName);
        if ($fieldName === '') continue;
        $ignored[$fieldName] = true;
        $ignored['g' . $fieldName] = true;
      }
    }
  }

  return $ignored;
}

// A zone that was ADDED to a game's schema after games already existed (SWUSim's Purged zone, 2026-12-05) must not enter the
// RNG material while it is EMPTY. The material hashes every zone — empty ones included — so a new zone, even empty, moved every
// game's shuffle stream: replays of games recorded before it broke, and so did every literal-pinned undo test. Skipping it
// while empty keeps a game that never uses the zone byte-identical to its historical stream; once it holds a card it hashes
// like any other zone. Only names ending in 'Purged' (my/their/pN-prefixed, or bare) qualify — extend the list, never loosen it.
function EngineRngSkipsEmptyZone($zoneName, $zone) {
  if (!is_string($zoneName) || !str_ends_with($zoneName, 'Purged')) return false;
  return is_array($zone) && count($zone) === 0;
}

function EngineSnapshotState() {
  global $currentPlayer, $updateNumber;

  $deterministicUpdateNumber = array_key_exists('engineDeterministicUpdateNumberOverride', $GLOBALS)
    ? intval($GLOBALS['engineDeterministicUpdateNumberOverride'])
    : (isset($updateNumber) ? intval($updateNumber) : 0);

  $snapshot = [
    'currentPlayer' => isset($currentPlayer) ? $currentPlayer : 0,
    'updateNumber' => $deterministicUpdateNumber,
    'randomCounter' => GetDeterministicRandomCounter(),
    'zones' => []
  ];
  // RNG version 2 (a SWUSim game seeded since 2026-10-10, SWUEnsureRandomnessSeed): no update number.
  // It is the client sync counter — every request bumps it and Undo can never roll it back — so with it,
  // the same action re-taken after an Undo (a mulligan) reshuffled differently. Games without the marker,
  // every other root among them, keep the historical material byte for byte, so their recorded input
  // replays still reproduce their shuffles.
  if (EngineRngVersion() >= 2) unset($snapshot['updateNumber']);

  // Replay bookkeeping deliberately differs while the same gameplay action
  // is being replayed. It must not influence gameplay randomness. Playback
  // supplies the original action's update number through the override above.
  $ignoredStateNames = EngineDeterministicIgnoredStateNames();

  if (function_exists('GetAllZones') && function_exists('GetZone')) {
    foreach (GetAllZones() as $zoneName) {
      if (isset($ignoredStateNames[$zoneName])) continue;
      $zone = GetZone($zoneName);
      if (EngineRngSkipsEmptyZone($zoneName, $zone)) continue;
      $snapshot['zones'][$zoneName] = $zone;
    }
    return $snapshot;
  }

  foreach ($GLOBALS as $key => $value) {
    if ($key === 'GLOBALS') continue;
    if (isset($ignoredStateNames[$key])) continue;
    if (EngineRngSkipsEmptyZone($key, $value)) continue;
    if (preg_match('/^p[12][A-Z]/', $key) || preg_match('/^g[A-Z]/', $key)) {
      $snapshot['zones'][$key] = $value;
    }
  }

  ksort($snapshot['zones']);
  return $snapshot;
}

// The game's RNG formula version: 2 when the game says so (SWUSim's RNG_V), else 1 (the historical one).
function EngineRngVersion(): int {
  return function_exists('GetSWUVar') ? max(1, intval(GetSWUVar('RNG_V', '1'))) : 1;
}

function EngineDeterministicHashMaterial() {
  return serialize(EngineSnapshotState());
}

// Per-game secret seed (SWUSim). Mixed into the deterministic stream so the now-deterministic
// shuffles (deck / mulligan) are UNPREDICTABLE to players (they lack the secret) yet REPRODUCIBLE
// on undo (the seed is a persisted SWUVar restored by LoadVersion). Empty for other roots / games
// created before this change (GetSWUVar absent, or RNG_SEED unset) — see EngineDeterministicBytes,
// which then hashes the exact pre-change input so their randomness is byte-identical to before.
function GetEngineRandomSeed() {
  return function_exists('GetSWUVar') ? (string) GetSWUVar('RNG_SEED', '') : '';
}

function EngineDeterministicBytes($length) {
  $bytes = '';
  $counter = GetDeterministicRandomCounter();
  $material = EngineDeterministicHashMaterial();
  // Prefix the secret ONLY when present — an empty seed leaves the hashed input byte-identical to
  // the historical formula ($material . '|' . $counter), preserving every other root's stream.
  $seed = GetEngineRandomSeed();
  $prefix = $seed !== '' ? $seed . '|' : '';

  while (strlen($bytes) < $length) {
    $bytes .= hash('sha256', $prefix . $material . '|' . $counter, true);
    ++$counter;
  }

  IncrementDeterministicRandomCounter();
  return substr($bytes, 0, $length);
}

function EngineRandomInt($min, $max) {
  $min = intval($min);
  $max = intval($max);
  if ($max < $min) {
    throw new InvalidArgumentException('EngineRandomInt max must be >= min.');
  }
  if ($min === $max) return $min;

  $range = $max - $min + 1;
  $limit = intdiv(0x100000000, $range) * $range;

  do {
    $bytes = EngineDeterministicBytes(4);
    $value = unpack('N', $bytes)[1];
  } while ($value >= $limit);

  return $min + ($value % $range);
}

function EngineShuffle(&$array, $useStrongEntropy = false) {
  if (!is_array($array)) return;

  for ($i = count($array) - 1; $i > 0; --$i) {
    $swapIndex = $useStrongEntropy ? random_int(0, $i) : EngineRandomInt(0, $i);
    if ($swapIndex === $i) continue;

    $tmp = $array[$i];
    $array[$i] = $array[$swapIndex];
    $array[$swapIndex] = $tmp;
  }
}

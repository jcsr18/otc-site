<?php

require dirname(__DIR__) . '/system/src/Admin/CharacterActionPolicy.php';

use MyAAC\Admin\CharacterActionPolicy;

$checks = 0;
$expect = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
};
$rejects = static function (callable $call, string $code) use ($expect): void {
    try { $call(); }
    catch (DomainException $error) {
        $expect($error->getMessage() === $code, 'expected ' . $code . ', received ' . $error->getMessage());
        return;
    }
    $expect(false, 'expected rejection ' . $code);
};

$requestId = '8d2d45aa-0210-4e88-8d2a-a763f77e0cb5';
$expect(CharacterActionPolicy::isValidRequestId($requestId), 'lowercase UUID v4 accepted');
$expect(!CharacterActionPolicy::isValidRequestId('8D2D45AA-0210-4E88-8D2A-A763F77E0CB5'), 'uppercase UUID rejected');
$expect(CharacterActionPolicy::isValidCsrf('token', 'token'), 'matching CSRF token accepted');
$expect(!CharacterActionPolicy::isValidCsrf('wrong', 'token'), 'mismatched CSRF token rejected');
$expect(!CharacterActionPolicy::isValidCsrf(null, 'token'), 'missing CSRF token rejected');

$onlineInventory = CharacterActionPolicy::queueParameters(
    $requestId, 7, 12, 'grant_item',
    ['delivery' => 'inventory', 'item_id' => '2160', 'quantity' => '3'], true, true, false
);
$expect(count($onlineInventory) === 11, 'procedure parameter count');
$expect($onlineInventory[0] === $requestId && $onlineInventory[1] === 7 && $onlineInventory[2] === 12, 'actor and target positions');
$expect($onlineInventory[3] === 'grant_item' && $onlineInventory[4] === 'inventory', 'inventory delivery mode');
$expect($onlineInventory[5] === 2160 && $onlineInventory[6] === 3, 'item and quantity are integers');
$expect(array_slice($onlineInventory, 7) === [null, null, null, null], 'unused parameters are SQL NULL');

$offlineInbox = CharacterActionPolicy::queueParameters(
    $requestId, 7, 12, 'grant_item',
    ['delivery' => 'inbox', 'item_id' => '2160', 'quantity' => '1'], false, true, false
);
$expect($offlineInbox[4] === 'inbox', 'offline item goes to inbox');

$teleport = CharacterActionPolicy::queueParameters(
    $requestId, 7, 12, 'teleport',
    ['confirmed' => '1', 'x' => '100', 'y' => '200', 'z' => '7'], true, true, true
);
$expect($teleport[7] === null && array_slice($teleport, 8) === [100, 200, 7], 'teleport coordinates mapped');

$townTeleport = CharacterActionPolicy::queueParameters(
    $requestId, 7, 12, 'teleport',
    ['confirmed' => '1', 'town_id' => '4'], true, true, true
);
$expect($townTeleport[7] === 4 && array_slice($townTeleport, 8) === [null, null, null], 'town destination mapped');

$kick = CharacterActionPolicy::queueParameters($requestId, 7, 12, 'kick', ['confirmed' => '1'], true, true, true);
$expect($kick[3] === 'kick' && array_slice($kick, 4) === array_fill(0, 7, null), 'kick has no extra payload');

$expect(CharacterActionPolicy::isAuthorized('grant_item', true, false), 'admin may grant item');
$expect(!CharacterActionPolicy::isAuthorized('teleport', true, false), 'teleport requires super-admin');
$expect(CharacterActionPolicy::isAuthorized('kick', true, true), 'super-admin may kick');
$expect(!CharacterActionPolicy::isAuthorized('kick', false, true), 'non-admin may not kick');

$rejects(fn() => CharacterActionPolicy::queueParameters($requestId, 7, 12, 'grant_item', ['delivery'=>'inventory','item_id'=>'1','quantity'=>'1'], false, true, false), 'target_offline');
$rejects(fn() => CharacterActionPolicy::queueParameters($requestId, 7, 12, 'teleport', ['confirmed'=>'1','x'=>'1','y'=>'2','z'=>'3'], false, true, true), 'target_offline');
$rejects(fn() => CharacterActionPolicy::queueParameters($requestId, 7, 12, 'teleport', ['x'=>'1','y'=>'2','z'=>'3'], true, true, true), 'confirmation_required');
$rejects(fn() => CharacterActionPolicy::queueParameters($requestId, 7, 12, 'kick', [], true, true, false), 'unauthorized');
$rejects(fn() => CharacterActionPolicy::queueParameters($requestId, 7, 12, 'grant_item', ['delivery'=>'inventory','item_id'=>'1','quantity'=>'1001'], true, true, false), 'invalid_quantity');
$rejects(fn() => CharacterActionPolicy::queueParameters($requestId, 7, 12, 'grant_item', ['delivery'=>'ground','item_id'=>'1','quantity'=>'1'], true, true, false), 'invalid_delivery');
$rejects(fn() => CharacterActionPolicy::queueParameters($requestId, 7, 12, 'teleport', ['confirmed'=>'1','x'=>'0','y'=>'2','z'=>'3'], true, true, true), 'invalid_destination');
$rejects(fn() => CharacterActionPolicy::queueParameters($requestId, 7, 12, 'kick', ['confirmed'=>'1'], null, true, true), 'online_state_unknown');
$rejects(fn() => CharacterActionPolicy::queueParameters('not-a-uuid', 7, 12, 'kick', ['confirmed'=>'1'], true, true, true), 'invalid_request_id');

// Guard the server-rendered toggle wiring used by the character action form.
$characterPage = file_get_contents(dirname(__DIR__) . '/admin/pages/character.php');
$actionsScript = file_get_contents(dirname(__DIR__) . '/admin/tools/character_actions.js');
$expect(is_string($characterPage) && is_string($actionsScript), 'character action UI sources are readable');
$formStart = strpos($characterPage, 'id="character-action-form"');
$formEnd = $formStart === false ? false : strpos($characterPage, '</form>', $formStart);
$formMarkup = ($formStart !== false && $formEnd !== false) ? substr($characterPage, $formStart, $formEnd - $formStart) : '';
preg_match('/<button\\b[^>]*id="character-action-submit"[^>]*>/s', $characterPage, $buttonMatch);
$expect($formMarkup !== '' && str_contains($formMarkup, 'data-enabled='), 'queue-enabled flag is rendered on the form');
$expect(isset($buttonMatch[0]) && preg_match('/\\sdisabled(?:\\s|>)/', $buttonMatch[0]) === 1, 'submit button starts disabled before JavaScript runs');
$expect(isset($buttonMatch[0]) && !str_contains($buttonMatch[0], 'data-enabled='), 'queue-enabled flag is not misplaced on the button');
$expect(str_contains($actionsScript, "submitButton.disabled = form.dataset.enabled !== '1';"), 'JavaScript enables submit only from the form flag');
$buttonDisabledFor = static fn(string $enabled): bool => $enabled !== '1';
$expect($buttonDisabledFor('1') === false, 'configured queue enables the submit button');
$expect($buttonDisabledFor('0') === true && $buttonDisabledFor('') === true, 'unconfigured or missing queue flag keeps submit disabled');

echo 'OK: ' . $checks . " checks\n";

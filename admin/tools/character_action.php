<?php

use MyAAC\Admin\CharacterActionPolicy;
use MyAAC\Admin\CharacterActionQueueFactory;

const MYAAC_ADMIN = true;
const IGNORE_SET_LAST_VISIT = true;

require '../../common.php';
require SYSTEM . 'functions.php';
require SYSTEM . 'init.php';
require SYSTEM . 'login.php';
require_once SYSTEM . 'src/Admin/CharacterActionPolicy.php';
require_once SYSTEM . 'src/Admin/CharacterActionQueueGateway.php';
require_once SYSTEM . 'src/Admin/PdoCharacterActionQueueGateway.php';
require_once SYSTEM . 'src/Admin/CharacterActionQueueFactory.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

function character_action_json(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function character_action_log_failure(string $requestId, int $actorId, ?int $targetId, string $action, string $reason): void
{
    $safeRequest = \MyAAC\Admin\CharacterActionPolicy::isValidRequestId($requestId) ? $requestId : 'invalid';
    $safeAction = in_array($action, ['grant_item', 'teleport', 'kick'], true) ? $action : 'invalid';
    error_log(sprintf('MyAAC character action failed request=%s actor=%d target=%d action=%s reason=%s',
        $safeRequest, $actorId, $targetId ?? 0, $safeAction, preg_match('/^[a-z_]+$/D', $reason) ? $reason : 'failed'));
}

function character_action_input_id(mixed $value): ?int
{
    if (!is_string($value) && !is_int($value)) return null;
    $text = (string)$value;
    if (!preg_match('/^[1-9][0-9]*$/D', $text)) return null;
    $id = filter_var($text, FILTER_VALIDATE_INT);
    return $id === false ? null : $id;
}

$sessionActorId = isset($account_logged) && $account_logged->isLoaded() ? (int)$account_logged->getId() : 0;
if (empty($logged) || !admin() || !isset($account_logged) || !$account_logged->isLoaded()) {
    character_action_log_failure('', $sessionActorId, null, is_string($_POST['action'] ?? null) ? $_POST['action'] : '', 'admin_required');
    character_action_json(403, ['error' => 'admin_required']);
}
$actorId = (int)$account_logged->getId();
if ($actorId < 1) {
    character_action_log_failure('', $actorId, null, is_string($_POST['action'] ?? null) ? $_POST['action'] : '', 'admin_required');
    character_action_json(403, ['error' => 'admin_required']);
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? '');
if ($method !== 'GET' && $method !== 'POST') {
    header('Allow: GET, POST');
    character_action_json(405, ['error' => 'method_not_allowed']);
}

if ($method === 'GET') {
    $requestId = $_GET['request_id'] ?? '';
    if (!is_string($requestId) || !CharacterActionPolicy::isValidRequestId($requestId)) {
        character_action_json(400, ['error' => 'invalid_request_id']);
    }
    try {
        $row = CharacterActionQueueFactory::connect()->status($requestId, $actorId);
    } catch (Throwable) {
        character_action_json(503, ['error' => 'queue_unavailable']);
    }
    if ($row === null) character_action_json(404, ['error' => 'request_not_found']);
    character_action_json(200, ['request' => $row]);
}

$submittedToken = $_POST['csrf_token'] ?? null;
$expectedToken = csrfToken();
if (!CharacterActionPolicy::isValidCsrf(
    is_string($submittedToken) ? $submittedToken : null,
    is_string($expectedToken) ? $expectedToken : null
)) {
    character_action_log_failure('', $actorId, null, '', 'csrf_invalid');
    character_action_json(403, ['error' => 'csrf_invalid']);
}

$requestId = $_POST['request_id'] ?? '';
$targetId = character_action_input_id($_POST['target_id'] ?? null);
$action = $_POST['action'] ?? '';
if (!is_string($requestId) || !CharacterActionPolicy::isValidRequestId($requestId)
    || $targetId === null || !is_string($action)) {
    character_action_log_failure(is_string($requestId) ? $requestId : '', $actorId, $targetId, is_string($action) ? $action : '', 'invalid_payload');
    character_action_json(422, ['error' => 'invalid_payload']);
}
if (!CharacterActionPolicy::isAuthorized($action, admin(), superAdmin())) {
    character_action_log_failure($requestId, $actorId, $targetId, $action, 'unauthorized');
    character_action_json(403, ['error' => 'unauthorized']);
}

try {
    $targetQuery = $db->prepare('SELECT `id` FROM `players` WHERE `id` = ? LIMIT 1');
    $targetQuery->execute([$targetId]);
    if (!$targetQuery->fetch(PDO::FETCH_ASSOC)) {
        character_action_log_failure($requestId, $actorId, $targetId, $action, 'target_not_found');
        character_action_json(404, ['error' => 'target_not_found']);
    }

    if ($db->hasTable('players_online')) {
        $onlineQuery = $db->prepare('SELECT 1 FROM `players_online` WHERE `player_id` = ? LIMIT 1');
        $onlineQuery->execute([$targetId]);
        $online = (bool)$onlineQuery->fetchColumn();
    } elseif ($db->hasColumn('players', 'online')) {
        $onlineQuery = $db->prepare('SELECT `online` FROM `players` WHERE `id` = ? LIMIT 1');
        $onlineQuery->execute([$targetId]);
        $online = (int)$onlineQuery->fetchColumn() > 0;
    } else {
        $online = null;
    }

    $parameters = CharacterActionPolicy::queueParameters(
        $requestId, $actorId, $targetId, $action, $_POST, $online, admin(), superAdmin()
    );

    if ($action === 'teleport' && $parameters[7] !== null) {
        if (!$db->hasTable('towns')) {
            character_action_log_failure($requestId, $actorId, $targetId, $action, 'invalid_destination');
            character_action_json(422, ['error' => 'invalid_destination']);
        }
        $townQuery = $db->prepare('SELECT `id` FROM `towns` WHERE `id` = ? LIMIT 1');
        $townQuery->execute([$parameters[7]]);
        if (!$townQuery->fetchColumn()) {
            character_action_log_failure($requestId, $actorId, $targetId, $action, 'invalid_destination');
            character_action_json(422, ['error' => 'invalid_destination']);
        }
    }

    CharacterActionQueueFactory::connect()->enqueue($parameters);
    error_log(sprintf('MyAAC character action enqueued request=%s actor=%d target=%d action=%s',
        $requestId, $actorId, $targetId, $action));
    character_action_json(202, ['request_id' => $requestId, 'status' => 'pending']);
} catch (DomainException $error) {
    $code = $error->getMessage();
    $status = match ($code) {
        'unauthorized' => 403,
        'target_offline' => 409,
        default => 422,
    };
    character_action_log_failure($requestId, $actorId, $targetId, $action, $code);
    character_action_json($status, ['error' => $code]);
} catch (PDOException $error) {
    $sqlState = $error->errorInfo[0] ?? (string)$error->getCode();
    $detail = $error->errorInfo[2] ?? '';
    $contractCode = is_string($detail) && preg_match('/^(invalid_payload|unauthorized|idempotency_conflict)$/D', $detail)
        ? $detail : null;
    error_log(sprintf('MyAAC character action enqueue failed request=%s actor=%d target=%d action=%s sqlstate=%s',
        $requestId, $actorId, $targetId, preg_match('/^(grant_item|teleport|kick)$/D', $action) ? $action : 'invalid',
        preg_match('/^[0-9A-Z]{5}$/D', (string)$sqlState) ? $sqlState : 'unknown'));
    if ($contractCode !== null) {
        $status = match ($contractCode) {
            'unauthorized' => 403,
            'idempotency_conflict' => 409,
            default => 422,
        };
        character_action_json($status, ['error' => $contractCode]);
    }
    character_action_json(503, ['error' => 'queue_unavailable']);
} catch (Throwable) {
    character_action_log_failure($requestId, $actorId, $targetId, $action, 'queue_unavailable');
    character_action_json(503, ['error' => 'queue_unavailable']);
}

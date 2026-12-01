<?php

use MyAAC\Admin\CharacterActionPolicy;
use MyAAC\Admin\CharacterActionQueueFactory;

defined('MYAAC') or die('Direct access not allowed!');

$title = 'Character actions';
csrfProtect();

if (empty($logged) || !admin() || !isset($account_logged) || !$account_logged->isLoaded()) {
    echo_error('Administrator access is required.');
    return;
}

$parseId = static function (mixed $value): ?int {
    if (!is_string($value) && !is_int($value)) return null;
    $text = (string)$value;
    if (!preg_match('/^[1-9][0-9]*$/D', $text)) return null;
    $parsed = filter_var($text, FILTER_VALIDATE_INT);
    return $parsed === false ? null : $parsed;
};

$playerId = $parseId($_GET['id'] ?? null);
$accountId = $parseId($_GET['account_id'] ?? null);
if ($playerId === null || $accountId === null) {
    echo_error('Invalid character or account.');
    return;
}

$playerQuery = $db->prepare('SELECT `id`, `account_id`, `name`, `level`, `vocation` FROM `players` WHERE `id` = ? AND `account_id` = ? LIMIT 1');
$playerQuery->execute([$playerId, $accountId]);
$player = $playerQuery->fetch(PDO::FETCH_ASSOC);
if (!$player) {
    echo_error('Character not found in the selected account.');
    return;
}

$online = null;
if ($db->hasTable('players_online')) {
    $onlineQuery = $db->prepare('SELECT 1 FROM `players_online` WHERE `player_id` = ? LIMIT 1');
    $onlineQuery->execute([$playerId]);
    $online = (bool)$onlineQuery->fetchColumn();
} elseif ($db->hasColumn('players', 'online')) {
    $onlineQuery = $db->prepare('SELECT `online` FROM `players` WHERE `id` = ? LIMIT 1');
    $onlineQuery->execute([$playerId]);
    $online = (int)$onlineQuery->fetchColumn() > 0;
}

$towns = [];
if ($db->hasTable('towns')) {
    $townQuery = $db->query('SELECT `id`, `name` FROM `towns` ORDER BY `name`');
    $towns = $townQuery->fetchAll(PDO::FETCH_ASSOC);
}
$canGrant = CharacterActionPolicy::isAuthorized('grant_item', admin(), superAdmin());
$canTeleport = CharacterActionPolicy::isAuthorized('teleport', admin(), superAdmin());
$canKick = CharacterActionPolicy::isAuthorized('kick', admin(), superAdmin());
$queueConfigured = CharacterActionQueueFactory::isConfigured();
$onlineLabel = $online === null ? 'indisponível' : ($online ? 'online' : 'offline');
$vocationName = $config['vocations'][(int)$player['vocation']] ?? 'Unknown';
$h = static fn (mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

<div class="card card-primary card-outline">
    <div class="card-header"><h3 class="card-title">Ações administrativas do personagem</h3></div>
    <div class="card-body">
        <p><strong><?= $h($player['name']); ?></strong> — nível <?= (int)$player['level']; ?>, <?= $h($vocationName); ?>,
            estado: <strong><?= $h($onlineLabel); ?></strong>.</p>
        <p><a class="btn btn-default btn-sm" href="<?= ADMIN_URL; ?>?p=accounts&amp;id=<?= (int)$accountId; ?>">Voltar à conta</a></p>

        <?php if (!$queueConfigured): ?>
            <div class="alert alert-warning" role="status">A fila segura de ações do Canary não está configurada neste processo. Nenhuma ação foi enviada.</div>
        <?php endif; ?>
        <?php if ($online === null): ?>
            <div class="alert alert-danger" role="alert">Não foi possível determinar se o personagem está online. As ações ficam bloqueadas por segurança.</div>
        <?php endif; ?>

        <form id="character-action-form" method="post" action="<?= $h(BASE_URL . 'admin/tools/character_action.php'); ?>"
              data-endpoint="<?= $h(BASE_URL . 'admin/tools/character_action.php'); ?>"
              data-can-grant="<?= $canGrant ? '1' : '0'; ?>"
              data-can-teleport="<?= $canTeleport ? '1' : '0'; ?>"
              data-can-kick="<?= $canKick ? '1' : '0'; ?>"
              data-is-online="<?= $online === null ? 'unknown' : ($online ? '1' : '0'); ?>"
              data-enabled="<?= ($queueConfigured && $online !== null) ? '1' : '0'; ?>">
            <?= csrf(); ?>
            <input type="hidden" name="target_id" value="<?= (int)$playerId; ?>">

            <div class="form-group">
                <label for="character-action-kind">Ação</label>
                <select class="form-control" id="character-action-kind" name="action" required>
                    <option value="grant_item" <?= $canGrant ? '' : 'disabled'; ?>>Entregar item</option>
                    <option value="teleport" <?= $canTeleport && $online === true ? '' : 'disabled'; ?>>Teleportar</option>
                    <option value="kick" <?= $canKick && $online === true ? '' : 'disabled'; ?>>Desconectar (kick)</option>
                </select>
            </div>

            <div id="character-item-fields">
                <div class="form-group">
                    <label for="character-delivery">Entrega</label>
                    <select class="form-control" id="character-delivery" name="delivery">
                        <option value="inventory" <?= $online === true ? '' : 'disabled'; ?>>Inventário (personagem online)</option>
                        <option value="inbox" selected>Inbox</option>
                    </select>
                    <small class="form-text text-muted">Personagem offline só pode receber pelo Inbox.</small>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label for="character-item-id">ID do item</label>
                        <input class="form-control" type="number" id="character-item-id" name="item_id" min="1" max="65535" step="1" required>
                    </div>
                    <div class="form-group col-md-6">
                        <label for="character-item-quantity">Quantidade</label>
                        <input class="form-control" type="number" id="character-item-quantity" name="quantity" min="1" max="1000" step="1" value="1" required>
                    </div>
                </div>
            </div>

            <div id="character-teleport-fields" hidden>
                <div class="form-group">
                    <label for="character-town-id">Destino por cidade</label>
                    <select class="form-control" id="character-town-id" name="town_id">
                        <option value="">Usar coordenadas abaixo</option>
                        <?php foreach ($towns as $town): ?>
                            <option value="<?= (int)$town['id']; ?>"><?= $h($town['name']); ?> (<?= (int)$town['id']; ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-4"><label for="character-x">X</label><input class="form-control" id="character-x" name="x" type="number" min="1" max="65534" step="1"></div>
                    <div class="form-group col-md-4"><label for="character-y">Y</label><input class="form-control" id="character-y" name="y" type="number" min="1" max="65534" step="1"></div>
                    <div class="form-group col-md-4"><label for="character-z">Z</label><input class="form-control" id="character-z" name="z" type="number" min="0" max="15" step="1"></div>
                </div>
                <small class="form-text text-muted">Escolha uma cidade existente ou informe as três coordenadas.</small>
            </div>

            <button class="btn btn-primary" type="submit" id="character-action-submit" disabled>Enviar ação</button>
        </form>
        <div id="character-action-status" class="mt-3" role="status" aria-live="polite"></div>
    </div>
</div>
<script src="<?= $h(BASE_URL . 'admin/tools/character_actions.js'); ?>" defer></script>

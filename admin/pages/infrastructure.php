<?php

defined('MYAAC') or die('Direct access not allowed!');

$title = 'Infraestrutura';

if (empty($logged) || !admin() || !superAdmin() || !isset($account_logged) || !$account_logged->isLoaded()) {
    http_response_code(403);
    echo_error('Acesso restrito a superadministradores.');
    return;
}

$isPost = isRequestMethod('post');
if ($isPost && !isValidToken()) {
    http_response_code(403);
    echo_error('Token de segurança inválido. Reabra a página e tente novamente.');
    return;
}

$notice = null;
$status = null;
$available = false;
$requestId = (int) getSession('presence_sync_request_id');

try {
    if ($isPost) {
        $statement = $db->query('CALL request_presence_sync()');
        try {
            $request = $statement->fetch(PDO::FETCH_ASSOC);
        } finally {
            $statement->closeCursor();
        }

        $requestId = (int) ($request['request_id'] ?? 0);
        $requestStatus = $request['status'] ?? '';
        $outcome = $request['outcome'] ?? '';
        $validStatus = match ($outcome) {
            'accepted', 'deduplicated' => $requestStatus === 'pending',
            'rate_limited' => in_array($requestStatus, ['succeeded', 'failed'], true),
            default => false,
        };
        if ($requestId <= 0 || !$validStatus) {
            throw new RuntimeException('Unexpected presence sync response');
        }

        if ($outcome !== 'rate_limited') {
            setSession('presence_sync_request_id', $requestId);
        } else {
            $requestId = (int) getSession('presence_sync_request_id');
        }
        $notice = match ($outcome) {
            'accepted' => 'Solicitação recebida. Aguardando confirmação do Canary.',
            'deduplicated' => 'Uma sincronização já está pendente no Canary.',
            'rate_limited' => 'Limite de frequência atingido. Aguarde até 30 segundos e tente novamente.',
        };
        error_log(sprintf(
            'Presence sync request actor=%d outcome=%s status=%s request=%d',
            (int) $account_logged->getId(),
            $outcome,
            $requestStatus,
            (int) $request['request_id']
        ));
    }

    $statement = $db->query(
        'SELECT request_id, status, requested_at, completed_at, last_success_at, '
        . 'TIMESTAMPDIFF(SECOND, requested_at, UTC_TIMESTAMP(6)) AS age_seconds '
        . 'FROM v_presence_sync_status ORDER BY requested_at DESC, request_id DESC LIMIT 1'
    );
    $status = $statement->fetch(PDO::FETCH_ASSOC);
    $available = true;
} catch (PDOException | RuntimeException $error) {
    if ($isPost) {
        error_log(sprintf(
            'Presence sync status unavailable actor=%d code=%s',
            (int) $account_logged->getId(),
            (string) $error->getCode()
        ));
    }
}

$escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$latestId = (int) ($status['request_id'] ?? 0);
$label = match (true) {
    $latestId === 0 => 'Nenhuma solicitação manual registrada.',
    $requestId > 0 && $requestId !== $latestId => 'A solicitação desta sessão não aparece mais no estado mais recente do Canary.',
    $requestId === 0 => 'A página acompanha as solicitações feitas nesta sessão.',
    default => match ($status['status'] ?? '') {
        'pending' => (int) ($status['age_seconds'] ?? 0) >= 60
            ? 'Sem confirmação após 60 segundos. A solicitação continua pendente.'
            : 'Pendente de confirmação do Canary.',
        'succeeded' => 'Sincronização confirmada pelo Canary.',
        'failed' => 'O Canary informou falha na sincronização.',
        default => 'O Canary retornou um estado desconhecido.',
    },
};
$url = ADMIN_URL . '?p=infrastructure';
?>

<div class="card card-primary card-outline">
    <div class="card-header"><h3 class="card-title">Presença online</h3></div>
    <div class="card-body">
        <?php if ($notice !== null): ?>
            <div class="alert alert-info" role="status"><?= $escape($notice); ?></div>
        <?php endif; ?>
        <?php if (!$available): ?>
            <div class="alert alert-warning" role="alert">A integração de sincronização está indisponível. Nenhuma execução pôde ser confirmada.</div>
        <?php else: ?>
            <p role="status"><?= $escape($label); ?></p>
            <?php if ($status && ($latestId > 0 || !empty($status['last_success_at']))): ?>
                <dl>
                    <?php if ($latestId > 0): ?>
                        <dt>Solicitação mais recente (UTC)</dt>
                    <dd>#<?= $escape($status['request_id']); ?> · <?= $escape($status['requested_at']); ?></dd>
                    <?php endif; ?>
                    <?php if (!empty($status['completed_at'])): ?>
                        <dt>Conclusão (UTC)</dt>
                        <dd><?= $escape($status['completed_at']); ?></dd>
                    <?php endif; ?>
                    <?php if (!empty($status['last_success_at'])): ?>
                        <dt>Última sincronização do Canary (UTC)</dt>
                        <dd><?= $escape($status['last_success_at']); ?></dd>
                    <?php endif; ?>
                </dl>
            <?php endif; ?>
        <?php endif; ?>
        <form method="post" action="<?= $escape($url); ?>">
            <?= csrf(); ?>
            <button class="btn btn-primary" type="submit" <?= $available ? '' : 'disabled'; ?>>Sincronizar presença agora</button>
            <a class="btn btn-default" href="<?= $escape($url); ?>">Atualizar status</a>
        </form>
    </div>
</div>

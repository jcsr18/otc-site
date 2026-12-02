<?php
namespace MyAAC\Admin;

use PDO;

final class PdoCharacterActionQueueGateway implements CharacterActionQueueGateway
{
    private const ENQUEUE_SQL = 'CALL canary_enqueue_character_action(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    private const STATUS_SQL = 'SELECT request_id, actor_id, target_id, action, status, result_code, created_at, expires_at, finished_at
        FROM canary_character_action_status WHERE request_id = ? AND actor_id = ? LIMIT 1';

    public function __construct(private PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }

    public function enqueue(array $parameters): void
    {
        if (count($parameters) !== 11) {
            throw new \InvalidArgumentException('Expected the 11 contract parameters.');
        }
        $statement = $this->pdo->prepare(self::ENQUEUE_SQL);
        $statement->execute(array_values($parameters));
        do {
            // Consume any empty rowsets returned by CALL before reusing this PDO connection.
        } while ($statement->nextRowset());
        $statement->closeCursor();
    }

    public function status(string $requestId, int $actorId): ?array
    {
        $statement = $this->pdo->prepare(self::STATUS_SQL);
        $statement->execute([$requestId, $actorId]);
        $row = $statement->fetch();
        $statement->closeCursor();
        if (!is_array($row)) {
            return null;
        }

        return [
            'request_id' => (string)$row['request_id'],
            'actor_id' => (int)$row['actor_id'],
            'target_id' => (int)$row['target_id'],
            'action' => (string)$row['action'],
            'status' => (string)$row['status'],
            'result_code' => $row['result_code'] === null ? null : (string)$row['result_code'],
            'created_at' => (int)$row['created_at'],
            'expires_at' => (int)$row['expires_at'],
            'finished_at' => $row['finished_at'] === null ? null : (int)$row['finished_at'],
        ];
    }
}

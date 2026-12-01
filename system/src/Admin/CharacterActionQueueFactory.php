<?php
namespace MyAAC\Admin;

use PDO;
use RuntimeException;

final class CharacterActionQueueFactory
{
    public static function isConfigured(): bool
    {
        return getenv('MYAAC_CHARACTER_ACTIONS_ENABLED') === '1'
            && self::env('MYAAC_CHARACTER_ACTIONS_QUEUE_DSN') !== ''
            && self::env('MYAAC_CHARACTER_ACTIONS_QUEUE_USER') !== ''
            && self::env('MYAAC_CHARACTER_ACTIONS_QUEUE_PASSWORD') !== '';
    }

    public static function connect(): CharacterActionQueueGateway
    {
        if (!self::isConfigured()) {
            throw new RuntimeException('Character action queue is not configured.');
        }
        $dsn = self::env('MYAAC_CHARACTER_ACTIONS_QUEUE_DSN');
        if (!str_starts_with($dsn, 'mysql:') || preg_match("/[\\r\\n]/", $dsn)) {
            throw new RuntimeException('Character action queue DSN is invalid.');
        }

        $pdo = new PDO($dsn, self::env('MYAAC_CHARACTER_ACTIONS_QUEUE_USER'), self::env('MYAAC_CHARACTER_ACTIONS_QUEUE_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => false,
        ]);
        return new PdoCharacterActionQueueGateway($pdo);
    }

    private static function env(string $name): string
    {
        $value = getenv($name);
        return is_string($value) ? $value : '';
    }
}

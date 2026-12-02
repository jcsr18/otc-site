<?php
namespace MyAAC\Admin;

use DomainException;

final class CharacterActionPolicy
{
    private const UUID_V4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D';

    public static function isValidRequestId(string $requestId): bool
    {
        return preg_match(self::UUID_V4, $requestId) === 1;
    }

    public static function isAuthorized(string $action, bool $isAdmin, bool $isSuperAdmin): bool
    {
        if (!$isAdmin) {
            return false;
        }

        return match ($action) {
            'grant_item' => true,
            'teleport', 'kick' => $isSuperAdmin,
            default => false,
        };
    }

    public static function isValidCsrf(?string $submitted, ?string $expected): bool
    {
        return is_string($submitted) && $submitted !== ''
            && is_string($expected) && $expected !== ''
            && hash_equals($expected, $submitted);
    }

    /** @return array<int, int|string|null> */
    public static function queueParameters(
        string $requestId,
        int $actorId,
        int $targetId,
        string $action,
        array $input,
        ?bool $isOnline,
        bool $isAdmin,
        bool $isSuperAdmin
    ): array {
        if (!self::isValidRequestId($requestId)) {
            throw new DomainException('invalid_request_id');
        }
        if ($actorId < 1 || $targetId < 1) {
            throw new DomainException('invalid_target');
        }
        if (!self::isAuthorized($action, $isAdmin, $isSuperAdmin)) {
            throw new DomainException('unauthorized');
        }
        if ($isOnline === null) {
            throw new DomainException('online_state_unknown');
        }

        $delivery = $itemId = $quantity = $townId = $x = $y = $z = null;

        switch ($action) {
            case 'grant_item':
                $delivery = self::enumValue($input['delivery'] ?? null, ['inventory', 'inbox'], 'invalid_delivery');
                if ($delivery === 'inventory' && !$isOnline) {
                    throw new DomainException('target_offline');
                }
                $itemId = self::integer($input['item_id'] ?? null, 1, 65535, 'invalid_item');
                $quantity = self::integer($input['quantity'] ?? null, 1, 1000, 'invalid_quantity');
                break;
            case 'teleport':
                if (!$isOnline) {
                    throw new DomainException('target_offline');
                }
                self::requireConfirmation($input);
                $townInput = $input['town_id'] ?? null;
                $townInput = is_string($townInput) ? trim($townInput) : $townInput;
                if ($townInput !== null && $townInput !== '') {
                    $townId = self::integer($townInput, 1, 4294967295, 'invalid_destination');
                } else {
                    $x = self::integer($input['x'] ?? null, 1, 65534, 'invalid_destination');
                    $y = self::integer($input['y'] ?? null, 1, 65534, 'invalid_destination');
                    $z = self::integer($input['z'] ?? null, 0, 15, 'invalid_destination');
                }
                break;
            case 'kick':
                if (!$isOnline) {
                    throw new DomainException('target_offline');
                }
                self::requireConfirmation($input);
                break;
            default:
                throw new DomainException('invalid_action');
        }

        return [$requestId, $actorId, $targetId, $action, $delivery, $itemId, $quantity, $townId, $x, $y, $z];
    }

    private static function requireConfirmation(array $input): void
    {
        if (($input['confirmed'] ?? null) !== '1' && ($input['confirmed'] ?? null) !== true) {
            throw new DomainException('confirmation_required');
        }
    }

    private static function enumValue(mixed $value, array $allowed, string $error): string
    {
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            throw new DomainException($error);
        }
        return $value;
    }

    private static function integer(mixed $value, int $minimum, int $maximum, string $error): int
    {
        if (!is_int($value) && !is_string($value)) {
            throw new DomainException($error);
        }
        $text = (string)$value;
        if (!preg_match('/^[0-9]+$/D', $text)) {
            throw new DomainException($error);
        }
        $number = filter_var($text, FILTER_VALIDATE_INT);
        if ($number === false || $number < $minimum || $number > $maximum) {
            throw new DomainException($error);
        }
        return $number;
    }
}

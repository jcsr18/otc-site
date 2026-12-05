<?php

define('MYAAC', true);
define('ADMIN_URL', '/admin/');

function admin(): bool { return true; }
function superAdmin(): bool { return $GLOBALS['isSuperAdmin']; }
function isRequestMethod(string $method): bool { return $GLOBALS['isPost']; }
function isValidToken(): bool { return $GLOBALS['validToken']; }
function getSession(string $key): mixed { return $GLOBALS['session'][$key] ?? null; }
function setSession(string $key, mixed $value): void { $GLOBALS['session'][$key] = $value; }
function csrf(): string { return '<input name="csrf_token" value="fixture">'; }
function echo_error(string $message): void { echo $message; }

function renderPresencePage(bool $isSuperAdmin, bool $isPost, bool $validToken, ?array $request, ?array $status, int $requestId = 0): array
{
    $GLOBALS['isSuperAdmin'] = $isSuperAdmin;
    $GLOBALS['isPost'] = $isPost;
    $GLOBALS['validToken'] = $validToken;
    $GLOBALS['session'] = ['presence_sync_request_id' => $requestId];
    $logged = true;
    $account_logged = new class {
        public function isLoaded(): bool { return true; }
        public function getId(): int { return 42; }
    };
    $db = new class ($request, $status) {
        public int $calls = 0;

        public function __construct(private ?array $request, private ?array $status) {}

        public function query(string $sql): object
        {
            if (str_starts_with($sql, 'CALL ')) {
                ++$this->calls;
                $row = $this->request;
            } else {
                $row = $this->status;
            }
            if ($row === null) {
                throw new PDOException('fixture unavailable');
            }
            return new class ($row) {
                public function __construct(private array $row) {}
                public function fetch(int $mode): array { return $this->row; }
                public function closeCursor(): bool { return true; }
            };
        }
    };
    http_response_code(200);
    ob_start();
    require __DIR__ . '/../admin/pages/infrastructure.php';
    return [ob_get_clean(), $db->calls, http_response_code()];
}

$pending = ['request_id' => 17, 'status' => 'pending', 'age_seconds' => 1, 'requested_at' => '2026-12-05 12:00:00'];
$succeeded = array_replace($pending, ['status' => 'succeeded', 'completed_at' => '2026-12-05 12:00:02']);
$checks = [
    [renderPresencePage(false, true, true, null, null), 0, 403, 'superadministradores'],
    [renderPresencePage(true, true, false, null, null), 0, 403, 'inv'],
    [renderPresencePage(true, false, true, null, null), 0, 200, 'disabled'],
    [renderPresencePage(true, true, true, ['outcome' => 'accepted', 'status' => 'pending', 'request_id' => 17], $pending), 1, 200, 'Pendente de'],
    [renderPresencePage(true, true, true, ['outcome' => 'deduplicated', 'status' => 'pending', 'request_id' => 17], $pending), 1, 200, 'pendente no Canary'],
    [renderPresencePage(true, true, true, ['outcome' => 'rate_limited', 'status' => 'succeeded', 'request_id' => 17], $succeeded), 1, 200, '30 segundos'],
    [renderPresencePage(true, true, true, ['outcome' => 'rate_limited', 'status' => 'failed', 'request_id' => 17], $succeeded), 1, 200, 'nesta sessão'],
    [renderPresencePage(true, false, true, null, array_replace($pending, ['age_seconds' => 61]), 17), 0, 200, '60 segundos'],
    [renderPresencePage(true, false, true, null, $succeeded, 16), 0, 200, 'mais recente'],
    [renderPresencePage(true, false, true, null, $succeeded, 17), 0, 200, 'confirmada pelo Canary'],
    [renderPresencePage(true, false, true, null, array_replace($pending, ['status' => 'failed']), 17), 0, 200, 'informou falha'],
];
foreach ($checks as [$result, $calls, $code, $expected]) {
    if ($result[1] !== $calls || $result[2] !== $code || !str_contains($result[0], $expected)) {
        throw new RuntimeException('Presence sync test failed: ' . $expected);
    }
}
echo count($checks) . " presence sync checks passed\n";

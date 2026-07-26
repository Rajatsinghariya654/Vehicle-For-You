<?php
/**
 * includes/RateLimiter.php
 * Simple brute-force protection for login forms: after too many failed
 * attempts from the same IP within a time window, further attempts are
 * blocked for a cooldown period.
 */

class RateLimiter
{
    private const MAX_ATTEMPTS   = 5;
    private const WINDOW_MINUTES = 15;

    private static function identifier(string $scope): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        return $ip . ':' . $scope;
    }

    /**
     * Returns null if the client may attempt to log in, or a human-readable
     * error message (with wait time) if they're currently blocked.
     */
    public static function check(PDO $pdo, string $scope): ?string
    {
        $identifier = self::identifier($scope);

        $stmt = $pdo->prepare(
            "SELECT COUNT(*), MIN(attempted_at) FROM login_attempts
             WHERE identifier = :id AND attempted_at > (NOW() - INTERVAL :mins MINUTE)"
        );
        $stmt->bindValue(':id', $identifier);
        $stmt->bindValue(':mins', self::WINDOW_MINUTES, PDO::PARAM_INT);
        $stmt->execute();
        [$count, $oldest] = $stmt->fetch(PDO::FETCH_NUM);

        if ((int) $count >= self::MAX_ATTEMPTS) {
            $oldestTime = new DateTimeImmutable($oldest);
            $unblocksAt = $oldestTime->modify('+' . self::WINDOW_MINUTES . ' minutes');
            $minutesLeft = max(1, (int) ceil((strtotime($unblocksAt->format('Y-m-d H:i:s')) - time()) / 60));
            return "Too many failed login attempts. Please try again in {$minutesLeft} minute" . ($minutesLeft > 1 ? 's' : '') . ".";
        }

        return null;
    }

    /** Call after a failed login attempt. */
    public static function recordFailure(PDO $pdo, string $scope): void
    {
        $stmt = $pdo->prepare("INSERT INTO login_attempts (identifier) VALUES (:id)");
        $stmt->execute(['id' => self::identifier($scope)]);
    }

    /** Call after a successful login to reset the counter for this IP/scope. */
    public static function clear(PDO $pdo, string $scope): void
    {
        $stmt = $pdo->prepare("DELETE FROM login_attempts WHERE identifier = :id");
        $stmt->execute(['id' => self::identifier($scope)]);
    }
}

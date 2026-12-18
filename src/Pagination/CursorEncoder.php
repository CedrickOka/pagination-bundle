<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Pagination;

use Oka\PaginationBundle\Exception\InvalidCursorException;

/**
 * @author Ernest KOUASSI <ernestkouassi02@gmail.com>
 */
class CursorEncoder
{
    private const VERSION = 1;
    private const DATETIME_FORMAT = 'Y-m-d\TH:i:s.uP';

    public function __construct(private readonly string $secret)
    {
    }

    /**
     * @param array<string, string> $sorting property name => ASC|DESC
     * @param list<mixed>           $values  value of each sorted property, in the same order
     */
    public function encode(string $managerName, array $sorting, array $values): string
    {
        $payload = json_encode([
            'v' => self::VERSION,
            'm' => $managerName,
            's' => $sorting,
            'k' => array_map(self::normalize(...), $values),
        ], \JSON_THROW_ON_ERROR);

        return self::base64UrlEncode($payload).'.'.self::base64UrlEncode($this->sign($payload));
    }

    /**
     * @param array<string, string> $sorting
     *
     * @return list<mixed>
     *
     * @throws InvalidCursorException
     */
    public function decode(string $cursor, string $managerName, array $sorting): array
    {
        $parts = explode('.', $cursor);

        if (2 !== count($parts)) {
            throw new InvalidCursorException('The cursor is malformed.');
        }

        $payload = self::base64UrlDecode($parts[0]);
        $signature = self::base64UrlDecode($parts[1]);

        if (null === $payload || null === $signature || false === hash_equals($this->sign($payload), $signature)) {
            throw new InvalidCursorException('The cursor is malformed or has been altered.');
        }

        $data = json_decode($payload, true);

        if (false === is_array($data) || self::VERSION !== ($data['v'] ?? null) || $managerName !== ($data['m'] ?? null)) {
            throw new InvalidCursorException('The cursor was not issued for this pagination.');
        }

        if ($sorting !== ($data['s'] ?? null)) {
            throw new InvalidCursorException('The cursor was issued for another sort order.');
        }

        if (false === is_array($data['k'] ?? null) || count($sorting) !== count($data['k'])) {
            throw new InvalidCursorException('The cursor is malformed.');
        }

        return array_map(self::denormalize(...), array_values($data['k']));
    }

    private function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, $this->secret, true);
    }

    private static function normalize(mixed $value): mixed
    {
        return match (true) {
            null === $value, true === is_scalar($value) => $value,
            $value instanceof \DateTimeInterface => ['datetime' => $value->format(self::DATETIME_FORMAT), 'immutable' => $value instanceof \DateTimeImmutable],
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \Stringable => (string) $value,
            default => throw new \LogicException(sprintf('A value of type "%s" cannot be stored in a pagination cursor.', get_debug_type($value))),
        };
    }

    private static function denormalize(mixed $value): mixed
    {
        if (false === is_array($value)) {
            return $value;
        }

        $date = true === $value['immutable'] ?
            \DateTimeImmutable::createFromFormat(self::DATETIME_FORMAT, $value['datetime']) :
            \DateTime::createFromFormat(self::DATETIME_FORMAT, $value['datetime']);

        if (false === $date) {
            throw new InvalidCursorException('The cursor is malformed.');
        }

        return $date;
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $data): ?string
    {
        if ('' === $data || 1 !== preg_match('#^[A-Za-z0-9_-]+$#', $data)) {
            return null;
        }

        $decoded = base64_decode(strtr($data, '-_', '+/'), true);

        return false === $decoded ? null : $decoded;
    }
}

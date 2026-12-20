<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Tests\Pagination\Cursor;

use Oka\PaginationBundle\Exception\InvalidCursorException;
use Oka\PaginationBundle\Pagination\CursorEncoder;
use PHPUnit\Framework\TestCase;

/**
 * @author Ernest KOUASSI <ernestkouassi02@gmail.com>
 *
 * @covers \Oka\PaginationBundle\Pagination\CursorEncoder
 */
class CursorEncoderTest extends TestCase
{
    private const SORTING = ['createdAt' => 'DESC', 'id' => 'ASC'];

    public function testThatWeCanDecodeAnEncodedCursor(): void
    {
        $encoder = new CursorEncoder('secret');
        $values = [
            new \DateTimeImmutable('2026-01-01 10:00:00.123456', new \DateTimeZone('Africa/Abidjan')),
            new \DateTime('2026-02-01 08:30:00', new \DateTimeZone('Europe/Paris')),
            'abc',
            42,
        ];

        $decoded = $encoder->decode($encoder->encode('article', self::SORTING + ['title' => 'ASC', 'rank' => 'ASC'], $values), 'article', self::SORTING + ['title' => 'ASC', 'rank' => 'ASC']);

        $this->assertInstanceOf(\DateTimeImmutable::class, $decoded[0]);
        $this->assertSame('2026-01-01T10:00:00.123456+00:00', $decoded[0]->format('Y-m-d\TH:i:s.uP'));
        $this->assertInstanceOf(\DateTime::class, $decoded[1]);
        $this->assertSame('2026-02-01T08:30:00.000000+01:00', $decoded[1]->format('Y-m-d\TH:i:s.uP'));
        $this->assertSame('abc', $decoded[2]);
        $this->assertSame(42, $decoded[3]);
    }

    public function testThatTheCursorIsUrlSafe(): void
    {
        $cursor = (new CursorEncoder('secret'))->encode('article', self::SORTING, [str_repeat('?>~', 20), 1]);

        $this->assertMatchesRegularExpression('#^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$#', $cursor);
    }

    public function testThatACursorSignedWithAnotherSecretIsRejected(): void
    {
        $cursor = (new CursorEncoder('another secret'))->encode('article', self::SORTING, ['2026-01-01', 1]);

        $this->expectException(InvalidCursorException::class);

        (new CursorEncoder('secret'))->decode($cursor, 'article', self::SORTING);
    }

    public function testThatACursorWithAnAlteredPayloadIsRejected(): void
    {
        $encoder = new CursorEncoder('secret');
        [, $signature] = explode('.', $encoder->encode('article', self::SORTING, ['2026-01-01', 1]));
        $payload = rtrim(strtr(base64_encode('{"v":1,"m":"article","s":{"createdAt":"DESC","id":"ASC"},"k":["2026-01-01",2]}'), '+/', '-_'), '=');

        $this->expectException(InvalidCursorException::class);

        $encoder->decode($payload.'.'.$signature, 'article', self::SORTING);
    }

    /**
     * @dataProvider malformedCursorProvider
     */
    public function testThatAMalformedCursorIsRejected(string $cursor): void
    {
        $this->expectException(InvalidCursorException::class);

        (new CursorEncoder('secret'))->decode($cursor, 'article', self::SORTING);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedCursorProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'without signature' => ['eyJ2IjoxfQ'];
        yield 'not base64' => ['***.***'];
        yield 'too many parts' => ['a.b.c'];
    }

    public function testThatACursorIssuedForAnotherManagerIsRejected(): void
    {
        $encoder = new CursorEncoder('secret');

        $this->expectException(InvalidCursorException::class);

        $encoder->decode($encoder->encode('article', self::SORTING, ['2026-01-01', 1]), 'page', self::SORTING);
    }

    public function testThatACursorIssuedForAnotherSortIsRejected(): void
    {
        $encoder = new CursorEncoder('secret');

        $this->expectException(InvalidCursorException::class);

        $encoder->decode($encoder->encode('article', self::SORTING, ['2026-01-01', 1]), 'article', ['createdAt' => 'ASC', 'id' => 'ASC']);
    }
}

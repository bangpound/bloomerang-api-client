<?php

namespace Bangpound\Bloomerang\Api\Tests\Write;

use Bangpound\Bloomerang\Api\Write\WriteResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WriteResultTest extends TestCase
{
    public function testCreatedIdIsTheIntegerIdOfA2xxBody(): void
    {
        self::assertSame(123, (new WriteResult(201, '{"Id":123}'))->createdId());
        self::assertSame(123, (new WriteResult(200, '{"Id":123}'))->createdId());
    }

    public function testAStringIdIsNotAnId(): void
    {
        // Only an int counts: "123" could be anything, so it is null.
        self::assertNull((new WriteResult(201, '{"Id":"123"}'))->createdId());
    }

    public function testAListBodyHasNoId(): void
    {
        self::assertNull((new WriteResult(200, '[{"Id":123}]'))->createdId());
    }

    public function testAnEmptyBodyHasNoId(): void
    {
        self::assertNull((new WriteResult(204, ''))->createdId());
        self::assertNull((new WriteResult(200, ''))->createdId());
    }

    public function testANonJsonBodyHasNoId(): void
    {
        self::assertNull((new WriteResult(200, '<html>ok</html>'))->createdId());
    }

    #[DataProvider('nonSuccessStatuses')]
    public function testANon2xxStatusHasNoIdEvenWithOneInTheBody(int $status): void
    {
        self::assertNull((new WriteResult($status, '{"Id":123}'))->createdId());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function nonSuccessStatuses(): iterable
    {
        foreach ([199, 301, 400, 404, 429, 500, 503] as $status) {
            yield (string) $status => [$status];
        }
    }

    #[DataProvider('refusals')]
    public function testIsRefusedByStatus(int $status, bool $expected): void
    {
        self::assertSame($expected, (new WriteResult($status, ''))->isRefused());
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function refusals(): iterable
    {
        yield '200' => [200, false];
        yield '201' => [201, false];
        yield '204' => [204, false];
        yield '301' => [301, false];
        yield '400' => [400, true];
        yield '401' => [401, true];
        yield '403' => [403, true];
        yield '404' => [404, true];
        yield '409' => [409, true];
        yield '422' => [422, true];
        yield '408 request timeout is transient' => [408, false];
        yield '423 locked is transient' => [423, false];
        yield '425 too early is transient' => [425, false];
        yield '429 too many requests is transient' => [429, false];
        yield '500' => [500, false];
        yield '503' => [503, false];
    }
}
